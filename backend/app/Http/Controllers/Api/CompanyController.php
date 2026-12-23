<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\Complaint;
use App\Models\Conversation;
use App\Models\CustomerFeedback;
use App\Models\KnowledgeDocument;
use App\Models\Lead;
use App\Models\Order;
use App\Services\AiChatService;
use App\Services\AppointmentBookingService;
use App\Services\AutomationService;
use App\Services\DocumentParserService;
use App\Services\GoogleSheetsService;
use App\Services\MediaAttachmentService;
use App\Support\BookingSettings;
use App\Support\FeatureCatalog;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CompanyController extends Controller
{
    public function __construct(
        protected DocumentParserService $parserService
    ) {}

    protected function resolveCompany(Request $request): ?Company
    {
        $user = $request->user();
        if (!$user || $user->isDoctor()) {
            return null;
        }

        if ($user->isCompanyAdmin()) {
            return $user->company_id ? Company::find($user->company_id) : null;
        }

        return ($user->company_id ? Company::find($user->company_id) : null) ?? Company::first();
    }

    protected function ensureModule(Company $company, string $module): ?JsonResponse
    {
        if (!$company->hasModule($module)) {
            $meta = FeatureCatalog::modules()[$module] ?? ['label' => $module];

            return response()->json([
                'message' => "ميزة «{$meta['label']}» غير مفعّلة لمنشأتك حالياً. يمكنك طلب تفعيلها من قسم الإضافات.",
                'feature_locked' => true,
                'feature_type' => 'module',
                'feature_key' => $module,
            ], 403);
        }

        return null;
    }

    /**
     * Company Dashboard KPIs, Charts, Onboarding, and Recent Activity.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }

        $range = (string) $request->query('range', 'all');
        $tz = (string) ($company->settings['timezone'] ?? 'Asia/Riyadh');
        if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            $tz = 'Asia/Riyadh';
        }

        $fromDate = match ($range) {
            'today' => Carbon::today($tz)->startOfDay(),
            '7d' => Carbon::now($tz)->subDays(6)->startOfDay(),
            '30d' => Carbon::now($tz)->subDays(29)->startOfDay(),
            default => null,
        };

        $convBase = Conversation::where('company_id', $company->id);
        if ($fromDate) {
            $convBase->where('created_at', '>=', $fromDate->copy()->utc());
        }

        $apptBase = Appointment::where('company_id', $company->id);
        if ($fromDate) {
            $apptBase->where('created_at', '>=', $fromDate->copy()->utc());
        }

        $totalConversations = (clone $convBase)->count();
        $todayConversations = Conversation::where('company_id', $company->id)
            ->whereDate('last_interaction_at', Carbon::today($tz)->toDateString())
            ->count();
        $pausedConversations = (clone $convBase)->where('ai_paused', true)->count();
        $activeAiConversations = max(0, $totalConversations - $pausedConversations);
        $handoffConversations = (clone $convBase)->where('conversation_state', 'human_handoff')->count();

        $totalAppointments = (clone $apptBase)->count();
        $pendingAppointments = (clone $apptBase)->where('status', 'pending')->count();
        $approvedAppointments = (clone $apptBase)->where('status', 'approved')->count();
        $rejectedAppointments = (clone $apptBase)->where('status', 'rejected')->count();
        $cancelledAppointments = (clone $apptBase)->where('status', 'cancelled')->count();

        $readyDocuments = KnowledgeDocument::where('company_id', $company->id)->where('status', 'ready')->count();
        $totalItems = (int) KnowledgeDocument::where('company_id', $company->id)->where('status', 'ready')->sum('total_items');

        $waConnected = $company->isWhatsAppConnected();
        $igConnected = $company->isInstagramConnected();
        $fbConnected = $company->isMessengerConnected();
        $channelsCount = ($waConnected ? 1 : 0) + ($igConnected ? 1 : 0) + ($fbConnected ? 1 : 0);

        $isActive = $company->isSubscriptionActive();
        $daysRemaining = $company->subscription_expires_at
            ? max(0, (int) Carbon::now()->diffInDays($company->subscription_expires_at, false))
            : null;
        $planLabel = match ($company->subscription_plan) {
            'free_trial' => 'الباقة التجريبية',
            'clinics_1_5' => 'باقة العيادات (1 – 5 عيادات)',
            'clinics_1_10' => 'باقة المراكز (1 – 10 عيادات)',
            'clinics_10_plus' => 'باقة المجمعات (+10 عيادات)',
            'monthly_pro' => 'الباقة الشهرية',
            '3_months' => 'باقة 3 أشهر',
            '6_months' => 'باقة 6 أشهر',
            'yearly' => 'الباقة السنوية',
            'enterprise' => 'باقة الشركات',
            default => 'الاشتراك',
        };

        // Channel distribution bar chart
        $waConvs = (clone $convBase)->where(fn ($q) => $q->where('channel', 'whatsapp')->orWhereNull('channel'))->count();
        $igConvs = (clone $convBase)->where('channel', 'instagram')->count();
        $fbConvs = (clone $convBase)->where('channel', 'messenger')->count();

        $daily7d = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::now($tz)->subDays($i);
            $dayStr = $day->toDateString();
            $daily7d[] = [
                'date' => $dayStr,
                'label' => $day->format('m/d'),
                'conversations' => Conversation::where('company_id', $company->id)->whereDate('created_at', $dayStr)->count(),
                'appointments' => Appointment::where('company_id', $company->id)->whereDate('created_at', $dayStr)->count(),
            ];
        }

        // Donut breakdowns
        $apptDenom = max(1, $totalAppointments);
        $appointmentsBreakdown = [
            'total' => $totalAppointments,
            'items' => [
                [
                    'key' => 'approved',
                    'label' => 'حجوزات مؤكدة',
                    'count' => $approvedAppointments,
                    'percent' => $totalAppointments > 0 ? round(($approvedAppointments / $apptDenom) * 100) : 0,
                    'color' => '#10B981',
                ],
                [
                    'key' => 'pending',
                    'label' => 'قيد المراجعة',
                    'count' => $pendingAppointments,
                    'percent' => $totalAppointments > 0 ? round(($pendingAppointments / $apptDenom) * 100) : 0,
                    'color' => '#F5B700',
                ],
                [
                    'key' => 'rejected',
                    'label' => 'مرفوضة',
                    'count' => $rejectedAppointments,
                    'percent' => $totalAppointments > 0 ? round(($rejectedAppointments / $apptDenom) * 100) : 0,
                    'color' => '#EF4444',
                ],
                [
                    'key' => 'cancelled',
                    'label' => 'ملغاة',
                    'count' => $cancelledAppointments,
                    'percent' => $totalAppointments > 0 ? round(($cancelledAppointments / $apptDenom) * 100) : 0,
                    'color' => '#64748B',
                ],
            ],
        ];

        $bookingStateCount = (clone $convBase)->where('conversation_state', 'booking')->count();
        $inquiringStateCount = (clone $convBase)->where('conversation_state', 'inquiring')->count();
        $browsingStateCount = max(0, $totalConversations - $bookingStateCount - $inquiringStateCount - $handoffConversations);
        $convDenom = max(1, $totalConversations);

        $conversationsBreakdown = [
            'total' => $totalConversations,
            'items' => [
                [
                    'key' => 'booking',
                    'label' => 'طلبات حجز',
                    'count' => $bookingStateCount,
                    'percent' => $totalConversations > 0 ? round(($bookingStateCount / $convDenom) * 100) : 0,
                    'color' => '#F5B700',
                ],
                [
                    'key' => 'inquiring',
                    'label' => 'استفسارات نشطة',
                    'count' => $inquiringStateCount,
                    'percent' => $totalConversations > 0 ? round(($inquiringStateCount / $convDenom) * 100) : 0,
                    'color' => '#0EA5E9',
                ],
                [
                    'key' => 'human_handoff',
                    'label' => 'تحويل لموظف',
                    'count' => $handoffConversations,
                    'percent' => $totalConversations > 0 ? round(($handoffConversations / $convDenom) * 100) : 0,
                    'color' => '#EF4444',
                ],
                [
                    'key' => 'browsing',
                    'label' => 'تصفح عام',
                    'count' => $browsingStateCount,
                    'percent' => $totalConversations > 0 ? round(($browsingStateCount / $convDenom) * 100) : 0,
                    'color' => '#1E293B',
                ],
            ],
        ];

        $recentAppointments = Appointment::where('company_id', $company->id)
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'booking_code' => $a->booking_code,
                'customer_name' => $a->customer_name,
                'customer_phone' => $a->customer_phone,
                'appointment_date' => $a->appointment_date?->format('Y-m-d'),
                'appointment_time' => $a->appointment_time,
                'queue_number' => $a->queue_number,
                'status' => $a->status,
                'status_label' => $a->statusLabelArabic(),
                'channel' => $a->channel ?: 'whatsapp',
                'created_at_human' => $a->created_at?->diffForHumans(),
            ]);

        $recentConversations = Conversation::where('company_id', $company->id)
            ->withCount('messages')
            ->latest('last_interaction_at')
            ->limit(5)
            ->get()
            ->map(fn (Conversation $c) => [
                'id' => $c->id,
                'channel' => $c->channel ?: 'whatsapp',
                'customer_phone' => $c->customer_phone,
                'customer_name' => $c->customer_name,
                'last_message' => $c->last_message,
                'conversation_state' => $c->conversation_state ?: 'browsing',
                'ai_paused' => (bool) $c->ai_paused,
                'messages_count' => $c->messages_count,
                'last_interaction_human' => $c->last_interaction_at?->diffForHumans(),
            ]);

        $recentOrders = $company->hasModule('orders')
            ? Order::where('company_id', $company->id)
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn (Order $o) => [
                    'id' => $o->id,
                    'order_code' => $o->order_code,
                    'customer_name' => $o->customer_name ?: $o->customer_phone,
                    'items_summary' => $o->items_summary,
                    'status' => $o->status,
                    'status_label' => $o->statusLabelArabic(),
                    'created_at_human' => $o->created_at?->diffForHumans(),
                ])
            : collect();

        $recentComplaints = $company->hasModule('complaints')
            ? Complaint::where('company_id', $company->id)
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn (Complaint $c) => [
                    'id' => $c->id,
                    'ticket_code' => $c->ticket_code,
                    'customer_name' => $c->customer_name ?: $c->customer_phone,
                    'subject' => $c->subject,
                    'status' => $c->status,
                    'status_label' => $c->statusLabelArabic(),
                    'priority' => $c->priority,
                    'created_at_human' => $c->created_at?->diffForHumans(),
                ])
            : collect();

        $orderQuery = Order::where('company_id', $company->id);
        $complaintQuery = Complaint::where('company_id', $company->id);
        $leadQuery = Lead::where('company_id', $company->id);
        if ($fromDate) {
            $orderQuery->where('created_at', '>=', $fromDate->copy()->utc());
            $complaintQuery->where('created_at', '>=', $fromDate->copy()->utc());
            $leadQuery->where('created_at', '>=', $fromDate->copy()->utc());
        }

        $totalOrders = (clone $orderQuery)->count();
        $newOrders = (clone $orderQuery)->where('status', 'new')->count();
        $totalComplaints = (clone $complaintQuery)->count();
        $openComplaints = (clone $complaintQuery)->whereIn('status', ['open', 'in_progress'])->count();
        $totalLeads = (clone $leadQuery)->count();
        $newLeads = (clone $leadQuery)->where('status', 'new')->count();

        $catalogItemsCount = $company->hasModule('catalog')
            ? CatalogItem::where('company_id', $company->id)->count()
            : 0;
        $feedbackRated = $company->hasModule('feedback')
            ? CustomerFeedback::where('company_id', $company->id)->whereNotNull('rating')->get()
            : collect();
        $feedbackAvgRating = $feedbackRated->isNotEmpty()
            ? round((float) $feedbackRated->avg('rating'), 1)
            : 0.0;
        $feedbackTotalCount = $company->hasModule('feedback')
            ? CustomerFeedback::where('company_id', $company->id)->count()
            : 0;
        $feedbackAlertsCount = $company->hasModule('feedback')
            ? CustomerFeedback::where('company_id', $company->id)->where('status', 'alerted')->count()
            : 0;

        return response()->json([
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'industry_type' => $company->industry_type ?: 'custom',
                'enabled_channels' => $company->getEffectiveChannels(),
                'enabled_modules' => $company->getEffectiveModules(),
                'whatsapp_number' => $company->whatsapp_number,
                'status' => $company->status,
                'is_active' => $isActive,
                'subscription_plan' => $company->subscription_plan,
                'plan_label' => $planLabel,
                'subscription_expires_at' => $company->subscription_expires_at?->format('Y-m-d'),
                'days_remaining' => $daysRemaining,
                'booking_enabled' => (bool) ($company->settings['booking_enabled'] ?? false),
            ],
            'onboarding' => $company->getOnboardingProgress(),
            'kpis' => [
                'total_appointments' => $totalAppointments,
                'pending_appointments' => $pendingAppointments,
                'approved_appointments' => $approvedAppointments,
                'total_orders' => $totalOrders,
                'new_orders' => $newOrders,
                'total_complaints' => $totalComplaints,
                'open_complaints' => $openComplaints,
                'total_leads' => $totalLeads,
                'new_leads' => $newLeads,
                'catalog_items_count' => $catalogItemsCount,
                'feedback_avg_rating' => $feedbackAvgRating,
                'feedback_total_count' => $feedbackTotalCount,
                'feedback_alerts_count' => $feedbackAlertsCount,
                'total_conversations' => $totalConversations,
                'today_conversations' => $todayConversations,
                'active_ai_conversations' => $activeAiConversations,
                'paused_ai_conversations' => $pausedConversations,
                'handoff_conversations' => $handoffConversations,
                'ready_documents' => $readyDocuments,
                'total_items' => $totalItems,
                'connected_channels' => $channelsCount,
                'channels' => [
                    'whatsapp' => $waConnected,
                    'instagram' => $igConnected,
                    'messenger' => $fbConnected,
                ],
            ],
            'charts' => [
                'channels_bar' => [
                    ['key' => 'whatsapp', 'label' => 'واتساب', 'count' => $waConvs, 'color' => '#10B981'],
                    ['key' => 'instagram', 'label' => 'انستقرام', 'count' => $igConvs, 'color' => '#EC4899'],
                    ['key' => 'messenger', 'label' => 'ماسنجر', 'count' => $fbConvs, 'color' => '#0EA5E9'],
                ],
                'daily_7d' => $daily7d,
                'appointments_breakdown' => $appointmentsBreakdown,
                'conversations_breakdown' => $conversationsBreakdown,
            ],
            'recent_appointments' => $recentAppointments,
            'recent_orders' => $recentOrders,
            'recent_complaints' => $recentComplaints,
            'recent_conversations' => $recentConversations,
        ]);
    }

    /**
     * Get Company Profile & Settings.
     */
    public function profile(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد شركة مرتبطة بهذا الحساب'], 404);
        }

        $isExpired = $company->subscription_expires_at && $company->subscription_expires_at->isPast();
        $settings = is_array($company->settings) ? $company->settings : [];
        $geminiKey = (string) ($settings['gemini_api_key'] ?? '');
        $hasValidGemini = $geminiKey !== '' && (str_starts_with($geminiKey, 'AIza') || str_starts_with($geminiKey, 'AQ.'));

        return response()->json([
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'about_us' => $company->about_us,
                'services_offered' => $company->services_offered,
                'phone' => $company->phone,
                'whatsapp_number' => $company->whatsapp_number,
                'support_phone' => $company->support_phone,
                'email' => $company->email,
                'address' => $company->address,
                'google_maps_url' => $company->google_maps_url,
                'working_hours' => $company->working_hours,
                'custom_system_prompt' => $company->custom_system_prompt,
                'status' => $company->status,
                'is_active' => $company->isSubscriptionActive(),
                'is_expired' => $isExpired,
                'subscription_plan' => $company->subscription_plan,
                'subscription_expires_at' => $company->subscription_expires_at?->format('Y-m-d'),
                'days_remaining' => $company->subscription_expires_at ? max(0, (int) Carbon::now()->diffInDays($company->subscription_expires_at, false)) : null,
                'settings' => [
                    'greeting_message' => $settings['greeting_message'] ?? '',
                    'gemini_api_key' => $hasValidGemini ? $geminiKey : '',
                    'gemini_api_key_set' => $hasValidGemini,
                    'response_tone' => $settings['response_tone'] ?? 'professional_friendly',
                    'memory_messages_limit' => (int) ($settings['memory_messages_limit'] ?? 12),
                    'timezone' => $settings['timezone'] ?? 'Asia/Riyadh',
                    'auto_pause_on_handoff' => (bool) ($settings['auto_pause_on_handoff'] ?? false),
                    'booking_enabled' => (bool) ($settings['booking_enabled'] ?? false),
                ],
            ],
            'stats' => [
                'documents_count' => $company->documents()->count(),
                'conversations_count' => $company->conversations()->count(),
                'appointments_count' => $company->appointments()->count(),
            ],
        ]);
    }

    /**
     * Update Company Profile, WhatsApp number, and AI Prompts/Settings.
     */
    /**
     * Change the authenticated user's password after verifying email and current password.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'email' => 'required|email',
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        if (strtolower(trim($validated['email'])) !== strtolower((string) $user->email)) {
            return response()->json(['message' => 'البريد الإلكتروني المدخل لا يطابق حسابك الحالي.'], 422);
        }

        if (!\Illuminate\Support\Facades\Hash::check($validated['current_password'], (string) $user->password)) {
            return response()->json(['message' => 'كلمة المرور القديمة غير صحيحة.'], 422);
        }

        $user->password = \Illuminate\Support\Facades\Hash::make($validated['new_password']);
        $user->save();

        return response()->json(['message' => 'تم تغيير كلمة المرور بنجاح.']);
    }

    /**
     * Submit a subscription renewal request for the active company.
     */
    public function requestSubscriptionRenewal(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'months' => 'nullable|integer|min:1|max:24',
            'notes' => 'nullable|string|max:500',
        ]);

        $months = (int) ($validated['months'] ?? 1);
        $notes = trim((string) ($validated['notes'] ?? ''));

        \App\Models\SystemNotification::create([
            'company_id' => $company->id,
            'title' => "طلب تجديد اشتراك: {$company->name}",
            'message' => "طلبت منشأة {$company->name} تجديد الاشتراك لمدة {$months} شهر." . ($notes ? " ملاحظات: {$notes}" : ''),
            'type' => 'info',
            'is_read' => false,
        ]);

        return response()->json([
            'message' => 'تم إرسال طلب تجديد الاشتراك بنجاح، سيتم التواصل معك وتفعيله قريباً.',
        ]);
    }

    protected function companyPermissionModules(\App\Models\Company $company): array
    {
        $modules = [
            ['key' => 'dashboard', 'label' => 'لوحة التحكم', 'icon' => 'dashboard'],
            ['key' => 'settings', 'label' => 'معلومات المنشأة والذكاء الاصطناعي', 'icon' => 'settings'],
            ['key' => 'conversations', 'label' => 'محادثات العملاء', 'icon' => 'conversations'],
            ['key' => 'knowledge', 'label' => 'قاعدة المعرفة', 'icon' => 'knowledge'],
        ];

        if ($company->hasModule('appointments')) {
            $modules[] = ['key' => 'appointments', 'label' => 'الحجوزات والمواعيد', 'icon' => 'appointments'];
        }
        if ($company->hasModule('cashbox')) {
            $modules[] = ['key' => 'cashbox', 'label' => 'الصندوق والمحاسبة', 'icon' => 'cashbox'];
        }
        if ($company->hasModule('orders')) {
            $modules[] = ['key' => 'orders', 'label' => 'إدارة الطلبات', 'icon' => 'orders'];
        }
        if ($company->hasModule('complaints')) {
            $modules[] = ['key' => 'complaints', 'label' => 'الشكاوى والتذاكر', 'icon' => 'complaints'];
        }
        if ($company->hasModule('leads')) {
            $modules[] = ['key' => 'leads', 'label' => 'العملاء المحتملون', 'icon' => 'leads'];
        }
        if ($company->hasModule('catalog')) {
            $modules[] = ['key' => 'catalog', 'label' => 'كتالوج المنتجات والأسعار', 'icon' => 'catalog'];
        }
        if ($company->hasModule('reminders')) {
            $modules[] = ['key' => 'reminders', 'label' => 'التذكيرات التلقائية', 'icon' => 'reminders'];
        }
        if ($company->hasModule('feedback')) {
            $modules[] = ['key' => 'feedback', 'label' => 'تقييمات العملاء', 'icon' => 'feedback'];
        }

        $modules[] = ['key' => 'channels', 'label' => 'قنوات التواصل (واتساب / انستقرام / ماسنجر)', 'icon' => 'channels'];
        $modules[] = ['key' => 'account', 'label' => 'إعدادات الحساب والمستخدمين', 'icon' => 'account'];

        return $modules;
    }

    public function accountUsers(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $users = \App\Models\User::where('company_id', $company->id)
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'role', 'status', 'staff_permissions', 'created_at']);

        return response()->json([
            'users' => $users,
            'modules' => $this->companyPermissionModules($company),
        ]);
    }

    public function createAccountUser(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'staff_permissions' => 'nullable|array',
        ]);

        $user = \App\Models\User::create([
            'company_id' => $company->id,
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => \Illuminate\Support\Facades\Hash::make($validated['password']),
            'role' => 'company_admin',
            'status' => 'active',
            'staff_permissions' => $validated['staff_permissions'] ?? [],
        ]);

        return response()->json([
            'message' => 'تم إضافة المستخدم وصلاحياته بنجاح.',
            'user' => $user->only(['id', 'name', 'email', 'role', 'status', 'staff_permissions', 'created_at']),
        ], 201);
    }

    public function updateAccountUserPermissions(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $user = \App\Models\User::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'staff_permissions' => 'required|array',
        ]);

        $user->staff_permissions = $validated['staff_permissions'];
        $user->save();

        return response()->json([
            'message' => 'تم تحديث صلاحيات المستخدم بنجاح.',
            'user' => $user->only(['id', 'name', 'email', 'role', 'status', 'staff_permissions', 'created_at']),
        ]);
    }

    public function deleteAccountUser(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        if ($request->user()?->id === $id) {
            return response()->json(['message' => 'لا يمكنك حذف حسابك الحالي.'], 422);
        }

        $user = \App\Models\User::where('company_id', $company->id)->findOrFail($id);
        $user->delete();

        return response()->json(['message' => 'تم حذف المستخدم بنجاح.']);
    }

    /**
     * Extract doctor weekly schedule from uploaded schedule image(s) using Gemini Vision.
     */
    public function extractScheduleFromImages(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'images' => 'required|array|min:1|max:5',
            'images.*' => 'required|image|max:5120',
        ]);

        $apiKey = trim((string) ($company->gemini_api_key ?: config('services.gemini.api_key') ?: env('GEMINI_API_KEY')));
        if ($apiKey === '') {
            return response()->json(['message' => 'مفتاح Gemini API غير مضبوط للمنشأة أو النظام.'], 422);
        }

        $parts = [
            [
                'text' => <<<PROMPT
استخرج جدول دوام الأطباء من الصور المرفقة وأعد النتيجة بصيغة JSON فقط بدون أي نص إضافي.
الهيكل المطلوب:
{
  "doctors": [
    {
      "name": "اسم الطبيب",
      "specialty": "التخصص أو العيادة",
      "active": true,
      "slots": {
        "sat": { "morning": { "enabled": false, "start_time": "08:00", "end_time": "12:00", "capacity": 15 }, "evening": { "enabled": false, "start_time": "16:00", "end_time": "20:00", "capacity": 15 } },
        "sun": { "morning": { "enabled": false, "start_time": "08:00", "end_time": "12:00", "capacity": 15 }, "evening": { "enabled": false, "start_time": "16:00", "end_time": "20:00", "capacity": 15 } },
        "mon": { "morning": { "enabled": false, "start_time": "08:00", "end_time": "12:00", "capacity": 15 }, "evening": { "enabled": false, "start_time": "16:00", "end_time": "20:00", "capacity": 15 } },
        "tue": { "morning": { "enabled": false, "start_time": "08:00", "end_time": "12:00", "capacity": 15 }, "evening": { "enabled": false, "start_time": "16:00", "end_time": "20:00", "capacity": 15 } },
        "wed": { "morning": { "enabled": false, "start_time": "08:00", "end_time": "12:00", "capacity": 15 }, "evening": { "enabled": false, "start_time": "16:00", "end_time": "20:00", "capacity": 15 } },
        "thu": { "morning": { "enabled": false, "start_time": "08:00", "end_time": "12:00", "capacity": 15 }, "evening": { "enabled": false, "start_time": "16:00", "end_time": "20:00", "capacity": 15 } },
        "fri": { "morning": { "enabled": false, "start_time": "08:00", "end_time": "12:00", "capacity": 15 }, "evening": { "enabled": false, "start_time": "16:00", "end_time": "20:00", "capacity": 15 } }
      }
    }
  ]
}
ملاحظات:
- استخدم صيغة 24 ساعة للأوقات (HH:MM).
- إذا لم يُذكر وقت محدد لفترة، استخدم 08:00-12:00 للصباح و 16:00-20:00 للمساء.
- إذا لم تُذكر السعة، استخدم 15.
PROMPT
            ],
        ];

        foreach ($validated['images'] as $img) {
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $img->getMimeType() ?: 'image/jpeg',
                    'data' => base64_encode(file_get_contents($img->getRealPath())),
                ],
            ];
        }

        $response = null;
        foreach (['gemini-2.5-flash', 'gemini-2.0-flash'] as $model) {
            $res = \Illuminate\Support\Facades\Http::timeout(45)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [['parts' => $parts]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature' => 0.1,
                    ],
                ]
            );
            if ($res->successful()) {
                $response = $res;
                break;
            }
        }

        if (!$response || !$response->successful()) {
            return response()->json([
                'message' => 'تعذر تحليل الصور عبر الذكاء الاصطناعي، يرجى التأكد من وضوح الصورة أو صلاحية مفتاح Gemini.',
            ], 422);
        }

        $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text));
        $decoded = json_decode($text, true);
        $doctors = is_array($decoded['doctors'] ?? null) ? $decoded['doctors'] : [];

        if (empty($doctors)) {
            return response()->json([
                'message' => 'لم يتم العثور على جدول أطباء واضح في الصور المرفقة.',
            ], 422);
        }

        return response()->json([
            'message' => 'تم استخراج جدول الأطباء بنجاح! راجعه ثم اضغط حفظ.',
            'doctors' => array_values($doctors),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد شركة مرتبطة بهذا الحساب'], 404);
        }

        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'about_us' => 'nullable|string|max:3000',
            'services_offered' => 'nullable|string|max:3000',
            'phone' => 'nullable|string|max:40',
            'whatsapp_number' => 'nullable|string|max:40',
            'support_phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:500',
            'google_maps_url' => 'nullable|string|max:500',
            'working_hours' => 'nullable|string|max:255',
            'custom_system_prompt' => 'nullable|string|max:5000',
            'greeting_message' => 'nullable|string|max:1000',
            'gemini_api_key' => 'nullable|string|max:255',
            'response_tone' => 'nullable|in:professional_friendly,formal,concise',
            'memory_messages_limit' => 'nullable|integer|min:4|max:24',
            'timezone' => 'nullable|string|max:64',
            'auto_pause_on_handoff' => 'nullable|boolean',
            'booking_enabled' => 'nullable|boolean',
        ]);

        $settings = is_array($company->settings) ? $company->settings : [];
        if ($request->has('greeting_message')) {
            $settings['greeting_message'] = (string) ($request->greeting_message ?? '');
        }
        if ($request->has('response_tone')) {
            $settings['response_tone'] = $request->response_tone ?: 'professional_friendly';
        }
        if ($request->has('memory_messages_limit')) {
            $settings['memory_messages_limit'] = (int) $request->memory_messages_limit;
        }
        if ($request->has('timezone')) {
            $settings['timezone'] = $request->timezone ?: 'Asia/Riyadh';
        }
        if ($request->has('auto_pause_on_handoff')) {
            $settings['auto_pause_on_handoff'] = (bool) $request->boolean('auto_pause_on_handoff');
        }
        if ($request->has('booking_enabled')) {
            $settings['booking_enabled'] = (bool) $request->boolean('booking_enabled');
        }

        $invalidKeyWarning = false;
        if ($request->has('gemini_api_key')) {
            $submittedKey = trim((string) ($request->gemini_api_key ?? ''));
            if ($submittedKey !== '' && !str_starts_with($submittedKey, 'AIza') && !str_starts_with($submittedKey, 'AQ.')) {
                $settings['gemini_api_key'] = '';
                $invalidKeyWarning = true;
            } else {
                $settings['gemini_api_key'] = $submittedKey;
            }
        }

        $company->update([
            'name' => $request->has('name') ? $request->name : $company->name,
            'about_us' => $request->has('about_us') ? $request->about_us : $company->about_us,
            'services_offered' => $request->has('services_offered') ? $request->services_offered : $company->services_offered,
            'phone' => $request->has('phone') ? PhoneNormalizer::normalize($request->phone) : $company->phone,
            'whatsapp_number' => $request->has('whatsapp_number') ? PhoneNormalizer::normalize($request->whatsapp_number) : $company->whatsapp_number,
            'support_phone' => $request->has('support_phone') ? PhoneNormalizer::normalize($request->support_phone) : $company->support_phone,
            'email' => $request->has('email') ? $request->email : $company->email,
            'address' => $request->has('address') ? $request->address : $company->address,
            'google_maps_url' => $request->has('google_maps_url') ? $request->google_maps_url : $company->google_maps_url,
            'working_hours' => $request->has('working_hours') ? $request->working_hours : $company->working_hours,
            'custom_system_prompt' => $request->has('custom_system_prompt') ? $request->custom_system_prompt : $company->custom_system_prompt,
            'settings' => $settings,
        ]);

        $company->markKnowledgeUpdated();

        return response()->json([
            'message' => $invalidKeyWarning
                ? 'تم حفظ بيانات المنشأة، لكن مفتاح Gemini المدخل غير صالح (يجب أن يبدأ بـ AIza أو AQ.)'
                : 'تم حفظ وتحديث بيانات المنشأة بنجاح!',
            'warning' => $invalidKeyWarning,
            'company' => $company->fresh(),
        ]);
    }

    /**
     * List uploaded documents.
     */
    public function documents(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['documents' => []]);
        }

        $query = $company->documents()->latest();

        $fileType = trim((string) $request->query('file_type', ''));
        if ($fileType !== '' && $fileType !== 'all') {
            if ($fileType === 'excel') {
                $query->whereIn('file_type', ['xlsx', 'xls']);
            } else {
                $query->where('file_type', strtolower($fileType));
            }
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where('title', 'like', "%{$search}%");
        }

        $documents = $query->get()->map(function ($doc) {
            return [
                'id' => $doc->id,
                'title' => $doc->title,
                'file_type' => $doc->file_type,
                'file_name' => basename((string) $doc->file_path),
                'file_size' => $doc->file_size,
                'formatted_size' => $doc->file_size ? round($doc->file_size / 1024, 1) . ' KB' : '0 KB',
                'total_items' => $doc->total_items ?? 0,
                'status' => $doc->status,
                'error_message' => $doc->error_message,
                'created_at' => $doc->created_at?->format('Y-m-d H:i'),
                'created_at_human' => $doc->created_at?->diffForHumans(),
                'extracted_text' => mb_substr((string) ($doc->extracted_text ?? ''), 0, 4000),
                'preview_data' => array_slice($doc->extracted_data ?: [], 0, 20),
            ];
        });

        return response()->json(['documents' => $documents]);
    }

    /**
     * Upload and Parse Excel / PDF Document.
     */
    public function uploadDocument(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv,pdf,txt|max:51200',
            'title' => 'nullable|string|max:255',
        ]);

        $file = $request->file('file');
        $extension = $file->getClientOriginalExtension();
        $originalName = $file->getClientOriginalName();
        $title = trim((string) ($request->title ?: pathinfo($originalName, PATHINFO_FILENAME)));

        $path = $file->store('company_knowledge/' . $company->id, 'local');
        $fullPath = Storage::disk('local')->path($path);

        try {
            $parsed = $this->parserService->parseFile($fullPath, $extension);

            $document = KnowledgeDocument::create([
                'company_id' => $company->id,
                'title' => $title,
                'file_type' => strtolower($extension),
                'file_path' => $path,
                'file_size' => $file->getSize(),
                'extracted_text' => $parsed['text'],
                'extracted_data' => $parsed['data'],
                'total_items' => $parsed['total_items'] ?? count($parsed['data'] ?? []),
                'status' => 'ready',
            ]);

            return response()->json([
                'message' => 'تم رفع الملف ومعالجة البيانات بنجاح، وأصبح الذكاء الاصطناعي قادراً على الإجابة منه فوراً!',
                'document' => $document,
            ], 201);
        } catch (\Throwable $e) {
            if (Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }

            return response()->json([
                'message' => 'فشلت معالجة الملف: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Re-parse an existing Knowledge Document.
     */
    public function reparseDocument(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }

        $doc = KnowledgeDocument::where('company_id', $company->id)->findOrFail($id);

        try {
            $fullPath = Storage::disk('local')->path($doc->file_path);
            $ext = pathinfo($doc->file_path, PATHINFO_EXTENSION);
            $parsed = $this->parserService->parseFile($fullPath, $ext);

            $doc->update([
                'extracted_text' => $parsed['text'],
                'extracted_data' => $parsed['data'],
                'total_items' => $parsed['total_items'] ?? count($parsed['data'] ?? []),
                'status' => 'ready',
                'error_message' => null,
            ]);

            return response()->json([
                'message' => 'تمت إعادة تحليل الملف بنجاح!',
                'document' => $doc->fresh(),
            ]);
        } catch (\Throwable $e) {
            $doc->update(['status' => 'error', 'error_message' => $e->getMessage()]);

            return response()->json([
                'message' => 'فشل تحليل الملف: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Delete a Document.
     */
    public function deleteDocument(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }

        $doc = KnowledgeDocument::where('company_id', $company->id)->findOrFail($id);

        if (Storage::disk('local')->exists($doc->file_path)) {
            Storage::disk('local')->delete($doc->file_path);
        }

        $doc->delete();

        return response()->json(['message' => 'تم حذف المستند من قاعدة المعرفة بنجاح']);
    }

    /**
     * List confirmed/approved appointments for entry voucher payment.
     */
    public function entryVouchers(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($resp = $this->ensureModule($company, 'entry_vouchers')) {
            return $resp;
        }

        $bookingCfg = \App\Support\BookingSettings::forCompany($company);
        $depositCfg = (array) ($bookingCfg['deposit'] ?? []);
        $depositEnabled = !empty($depositCfg['enabled']);
        $depositAmount = (float) ($depositCfg['amount'] ?? 0);
        $currency = (string) ($depositCfg['currency'] ?? 'SAR');

        $doctorFees = [];
        foreach ((array) ($bookingCfg['schedule']['doctors'] ?? []) as $doc) {
            $dName = trim((string) ($doc['name'] ?? ''));
            if ($dName !== '' && isset($doc['entry_fee']) && is_numeric($doc['entry_fee'])) {
                $doctorFees[$dName] = (float) $doc['entry_fee'];
            }
        }

        $query = \App\Models\Appointment::where('company_id', $company->id)
            ->whereIn('status', ['confirmed', 'approved', 'completed'])
            ->orderByDesc('appointment_date')
            ->orderBy('queue_number');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('booking_code', 'like', "%{$search}%")
                    ->orWhere('doctor_name', 'like', "%{$search}%")
                    ->orWhere('entry_voucher_number', 'like', "%{$search}%");
            });
        }

        if ($payStatus = trim((string) $request->query('payment_status', ''))) {
            if ($payStatus === 'paid') {
                $query->where('entry_payment_status', 'paid');
            } elseif ($payStatus === 'unpaid') {
                $query->where(function ($q) {
                    $q->whereNull('entry_payment_status')->orWhere('entry_payment_status', '!=', 'paid');
                });
            }
        }

        $items = $query->limit(150)->get()->map(static function (\App\Models\Appointment $a) use ($depositEnabled, $depositAmount, $currency, $doctorFees) {
            $depositPaid = ($a->deposit_status === 'approved') ? $depositAmount : 0;
            $defaultFee = $doctorFees[trim((string) $a->doctor_name)] ?? null;
            return [
                'id' => $a->id,
                'booking_code' => $a->booking_code,
                'queue_number' => $a->queue_number,
                'customer_name' => $a->customer_name,
                'customer_phone' => $a->customer_phone,
                'doctor_name' => $a->doctor_name,
                'shift' => $a->shift,
                'appointment_date' => $a->appointment_date?->format('Y-m-d') ?? (string) $a->appointment_date,
                'appointment_time' => $a->appointment_time,
                'status' => $a->status,
                'deposit_status' => $a->deposit_status,
                'deposit_reference' => $a->deposit_reference,
                'deposit_paid_amount' => $depositPaid,
                'entry_fee_amount' => $a->entry_fee_amount !== null ? (float) $a->entry_fee_amount : $defaultFee,
                'entry_paid_amount' => $a->entry_paid_amount !== null ? (float) $a->entry_paid_amount : null,
                'entry_payment_status' => $a->entry_payment_status ?: 'unpaid',
                'entry_paid_at' => $a->entry_paid_at,
                'entry_voucher_number' => $a->entry_voucher_number,
                'currency' => $currency,
                'deposit_enabled' => $depositEnabled,
            ];
        });

        return response()->json([
            'vouchers' => $items,
            'company' => [
                'name' => $company->name,
                'currency' => $currency,
                'deposit_enabled' => $depositEnabled,
                'deposit_amount' => $depositAmount,
            ],
        ]);
    }

    /**
     * Mark an appointment's entry fee as paid and generate an entry voucher.
     */
    public function payEntryVoucher(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($resp = $this->ensureModule($company, 'entry_vouchers')) {
            return $resp;
        }

        $appt = \App\Models\Appointment::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'entry_fee_amount' => 'required|numeric|min:0',
            'entry_paid_amount' => 'nullable|numeric|min:0',
        ]);

        $fee = (float) $validated['entry_fee_amount'];
        $paid = isset($validated['entry_paid_amount']) ? (float) $validated['entry_paid_amount'] : $fee;

        if (!$appt->entry_voucher_number) {
            $appt->entry_voucher_number = 'VCH-' . strtoupper(\Illuminate\Support\Str::random(6));
        }

        $appt->entry_fee_amount = $fee;
        $appt->entry_paid_amount = $paid;
        $appt->entry_payment_status = 'paid';
        $appt->entry_paid_at = now();
        $appt->save();

        if ($paid > 0) {
            $bookingCfg = \App\Support\BookingSettings::forCompany($company);
            $currency = (string) ($bookingCfg['deposit']['currency'] ?? 'SAR');
            $receiver = $request->user();
            \App\Models\CashboxTransaction::create([
                'company_id' => $company->id,
                'appointment_id' => $appt->id,
                'user_id' => $receiver?->id,
                'received_by_name' => $receiver?->name ?? 'النظام',
                'type' => 'in',
                'category' => 'entry_voucher',
                'amount' => $paid,
                'currency' => $currency,
                'reference' => $appt->entry_voucher_number,
                'notes' => "دفع دخولية موعد #{$appt->booking_code} - {$appt->customer_name}" . ($appt->doctor_name ? " ({$appt->doctor_name})" : ''),
                'occurred_at' => now(),
            ]);
        }

        return response()->json([
            'message' => 'تم تأكيد الدفع وإصدار سند الدخولية بنجاح.',
            'voucher' => [
                'id' => $appt->id,
                'booking_code' => $appt->booking_code,
                'queue_number' => $appt->queue_number,
                'customer_name' => $appt->customer_name,
                'customer_phone' => $appt->customer_phone,
                'doctor_name' => $appt->doctor_name,
                'shift' => $appt->shift,
                'appointment_date' => $appt->appointment_date?->format('Y-m-d') ?? (string) $appt->appointment_date,
                'appointment_time' => $appt->appointment_time,
                'entry_fee_amount' => (float) $appt->entry_fee_amount,
                'entry_paid_amount' => (float) $appt->entry_paid_amount,
                'entry_payment_status' => $appt->entry_payment_status,
                'entry_paid_at' => $appt->entry_paid_at,
                'entry_voucher_number' => $appt->entry_voucher_number,
            ],
        ]);
    }

    /**
     * Cashbox summary, per-user breakdown, and transactions list.
     */
    public function cashbox(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($resp = $this->ensureModule($company, 'cashbox')) {
            return $resp;
        }

        $bookingCfg = \App\Support\BookingSettings::forCompany($company);
        $currency = (string) ($bookingCfg['deposit']['currency'] ?? 'SAR');

        $baseQuery = \App\Models\CashboxTransaction::where('company_id', $company->id);

        if ($dateFrom = trim((string) $request->query('date_from', ''))) {
            $baseQuery->whereDate('occurred_at', '>=', $dateFrom);
        }
        if ($dateTo = trim((string) $request->query('date_to', ''))) {
            $baseQuery->whereDate('occurred_at', '<=', $dateTo);
        }
        if ($userId = $request->query('user_id')) {
            $baseQuery->where('user_id', (int) $userId);
        }
        if ($type = trim((string) $request->query('type', ''))) {
            if (in_array($type, ['in', 'out'], true)) {
                $baseQuery->where('type', $type);
            }
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhere('received_by_name', 'like', "%{$search}%");
            });
        }

        $allMatching = (clone $baseQuery)->orderByDesc('occurred_at')->orderByDesc('id')->limit(300)->get();

        $totalIn = (float) $allMatching->where('type', 'in')->sum('amount');
        $totalOut = (float) $allMatching->where('type', 'out')->sum('amount');
        $todayStr = now()->toDateString();
        $todayIn = (float) $allMatching->filter(fn ($t) => $t->type === 'in' && $t->occurred_at?->toDateString() === $todayStr)->sum('amount');

        $byUser = $allMatching
            ->groupBy(fn ($t) => (string) ($t->user_id ?? '0'))
            ->map(function ($group) {
                $first = $group->first();
                $inSum = (float) $group->where('type', 'in')->sum('amount');
                $outSum = (float) $group->where('type', 'out')->sum('amount');
                return [
                    'user_id' => $first->user_id,
                    'received_by_name' => $first->received_by_name ?: 'غير محدد',
                    'total_in' => $inSum,
                    'total_out' => $outSum,
                    'net' => $inSum - $outSum,
                    'count' => $group->count(),
                ];
            })
            ->values();

        $users = \App\Models\User::where('company_id', $company->id)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return response()->json([
            'summary' => [
                'total_in' => $totalIn,
                'total_out' => $totalOut,
                'net_balance' => $totalIn - $totalOut,
                'today_in' => $todayIn,
                'currency' => $currency,
            ],
            'by_user' => $byUser,
            'transactions' => $allMatching,
            'users' => $users,
        ]);
    }

    /**
     * Record a manual cashbox transaction (income or expense).
     */
    public function createCashboxTransaction(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($resp = $this->ensureModule($company, 'cashbox')) {
            return $resp;
        }

        $validated = $request->validate([
            'type' => 'required|in:in,out',
            'amount' => 'required|numeric|min:0.01',
            'reference' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:500',
        ]);

        $bookingCfg = \App\Support\BookingSettings::forCompany($company);
        $currency = (string) ($bookingCfg['deposit']['currency'] ?? 'SAR');
        $receiver = $request->user();

        $tx = \App\Models\CashboxTransaction::create([
            'company_id' => $company->id,
            'user_id' => $receiver?->id,
            'received_by_name' => $receiver?->name ?? 'النظام',
            'type' => $validated['type'],
            'category' => $validated['type'] === 'out' ? 'expense' : 'manual',
            'amount' => (float) $validated['amount'],
            'currency' => $currency,
            'reference' => !empty($validated['reference']) ? trim($validated['reference']) : ('CSH-' . strtoupper(\Illuminate\Support\Str::random(6))),
            'notes' => !empty($validated['notes']) ? trim($validated['notes']) : null,
            'occurred_at' => now(),
        ]);

        return response()->json([
            'message' => 'تم تسجيل الحركة في الصندوق بنجاح.',
            'transaction' => $tx,
        ], 201);
    }

    /**
     * Get live booking availability (doctors, dates, shifts, fields) for manual booking.
     */
    public function appointmentAvailability(Request $request, \App\Services\AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $bookingCfg = \App\Support\BookingSettings::forCompany($company);
        $doctorScheduleEnabled = $bookingService->isDoctorScheduleEnabled($company);
        $registrationStatus = $bookingService->getRegistrationWindowStatus($company);
        $doctors = [];

        if ($doctorScheduleEnabled) {
            foreach ($bookingService->getActiveDoctors($company) as $doc) {
                $docReg = $bookingService->getDoctorRegistrationWindowStatus($company, $doc);
                $rawSlots = array_slice($bookingService->getAvailableSlotsForDoctor($company, $doc, null, true), 0, 20);
                $slots = array_map(static function (array $slot): array {
                    return [
                        'date' => (string) ($slot['date_string'] ?? ''),
                        'arabic_day' => (string) ($slot['arabic_day'] ?? ''),
                        'shift' => (string) ($slot['shift'] ?? 'morning'),
                        'shift_label' => (string) ($slot['shift_label'] ?? ''),
                        'time_range' => (string) ($slot['time_range'] ?? ''),
                        'start_time' => (string) ($slot['start_time'] ?? ''),
                        'remaining' => (int) ($slot['remaining'] ?? 0),
                        'capacity' => (int) ($slot['capacity'] ?? 0),
                    ];
                }, $rawSlots);

                $doctors[] = [
                    'name' => $doc['name'] ?? '',
                    'specialty' => $doc['specialty'] ?? '',
                    'shifts' => $doc['shifts'] ?? ['morning', 'evening'],
                    'registration_status' => [
                        'open' => (bool) ($docReg['open'] ?? true),
                        'message' => $docReg['message'] ?? null,
                    ],
                    'available_slots' => $slots,
                ];
            }
        }

        $reservedStatus = [
            'start_from' => $bookingService->getEffectiveQueueStartFrom($company, $request->query('doctor_name')),
            'reserved_slots' => [],
        ];
        if ($request->user()?->canBookReservedSlots() && $request->query('date')) {
            try {
                $tz = $bookingService->getCompanyTimezone($company);
                $d = \Carbon\Carbon::parse((string) $request->query('date'), $tz)->startOfDay();
                $reservedStatus = $bookingService->getReservedSlotsStatus(
                    $company,
                    $d,
                    $request->query('doctor_name') ?: null,
                    $request->query('shift') ?: null
                );
            } catch (\Throwable) {
                // ignore invalid date query
            }
        }

        return response()->json([
            'booking' => [
                'enabled' => $company->hasModule('appointments'),
                'registration_status' => [
                    'open' => (bool) ($registrationStatus['open'] ?? true),
                    'message' => $registrationStatus['message'] ?? null,
                ],
                'fields' => array_values((array) ($bookingCfg['fields'] ?? \App\Support\BookingSettings::defaultFields())),
                'doctor_schedule_enabled' => $doctorScheduleEnabled,
                'doctors' => $doctors,
                'available_dates' => $bookingService->getAvailableDatesSummary($company, 10),
                'can_book_reserved_slots' => (bool) $request->user()?->canBookReservedSlots(),
                'default_queue_start_from' => (int) ($bookingCfg['schedule']['default_queue_start_from'] ?? 1),
                'reserved_slots' => $reservedStatus['reserved_slots'],
                'effective_queue_start_from' => $reservedStatus['start_from'],
            ],
        ]);
    }

    /**
     * Create a manual appointment from the company dashboard following all booking rules.
     */
    public function createManualAppointment(Request $request, \App\Services\AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|min:2|max:120',
            'customer_phone' => 'required|string|min:6|max:30',
            'appointment_date' => 'required|date',
            'appointment_time' => 'nullable|string|max:40',
            'doctor_name' => 'nullable|string|max:120',
            'shift' => 'nullable|string|in:morning,evening',
            'requested_queue_number' => 'nullable|integer|min:1|max:500',
            'form_data' => 'nullable|array',
        ]);

        $requestedQueue = isset($validated['requested_queue_number']) ? (int) $validated['requested_queue_number'] : null;
        if ($requestedQueue !== null) {
            $startFrom = $bookingService->getEffectiveQueueStartFrom($company, $validated['doctor_name'] ?? null);
            if ($requestedQueue < $startFrom && !$request->user()?->canBookReservedSlots()) {
                return response()->json([
                    'message' => 'ليس لديك صلاحية التسجيل في الأدوار المحجوزة الأولى.',
                ], 403);
            }
        }

        $phone = \App\Support\PhoneNormalizer::normalize($validated['customer_phone'])
            ?? preg_replace('/\D+/', '', $validated['customer_phone']);

        if (!$phone) {
            return response()->json(['message' => 'يرجى إدخال رقم هاتف صحيح.'], 422);
        }

        $tz = $bookingService->getCompanyTimezone($company);
        $targetDate = \Carbon\Carbon::parse($validated['appointment_date'], $tz)->startOfDay();

        $conversation = \App\Models\Conversation::firstOrCreate(
            [
                'company_id' => $company->id,
                'customer_phone' => $phone,
                'channel' => 'manual',
            ],
            [
                'customer_name' => trim($validated['customer_name']),
                'status' => 'open',
                'last_message_at' => now(),
            ]
        );

        $doctorSlot = null;
        if (!empty($validated['doctor_name'])) {
            $doctorSlot = [
                'doctor_name' => trim($validated['doctor_name']),
                'shift' => $validated['shift'] ?? 'morning',
            ];
        }

        $formData = array_merge(
            (array) ($validated['form_data'] ?? []),
            [
                'customer_name' => trim($validated['customer_name']),
                'customer_phone' => $phone,
            ]
        );

        $res = $bookingService->createAppointment(
            $company,
            $conversation,
            $formData,
            $targetDate,
            $validated['appointment_time'] ?? null,
            trim($validated['customer_name']),
            null,
            $doctorSlot,
            $requestedQueue
        );

        if (empty($res['ok'])) {
            return response()->json([
                'message' => $res['message'] ?? 'تعذر تثبيت الموعد، يرجى اختيار يوم أو موعد آخر.',
            ], 422);
        }

        $appt = $res['appointment'];

        return response()->json([
            'message' => 'تم إضافة الحجز بنجاح!',
            'appointment' => [
                'id' => $appt->id,
                'booking_code' => $appt->booking_code,
                'status' => $appt->status,
                'appointment_date' => $appt->appointment_date?->format('Y-m-d') ?? (string) $appt->appointment_date,
                'appointment_time' => $appt->appointment_time,
                'queue_number' => $appt->queue_number,
                'doctor_name' => $appt->doctor_name,
                'shift' => $appt->shift,
            ],
        ], 201);
    }

    /**
     * Update an existing appointment (customer name, phone, doctor, date, shift, time).
     */
    public function updateAppointment(Request $request, int $id, \App\Services\AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $appt = \App\Models\Appointment::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'customer_name' => 'required|string|min:2|max:120',
            'customer_phone' => 'required|string|min:6|max:30',
            'appointment_date' => 'required|date',
            'appointment_time' => 'nullable|string|max:40',
            'doctor_name' => 'nullable|string|max:120',
            'shift' => 'nullable|string|in:morning,evening',
        ]);

        $phone = \App\Support\PhoneNormalizer::normalize($validated['customer_phone'])
            ?? preg_replace('/\D+/', '', $validated['customer_phone']);

        $appt->customer_name = trim($validated['customer_name']);
        if ($phone) {
            $appt->customer_phone = $phone;
        }
        $appt->appointment_date = $validated['appointment_date'];
        $appt->appointment_time = $validated['appointment_time'] ?? $appt->appointment_time;
        $appt->doctor_name = !empty($validated['doctor_name']) ? trim($validated['doctor_name']) : null;
        $appt->shift = $validated['shift'] ?? $appt->shift;

        $formData = is_array($appt->form_data) ? $appt->form_data : [];
        $formData['customer_name'] = $appt->customer_name;
        $formData['customer_phone'] = $appt->customer_phone;
        $appt->form_data = $formData;
        $appt->save();

        // Notify customer within Meta 24h window when appointment is modified
        if (!empty($appt->customer_phone)) {
            $lastInboundAt = $appt->conversation?->last_message_at ?? $appt->created_at;
            if ($lastInboundAt && $lastInboundAt->gte(now()->subHours(24))) {
                $dateStr = $appt->appointment_date?->format('Y-m-d') ?? (string) $appt->appointment_date;
                $msg = "تم تعديل موعد حجزك (#{$appt->booking_code}) بنجاح.\n"
                    . "📅 التاريخ الجديد: {$dateStr}"
                    . ($appt->appointment_time ? "\n⏰ الوقت: {$appt->appointment_time}" : '')
                    . ($appt->doctor_name ? "\n👨‍⚕️ الطبيب: {$appt->doctor_name}" : '');
                try {
                    app(\App\Services\WahaService::class)->sendTextMessage($company, $appt->customer_phone, $msg);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Failed to send appointment modification notice', [
                        'appointment_id' => $appt->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return response()->json([
            'message' => 'تم تحديث بيانات الموعد بنجاح.',
            'appointment' => $appt->fresh(),
        ]);
    }

    /**
     * List Appointments with filters & tab counts.
     */
    public function appointments(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['appointments' => [], 'counts' => []]);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $countsBase = Appointment::where('company_id', $company->id);
        $counts = [
            'all' => (clone $countsBase)->count(),
            'pending' => (clone $countsBase)->where('status', 'pending')->count(),
            'approved' => (clone $countsBase)->where('status', 'approved')->count(),
            'completed' => (clone $countsBase)->where('status', 'completed')->count(),
            'rejected' => (clone $countsBase)->where('status', 'rejected')->count(),
            'cancelled' => (clone $countsBase)->where('status', 'cancelled')->count(),
            'with_deposit' => (clone $countsBase)->where('deposit_required', true)->count(),
            'awaiting_receipt' => (clone $countsBase)->where('deposit_required', true)->where('deposit_status', 'submitted')->count(),
        ];

        $query = Appointment::where('company_id', $company->id)->latest('created_at');

        $status = trim((string) $request->query('status', 'all'));
        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $depositStatus = trim((string) $request->query('deposit_status', 'all'));
        if ($depositStatus !== '' && $depositStatus !== 'all') {
            $query->where('deposit_status', $depositStatus);
        }

        $channel = trim((string) $request->query('channel', 'all'));
        if ($channel !== '' && $channel !== 'all') {
            $query->where('channel', $channel);
        }

        $doctor = trim((string) $request->query('doctor', 'all'));
        if ($doctor !== '' && $doctor !== 'all') {
            $query->where('doctor_name', $doctor);
        }

        $shift = trim((string) $request->query('shift', 'all'));
        if (in_array($shift, ['morning', 'evening'], true)) {
            $query->where('shift', $shift);
        }

        $dateFrom = trim((string) $request->query('date_from', ''));
        if ($dateFrom !== '') {
            $query->whereDate('appointment_date', '>=', $dateFrom);
        }

        $dateTo = trim((string) $request->query('date_to', ''));
        if ($dateTo !== '') {
            $query->whereDate('appointment_date', '<=', $dateTo);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('booking_code', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('doctor_name', 'like', "%{$search}%");
            });
        }

        $dayMap = [
            0 => 'sun',
            1 => 'mon',
            2 => 'tue',
            3 => 'wed',
            4 => 'thu',
            5 => 'fri',
            6 => 'sat',
        ];
        $dayArabicMap = [
            'sat' => 'السبت',
            'sun' => 'الأحد',
            'mon' => 'الإثنين',
            'tue' => 'الثلاثاء',
            'wed' => 'الأربعاء',
            'thu' => 'الخميس',
            'fri' => 'الجمعة',
        ];

        $weekdaysRaw = trim((string) ($request->query('weekdays') ?? $request->query('weekday', '')));
        $selectedWeekdays = array_values(array_filter(
            array_map('strtolower', array_map('trim', explode(',', $weekdaysRaw))),
            fn (string $d) => array_key_exists($d, $dayArabicMap)
        ));

        $rows = $query->get();
        if (!empty($selectedWeekdays)) {
            $rows = $rows->filter(function (Appointment $a) use ($dayMap, $selectedWeekdays) {
                if (!$a->appointment_date) {
                    return false;
                }
                $code = $dayMap[(int) $a->appointment_date->dayOfWeek] ?? null;

                return $code !== null && in_array($code, $selectedWeekdays, true);
            })->values();
        }

        $appointments = $rows->map(function (Appointment $a) use ($dayMap, $dayArabicMap) {
            $dayCode = $a->appointment_date ? ($dayMap[(int) $a->appointment_date->dayOfWeek] ?? null) : null;

            return [
                'id' => $a->id,
                'booking_code' => $a->booking_code,
                'queue_number' => $a->queue_number,
                'channel' => $a->channel ?: 'whatsapp',
                'customer_name' => $a->customer_name,
                'customer_phone' => $a->customer_phone,
                'doctor_name' => $a->doctor_name,
                'clinic_specialty' => $a->clinic_specialty,
                'shift' => $a->shift,
                'shift_label' => $a->shiftLabelArabic(),
                'appointment_date' => $a->appointment_date?->format('Y-m-d'),
                'weekday' => $dayCode,
                'weekday_label' => $dayCode ? ($dayArabicMap[$dayCode] ?? null) : null,
                'appointment_time' => $a->appointment_time,
                'status' => $a->status,
                'status_label' => $a->statusLabelArabic(),
                'rejection_reason' => $a->rejection_reason,
                'sheet_row_number' => $a->sheet_row_number,
                'sheet_synced_at' => $a->sheet_synced_at?->format('Y-m-d H:i'),
                'form_data' => $a->form_data ?? [],
                'deposit_required' => (bool) $a->deposit_required,
                'deposit_type' => $a->deposit_type,
                'deposit_amount' => $a->deposit_amount,
                'deposit_currency' => $a->deposit_currency,
                'deposit_status' => $a->deposit_status ?: 'none',
                'deposit_status_label' => $a->depositStatusLabelArabic(),
                'deposit_reference' => $a->deposit_reference,
                'deposit_receipt_url' => $a->receiptSignedUrl(),
                'deposit_submitted_at' => $a->deposit_submitted_at?->format('Y-m-d H:i'),
                'created_at' => $a->created_at?->format('Y-m-d H:i'),
                'created_at_human' => $a->created_at?->diffForHumans(),
            ];
        });

        $companySettings = is_array($company->settings) ? $company->settings : [];
        $bookingCfg = BookingSettings::forCompany($company);
        $bookedDoctors = Appointment::where('company_id', $company->id)
            ->whereNotNull('doctor_name')
            ->distinct()
            ->pluck('doctor_name')
            ->toArray();
        $scheduleDoctors = array_values(array_filter(array_map(
            fn ($d) => trim((string) ($d['name'] ?? '')),
            (array) ($bookingCfg['schedule']['doctors'] ?? [])
        )));
        $doctorsList = array_values(array_unique(array_merge($scheduleDoctors, $bookedDoctors)));

        return response()->json([
            'appointments' => $appointments,
            'counts' => $counts,
            'doctors_list' => $doctorsList,
            'booking_working_days' => $companySettings['booking_working_days'] ?? ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'],
            'booking_allow_next_week' => array_key_exists('booking_allow_next_week', $companySettings)
                ? (bool) $companySettings['booking_allow_next_week']
                : true,
        ]);
    }

    public function exportAppointmentsCsv(Request $request)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $query = Appointment::where('company_id', $company->id)
            ->orderBy('appointment_date')
            ->orderBy('doctor_name')
            ->orderBy('shift')
            ->orderBy('queue_number');

        $status = trim((string) $request->query('status', 'all'));
        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }
        $depositStatus = trim((string) $request->query('deposit_status', 'all'));
        if ($depositStatus !== '' && $depositStatus !== 'all') {
            $query->where('deposit_status', $depositStatus);
        }
        $channel = trim((string) $request->query('channel', 'all'));
        if ($channel !== '' && $channel !== 'all') {
            $query->where('channel', $channel);
        }
        $doctor = trim((string) $request->query('doctor', 'all'));
        if ($doctor !== '' && $doctor !== 'all') {
            $query->where('doctor_name', $doctor);
        }
        $shift = trim((string) $request->query('shift', 'all'));
        if (in_array($shift, ['morning', 'evening'], true)) {
            $query->where('shift', $shift);
        }
        $dateFrom = trim((string) $request->query('date_from', ''));
        if ($dateFrom !== '') {
            $query->whereDate('appointment_date', '>=', $dateFrom);
        }
        $dateTo = trim((string) $request->query('date_to', ''));
        if ($dateTo !== '') {
            $query->whereDate('appointment_date', '<=', $dateTo);
        }
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('booking_code', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('doctor_name', 'like', "%{$search}%");
            });
        }

        $dayMap = [0 => 'sun', 1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat'];
        $dayArabicMap = [
            'sat' => 'السبت', 'sun' => 'الأحد', 'mon' => 'الإثنين',
            'tue' => 'الثلاثاء', 'wed' => 'الأربعاء', 'thu' => 'الخميس', 'fri' => 'الجمعة',
        ];
        $weekdaysRaw = trim((string) ($request->query('weekdays') ?? $request->query('weekday', '')));
        $selectedWeekdays = array_values(array_filter(
            array_map('strtolower', array_map('trim', explode(',', $weekdaysRaw))),
            fn (string $d) => array_key_exists($d, $dayArabicMap)
        ));

        $rows = $query->get();
        if (!empty($selectedWeekdays)) {
            $rows = $rows->filter(function (Appointment $a) use ($dayMap, $selectedWeekdays) {
                $code = $a->appointment_date ? ($dayMap[(int) $a->appointment_date->dayOfWeek] ?? null) : null;
                return $code !== null && in_array($code, $selectedWeekdays, true);
            })->values();
        }

        $escapeCsv = fn (?string $val): string => '"' . str_replace('"', '""', (string) ($val ?? '')) . '"';
        $headers = ['رقم الحجز', 'الاسم', 'الهاتف', 'الطبيب', 'العيادة/التخصص', 'اليوم', 'التاريخ', 'الفترة', 'الدور', 'الحالة', 'حالة العربون', 'بيانات إضافية'];
        $lines = [implode(',', array_map($escapeCsv, $headers))];

        foreach ($rows as $a) {
            $dayCode = $a->appointment_date ? ($dayMap[(int) $a->appointment_date->dayOfWeek] ?? null) : null;
            $dayAr = $dayCode ? ($dayArabicMap[$dayCode] ?? '') : '';
            $extra = collect($a->form_data ?? [])->map(fn ($v, $k) => "{$k}: {$v}")->implode(' | ');
            $lines[] = implode(',', array_map($escapeCsv, [
                $a->booking_code,
                $a->customer_name,
                $a->customer_phone,
                $a->doctor_name ?: '-',
                $a->clinic_specialty ?: '-',
                $dayAr,
                $a->appointment_date?->format('Y-m-d') ?? '',
                $a->shiftLabelArabic() ?: ($a->appointment_time ?: '-'),
                '#' . $a->queue_number,
                $a->statusLabelArabic(),
                $a->depositStatusLabelArabic(),
                $extra,
            ]));
        }

        $csvContent = "\xEF\xBB\xBF" . implode("\r\n", $lines);

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="appointments-' . date('Y-m-d') . '.csv"',
        ]);
    }

    public function appointmentDetail(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $appt = Appointment::where('company_id', $company->id)->findOrFail($id);

        return response()->json([
            'appointment' => [
                'id' => $appt->id,
                'booking_code' => $appt->booking_code,
                'queue_number' => $appt->queue_number,
                'channel' => $appt->channel ?: 'whatsapp',
                'customer_name' => $appt->customer_name,
                'customer_phone' => $appt->customer_phone,
                'doctor_name' => $appt->doctor_name,
                'clinic_specialty' => $appt->clinic_specialty,
                'shift' => $appt->shift,
                'shift_label' => $appt->shiftLabelArabic(),
                'appointment_date' => $appt->appointment_date?->format('Y-m-d'),
                'appointment_time' => $appt->appointment_time,
                'status' => $appt->status,
                'status_label' => $appt->statusLabelArabic(),
                'rejection_reason' => $appt->rejection_reason,
                'sheet_row_number' => $appt->sheet_row_number,
                'form_data' => $appt->form_data ?? [],
                'deposit_required' => (bool) $appt->deposit_required,
                'deposit_type' => $appt->deposit_type,
                'deposit_amount' => $appt->deposit_amount,
                'deposit_currency' => $appt->deposit_currency,
                'deposit_status' => $appt->deposit_status ?: 'none',
                'deposit_status_label' => $appt->depositStatusLabelArabic(),
                'deposit_reference' => $appt->deposit_reference,
                'deposit_receipt_url' => $appt->receiptSignedUrl(),
                'deposit_submitted_at' => $appt->deposit_submitted_at?->format('Y-m-d H:i'),
                'created_at' => $appt->created_at?->format('Y-m-d H:i'),
            ],
        ]);
    }

    /**
     * Serve an uploaded booking deposit receipt image using a signed HMAC token.
     */
    public function serveBookingReceipt(int $appointment, string $hash): BinaryFileResponse|JsonResponse
    {
        $appt = Appointment::findOrFail($appointment);
        $path = (string) ($appt->deposit_receipt_path ?? '');

        if ($path === '' || !Storage::disk('local')->exists($path)) {
            return response()->json(['message' => 'صورة الإيصال غير موجودة'], 404);
        }

        $expected = hash_hmac('sha256', "{$appt->id}|{$path}", (string) config('app.key'));
        if (!hash_equals($expected, $hash)) {
            return response()->json(['message' => 'رابط الإيصال غير مصرح به'], 403);
        }

        $fullPath = Storage::disk('local')->path($path);
        $mime = $appt->deposit_receipt_mime ?: 'image/jpeg';

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function approveAppointment(Request $request, int $id, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $appt = Appointment::where('company_id', $company->id)->findOrFail($id);
        $bookingService->approveAppointment($appt);

        return response()->json([
            'message' => 'تم قبول الموعد وتحديث الشيت وإرسال التأكيد للعميل',
            'appointment' => $appt->fresh(),
        ]);
    }

    public function rejectAppointment(Request $request, int $id, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $appt = Appointment::where('company_id', $company->id)->findOrFail($id);
        $bookingService->rejectAppointment($appt, $validated['reason'] ?? null);

        return response()->json([
            'message' => 'تم رفض الطلب وإشعار العميل وإفراغ المقعد',
            'appointment' => $appt->fresh(),
        ]);
    }

    public function cancelAppointment(Request $request, int $id, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $appt = Appointment::where('company_id', $company->id)->findOrFail($id);
        $bookingService->cancelAppointment($appt, 'reception');

        return response()->json([
            'message' => 'تم إلغاء الموعد وإشعار العميل',
            'appointment' => $appt->fresh(),
        ]);
    }

    public function completeAppointment(Request $request, int $id, AutomationService $automation): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $appt = Appointment::with('conversation')->where('company_id', $company->id)->findOrFail($id);
        $appt->update([
            'status' => 'completed',
            'completed_at' => Carbon::now(),
        ]);

        $feedbackSent = false;
        if (
            $company->hasModule('feedback')
            && (bool) ($company->settings['feedback_auto_send_on_complete'] ?? true)
            && $appt->customer_phone
        ) {
            $fb = $automation->sendFeedbackRequest(
                $company,
                $appt->customer_phone,
                $appt->customer_name,
                $appt->channel ?: 'whatsapp',
                'appointment',
                $appt->id,
                $appt->booking_code,
                $appt->conversation
            );
            $feedbackSent = $fb !== null;
        }

        return response()->json([
            'message' => $feedbackSent
                ? 'تم إكمال الموعد وإرسال طلب التقييم للعميل بنجاح'
                : 'تم تحديث حالة الموعد إلى مكتمل بنجاح',
            'feedback_sent' => $feedbackSent,
            'appointment' => $appt->fresh(),
        ]);
    }

    public function syncAppointmentSheets(Request $request, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $stats = $bookingService->syncCompanySheetStatuses($company);
        if (!empty($stats['skipped'])) {
            return response()->json([
                'message' => 'تعذر المزامنة: تأكد من تهيئة Google Service Account وربط ملف Google Sheet أولاً.',
                'stats' => $stats,
            ], 422);
        }

        return response()->json([
            'message' => "تمت المزامنة: مقبول ({$stats['approved']}) | مرفوض ({$stats['rejected']}) | ملغي ({$stats['cancelled']})",
            'stats' => $stats,
        ]);
    }

    /**
     * Booking & Google Sheets Settings.
     */
    public function bookingSettings(Request $request, GoogleSheetsService $sheets, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد شركة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $settings = is_array($company->settings) ? $company->settings : [];
        $bookingCfg = BookingSettings::forCompany($company);
        $customFields = $settings['booking_custom_fields'] ?? ['الاسم', 'العمر', 'التاريخ', 'الوقت'];
        $customFieldsStr = is_array($customFields) ? implode('، ', $customFields) : (string) $customFields;

        return response()->json([
            'booking_enabled' => (bool) ($settings['booking_enabled'] ?? false),
            'booking_approval_mode' => $settings['booking_approval_mode'] ?? 'reception_approval',
            'booking_notify_reception_whatsapp' => (bool) ($settings['booking_notify_reception_whatsapp'] ?? false),
            'booking_daily_limit' => (int) ($settings['booking_daily_limit'] ?? 10),
            'booking_working_days' => $settings['booking_working_days'] ?? ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'],
            'booking_allow_next_week' => array_key_exists('booking_allow_next_week', $settings)
                ? (bool) $settings['booking_allow_next_week']
                : true,
            'booking_allow_same_day' => array_key_exists('booking_allow_same_day', $settings)
                ? (bool) $settings['booking_allow_same_day']
                : true,
            'booking_date_overrides' => $settings['booking_date_overrides'] ?? new \stdClass(),
            'booking_sheet_url' => $settings['booking_sheet_url'] ?? '',
            'booking_sheet_id' => $settings['booking_sheet_id'] ?? null,
            'booking_sheet_tab' => $settings['booking_sheet_tab'] ?? '',
            'booking_sheet_headers' => $settings['booking_sheet_headers'] ?? [],
            'booking_custom_fields' => $customFieldsStr,
            'fields' => $bookingCfg['fields'],
            'presets' => $bookingCfg['presets'],
            'deposit_types' => $bookingCfg['deposit_types'],
            'collection_mode' => $bookingCfg['collection_mode'],
            'welcome_message' => $bookingCfg['welcome_message'],
            'deposit' => $bookingCfg['deposit'],
            'horizon' => $bookingCfg['horizon'],
            'registration_window' => $bookingCfg['registration_window'],
            'registration_window_status' => $bookingService->getRegistrationWindowStatus($company),
            'schedule' => DoctorPortalController::hydrateDoctorAccounts($company, $bookingCfg['schedule']),
            'heart_center_template' => BookingSettings::heartCenterTemplate(),
            'service_account_configured' => $sheets->isConfigured(),
            'service_account_email' => $sheets->getServiceAccountEmail() ?: 'لم يتم تهيئة ملف Google Service Account على السيرفر بعد',
        ]);
    }

    public function updateBookingSettings(Request $request, GoogleSheetsService $sheets, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد شركة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        $validated = $request->validate([
            'booking_enabled' => 'required|boolean',
            'booking_approval_mode' => 'required|in:reception_approval,auto_confirm',
            'booking_notify_reception_whatsapp' => 'required|boolean',
            'booking_daily_limit' => 'required|integer|min:1|max:500',
            'booking_working_days' => 'required|array|min:1',
            'booking_working_days.*' => 'in:sat,sun,mon,tue,wed,thu,fri',
            'booking_allow_next_week' => 'nullable|boolean',
            'booking_allow_same_day' => 'nullable|boolean',
            'booking_date_overrides' => 'nullable|array',
            'booking_sheet_url' => 'nullable|string|max:1000',
            'booking_sheet_tab' => 'nullable|string|max:120',
            'booking_custom_fields' => 'nullable|string|max:1000',
            'fields' => 'nullable|array|min:1|max:12',
            'fields.*.key' => 'nullable|string|max:60',
            'fields.*.label' => 'required_with:fields|string|max:100',
            'fields.*.type' => 'nullable|in:name,date,time,phone,text',
            'fields.*.required' => 'nullable|boolean',
            'fields.*.prompt' => 'nullable|string|max:250',
            'collection_mode' => 'nullable|in:all_at_once,step_by_step',
            'welcome_message' => 'nullable|string|max:1000',
            'deposit' => 'nullable|array',
            'deposit.enabled' => 'nullable|boolean',
            'deposit.type' => 'nullable|in:receipt_image,transfer_reference,receipt_or_reference',
            'deposit.amount' => 'nullable|numeric|min:0|max:1000000',
            'deposit.currency' => 'nullable|string|max:20',
            'deposit.instructions' => 'nullable|string|max:1500',
            'deposit.prompt' => 'nullable|string|max:1000',
            'horizon' => 'nullable|array',
            'horizon.mode' => 'nullable|in:unlimited,current_week_sat_thu,rolling_days',
            'horizon.max_days' => 'nullable|integer|min:1|max:90',
            'registration_window' => 'nullable|array',
            'registration_window.enabled' => 'nullable|boolean',
            'registration_window.days' => 'nullable|array',
            'registration_window.start_time' => 'nullable|string|max:10',
            'registration_window.end_time' => 'nullable|string|max:10',
            'registration_window.timezone' => 'nullable|string|max:64',
            'registration_window.manual_override' => 'nullable|in:auto,force_open,force_closed',
            'registration_window.closed_message' => 'nullable|string|max:1000',
            'schedule' => 'nullable|array',
            'schedule.enabled' => 'nullable|boolean',
            'schedule.default_slot_capacity' => 'nullable|integer|min:1|max:500',
            'schedule.default_queue_start_from' => 'nullable|integer|min:1|max:500',
            'schedule.absence_cutoff_hours' => 'nullable|numeric|min:0.5|max:24',
            'schedule.shifts' => 'nullable|array',
            'schedule.doctors' => 'nullable|array|max:60',
        ]);

        $settings = is_array($company->settings) ? $company->settings : [];
        $sheetUrl = trim((string) ($validated['booking_sheet_url'] ?? ''));
        $sheetId = $sheets->extractSpreadsheetId($sheetUrl);

        $customFields = array_values(array_filter(array_map(
            'trim',
            preg_split('/[,،\n]+/u', (string) ($validated['booking_custom_fields'] ?? '')) ?: []
        )));

        $overrides = [];
        if (!empty($validated['booking_date_overrides']) && is_array($validated['booking_date_overrides'])) {
            foreach ($validated['booking_date_overrides'] as $dateKey => $limitVal) {
                $cleanDate = trim((string) $dateKey);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanDate) && is_numeric($limitVal)) {
                    $overrides[$cleanDate] = max(0, (int) $limitVal);
                }
            }
        }

        $settings['booking_enabled'] = (bool) $validated['booking_enabled'];
        $settings['booking_approval_mode'] = $validated['booking_approval_mode'];
        $settings['booking_notify_reception_whatsapp'] = (bool) $validated['booking_notify_reception_whatsapp'];
        $settings['booking_daily_limit'] = max(1, (int) $validated['booking_daily_limit']);
        $settings['booking_working_days'] = array_values($validated['booking_working_days']);
        if (array_key_exists('booking_allow_next_week', $validated)) {
            $settings['booking_allow_next_week'] = (bool) $validated['booking_allow_next_week'];
        }
        if (array_key_exists('booking_allow_same_day', $validated)) {
            $settings['booking_allow_same_day'] = (bool) $validated['booking_allow_same_day'];
        }
        $settings['booking_date_overrides'] = $overrides;
        $settings['booking_sheet_url'] = $sheetUrl;
        $settings['booking_sheet_id'] = $sheetId;
        $settings['booking_sheet_tab'] = trim((string) ($validated['booking_sheet_tab'] ?? ''));

        if (!empty($validated['fields']) && is_array($validated['fields'])) {
            $sanitizedFields = BookingSettings::sanitizeFields($validated['fields']);
            $settings['booking_fields'] = $sanitizedFields;
            $settings['booking_custom_fields'] = array_map(fn ($f) => $f['label'], $sanitizedFields);
        } else {
            $settings['booking_custom_fields'] = !empty($customFields) ? $customFields : ['الاسم', 'العمر', 'التاريخ', 'الوقت'];
        }

        if (!empty($validated['collection_mode'])) {
            $settings['booking_collection_mode'] = $validated['collection_mode'];
        }
        if (array_key_exists('welcome_message', $validated)) {
            $settings['booking_welcome_message'] = trim((string) ($validated['welcome_message'] ?? ''));
        }
        if (array_key_exists('deposit', $validated) && is_array($validated['deposit'])) {
            $settings['booking_deposit'] = BookingSettings::sanitizeDeposit($validated['deposit']);
        }
        if (array_key_exists('horizon', $validated) && is_array($validated['horizon'])) {
            $settings['booking_horizon'] = BookingSettings::sanitizeHorizon($validated['horizon']);
        }
        if (array_key_exists('registration_window', $validated) && is_array($validated['registration_window'])) {
            $settings['booking_registration_window'] = BookingSettings::sanitizeRegistrationWindow($validated['registration_window']);
        }
        if (array_key_exists('schedule', $validated) && is_array($validated['schedule'])) {
            $sanitizedSchedule = BookingSettings::sanitizeSchedule($validated['schedule']);
            DoctorPortalController::syncDoctorAccountsFromSchedule(
                $company,
                (array) ($validated['schedule']['doctors'] ?? []),
                (array) ($sanitizedSchedule['doctors'] ?? [])
            );
            $settings['booking_schedule'] = $sanitizedSchedule;
        }

        $company->update(['settings' => $settings]);

        $freshCompany = $company->fresh();
        $freshCfg = BookingSettings::forCompany($freshCompany);

        return response()->json([
            'message' => 'تم حفظ إعدادات الحجز بنجاح!',
            'booking_sheet_id' => $sheetId,
            'booking_allow_next_week' => array_key_exists('booking_allow_next_week', $settings)
                ? (bool) $settings['booking_allow_next_week']
                : true,
            'booking_allow_same_day' => array_key_exists('booking_allow_same_day', $settings)
                ? (bool) $settings['booking_allow_same_day']
                : true,
            'fields' => $freshCfg['fields'],
            'deposit' => $freshCfg['deposit'],
            'horizon' => $freshCfg['horizon'],
            'registration_window' => $freshCfg['registration_window'],
            'registration_window_status' => $bookingService->getRegistrationWindowStatus($freshCompany),
            'schedule' => DoctorPortalController::hydrateDoctorAccounts($freshCompany, $freshCfg['schedule']),
        ]);
    }

    /**
     * Clinic doctors & shift schedule management (accessible from Knowledge Base & Booking Settings).
     */
    public function clinicDoctors(Request $request, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد شركة مرتبطة بهذا الحساب'], 404);
        }

        $cfg = BookingSettings::forCompany($company);

        return response()->json([
            'industry_type' => $company->industry_type,
            'is_clinic' => in_array((string) $company->industry_type, ['clinic', 'hospital', 'medical', 'dental'], true),
            'schedule' => DoctorPortalController::hydrateDoctorAccounts($company, $cfg['schedule']),
            'horizon' => $cfg['horizon'],
            'registration_window' => $cfg['registration_window'],
            'registration_window_status' => $bookingService->getRegistrationWindowStatus($company),
            'heart_center_template' => BookingSettings::heartCenterTemplate(),
        ]);
    }

    public function updateClinicDoctors(Request $request, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد شركة مرتبطة بهذا الحساب'], 404);
        }

        $validated = $request->validate([
            'schedule' => 'required|array',
            'schedule.enabled' => 'nullable|boolean',
            'schedule.default_slot_capacity' => 'nullable|integer|min:1|max:500',
            'schedule.default_queue_start_from' => 'nullable|integer|min:1|max:500',
            'schedule.absence_cutoff_hours' => 'nullable|numeric|min:0.5|max:24',
            'schedule.shifts' => 'nullable|array',
            'schedule.doctors' => 'nullable|array|max:60',
            'horizon' => 'nullable|array',
            'registration_window' => 'nullable|array',
        ]);

        $settings = is_array($company->settings) ? $company->settings : [];
        $sanitizedSchedule = BookingSettings::sanitizeSchedule($validated['schedule']);
        DoctorPortalController::syncDoctorAccountsFromSchedule(
            $company,
            (array) ($validated['schedule']['doctors'] ?? []),
            (array) ($sanitizedSchedule['doctors'] ?? [])
        );
        $settings['booking_schedule'] = $sanitizedSchedule;

        if (array_key_exists('horizon', $validated) && is_array($validated['horizon'])) {
            $settings['booking_horizon'] = BookingSettings::sanitizeHorizon($validated['horizon']);
        }
        if (array_key_exists('registration_window', $validated) && is_array($validated['registration_window'])) {
            $settings['booking_registration_window'] = BookingSettings::sanitizeRegistrationWindow($validated['registration_window']);
        }

        $company->update(['settings' => $settings]);
        $freshCompany = $company->fresh();
        $freshCfg = BookingSettings::forCompany($freshCompany);

        return response()->json([
            'message' => 'تم حفظ جدول الأطباء ومواعيد دوامهم بنجاح!',
            'schedule' => DoctorPortalController::hydrateDoctorAccounts($freshCompany, $freshCfg['schedule']),
            'horizon' => $freshCfg['horizon'],
            'registration_window' => $freshCfg['registration_window'],
            'registration_window_status' => $bookingService->getRegistrationWindowStatus($freshCompany),
        ]);
    }

    public function syncBookingHeaders(Request $request, GoogleSheetsService $sheets, AppointmentBookingService $bookingService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد شركة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'appointments')) {
            return $resp;
        }

        if ($request->has('booking_sheet_url') || $request->has('booking_sheet_tab')) {
            $settings = is_array($company->settings) ? $company->settings : [];
            if ($request->has('booking_sheet_url')) {
                $sheetUrl = trim((string) ($request->booking_sheet_url ?? ''));
                $settings['booking_sheet_url'] = $sheetUrl;
                $settings['booking_sheet_id'] = $sheets->extractSpreadsheetId($sheetUrl);
            }
            if ($request->has('booking_sheet_tab')) {
                $settings['booking_sheet_tab'] = trim((string) ($request->booking_sheet_tab ?? ''));
            }
            $company->update(['settings' => $settings]);
            $company->refresh();
        }

        if (!$sheets->isConfigured()) {
            return response()->json([
                'message' => 'حساب الخدمة (Service Account) غير مهيأ على السيرفر بعد.',
            ], 422);
        }

        $schema = $bookingService->refreshSheetHeaders($company, true);
        if (!in_array($schema['source'] ?? '', ['google_sheets', 'google_sheets_cached'], true)) {
            return response()->json([
                'message' => 'تعذر قراءة ملف Google Sheet. تأكد من صحة رابط الملف ومشاركته مع بريد الخدمة كـ Editor.',
            ], 422);
        }

        $labels = array_map(fn ($f) => $f['label'], $schema['customer_fields'] ?? []);

        return response()->json([
            'message' => 'تمت مزامنة أعمدة Google Sheet بنجاح! الحقول: ' . (!empty($labels) ? implode('، ', $labels) : 'لا توجد حقول عميل'),
            'headers' => $schema['all'] ?? [],
            'customer_fields' => $schema['customer_fields'] ?? [],
        ]);
    }

    /**
     * Customer Conversations list with filters & channel counts.
     */
    public function conversations(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['conversations' => [], 'counts' => []]);
        }

        $base = $company->conversations();
        $counts = [
            'all' => (clone $base)->count(),
            'whatsapp' => (clone $base)->where(fn ($q) => $q->where('channel', 'whatsapp')->orWhereNull('channel'))->count(),
            'instagram' => (clone $base)->where('channel', 'instagram')->count(),
            'messenger' => (clone $base)->where('channel', 'messenger')->count(),
        ];

        $query = $company->conversations()
            ->withCount('messages')
            ->latest('last_interaction_at');

        $channel = trim((string) $request->query('channel', 'all'));
        if ($channel !== '' && $channel !== 'all') {
            if ($channel === 'whatsapp') {
                $query->where(fn ($q) => $q->where('channel', 'whatsapp')->orWhereNull('channel'));
            } else {
                $query->where('channel', $channel);
            }
        }

        $state = trim((string) $request->query('state', 'all'));
        if ($state !== '' && $state !== 'all') {
            $query->where('conversation_state', $state);
        }

        $aiPaused = trim((string) $request->query('ai_paused', 'all'));
        if ($aiPaused === 'paused') {
            $query->where('ai_paused', true);
        } elseif ($aiPaused === 'active') {
            $query->where('ai_paused', false);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('customer_phone', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('last_message', 'like', "%{$search}%");
            });
        }

        $conversations = $query->get()->map(fn (Conversation $c) => [
            'id' => $c->id,
            'channel' => $c->channel ?: 'whatsapp',
            'customer_phone' => $c->customer_phone,
            'clean_identifier' => (string) preg_replace('/^(ig|fb):/', '', (string) $c->customer_phone),
            'customer_name' => $c->customer_name,
            'last_message' => $c->last_message,
            'conversation_state' => $c->conversation_state ?: 'browsing',
            'ai_paused' => (bool) $c->ai_paused,
            'messages_count' => $c->messages_count,
            'last_interaction_at' => $c->last_interaction_at?->format('Y-m-d H:i'),
            'last_interaction_human' => $c->last_interaction_at?->diffForHumans(),
        ]);

        return response()->json([
            'conversations' => $conversations,
            'counts' => $counts,
        ]);
    }

    /**
     * Conversation Detail & Chat History.
     */
    public function conversationDetail(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }

        $conversation = Conversation::where('company_id', $company->id)
            ->with(['messages' => fn ($q) => $q->orderBy('id')])
            ->findOrFail($id);

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'channel' => $conversation->channel ?: 'whatsapp',
                'customer_phone' => $conversation->customer_phone,
                'clean_identifier' => (string) preg_replace('/^(ig|fb):/', '', (string) $conversation->customer_phone),
                'customer_name' => $conversation->customer_name,
                'conversation_state' => $conversation->conversation_state ?: 'browsing',
                'ai_paused' => (bool) $conversation->ai_paused,
                'summary' => $conversation->summary,
                'last_interaction_at' => $conversation->last_interaction_at?->format('Y-m-d H:i'),
                'messages' => $conversation->messages->map(fn ($m) => [
                    'id' => $m->id,
                    'sender' => $m->sender,
                    'message' => $m->message,
                    'created_at' => $m->created_at?->format('d/m H:i'),
                    'metadata' => $m->metadata ?? [],
                ]),
            ],
        ]);
    }

    public function toggleConversationPause(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }

        $conversation = Conversation::where('company_id', $company->id)->findOrFail($id);
        $newPaused = !$conversation->ai_paused;
        $conversation->update([
            'ai_paused' => $newPaused,
            'ai_paused_at' => $newPaused ? now() : null,
        ]);

        return response()->json([
            'message' => $newPaused ? 'تم إيقاف البوت لهذه المحادثة' : 'تم إعادة تفعيل البوت للمحادثة',
            'ai_paused' => $newPaused,
        ]);
    }

    public function resetConversationContext(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }

        $conversation = Conversation::where('company_id', $company->id)->findOrFail($id);
        $conversation->resetContext();

        return response()->json([
            'message' => 'تم تصفير سياق المحادثة بنجاح',
        ]);
    }

    /**
     * AI Simulator Send & Reset.
     */
    public function simulatorSend(Request $request, AiChatService $aiService, MediaAttachmentService $mediaService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بحسابك'], 404);
        }

        $validated = $request->validate([
            'message' => 'nullable|string|max:2000',
            'customer_phone' => 'nullable|string|max:40',
            'image' => 'nullable|file|image|max:10240',
        ]);

        $msgText = trim((string) ($validated['message'] ?? ''));
        $mediaAttachment = null;
        if ($request->hasFile('image')) {
            $mediaAttachment = $mediaService->storeUploadedFile($company, $request->file('image'));
            if ($msgText === '' && $mediaAttachment !== null) {
                $msgText = '[مرفق صورة إيصال]';
            }
        }

        if ($msgText === '' && $mediaAttachment === null) {
            return response()->json(['message' => 'يرجى كتابة رسالة أو إرفاق صورة الإيصال'], 422);
        }

        $phone = trim((string) ($validated['customer_phone'] ?? '')) ?: '96777000888';
        $res = $aiService->handleCustomerMessage($company, $phone, $msgText, 'whatsapp', null, $mediaAttachment);

        return response()->json([
            'reply' => $res['reply'] ?? 'لم يتم استلام رد من المحرك.',
            'status' => $res['status'] ?? 'success',
            'engine' => $res['engine'] ?? null,
            'conversation_state' => $res['conversation_state'] ?? 'browsing',
            'time' => now()->format('H:i'),
        ]);
    }

    public function simulatorReset(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بحسابك'], 404);
        }

        $phone = trim((string) $request->input('customer_phone', '')) ?: '96777000888';
        $conversation = Conversation::where('company_id', $company->id)
            ->where('customer_phone', $phone)
            ->first();

        if ($conversation) {
            $conversation->messages()->delete();
            $conversation->resetContext();
            $conversation->update([
                'last_message' => null,
                'last_interaction_at' => null,
            ]);
        }

        $greeting = $company->settings['greeting_message']
            ?: "مرحباً بك في {$company->name}! كيف يمكننا خدمتك اليوم؟";

        return response()->json([
            'message' => 'تم إعادة ضبط محادثة المحاكي',
            'greeting' => $greeting,
            'time' => now()->format('H:i'),
        ]);
    }

    /**
     * Allow Super Admin to switch active company context from the Nuxt Company Portal header.
     */
    public function switchCompany(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->isSuperAdmin()) {
            return response()->json(['message' => 'غير مصرح'], 403);
        }

        $validated = $request->validate([
            'company_id' => 'required|integer|exists:companies,id',
        ]);

        $user->update(['company_id' => (int) $validated['company_id']]);
        $company = Company::find($validated['company_id']);

        return response()->json([
            'message' => "تم التبديل إلى منشأة: {$company->name}",
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'industry_type' => $company->industry_type ?: 'custom',
                'enabled_channels' => $company->getEffectiveChannels(),
                'enabled_modules' => $company->getEffectiveModules(),
                'status' => $company->status,
                'whatsapp_number' => $company->whatsapp_number,
                'is_active' => $company->isSubscriptionActive(),
            ],
        ]);
    }
}
