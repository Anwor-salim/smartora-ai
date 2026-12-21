<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\CompanyApprovedMail;
use App\Models\Appointment;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\FeatureRequest;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\AiChatService;
use App\Services\SystemLogService;
use App\Support\FeatureCatalog;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    protected function ensureSuperAdmin(Request $request): ?JsonResponse
    {
        if (!$request->user()?->isSuperAdmin()) {
            return response()->json([
                'message' => 'غير مصرح لك بالوصول إلى لوحة السوبر أدمن',
            ], 403);
        }

        return null;
    }

    protected function resolveRangeStart(?string $range): ?Carbon
    {
        return match ($range) {
            'today' => Carbon::today(),
            '7d' => Carbon::now()->subDays(7),
            '30d' => Carbon::now()->subDays(30),
            default => null,
        };
    }

    protected function resolveEffectiveStatus(Company $comp): string
    {
        if ($comp->status === 'active' && $comp->subscription_expires_at && $comp->subscription_expires_at->isPast()) {
            return 'expired';
        }

        return $comp->status ?: 'active';
    }

    protected function planExpiresAt(string $plan, ?Carbon $startsAt = null, ?int $customMonths = null): Carbon
    {
        $base = ($startsAt ? $startsAt->copy() : Carbon::now());

        if ($customMonths && $customMonths > 0) {
            return $base->addMonths($customMonths);
        }

        return match ($plan) {
            '3_months' => $base->addMonths(3),
            '6_months' => $base->addMonths(6),
            'yearly' => $base->addYear(),
            'enterprise' => $base->addYears(2),
            default => $base->addDays(30),
        };
    }

    protected function formatCompanyRow(Company $comp, bool $detailed = false): array
    {
        $effectiveStatus = $this->resolveEffectiveStatus($comp);
        $adminUser = $comp->users->firstWhere('role', 'company_admin') ?? $comp->users->first();

        $waConnected = $comp->isWhatsAppConnected();
        $igConnected = $comp->isInstagramConnected();
        $fbConnected = $comp->isMessengerConnected();

        $row = [
            'id' => $comp->id,
            'name' => $comp->name,
            'slug' => $comp->slug,
            'industry_type' => $comp->industry_type ?: 'custom',
            'enabled_channels' => $comp->getEffectiveChannels(),
            'enabled_modules' => $comp->getEffectiveModules(),
            'phone' => $comp->phone,
            'whatsapp_number' => $comp->whatsapp_number,
            'support_phone' => $comp->support_phone,
            'email' => $comp->email,
            'address' => $comp->address,
            'status' => $comp->status,
            'effective_status' => $effectiveStatus,
            'is_active' => $comp->isSubscriptionActive(),
            'is_expired' => $effectiveStatus === 'expired',
            'subscription_plan' => $comp->subscription_plan,
            'subscription_starts_at' => $comp->subscription_starts_at?->format('Y-m-d'),
            'subscription_expires_at' => $comp->subscription_expires_at?->format('Y-m-d'),
            'days_remaining' => $comp->subscription_expires_at
                ? max(0, (int) Carbon::now()->diffInDays($comp->subscription_expires_at, false))
                : null,
            'documents_count' => (int) ($comp->documents_count ?? $comp->documents()->count()),
            'conversations_count' => (int) ($comp->conversations_count ?? $comp->conversations()->count()),
            'channels' => [
                'whatsapp' => $waConnected,
                'whatsapp_provider' => $comp->whatsapp_provider ?: 'waha',
                'whatsapp_session_status' => $comp->whatsapp_session_status ?: 'disconnected',
                'instagram' => $igConnected,
                'instagram_username' => $comp->instagram_username,
                'messenger' => $fbConnected,
                'messenger_page_name' => $comp->messenger_page_name,
            ],
            'admin_user' => $adminUser ? [
                'id' => $adminUser->id,
                'name' => $adminUser->name,
                'email' => $adminUser->email,
                'status' => $adminUser->status,
            ] : null,
            'registration_notes' => $comp->settings['registration_notes'] ?? null,
            'created_at_formatted' => $comp->created_at?->format('Y-m-d'),
        ];

        if ($detailed) {
            $row['about_us'] = $comp->about_us;
            $row['services_offered'] = $comp->services_offered;
            $row['working_hours'] = $comp->working_hours;
            $row['google_maps_url'] = $comp->google_maps_url;
            $row['custom_system_prompt'] = $comp->custom_system_prompt;
            $row['greeting_message'] = $comp->settings['greeting_message'] ?? '';
        }

        return $row;
    }

    /**
     * Dashboard statistics and analytics for Super Admin.
     */
    public function dashboard(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $range = (string) $request->query('range', 'all');
        $from = $this->resolveRangeStart($range);

        $allCompanies = Company::withCount(['documents', 'conversations'])
            ->with(['users' => fn ($q) => $q->where('role', 'company_admin')])
            ->get();

        $totalCompanies = $allCompanies->count();
        $activeCount = 0;
        $pendingCount = 0;
        $suspendedCount = 0;
        $expiredCount = 0;
        $connectedWa = 0;
        $connectedIg = 0;
        $connectedFb = 0;

        foreach ($allCompanies as $comp) {
            match ($this->resolveEffectiveStatus($comp)) {
                'active' => $activeCount++,
                'pending' => $pendingCount++,
                'suspended' => $suspendedCount++,
                'expired' => $expiredCount++,
                default => $suspendedCount++,
            };

            if ($comp->isWhatsAppConnected()) {
                $connectedWa++;
            }
            if ($comp->isInstagramConnected()) {
                $connectedIg++;
            }
            if ($comp->isMessengerConnected()) {
                $connectedFb++;
            }
        }

        $convQuery = Conversation::query();
        $apptQuery = Appointment::query();
        if ($from) {
            $convQuery->where('created_at', '>=', $from);
            $apptQuery->where('created_at', '>=', $from);
        }

        $totalConversations = (clone $convQuery)->count();
        $todayConversations = Conversation::where('created_at', '>=', Carbon::today())->count();
        $totalAppointments = (clone $apptQuery)->count();
        $approvedAppointments = (clone $apptQuery)->where('status', 'approved')->count();
        $pendingAppointments = (clone $apptQuery)->where('status', 'pending')->count();

        $totalUsers = User::count();
        $superAdmins = User::where('role', 'super_admin')->count();
        $companyAdmins = User::where('role', 'company_admin')->count();
        $unreadNotifications = SystemNotification::where('is_read', false)->count();
        $pendingFeatureRequests = FeatureRequest::where('status', 'pending')->count();
        $logSummary = app(SystemLogService::class)->summary(5);

        // Top 5 companies by conversation volume
        $palette = ['#10B981', '#0EA5E9', '#6366F1', '#14B8A6', '#F43F5E'];
        $topCompanies = $allCompanies
            ->sortByDesc('conversations_count')
            ->take(5)
            ->values()
            ->map(fn (Company $comp, int $idx) => [
                'key' => (string) $comp->id,
                'label' => $comp->name,
                'count' => (int) $comp->conversations_count,
                'color' => $palette[$idx % count($palette)],
            ])
            ->all();

        $subDenom = max(1, $totalCompanies);
        $subscriptionBreakdown = [
            [
                'key' => 'active',
                'label' => 'نشطة',
                'count' => $activeCount,
                'percent' => (int) round(($activeCount / $subDenom) * 100),
                'color' => '#10B981',
            ],
            [
                'key' => 'pending',
                'label' => 'بانتظار التفعيل',
                'count' => $pendingCount,
                'percent' => (int) round(($pendingCount / $subDenom) * 100),
                'color' => '#0EA5E9',
            ],
            [
                'key' => 'suspended',
                'label' => 'متوقفة',
                'count' => $suspendedCount,
                'percent' => (int) round(($suspendedCount / $subDenom) * 100),
                'color' => '#F43F5E',
            ],
            [
                'key' => 'expired',
                'label' => 'منتهية',
                'count' => $expiredCount,
                'percent' => (int) round(($expiredCount / $subDenom) * 100),
                'color' => '#64748B',
            ],
        ];

        $waConv = (clone $convQuery)->where(fn ($q) => $q->where('channel', 'whatsapp')->orWhereNull('channel'))->count();
        $igConv = (clone $convQuery)->where('channel', 'instagram')->count();
        $fbConv = (clone $convQuery)->where('channel', 'messenger')->count();
        $convDenom = max(1, $waConv + $igConv + $fbConv);

        $channelBreakdown = [
            [
                'key' => 'whatsapp',
                'label' => 'واتساب',
                'count' => $waConv,
                'percent' => (int) round(($waConv / $convDenom) * 100),
                'color' => '#10B981',
            ],
            [
                'key' => 'instagram',
                'label' => 'انستقرام',
                'count' => $igConv,
                'percent' => (int) round(($igConv / $convDenom) * 100),
                'color' => '#EC4899',
            ],
            [
                'key' => 'messenger',
                'label' => 'ماسنجر فيسبوك',
                'count' => $fbConv,
                'percent' => (int) round(($fbConv / $convDenom) * 100),
                'color' => '#0EA5E9',
            ],
        ];

        $recentCompanies = $allCompanies
            ->sortByDesc('created_at')
            ->take(6)
            ->values()
            ->map(fn (Company $comp) => $this->formatCompanyRow($comp))
            ->all();

        $recentNotifications = SystemNotification::with('company:id,name')
            ->latest()
            ->take(8)
            ->get()
            ->map(fn (SystemNotification $n) => [
                'id' => $n->id,
                'company_id' => $n->company_id,
                'company_name' => $n->company?->name,
                'title' => $n->title,
                'message' => $n->message,
                'type' => $n->type ?: 'info',
                'is_read' => (bool) $n->is_read,
                'is_system_log' => is_array($n->data) && ($n->data['source'] ?? null) === 'laravel_log',
                'data' => $n->data,
                'created_at_human' => $n->created_at?->diffForHumans(),
                'created_at_formatted' => $n->created_at?->format('d/m/Y H:i'),
            ])
            ->all();

        return response()->json([
            'range' => $range,
            'kpis' => [
                'total_companies' => $totalCompanies,
                'active_companies' => $activeCount,
                'pending_companies' => $pendingCount,
                'suspended_companies' => $suspendedCount,
                'expired_companies' => $expiredCount,
                'total_conversations' => $totalConversations,
                'today_conversations' => $todayConversations,
                'total_appointments' => $totalAppointments,
                'approved_appointments' => $approvedAppointments,
                'pending_appointments' => $pendingAppointments,
                'total_users' => $totalUsers,
                'super_admins' => $superAdmins,
                'company_admins' => $companyAdmins,
                'unread_notifications' => $unreadNotifications,
                'pending_feature_requests' => $pendingFeatureRequests,
                'connected_whatsapp' => $connectedWa,
                'connected_instagram' => $connectedIg,
                'connected_messenger' => $connectedFb,
                'log_errors_count' => $logSummary['errors_count'],
                'log_warnings_count' => $logSummary['warnings_count'],
            ],
            'charts' => [
                'top_companies' => $topCompanies,
                'subscription_breakdown' => $subscriptionBreakdown,
                'channel_breakdown' => $channelBreakdown,
            ],
            'recent_companies' => $recentCompanies,
            'recent_notifications' => $recentNotifications,
            'recent_log_errors' => $logSummary['recent_errors'],
        ]);
    }

    /**
     * List all companies with status counts and filters.
     */
    public function companies(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $query = Company::withCount(['documents', 'conversations'])
            ->with(['users' => fn ($q) => $q->where('role', 'company_admin')])
            ->latest();

        $all = $query->get();

        $counts = [
            'all' => $all->count(),
            'active' => 0,
            'pending' => 0,
            'suspended' => 0,
            'expired' => 0,
        ];

        foreach ($all as $c) {
            $eff = $this->resolveEffectiveStatus($c);
            if (isset($counts[$eff])) {
                $counts[$eff]++;
            }
        }

        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $statusFilter = (string) $request->query('status', '');
        $whatsappFilter = (string) $request->query('whatsapp', '');

        $filtered = $all->filter(function (Company $c) use ($search, $statusFilter, $whatsappFilter) {
            if ($statusFilter && $statusFilter !== 'all') {
                if ($this->resolveEffectiveStatus($c) !== $statusFilter) {
                    return false;
                }
            }

            if ($whatsappFilter === 'connected' && !$c->isWhatsAppConnected()) {
                return false;
            }
            if ($whatsappFilter === 'disconnected' && $c->isWhatsAppConnected()) {
                return false;
            }

            if ($search !== '') {
                $adminEmail = (string) ($c->users->first()?->email ?? '');
                $haystack = mb_strtolower(
                    "{$c->name} {$c->slug} {$c->phone} {$c->whatsapp_number} {$c->email} {$adminEmail}"
                );
                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        })->values();

        return response()->json([
            'companies' => $filtered->map(fn (Company $c) => $this->formatCompanyRow($c))->all(),
            'counts' => $counts,
        ]);
    }

    /**
     * Show detailed company record for editing.
     */
    public function showCompany(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $company = Company::withCount(['documents', 'conversations'])
            ->with(['users' => fn ($q) => $q->where('role', 'company_admin')])
            ->findOrFail($id);

        return response()->json([
            'company' => $this->formatCompanyRow($company, true),
        ]);
    }

    /**
     * Create a new company + admin account.
     */
    public function createCompany(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        if ($request->filled('whatsapp_number')) {
            $request->merge([
                'whatsapp_number' => PhoneNormalizer::normalize((string) $request->input('whatsapp_number')),
            ]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:160|unique:companies,slug',
            'industry_type' => ['nullable', 'string', Rule::in(FeatureCatalog::validIndustryKeys())],
            'enabled_channels' => 'nullable|array',
            'enabled_channels.*' => ['string', Rule::in(FeatureCatalog::validChannelKeys())],
            'enabled_modules' => 'nullable|array',
            'enabled_modules.*' => ['string', Rule::in(FeatureCatalog::validModuleKeys())],
            'phone' => 'nullable|string|max:40',
            'whatsapp_number' => 'nullable|string|max:40|unique:companies,whatsapp_number',
            'support_phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:160',
            'address' => 'nullable|string|max:500',
            'google_maps_url' => 'nullable|string|max:500',
            'working_hours' => 'nullable|string|max:1000',
            'about_us' => 'nullable|string',
            'services_offered' => 'nullable|string',
            'custom_system_prompt' => 'nullable|string',
            'greeting_message' => 'nullable|string|max:1000',
            'status' => 'nullable|in:pending,active,suspended,expired',
            'subscription_months' => 'nullable|integer|min:1|max:60',
            'subscription_plan' => 'required|string|max:60',
            'user_name' => 'required|string|max:120',
            'user_email' => 'required|email|unique:users,email',
            'user_password' => 'required|string|min:6',
        ]);

        $baseSlug = trim((string) ($validated['slug'] ?? '')) ?: Str::slug($validated['name'], '-', 'ar');
        if ($baseSlug === '') {
            $baseSlug = 'company-' . Str::lower(Str::random(6));
        }
        $slug = $baseSlug;
        $counter = 2;
        while (Company::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        $startsAt = Carbon::now();
        $expiresAt = $this->planExpiresAt(
            $validated['subscription_plan'],
            $startsAt,
            isset($validated['subscription_months']) ? (int) $validated['subscription_months'] : null
        );
        $status = $validated['status'] ?? 'active';

        $created = DB::transaction(function () use ($validated, $slug, $startsAt, $expiresAt, $status) {
            $greeting = trim((string) ($validated['greeting_message'] ?? ''))
                ?: "مرحباً بكم في {$validated['name']}! كيف يمكننا مساعدتك اليوم؟";

            $industry = $validated['industry_type'] ?? 'custom';
            $preset = FeatureCatalog::presetFor($industry);
            $channels = array_key_exists('enabled_channels', $validated)
                ? array_values(array_unique($validated['enabled_channels'] ?? []))
                : $preset['channels'];
            $modules = array_key_exists('enabled_modules', $validated)
                ? array_values(array_unique($validated['enabled_modules'] ?? []))
                : $preset['modules'];

            $company = Company::create([
                'name' => trim($validated['name']),
                'slug' => $slug,
                'industry_type' => $industry,
                'enabled_channels' => $channels,
                'enabled_modules' => $modules,
                'phone' => PhoneNormalizer::normalize($validated['phone'] ?? null),
                'whatsapp_number' => PhoneNormalizer::normalize($validated['whatsapp_number'] ?? null),
                'support_phone' => PhoneNormalizer::normalize($validated['support_phone'] ?? null),
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'google_maps_url' => $validated['google_maps_url'] ?? null,
                'working_hours' => $validated['working_hours'] ?? null,
                'about_us' => $validated['about_us'] ?? null,
                'services_offered' => $validated['services_offered'] ?? null,
                'custom_system_prompt' => $validated['custom_system_prompt'] ?? null,
                'status' => $status,
                'subscription_plan' => $validated['subscription_plan'],
                'subscription_starts_at' => $startsAt,
                'subscription_expires_at' => $expiresAt,
                'settings' => [
                    'greeting_message' => $greeting,
                    'auto_reply_enabled' => true,
                ],
            ]);

            $user = User::create([
                'company_id' => $company->id,
                'name' => trim($validated['user_name']),
                'email' => strtolower(trim($validated['user_email'])),
                'password' => Hash::make($validated['user_password']),
                'role' => 'company_admin',
                'phone' => $validated['phone'] ?? null,
                'status' => $status === 'active' ? 'active' : 'inactive',
            ]);

            SystemNotification::create([
                'company_id' => $company->id,
                'title' => 'اشتراك شركة جديدة',
                'message' => "تم تسجيل شركة جديدة ({$company->name}) على خطة {$company->subscription_plan}.",
                'type' => 'success',
            ]);

            return compact('company', 'user');
        });

        $freshCompany = Company::withCount(['documents', 'conversations'])
            ->with(['users' => fn ($q) => $q->where('role', 'company_admin')])
            ->findOrFail($created['company']->id);

        return response()->json([
            'message' => 'تم إنشاء المنشأة وحساب المدير بنجاح',
            'company' => $this->formatCompanyRow($freshCompany, true),
            'user' => $created['user'],
        ], 201);
    }

    /**
     * Update an existing company's details, subscription, and AI settings.
     */
    public function updateCompany(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $company = Company::findOrFail($id);

        if ($request->filled('whatsapp_number')) {
            $request->merge([
                'whatsapp_number' => PhoneNormalizer::normalize((string) $request->input('whatsapp_number')),
            ]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:160', Rule::unique('companies', 'slug')->ignore($company->id)],
            'industry_type' => ['nullable', 'string', Rule::in(FeatureCatalog::validIndustryKeys())],
            'enabled_channels' => 'nullable|array',
            'enabled_channels.*' => ['string', Rule::in(FeatureCatalog::validChannelKeys())],
            'enabled_modules' => 'nullable|array',
            'enabled_modules.*' => ['string', Rule::in(FeatureCatalog::validModuleKeys())],
            'phone' => 'nullable|string|max:40',
            'whatsapp_number' => ['nullable', 'string', 'max:40', Rule::unique('companies', 'whatsapp_number')->ignore($company->id)],
            'support_phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:160',
            'address' => 'nullable|string|max:500',
            'google_maps_url' => 'nullable|string|max:500',
            'working_hours' => 'nullable|string|max:1000',
            'about_us' => 'nullable|string',
            'services_offered' => 'nullable|string',
            'custom_system_prompt' => 'nullable|string',
            'greeting_message' => 'nullable|string|max:1000',
            'status' => 'required|in:pending,active,suspended,expired',
            'subscription_plan' => 'required|string|max:60',
            'subscription_starts_at' => 'nullable|date',
            'subscription_expires_at' => 'nullable|date',
        ]);

        $aiFieldsChanged = (
            ($company->about_us ?? '') !== ($validated['about_us'] ?? '')
            || ($company->services_offered ?? '') !== ($validated['services_offered'] ?? '')
            || ($company->working_hours ?? '') !== ($validated['working_hours'] ?? '')
            || ($company->address ?? '') !== ($validated['address'] ?? '')
            || ($company->custom_system_prompt ?? '') !== ($validated['custom_system_prompt'] ?? '')
        );

        $settings = is_array($company->settings) ? $company->settings : [];
        if (array_key_exists('greeting_message', $validated)) {
            $settings['greeting_message'] = trim((string) ($validated['greeting_message'] ?? ''));
        }

        $company->update([
            'name' => trim($validated['name']),
            'slug' => trim((string) ($validated['slug'] ?? '')) ?: $company->slug,
            'industry_type' => $validated['industry_type'] ?? ($company->industry_type ?: 'custom'),
            'enabled_channels' => array_key_exists('enabled_channels', $validated)
                ? array_values(array_unique($validated['enabled_channels'] ?? []))
                : $company->enabled_channels,
            'enabled_modules' => array_key_exists('enabled_modules', $validated)
                ? array_values(array_unique($validated['enabled_modules'] ?? []))
                : $company->enabled_modules,
            'phone' => PhoneNormalizer::normalize($validated['phone'] ?? null),
            'whatsapp_number' => PhoneNormalizer::normalize($validated['whatsapp_number'] ?? null),
            'support_phone' => PhoneNormalizer::normalize($validated['support_phone'] ?? null),
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'google_maps_url' => $validated['google_maps_url'] ?? null,
            'working_hours' => $validated['working_hours'] ?? null,
            'about_us' => $validated['about_us'] ?? null,
            'services_offered' => $validated['services_offered'] ?? null,
            'custom_system_prompt' => $validated['custom_system_prompt'] ?? null,
            'status' => $validated['status'],
            'subscription_plan' => $validated['subscription_plan'],
            'subscription_starts_at' => !empty($validated['subscription_starts_at'])
                ? Carbon::parse($validated['subscription_starts_at'])
                : $company->subscription_starts_at,
            'subscription_expires_at' => !empty($validated['subscription_expires_at'])
                ? Carbon::parse($validated['subscription_expires_at'])
                : $company->subscription_expires_at,
            'settings' => $settings,
        ]);

        if ($validated['status'] === 'active') {
            $company->users()->where('role', 'company_admin')->update(['status' => 'active']);
        }

        if ($aiFieldsChanged) {
            $company->markKnowledgeUpdated();
        }

        $fresh = Company::withCount(['documents', 'conversations'])
            ->with(['users' => fn ($q) => $q->where('role', 'company_admin')])
            ->findOrFail($company->id);

        return response()->json([
            'message' => 'تم تحديث بيانات المنشأة بنجاح',
            'company' => $this->formatCompanyRow($fresh, true),
        ]);
    }

    /**
     * Approve a pending company registration and activate its manager user.
     */
    public function approveCompany(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $company = Company::findOrFail($id);

        $validated = $request->validate([
            'approved_plan' => 'required|in:free_trial,clinics_1_5,clinics_1_10,clinics_10_plus,monthly_pro,3_months,6_months,yearly,enterprise',
        ]);

        $plan = $validated['approved_plan'];
        $startsAt = Carbon::now();
        $expiresAt = $this->planExpiresAt($plan, $startsAt);

        $company->update([
            'status' => 'active',
            'subscription_plan' => $plan,
            'subscription_starts_at' => $startsAt,
            'subscription_expires_at' => $expiresAt,
        ]);

        $company->users()
            ->where('role', 'company_admin')
            ->update(['status' => 'active']);

        SystemNotification::where('company_id', $company->id)
            ->where('is_read', false)
            ->update(['is_read' => true]);

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => 'تم تفعيل حساب المنشأة',
            'message' => "تم اعتماد وتفعيل منشأة \"{$company->name}\" بنجاح حتى {$expiresAt->format('Y-m-d')}.",
            'type' => 'success',
            'is_read' => true,
        ]);

        $fresh = Company::withCount(['documents', 'conversations'])
            ->with(['users' => fn ($q) => $q->where('role', 'company_admin')])
            ->findOrFail($company->id);

        $adminUser = $fresh->users->first();
        $recipient = trim((string) ($adminUser?->email ?: $fresh->email ?: ''));
        $welcomeEmailSent = false;

        if ($recipient !== '') {
            $loginUrl = rtrim((string) config('app.url', 'https://smartora.orderssoft.com'), '/') . '/login';
            try {
                Mail::to($recipient)->send(new CompanyApprovedMail($fresh, $adminUser, $loginUrl));
                $welcomeEmailSent = true;
            } catch (\Throwable $e) {
                Log::warning("Failed sending company approval email to {$recipient}: " . $e->getMessage());
            }
        }

        return response()->json([
            'message' => 'تم اعتماد وتفعيل المنشأة وحساب المدير بنجاح',
            'welcome_email_sent' => $welcomeEmailSent,
            'company' => $this->formatCompanyRow($fresh),
        ]);
    }

    /**
     * Update or create login credentials for the company's admin user.
     */
    public function updateCompanyCredentials(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $company = Company::findOrFail($id);
        $user = $company->users()->where('role', 'company_admin')->first();

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user?->id)],
            'name' => 'nullable|string|max:120',
            'password' => 'nullable|string|min:6',
        ]);

        $fields = [
            'name' => trim((string) ($validated['name'] ?? '')) ?: ($user?->name ?? "مدير {$company->name}"),
            'email' => strtolower(trim($validated['email'])),
            'role' => 'company_admin',
            'company_id' => $company->id,
            'status' => 'active',
            'phone' => $company->phone ?? $company->whatsapp_number,
        ];

        if (!empty($validated['password'])) {
            $fields['password'] = Hash::make(trim($validated['password']));
        } elseif (!$user) {
            $fields['password'] = Hash::make('password123');
        }

        if ($user) {
            $user->update($fields);
        } else {
            $user = User::create($fields);
        }

        return response()->json([
            'message' => 'تم حفظ وتحديث بيانات دخول المنشأة بنجاح',
            'admin_user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status,
            ],
        ]);
    }

    /**
     * Toggle company status (Activate / Suspend).
     */
    public function toggleStatus(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $company = Company::findOrFail($id);
        $newStatus = $company->status === 'active' ? 'suspended' : 'active';
        $company->update(['status' => $newStatus]);

        if ($newStatus === 'active') {
            $company->users()->where('role', 'company_admin')->update(['status' => 'active']);
        }

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => $newStatus === 'active' ? 'تفعيل اشتراك شركة' : 'إيقاف اشتراك شركة',
            'message' => "تم تغيير حالة شركة ({$company->name}) إلى: " . ($newStatus === 'active' ? 'نشط' : 'متوقف'),
            'type' => $newStatus === 'active' ? 'info' : 'warning',
        ]);

        return response()->json([
            'message' => $newStatus === 'active' ? 'تم تفعيل اشتراك المنشأة بنجاح' : 'تم إيقاف المنشأة مؤقتاً',
            'status' => $newStatus,
            'is_active' => $company->fresh()->isSubscriptionActive(),
        ]);
    }

    /**
     * Extend company subscription by days.
     */
    public function extendSubscription(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $validated = $request->validate([
            'days' => 'required|integer|min:1|max:3650',
        ]);

        $company = Company::findOrFail($id);

        $currentExpiry = $company->subscription_expires_at && $company->subscription_expires_at->isFuture()
            ? $company->subscription_expires_at
            : Carbon::now();

        $newExpiry = $currentExpiry->copy()->addDays((int) $validated['days']);

        $company->update([
            'subscription_expires_at' => $newExpiry,
            'status' => 'active',
        ]);

        $company->users()->where('role', 'company_admin')->update(['status' => 'active']);

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => 'تمديد الاشتراك',
            'message' => "تم تمديد اشتراك شركة ({$company->name}) لمدة {$validated['days']} يوم، حتى تاريخ {$newExpiry->format('Y-m-d')}.",
            'type' => 'success',
        ]);

        return response()->json([
            'message' => "تم تمديد الاشتراك بنجاح حتى تاريخ {$newExpiry->format('Y-m-d')}",
            'new_expiry' => $newExpiry->format('Y-m-d'),
            'days_remaining' => max(0, (int) Carbon::now()->diffInDays($newExpiry, false)),
        ]);
    }

    /**
     * Delete company.
     */
    public function deleteCompany(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $company = Company::findOrFail($id);
        $name = $company->name;
        $company->delete();

        return response()->json([
            'message' => "تم حذف منشأة ({$name}) بنجاح",
        ]);
    }

    /**
     * List all system users with role/status counts and filters.
     */
    public function users(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $all = User::with('company:id,name')->latest()->get();

        $counts = [
            'all' => $all->count(),
            'super_admin' => $all->where('role', 'super_admin')->count(),
            'company_admin' => $all->where('role', 'company_admin')->count(),
            'active' => $all->where('status', 'active')->count(),
            'inactive' => $all->where('status', '!=', 'active')->count(),
        ];

        $role = (string) $request->query('role', '');
        $status = (string) $request->query('status', '');
        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $filtered = $all->filter(function (User $u) use ($role, $status, $search) {
            if ($role && $role !== 'all' && $u->role !== $role) {
                return false;
            }
            if ($status && $status !== 'all' && $u->status !== $status) {
                return false;
            }
            if ($search !== '') {
                $companyName = (string) ($u->company?->name ?? '');
                $haystack = mb_strtolower("{$u->name} {$u->email} {$u->phone} {$companyName}");
                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        })->values();

        return response()->json([
            'users' => $filtered->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'role' => $u->role,
                'company_id' => $u->company_id,
                'company_name' => $u->company?->name,
                'status' => $u->status ?: 'active',
                'created_at_formatted' => $u->created_at?->format('Y-m-d'),
            ])->all(),
            'counts' => $counts,
            'companies' => Company::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function createUser(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:160|unique:users,email',
            'password' => 'required|string|min:6',
            'phone' => 'nullable|string|max:40',
            'role' => 'required|in:super_admin,company_admin',
            'company_id' => 'nullable|exists:companies,id',
            'status' => 'required|in:active,inactive',
        ]);

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
            'role' => $validated['role'],
            'company_id' => $validated['role'] === 'company_admin' ? ($validated['company_id'] ?? null) : null,
            'status' => $validated['status'],
        ]);

        $user->load('company:id,name');

        return response()->json([
            'message' => 'تم إضافة المستخدم بنجاح',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'company_id' => $user->company_id,
                'company_name' => $user->company?->name,
                'status' => $user->status,
                'created_at_formatted' => $user->created_at?->format('Y-m-d'),
            ],
        ], 201);
    }

    public function updateUser(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $user = User::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'nullable|string|min:6',
            'phone' => 'nullable|string|max:40',
            'role' => 'required|in:super_admin,company_admin',
            'company_id' => 'nullable|exists:companies,id',
            'status' => 'required|in:active,inactive',
        ]);

        $payload = [
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => $validated['phone'] ?? null,
            'role' => $validated['role'],
            'company_id' => $validated['role'] === 'company_admin' ? ($validated['company_id'] ?? null) : null,
            'status' => $validated['status'],
        ];

        if (!empty($validated['password'])) {
            $payload['password'] = Hash::make($validated['password']);
        }

        $user->update($payload);
        $user->load('company:id,name');

        return response()->json([
            'message' => 'تم تحديث بيانات المستخدم بنجاح',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'company_id' => $user->company_id,
                'company_name' => $user->company?->name,
                'status' => $user->status,
                'created_at_formatted' => $user->created_at?->format('Y-m-d'),
            ],
        ]);
    }

    public function deleteUser(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        if ($request->user()?->id === $id) {
            return response()->json([
                'message' => 'لا يمكنك حذف حسابك الحالي أثناء تسجيل الدخول',
            ], 422);
        }

        $user = User::findOrFail($id);
        $user->delete();

        return response()->json([
            'message' => 'تم حذف المستخدم بنجاح',
        ]);
    }

    /**
     * Global conversations list across all companies.
     */
    public function conversations(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $allBase = Conversation::query();
        $counts = [
            'all' => (clone $allBase)->count(),
            'whatsapp' => (clone $allBase)->where(fn ($q) => $q->where('channel', 'whatsapp')->orWhereNull('channel'))->count(),
            'instagram' => (clone $allBase)->where('channel', 'instagram')->count(),
            'messenger' => (clone $allBase)->where('channel', 'messenger')->count(),
            'paused' => (clone $allBase)->where('ai_paused', true)->count(),
        ];

        $query = Conversation::with('company:id,name')
            ->withCount('messages')
            ->orderByDesc('last_interaction_at')
            ->orderByDesc('id');

        $companyId = $request->query('company_id');
        if ($companyId && is_numeric($companyId)) {
            $query->where('company_id', (int) $companyId);
        }

        $channel = (string) $request->query('channel', '');
        if ($channel === 'whatsapp') {
            $query->where(fn ($q) => $q->where('channel', 'whatsapp')->orWhereNull('channel'));
        } elseif (in_array($channel, ['instagram', 'messenger'], true)) {
            $query->where('channel', $channel);
        } elseif ($channel === 'paused') {
            $query->where('ai_paused', true);
        }

        $aiPaused = $request->query('ai_paused');
        if ($aiPaused === '1' || $aiPaused === 'true') {
            $query->where('ai_paused', true);
        } elseif ($aiPaused === '0' || $aiPaused === 'false') {
            $query->where('ai_paused', false);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('last_message', 'like', "%{$search}%");
            });
        }

        $items = $query->limit(150)->get()->map(fn (Conversation $c) => [
            'id' => $c->id,
            'company_id' => $c->company_id,
            'company_name' => $c->company?->name ?: '—',
            'channel' => $c->channel ?: 'whatsapp',
            'customer_name' => $c->customer_name ?: preg_replace('/^(ig|fb):/', '', (string) $c->customer_phone),
            'customer_identifier' => (string) preg_replace('/^(ig|fb):/', '', (string) $c->customer_phone),
            'last_message' => $c->last_message,
            'conversation_state' => $c->conversation_state ?: 'browsing',
            'ai_paused' => (bool) $c->ai_paused,
            'messages_count' => (int) $c->messages_count,
            'last_interaction_human' => $c->last_interaction_at?->diffForHumans(),
            'last_interaction_formatted' => $c->last_interaction_at?->format('d/m/Y H:i'),
        ])->all();

        return response()->json([
            'conversations' => $items,
            'counts' => $counts,
            'companies_filter' => Company::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function conversationDetail(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $conv = Conversation::with('company:id,name')->findOrFail($id);
        $messages = $conv->messages()->orderBy('id')->get()->map(fn ($m) => [
            'id' => $m->id,
            'sender' => $m->sender,
            'message' => $m->message,
            'engine' => $m->metadata['engine'] ?? null,
            'created_at_formatted' => $m->created_at?->format('H:i d/m'),
        ])->all();

        return response()->json([
            'conversation' => [
                'id' => $conv->id,
                'company_id' => $conv->company_id,
                'company_name' => $conv->company?->name,
                'channel' => $conv->channel ?: 'whatsapp',
                'customer_name' => $conv->customer_name ?: preg_replace('/^(ig|fb):/', '', (string) $conv->customer_phone),
                'customer_identifier' => (string) preg_replace('/^(ig|fb):/', '', (string) $conv->customer_phone),
                'conversation_state' => $conv->conversation_state ?: 'browsing',
                'ai_paused' => (bool) $conv->ai_paused,
                'summary' => $conv->summary,
                'last_interaction_formatted' => $conv->last_interaction_at?->format('Y-m-d H:i'),
            ],
            'messages' => $messages,
        ]);
    }

    public function toggleConversationPause(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $conv = Conversation::findOrFail($id);
        $newPaused = !$conv->ai_paused;
        $conv->update([
            'ai_paused' => $newPaused,
            'ai_paused_at' => $newPaused ? Carbon::now() : null,
        ]);

        return response()->json([
            'message' => $newPaused ? 'تم إيقاف البوت لهذه المحادثة مؤقتاً' : 'تم إعادة تفعيل الرد الآلي للمحادثة',
            'ai_paused' => $newPaused,
        ]);
    }

    public function resetConversationContext(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $conv = Conversation::findOrFail($id);
        $conv->resetContext();

        return response()->json([
            'message' => 'تم تصفير ذاكرة وسياق المحادثة بنجاح',
            'conversation_state' => 'browsing',
        ]);
    }

    public function deleteConversation(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $conv = Conversation::findOrFail($id);
        $conv->delete();

        return response()->json([
            'message' => 'تم حذف المحادثة بنجاح',
        ]);
    }

    /**
     * Notifications list + unread/read counts.
     */
    public function notifications(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $all = SystemNotification::with('company:id,name')->latest()->take(150)->get();

        $isSystemLog = fn (SystemNotification $n): bool => is_array($n->data) && ($n->data['source'] ?? null) === 'laravel_log';

        $counts = [
            'all' => $all->count(),
            'unread' => $all->where('is_read', false)->count(),
            'read' => $all->where('is_read', true)->count(),
            'system_logs' => $all->filter($isSystemLog)->count(),
        ];

        $filter = (string) $request->query('filter', 'all');
        $filtered = $all->filter(function (SystemNotification $n) use ($filter, $isSystemLog) {
            if ($filter === 'unread') {
                return !$n->is_read;
            }
            if ($filter === 'read') {
                return (bool) $n->is_read;
            }
            if ($filter === 'system_logs') {
                return $isSystemLog($n);
            }

            return true;
        })->values();

        return response()->json([
            'notifications' => $filtered->map(fn (SystemNotification $n) => [
                'id' => $n->id,
                'company_id' => $n->company_id,
                'company_name' => $n->company?->name,
                'title' => $n->title,
                'message' => $n->message,
                'type' => $n->type ?: 'info',
                'is_read' => (bool) $n->is_read,
                'is_system_log' => $isSystemLog($n),
                'data' => $n->data,
                'created_at_human' => $n->created_at?->diffForHumans(),
                'created_at_formatted' => $n->created_at?->format('d/m/Y H:i'),
            ])->all(),
            'counts' => $counts,
            'companies' => Company::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function createNotification(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $validated = $request->validate([
            'company_id' => 'nullable|exists:companies,id',
            'title' => 'required|string|max:200',
            'message' => 'required|string|max:1000',
            'type' => 'required|in:info,success,warning,danger',
        ]);

        $notif = SystemNotification::create([
            'company_id' => $validated['company_id'] ?? null,
            'title' => trim($validated['title']),
            'message' => trim($validated['message']),
            'type' => $validated['type'],
            'is_read' => false,
        ]);

        return response()->json([
            'message' => 'تم إنشاء التنبيه بنجاح',
            'notification' => $notif,
        ], 201);
    }

    /**
     * Mark notification as read.
     */
    public function markNotificationRead(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $notif = SystemNotification::findOrFail($id);
        $notif->update(['is_read' => true]);

        return response()->json(['message' => 'تم تحديد الإشعار كمقروء']);
    }

    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        SystemNotification::where('is_read', false)->update(['is_read' => true]);

        return response()->json(['message' => 'تم تحديد جميع الإشعارات كمقروءة']);
    }

    public function deleteNotification(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $notif = SystemNotification::findOrFail($id);
        $notif->delete();

        return response()->json(['message' => 'تم حذف الإشعار بنجاح']);
    }

    /**
     * View parsed Laravel log entries for the Super Admin dashboard.
     */
    public function logs(Request $request, SystemLogService $logService): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $file = $request->query('file');
        $level = (string) $request->query('level', 'all');
        $search = (string) $request->query('search', '');
        $limit = (int) $request->query('limit', 100);
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $timeFrom = $request->query('time_from');
        $timeTo = $request->query('time_to');

        try {
            $payload = $logService->read(
                is_string($file) && trim($file) !== '' ? trim($file) : null,
                $level,
                $search,
                $limit,
                2097152,
                is_string($dateFrom) ? $dateFrom : null,
                is_string($dateTo) ? $dateTo : null,
                is_string($timeFrom) ? $timeFrom : null,
                is_string($timeTo) ? $timeTo : null
            );

            return response()->json($payload);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Truncate the selected Laravel log file.
     */
    public function clearLogs(Request $request, SystemLogService $logService): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $file = $request->query('file', $request->input('file'));

        try {
            $result = $logService->clear(
                is_string($file) && trim($file) !== '' ? trim($file) : null
            );

            if (!$result['existed']) {
                return response()->json([
                    'message' => 'ملف السجل غير موجود حالياً',
                    'file' => $result['file'],
                ]);
            }

            if (!$result['cleared']) {
                return response()->json([
                    'message' => 'تعذر تفريغ ملف السجل، تحقق من صلاحيات الكتابة على الخادم',
                    'file' => $result['file'],
                ], 500);
            }

            return response()->json([
                'message' => "تم تفريغ ملف السجل ({$result['file']}) بنجاح",
                'file' => $result['file'],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Global AI simulator send message for any company.
     */
    public function simulatorSend(Request $request, AiChatService $aiService): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $validated = $request->validate([
            'company_id' => 'required|integer|exists:companies,id',
            'message' => 'required|string|max:2000',
            'customer_phone' => 'nullable|string|max:60',
        ]);

        $company = Company::findOrFail((int) $validated['company_id']);
        $phone = trim((string) ($validated['customer_phone'] ?? '')) ?: '96777000999';

        $res = $aiService->handleCustomerMessage(
            $company,
            $phone,
            trim($validated['message']),
            'whatsapp',
            'محاكي السوبر أدمن'
        );

        return response()->json([
            'status' => $res['status'] ?? 'success',
            'reply' => $res['reply'] ?? '',
            'engine' => $res['engine'] ?? null,
            'conversation_state' => $res['conversation_state'] ?? null,
        ]);
    }

    /**
     * Reset global AI simulator conversation for a selected company.
     */
    public function simulatorReset(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $validated = $request->validate([
            'company_id' => 'required|integer|exists:companies,id',
            'customer_phone' => 'nullable|string|max:60',
        ]);

        $company = Company::findOrFail((int) $validated['company_id']);
        $phone = trim((string) ($validated['customer_phone'] ?? '')) ?: '96777000999';

        $conv = Conversation::where('company_id', $company->id)
            ->where('customer_phone', $phone)
            ->first();

        if ($conv) {
            $conv->messages()->delete();
            $conv->resetContext();
            $conv->update([
                'last_message' => null,
                'last_interaction_at' => null,
            ]);
        }

        $greeting = $company->settings['greeting_message']
            ?? "مرحباً بك في {$company->name}! كيف يمكنني مساعدتك اليوم؟";

        return response()->json([
            'message' => 'تم تصفير محادثة المحاكي',
            'greeting' => $greeting,
        ]);
    }

    public function featureCatalog(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $companies = Company::select('id', 'name', 'status', 'industry_type', 'enabled_channels', 'enabled_modules')
            ->orderBy('name')
            ->get();
        $pendingRequests = FeatureRequest::where('status', 'pending')->get();

        $channels = [];
        foreach (FeatureCatalog::channels() as $key => $meta) {
            $enabledCompanies = $companies
                ->filter(fn (Company $c) => in_array($key, $c->getEffectiveChannels(), true))
                ->map(fn (Company $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'status' => $c->status,
                ])
                ->values()
                ->all();

            $channels[] = array_merge($meta, [
                'enabled_companies' => $enabledCompanies,
                'enabled_companies_count' => count($enabledCompanies),
                'pending_requests_count' => $pendingRequests
                    ->where('feature_type', 'channel')
                    ->where('feature_key', $key)
                    ->count(),
            ]);
        }

        $modules = [];
        foreach (FeatureCatalog::modules() as $key => $meta) {
            $enabledCompanies = $companies
                ->filter(fn (Company $c) => in_array($key, $c->getEffectiveModules(), true))
                ->map(fn (Company $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'status' => $c->status,
                ])
                ->values()
                ->all();

            $modules[] = array_merge($meta, [
                'enabled_companies' => $enabledCompanies,
                'enabled_companies_count' => count($enabledCompanies),
                'pending_requests_count' => $pendingRequests
                    ->where('feature_type', 'module')
                    ->where('feature_key', $key)
                    ->count(),
            ]);
        }

        $industries = [];
        foreach (FeatureCatalog::industries() as $key => $meta) {
            $industryCompanies = $companies
                ->filter(fn (Company $c) => ($c->industry_type ?: 'custom') === $key)
                ->map(fn (Company $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'status' => $c->status,
                ])
                ->values()
                ->all();

            $industries[] = array_merge($meta, [
                'companies' => $industryCompanies,
                'companies_count' => count($industryCompanies),
            ]);
        }

        return response()->json([
            'channels' => $channels,
            'modules' => $modules,
            'industries' => $industries,
            'summary' => [
                'total_companies' => $companies->count(),
                'total_channels' => count($channels),
                'total_modules' => count($modules),
                'total_industries' => count($industries),
                'pending_requests' => $pendingRequests->count(),
            ],
        ]);
    }

    public function updateCompanyFeatures(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $company = Company::findOrFail($id);

        $validated = $request->validate([
            'industry_type' => ['required', 'string', Rule::in(FeatureCatalog::validIndustryKeys())],
            'enabled_channels' => 'present|array',
            'enabled_channels.*' => ['string', Rule::in(FeatureCatalog::validChannelKeys())],
            'enabled_modules' => 'present|array',
            'enabled_modules.*' => ['string', Rule::in(FeatureCatalog::validModuleKeys())],
        ]);

        $company->update([
            'industry_type' => $validated['industry_type'],
            'enabled_channels' => array_values(array_unique($validated['enabled_channels'])),
            'enabled_modules' => array_values(array_unique($validated['enabled_modules'])),
        ]);

        $fresh = Company::withCount(['documents', 'conversations'])
            ->with(['users' => fn ($q) => $q->where('role', 'company_admin')])
            ->findOrFail($company->id);

        return response()->json([
            'message' => 'تم تحديث مجال وصلاحيات المنشأة بنجاح',
            'company' => $this->formatCompanyRow($fresh, true),
        ]);
    }

    public function featureRequests(Request $request): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $all = FeatureRequest::with(['company:id,name', 'requester:id,name,email'])
            ->latest('id')
            ->get();

        $counts = [
            'all' => $all->count(),
            'pending' => $all->where('status', 'pending')->count(),
            'approved' => $all->where('status', 'approved')->count(),
            'rejected' => $all->where('status', 'rejected')->count(),
        ];

        $status = (string) $request->query('status', 'all');
        $filtered = $all->filter(function (FeatureRequest $r) use ($status) {
            if ($status !== '' && $status !== 'all' && $r->status !== $status) {
                return false;
            }

            return true;
        })->values();

        $channelsMap = FeatureCatalog::channels();
        $modulesMap = FeatureCatalog::modules();

        return response()->json([
            'requests' => $filtered->map(function (FeatureRequest $r) use ($channelsMap, $modulesMap) {
                $meta = $r->feature_type === 'channel'
                    ? ($channelsMap[$r->feature_key] ?? ['label' => $r->feature_key])
                    : ($modulesMap[$r->feature_key] ?? ['label' => $r->feature_key]);

                return [
                    'id' => $r->id,
                    'company_id' => $r->company_id,
                    'company_name' => $r->company?->name,
                    'requester_name' => $r->requester?->name,
                    'requester_email' => $r->requester?->email,
                    'feature_type' => $r->feature_type,
                    'feature_key' => $r->feature_key,
                    'feature_label' => $meta['label'],
                    'status' => $r->status,
                    'note' => $r->note,
                    'admin_note' => $r->admin_note,
                    'created_at_human' => $r->created_at?->diffForHumans(),
                    'created_at_formatted' => $r->created_at?->format('Y-m-d H:i'),
                ];
            })->all(),
            'counts' => $counts,
        ]);
    }

    public function approveFeatureRequest(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $featReq = FeatureRequest::with('company')->findOrFail($id);
        $company = $featReq->company;

        if ($company) {
            $company->enableFeature($featReq->feature_type, $featReq->feature_key);
        }

        $featReq->update([
            'status' => 'approved',
            'admin_note' => trim((string) $request->input('admin_note', '')) ?: $featReq->admin_note,
            'reviewed_at' => Carbon::now(),
        ]);

        if ($company) {
            $meta = $featReq->feature_type === 'channel'
                ? (FeatureCatalog::channels()[$featReq->feature_key] ?? ['label' => $featReq->feature_key])
                : (FeatureCatalog::modules()[$featReq->feature_key] ?? ['label' => $featReq->feature_key]);

            SystemNotification::create([
                'company_id' => $company->id,
                'title' => "تم تفعيل ميزة: {$meta['label']}",
                'message' => "تمت الموافقة وتفعيل «{$meta['label']}» لمنشأة ({$company->name}).",
                'type' => 'success',
                'is_read' => true,
            ]);
        }

        return response()->json([
            'message' => 'تم اعتماد الطلب وتفعيل الميزة للمنشأة فوراً',
            'request' => $featReq->fresh(),
        ]);
    }

    public function rejectFeatureRequest(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $featReq = FeatureRequest::findOrFail($id);

        $featReq->update([
            'status' => 'rejected',
            'admin_note' => trim((string) $request->input('admin_note', '')) ?: 'تم رفض الطلب من الإدارة',
            'reviewed_at' => Carbon::now(),
        ]);

        return response()->json([
            'message' => 'تم رفض الطلب',
            'request' => $featReq->fresh(),
        ]);
    }

    /**
     * Send a direct onboarding/support email from Super Admin to a company's contact email.
     */
    public function sendCompanyEmail(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $company = Company::with(['users' => fn ($q) => $q->where('role', 'company_admin')])->findOrFail($id);

        $validated = $request->validate([
            'subject' => 'required|string|max:200',
            'message' => 'required|string|max:3000',
            'email' => 'nullable|email|max:150',
        ]);

        $adminUser = $company->users->first();
        $targetEmail = trim((string) ($validated['email'] ?? ($adminUser?->email ?: $company->email ?: '')));

        if ($targetEmail === '') {
            return response()->json([
                'message' => 'لا يوجد بريد إلكتروني مسجل لهذه المنشأة',
            ], 422);
        }

        $loginUrl = rtrim((string) config('app.url', 'https://smartora.orderssoft.com'), '/') . '/login';

        try {
            Mail::to($targetEmail)->send(new CompanyApprovedMail(
                $company,
                $adminUser,
                $loginUrl,
                trim($validated['subject']),
                trim($validated['message'])
            ));

            return response()->json([
                'message' => "تم إرسال البريد الإلكتروني إلى ({$targetEmail}) بنجاح",
                'recipient' => $targetEmail,
            ]);
        } catch (\Throwable $e) {
            Log::error("Super Admin sendCompanyEmail failed for company {$company->id}: " . $e->getMessage());

            return response()->json([
                'message' => 'تعذر إرسال البريد عبر خادم SMTP حالياً. تأكد من إعدادات البريد أو استخدم خيار تطبيق البريد المباشر.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
