<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\Complaint;
use App\Models\CustomerFeedback;
use App\Models\FeatureRequest;
use App\Models\Lead;
use App\Models\Order;
use App\Models\SystemNotification;
use App\Services\AutomationService;
use App\Services\CatalogImportService;
use App\Services\ChannelMessageService;
use App\Services\InstagramPublishingService;
use App\Support\CatalogCustomization;
use App\Support\CatalogSettings;
use App\Support\ComplaintSettings;
use App\Support\OrderSettings;
use App\Support\FeatureCatalog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CompanyModulesController extends Controller
{
    protected function resolveCompany(Request $request): ?Company
    {
        $user = $request->user();
        if (!$user) {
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
     * Return full feature catalog, active company permissions, and feature request history.
     */
    public function features(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }

        $requests = FeatureRequest::where('company_id', $company->id)
            ->latest('id')
            ->get()
            ->map(fn (FeatureRequest $r) => [
                'id' => $r->id,
                'feature_type' => $r->feature_type,
                'feature_key' => $r->feature_key,
                'status' => $r->status,
                'note' => $r->note,
                'admin_note' => $r->admin_note,
                'created_at_formatted' => $r->created_at?->format('Y-m-d H:i'),
                'reviewed_at_formatted' => $r->reviewed_at?->format('Y-m-d H:i'),
            ])
            ->all();

        return response()->json([
            'catalog' => FeatureCatalog::toArray(),
            'industry_type' => $company->industry_type ?: 'custom',
            'enabled_channels' => $company->getEffectiveChannels(),
            'enabled_modules' => $company->getEffectiveModules(),
            'requests' => $requests,
        ]);
    }

    /**
     * Request activation of a locked channel or module from the Super Admin.
     */
    public function requestFeature(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }

        $validated = $request->validate([
            'feature_type' => 'required|in:channel,module',
            'feature_key' => 'required|string|max:60',
            'note' => 'nullable|string|max:1000',
        ]);

        $type = $validated['feature_type'];
        $key = $validated['feature_key'];

        $validKeys = $type === 'channel'
            ? FeatureCatalog::validChannelKeys()
            : FeatureCatalog::validModuleKeys();

        if (!in_array($key, $validKeys, true)) {
            return response()->json(['message' => 'الميزة المطلوبة غير صالحة'], 422);
        }

        $alreadyEnabled = $type === 'channel'
            ? $company->hasChannel($key)
            : $company->hasModule($key);

        if ($alreadyEnabled) {
            return response()->json(['message' => 'هذه الميزة مفعّلة بالفعل لمنشأتك'], 422);
        }

        $pendingExists = FeatureRequest::where('company_id', $company->id)
            ->where('feature_type', $type)
            ->where('feature_key', $key)
            ->where('status', 'pending')
            ->exists();

        if ($pendingExists) {
            return response()->json(['message' => 'يوجد طلب قيد المراجعة لهذه الميزة بالفعل'], 422);
        }

        $meta = $type === 'channel'
            ? (FeatureCatalog::channels()[$key] ?? ['label' => $key])
            : (FeatureCatalog::modules()[$key] ?? ['label' => $key]);

        $featureRequest = FeatureRequest::create([
            'company_id' => $company->id,
            'requested_by' => $request->user()?->id,
            'feature_type' => $type,
            'feature_key' => $key,
            'status' => 'pending',
            'note' => !empty($validated['note']) ? trim((string) $validated['note']) : null,
        ]);

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => "طلب تفعيل ميزة: {$meta['label']}",
            'message' => "طلبت منشأة ({$company->name}) تفعيل ميزة «{$meta['label']}»."
                . ($featureRequest->note ? " ملاحظة: {$featureRequest->note}" : ''),
            'type' => 'info',
            'is_read' => false,
        ]);

        return response()->json([
            'message' => 'تم إرسال طلب تفعيل الميزة للإدارة بنجاح، وسيتم مراجعته وتفعيله قريباً.',
            'request' => $featureRequest,
        ], 201);
    }

    // ==================== ORDERS MODULE ====================

    public function orders(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'orders')) {
            return $resp;
        }

        $all = Order::where('company_id', $company->id)->latest('id')->get();

        $counts = [
            'all' => $all->count(),
            'new' => $all->where('status', 'new')->count(),
            'processing' => $all->where('status', 'processing')->count(),
            'ready' => $all->where('status', 'ready')->count(),
            'shipped' => $all->where('status', 'shipped')->count(),
            'completed' => $all->where('status', 'completed')->count(),
            'rejected' => $all->where('status', 'rejected')->count(),
            'cancelled' => $all->where('status', 'cancelled')->count(),
        ];

        $status = (string) $request->query('status', 'all');
        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $filtered = $all->filter(function (Order $o) use ($status, $search) {
            if ($status !== '' && $status !== 'all' && $o->status !== $status) {
                return false;
            }
            if ($search !== '') {
                $hay = mb_strtolower("{$o->order_code} {$o->customer_name} {$o->customer_phone} {$o->items_summary} {$o->delivery_address}");
                if (!str_contains($hay, $search)) {
                    return false;
                }
            }

            return true;
        })->values();

        return response()->json([
            'orders' => $filtered->map(fn (Order $o) => [
                'id' => $o->id,
                'order_code' => $o->order_code,
                'channel' => $o->channel ?: 'whatsapp',
                'source' => $o->source ?: ($o->channel ?: 'whatsapp'),
                'customer_name' => $o->customer_name ?: 'عميل',
                'customer_phone' => $o->customer_phone,
                'items_summary' => $o->items_summary,
                'line_items' => $o->line_items ?? [],
                'quantity' => $o->quantity,
                'variant_choice' => $o->variant_choice,
                'delivery_address' => $o->delivery_address,
                'payment_method' => $o->payment_method,
                'estimated_total' => $o->estimated_total,
                'notes' => $o->notes,
                'custom_fields' => $o->custom_fields ?? [],
                'admin_notes' => $o->admin_notes,
                'status' => $o->status,
                'status_label' => $o->statusLabelArabic(),
                'created_at_formatted' => $o->created_at?->format('Y-m-d H:i'),
                'created_at_human' => $o->created_at?->diffForHumans(),
            ])->all(),
            'counts' => $counts,
            'settings' => OrderSettings::forCompany($company),
        ]);
    }

    public function orderSettings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'orders')) {
            return $resp;
        }

        return response()->json(OrderSettings::forCompany($company));
    }

    public function updateOrderSettings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'orders')) {
            return $resp;
        }

        $validated = $request->validate([
            'fields' => 'required|array|min:1|max:12',
            'fields.*.key' => 'nullable|string|max:60',
            'fields.*.label' => 'required|string|max:100',
            'fields.*.required' => 'nullable|boolean',
            'fields.*.prompt' => 'nullable|string|max:250',
            'collection_mode' => 'nullable|in:all_at_once,step_by_step',
            'welcome_message' => 'nullable|string|max:500',
        ]);

        $sanitizedFields = OrderSettings::sanitizeFields($validated['fields']);
        $settings = is_array($company->settings) ? $company->settings : [];
        $settings['order_fields'] = $sanitizedFields;
        $settings['order_collection_mode'] = $validated['collection_mode'] ?? ($settings['order_collection_mode'] ?? 'step_by_step');
        $settings['order_welcome_message'] = trim((string) ($validated['welcome_message'] ?? ''));

        $company->update(['settings' => $settings]);

        return response()->json([
            'message' => 'تم حفظ إعدادات نموذج الطلبات بنجاح',
            'settings' => OrderSettings::forCompany($company->fresh()),
        ]);
    }

    public function createOrder(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'orders')) {
            return $resp;
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|max:120',
            'customer_phone' => 'required|string|max:60',
            'items_summary' => 'required|string|max:2000',
            'delivery_address' => 'nullable|string|max:1000',
            'estimated_total' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $order = Order::create([
            'company_id' => $company->id,
            'order_code' => Order::generateCode($company->id),
            'channel' => 'whatsapp',
            'customer_name' => trim($validated['customer_name']),
            'customer_phone' => trim($validated['customer_phone']),
            'items_summary' => trim($validated['items_summary']),
            'delivery_address' => !empty($validated['delivery_address']) ? trim($validated['delivery_address']) : null,
            'estimated_total' => $validated['estimated_total'] ?? null,
            'notes' => !empty($validated['notes']) ? trim($validated['notes']) : null,
            'status' => 'new',
        ]);

        return response()->json([
            'message' => "تم تسجيل الطلب ({$order->order_code}) بنجاح",
            'order' => $order,
        ], 201);
    }

    public function updateOrderStatus(Request $request, int $id, ChannelMessageService $channelMsg): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'orders')) {
            return $resp;
        }

        $order = Order::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|in:new,processing,ready,shipped,completed,rejected,cancelled',
            'admin_notes' => 'nullable|string|max:1000',
            'notify_customer' => 'nullable|boolean',
        ]);

        $adminNotes = array_key_exists('admin_notes', $validated)
            ? (trim((string) ($validated['admin_notes'] ?? '')) ?: null)
            : $order->admin_notes;

        if ($validated['status'] === 'rejected' && empty($adminNotes)) {
            return response()->json(['message' => 'يرجى كتابة سبب الرفض ليصل للعميل'], 422);
        }

        $order->update([
            'status' => $validated['status'],
            'admin_notes' => $adminNotes,
        ]);

        $delivered = false;
        if (($validated['notify_customer'] ?? true) && $order->customer_phone) {
            $freshOrder = $order->fresh();
            $statusLabel = $freshOrder->statusLabelArabic();
            if ($validated['status'] === 'rejected') {
                $msg = "❌ **نعتذر، تم رفض طلبك ({$order->order_code}) لدى {$company->name}**\n"
                    . "• السبب: {$freshOrder->admin_notes}";
            } else {
                $msg = "📦 **تحديث حالة طلبك ({$order->order_code}) لدى {$company->name}:**\n"
                    . "• الحالة الجديدة: **{$statusLabel}**"
                    . ($freshOrder->admin_notes ? "\n• ملاحظة: {$freshOrder->admin_notes}" : '');
            }
            $delivered = $channelMsg->sendToCustomer(
                $company,
                $order->customer_phone,
                $msg,
                $order->channel ?: 'whatsapp',
                $order->conversation
            );
        }

        $feedbackSent = false;
        if (
            $validated['status'] === 'completed'
            && $company->hasModule('feedback')
            && (bool) ($company->settings['feedback_auto_send_on_complete'] ?? true)
            && $order->customer_phone
        ) {
            $fb = app(AutomationService::class)->sendFeedbackRequest(
                $company,
                $order->customer_phone,
                $order->customer_name,
                $order->channel ?: 'whatsapp',
                'order',
                $order->id,
                $order->order_code,
                $order->conversation
            );
            $feedbackSent = $fb !== null;
        }

        return response()->json([
            'message' => 'تم تحديث حالة الطلب بنجاح',
            'delivered' => $delivered,
            'feedback_sent' => $feedbackSent,
            'order' => $order->fresh(),
        ]);
    }

    public function deleteOrder(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'orders')) {
            return $resp;
        }

        $order = Order::where('company_id', $company->id)->findOrFail($id);
        $order->delete();

        return response()->json(['message' => 'تم حذف الطلب بنجاح']);
    }

    // ==================== COMPLAINTS MODULE ====================

    public function complaints(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'complaints')) {
            return $resp;
        }

        $all = Complaint::where('company_id', $company->id)->latest('id')->get();

        $counts = [
            'all' => $all->count(),
            'open' => $all->where('status', 'open')->count(),
            'in_progress' => $all->where('status', 'in_progress')->count(),
            'resolved' => $all->where('status', 'resolved')->count(),
            'closed' => $all->where('status', 'closed')->count(),
        ];

        $status = (string) $request->query('status', 'all');
        $priority = (string) $request->query('priority', '');
        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $filtered = $all->filter(function (Complaint $c) use ($status, $priority, $search) {
            if ($status !== '' && $status !== 'all' && $c->status !== $status) {
                return false;
            }
            if ($priority !== '' && $c->priority !== $priority) {
                return false;
            }
            if ($search !== '') {
                $customStr = collect(is_array($c->custom_fields) ? $c->custom_fields : [])
                    ->map(fn ($f) => ($f['label'] ?? '') . ' ' . ($f['value'] ?? ''))
                    ->implode(' ');
                $hay = mb_strtolower("{$c->ticket_code} {$c->customer_name} {$c->customer_phone} {$c->subject} {$c->details} {$customStr}");
                if (!str_contains($hay, $search)) {
                    return false;
                }
            }

            return true;
        })->values();

        return response()->json([
            'complaints' => $filtered->map(fn (Complaint $c) => [
                'id' => $c->id,
                'ticket_code' => $c->ticket_code,
                'channel' => $c->channel ?: 'whatsapp',
                'customer_name' => $c->customer_name ?: 'عميل',
                'customer_phone' => $c->customer_phone,
                'subject' => $c->subject,
                'details' => $c->details,
                'custom_fields' => is_array($c->custom_fields) ? $c->custom_fields : [],
                'priority' => $c->priority ?: 'normal',
                'priority_label' => $c->priorityLabelArabic(),
                'status' => $c->status,
                'status_label' => $c->statusLabelArabic(),
                'resolution_note' => $c->resolution_note,
                'created_at_formatted' => $c->created_at?->format('Y-m-d H:i'),
                'created_at_human' => $c->created_at?->diffForHumans(),
            ])->all(),
            'counts' => $counts,
            'settings' => ComplaintSettings::forCompany($company),
        ]);
    }

    public function complaintSettings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'complaints')) {
            return $resp;
        }

        return response()->json(ComplaintSettings::forCompany($company));
    }

    public function updateComplaintSettings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'complaints')) {
            return $resp;
        }

        $validated = $request->validate([
            'fields' => 'required|array|min:1|max:12',
            'fields.*.key' => 'nullable|string|max:60',
            'fields.*.label' => 'required|string|max:100',
            'fields.*.required' => 'nullable|boolean',
            'fields.*.prompt' => 'nullable|string|max:250',
            'collection_mode' => 'nullable|in:all_at_once,step_by_step',
            'welcome_message' => 'nullable|string|max:500',
        ]);

        $sanitizedFields = ComplaintSettings::sanitizeFields($validated['fields']);
        $settings = is_array($company->settings) ? $company->settings : [];
        $settings['complaint_fields'] = $sanitizedFields;
        $settings['complaint_collection_mode'] = $validated['collection_mode'] ?? ($settings['complaint_collection_mode'] ?? 'all_at_once');
        $settings['complaint_welcome_message'] = trim((string) ($validated['welcome_message'] ?? ''));

        $company->update(['settings' => $settings]);

        return response()->json([
            'message' => 'تم حفظ إعدادات حقول الشكاوى بنجاح',
            'settings' => ComplaintSettings::forCompany($company->fresh()),
        ]);
    }

    public function createComplaint(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'complaints')) {
            return $resp;
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|max:120',
            'customer_phone' => 'required|string|max:60',
            'subject' => 'required|string|max:200',
            'details' => 'required|string|max:3000',
            'priority' => 'nullable|in:normal,urgent',
            'custom_fields' => 'nullable|array',
        ]);

        $customFields = [];
        if (!empty($validated['custom_fields']) && is_array($validated['custom_fields'])) {
            foreach ($validated['custom_fields'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $label = trim((string) ($item['label'] ?? ''));
                $value = trim((string) ($item['value'] ?? ''));
                if ($label !== '' && $value !== '') {
                    $customFields[] = [
                        'key' => trim((string) ($item['key'] ?? '')) ?: \Illuminate\Support\Str::slug($label, '_'),
                        'label' => $label,
                        'value' => $value,
                    ];
                }
            }
        }

        $ticket = Complaint::create([
            'company_id' => $company->id,
            'ticket_code' => Complaint::generateCode($company->id),
            'channel' => 'whatsapp',
            'customer_name' => trim($validated['customer_name']),
            'customer_phone' => trim($validated['customer_phone']),
            'subject' => trim($validated['subject']),
            'details' => trim($validated['details']),
            'custom_fields' => !empty($customFields) ? $customFields : null,
            'priority' => $validated['priority'] ?? 'normal',
            'status' => 'open',
        ]);

        return response()->json([
            'message' => "تم فتح التذكرة ({$ticket->ticket_code}) بنجاح",
            'complaint' => $ticket,
        ], 201);
    }

    public function updateComplaintStatus(Request $request, int $id, ChannelMessageService $channelMsg): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'complaints')) {
            return $resp;
        }

        $ticket = Complaint::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|in:open,in_progress,resolved,closed',
            'priority' => 'nullable|in:normal,urgent',
            'resolution_note' => 'nullable|string|max:2000',
            'notify_customer' => 'nullable|boolean',
        ]);

        $resolvedAt = in_array($validated['status'], ['resolved', 'closed'], true)
            ? ($ticket->resolved_at ?? Carbon::now())
            : null;

        $ticket->update([
            'status' => $validated['status'],
            'priority' => $validated['priority'] ?? $ticket->priority,
            'resolution_note' => array_key_exists('resolution_note', $validated)
                ? (trim((string) ($validated['resolution_note'] ?? '')) ?: null)
                : $ticket->resolution_note,
            'resolved_at' => $resolvedAt,
        ]);

        $delivered = false;
        if (($validated['notify_customer'] ?? true) && $ticket->customer_phone) {
            $statusLabel = $ticket->fresh()->statusLabelArabic();
            $msg = "🎫 **تحديث بخصوص تذكرتك ({$ticket->ticket_code}) في {$company->name}:**\n"
                . "• الحالة: **{$statusLabel}**"
                . ($ticket->resolution_note ? "\n• رد الإدارة: {$ticket->resolution_note}" : '');
            $delivered = $channelMsg->sendToCustomer(
                $company,
                $ticket->customer_phone,
                $msg,
                $ticket->channel ?: 'whatsapp',
                $ticket->conversation
            );
        }

        $feedbackSent = false;
        if (
            $validated['status'] === 'resolved'
            && $company->hasModule('feedback')
            && (bool) ($company->settings['feedback_auto_send_on_complete'] ?? true)
            && $ticket->customer_phone
        ) {
            $fb = app(AutomationService::class)->sendFeedbackRequest(
                $company,
                $ticket->customer_phone,
                $ticket->customer_name,
                $ticket->channel ?: 'whatsapp',
                'complaint',
                $ticket->id,
                $ticket->ticket_code,
                $ticket->conversation
            );
            $feedbackSent = $fb !== null;
        }

        return response()->json([
            'message' => 'تم تحديث حالة التذكرة بنجاح',
            'delivered' => $delivered,
            'feedback_sent' => $feedbackSent,
            'complaint' => $ticket->fresh(),
        ]);
    }

    public function deleteComplaint(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'complaints')) {
            return $resp;
        }

        $ticket = Complaint::where('company_id', $company->id)->findOrFail($id);
        $ticket->delete();

        return response()->json(['message' => 'تم حذف التذكرة بنجاح']);
    }

    // ==================== LEADS MODULE ====================

    public function leads(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'leads')) {
            return $resp;
        }

        $all = Lead::where('company_id', $company->id)->latest('id')->get();

        $counts = [
            'all' => $all->count(),
            'new' => $all->where('status', 'new')->count(),
            'contacted' => $all->where('status', 'contacted')->count(),
            'qualified' => $all->where('status', 'qualified')->count(),
            'won' => $all->where('status', 'won')->count(),
            'lost' => $all->where('status', 'lost')->count(),
        ];

        $status = (string) $request->query('status', 'all');
        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $filtered = $all->filter(function (Lead $l) use ($status, $search) {
            if ($status !== '' && $status !== 'all' && $l->status !== $status) {
                return false;
            }
            if ($search !== '') {
                $hay = mb_strtolower("{$l->lead_code} {$l->customer_name} {$l->customer_phone} {$l->interest} {$l->city}");
                if (!str_contains($hay, $search)) {
                    return false;
                }
            }

            return true;
        })->values();

        return response()->json([
            'leads' => $filtered->map(fn (Lead $l) => [
                'id' => $l->id,
                'lead_code' => $l->lead_code,
                'channel' => $l->channel ?: 'whatsapp',
                'customer_name' => $l->customer_name ?: 'مهتم',
                'customer_phone' => $l->customer_phone,
                'interest' => $l->interest,
                'budget' => $l->budget,
                'city' => $l->city,
                'notes' => $l->notes,
                'status' => $l->status,
                'status_label' => $l->statusLabelArabic(),
                'created_at_formatted' => $l->created_at?->format('Y-m-d H:i'),
                'created_at_human' => $l->created_at?->diffForHumans(),
            ])->all(),
            'counts' => $counts,
        ]);
    }

    public function createLead(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'leads')) {
            return $resp;
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|max:120',
            'customer_phone' => 'required|string|max:60',
            'interest' => 'required|string|max:500',
            'budget' => 'nullable|string|max:120',
            'city' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
            'status' => 'nullable|in:new,contacted,qualified,won,lost',
        ]);

        $lead = Lead::create([
            'company_id' => $company->id,
            'lead_code' => Lead::generateCode($company->id),
            'channel' => 'whatsapp',
            'customer_name' => trim($validated['customer_name']),
            'customer_phone' => trim($validated['customer_phone']),
            'interest' => trim($validated['interest']),
            'budget' => !empty($validated['budget']) ? trim($validated['budget']) : null,
            'city' => !empty($validated['city']) ? trim($validated['city']) : null,
            'notes' => !empty($validated['notes']) ? trim($validated['notes']) : null,
            'status' => $validated['status'] ?? 'new',
        ]);

        return response()->json([
            'message' => "تم تسجيل العميل المحتمل ({$lead->lead_code}) بنجاح",
            'lead' => $lead,
        ], 201);
    }

    public function updateLead(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'leads')) {
            return $resp;
        }

        $lead = Lead::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|in:new,contacted,qualified,won,lost',
            'budget' => 'nullable|string|max:120',
            'city' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
        ]);

        $lead->update([
            'status' => $validated['status'],
            'budget' => array_key_exists('budget', $validated) ? ($validated['budget'] ?: null) : $lead->budget,
            'city' => array_key_exists('city', $validated) ? ($validated['city'] ?: null) : $lead->city,
            'notes' => array_key_exists('notes', $validated) ? ($validated['notes'] ?: null) : $lead->notes,
        ]);

        return response()->json([
            'message' => 'تم تحديث بيانات العميل المحتمل بنجاح',
            'lead' => $lead->fresh(),
        ]);
    }

    public function deleteLead(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'leads')) {
            return $resp;
        }

        $lead = Lead::where('company_id', $company->id)->findOrFail($id);
        $lead->delete();

        return response()->json(['message' => 'تم حذف السجل بنجاح']);
    }

    // ==================== CATALOG MODULE ====================

    public function catalog(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $all = CatalogItem::where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $counts = [
            'all' => $all->count(),
            'available' => $all->where('is_available', true)->count(),
            'unavailable' => $all->where('is_available', false)->count(),
        ];

        $categories = $all->pluck('category')
            ->filter(fn ($c) => is_string($c) && trim($c) !== '')
            ->unique()
            ->values()
            ->all();

        $availFilter = (string) $request->query('availability', 'all');
        $catFilter = trim((string) $request->query('category', ''));
        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $filtered = $all->filter(function (CatalogItem $item) use ($availFilter, $catFilter, $search) {
            if ($availFilter === 'available' && !$item->is_available) {
                return false;
            }
            if ($availFilter === 'unavailable' && $item->is_available) {
                return false;
            }
            if ($catFilter !== '' && (string) $item->category !== $catFilter) {
                return false;
            }
            if ($search !== '') {
                $hay = mb_strtolower("{$item->name} {$item->category} {$item->sku} {$item->description}");
                if (!str_contains($hay, $search)) {
                    return false;
                }
            }

            return true;
        })->values();

        $postsByItem = \App\Models\InstagramPost::where('company_id', $company->id)
            ->whereNotNull('catalog_item_id')
            ->latest('id')
            ->get()
            ->groupBy('catalog_item_id');

        $tz = trim((string) ($company->settings['booking_timezone'] ?? 'Asia/Riyadh')) ?: 'Asia/Riyadh';

        return response()->json([
            'items' => $filtered->map(function (CatalogItem $item) use ($company, $postsByItem, $tz) {
                $arr = $item->toArray();
                $arr['in_stock'] = $item->isInStock();
                $resolvedCust = CatalogCustomization::resolveForItem($company, $item);
                $arr['effective_customization_options'] = $resolvedCust['options'];
                $arr['customization_source'] = $resolvedCust['source'];
                $arr['matched_customization_rules'] = $resolvedCust['matched_rules'];

                $itemPosts = $postsByItem->get($item->id, collect());
                $publishedPost = $itemPosts->firstWhere('status', 'published');
                $scheduledPost = $itemPosts->firstWhere('status', 'scheduled');
                $latestPost = $itemPosts->first();

                if ($publishedPost) {
                    $arr['instagram_publish_status'] = 'published';
                    $arr['instagram_permalink'] = $publishedPost->permalink;
                    $arr['instagram_scheduled_at'] = null;
                } elseif ($scheduledPost) {
                    $arr['instagram_publish_status'] = 'scheduled';
                    $arr['instagram_permalink'] = null;
                    $arr['instagram_scheduled_at'] = $scheduledPost->scheduled_at?->copy()->setTimezone($tz)->format('Y-m-d H:i');
                } elseif ($latestPost && $latestPost->status === 'failed') {
                    $arr['instagram_publish_status'] = 'failed';
                    $arr['instagram_permalink'] = null;
                    $arr['instagram_scheduled_at'] = null;
                } else {
                    $arr['instagram_publish_status'] = 'not_published';
                    $arr['instagram_permalink'] = null;
                    $arr['instagram_scheduled_at'] = null;
                }

                return $arr;
            })->all(),
            'counts' => $counts,
            'categories' => $categories,
            'settings' => CatalogSettings::forCompany($company),
            'customization_rules' => CatalogCustomization::rulesForCompany($company),
            'customization_presets' => CatalogCustomization::industryPresets(),
        ]);
    }

    public function catalogSettings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        return response()->json(CatalogSettings::forCompany($company));
    }

    public function updateCatalogSettings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $validated = $request->validate([
            'fields' => 'required|array|min:1|max:20',
            'fields.*.key' => 'nullable|string|max:60',
            'fields.*.label' => 'required|string|max:100',
            'fields.*.type' => 'nullable|in:text,number,textarea',
            'fields.*.required' => 'nullable|boolean',
            'fields.*.enabled' => 'nullable|boolean',
            'fields.*.placeholder' => 'nullable|string|max:200',
            'fields.*.aliases' => 'nullable|string|max:300',
            'default_currency' => 'nullable|string|max:20',
        ]);

        $sanitizedFields = CatalogSettings::sanitizeFields($validated['fields']);
        $settings = is_array($company->settings) ? $company->settings : [];
        $settings['catalog_fields'] = $sanitizedFields;
        if (array_key_exists('default_currency', $validated)) {
            $settings['catalog_default_currency'] = trim((string) ($validated['default_currency'] ?? '')) ?: 'ر.س';
        }

        $company->update(['settings' => $settings]);

        return response()->json([
            'message' => 'تم حفظ إعدادات حقول الكتالوج بنجاح!',
            ...CatalogSettings::forCompany($company->fresh()),
        ]);
    }

    public function catalogCustomizations(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $categories = CatalogItem::where('company_id', $company->id)
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->pluck('category')
            ->values()
            ->all();

        return response()->json([
            'rules' => CatalogCustomization::rulesForCompany($company),
            'presets' => CatalogCustomization::industryPresets(),
            'categories' => $categories,
        ]);
    }

    public function updateCatalogCustomizations(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $validated = $request->validate([
            'rules' => 'present|array|max:25',
            'rules.*.id' => 'nullable|string|max:80',
            'rules.*.name' => 'nullable|string|max:120',
            'rules.*.scope' => 'nullable|in:all,category',
            'rules.*.category' => 'nullable|string|max:100',
            'rules.*.enabled' => 'nullable|boolean',
            'rules.*.options' => 'required|array|min:1|max:12',
            'rules.*.options.*.key' => 'nullable|string|max:80',
            'rules.*.options.*.label' => 'required|string|max:120',
            'rules.*.options.*.type' => 'nullable|in:choice,text,boolean,image',
            'rules.*.options.*.required' => 'nullable|boolean',
            'rules.*.options.*.prompt' => 'nullable|string|max:240',
            'rules.*.options.*.placeholder' => 'nullable|string|max:160',
            'rules.*.options.*.price_delta' => 'nullable|numeric|min:0|max:100000',
            'rules.*.options.*.choices' => 'nullable|array|max:20',
            'rules.*.options.*.choices.*.label' => 'nullable|string|max:80',
            'rules.*.options.*.choices.*.price_delta' => 'nullable|numeric|min:0|max:100000',
        ]);

        $sanitizedRules = CatalogCustomization::sanitizeRules($validated['rules']);
        $settings = is_array($company->settings) ? $company->settings : [];
        $settings['catalog_customization_rules'] = $sanitizedRules;
        $company->update(['settings' => $settings]);

        return response()->json([
            'message' => 'تم حفظ قواعد وخيارات التخصيص بنجاح!',
            'rules' => $sanitizedRules,
            'presets' => CatalogCustomization::industryPresets(),
        ]);
    }

    public function previewCatalogImport(Request $request, CatalogImportService $importer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $request->validate([
            'file' => 'required|file|max:10240',
        ]);

        $file = $request->file('file');
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $allowed = ['pdf', 'xlsx', 'xls', 'csv', 'docx', 'doc', 'txt'];
        if (!in_array($ext, $allowed, true)) {
            return response()->json([
                'message' => 'صيغة الملف غير مدعومة. الصيغ المدعومة: PDF, Excel (xlsx/xls/csv), Word (docx/doc), TXT.',
            ], 422);
        }

        try {
            $result = $importer->extractFromFile($company, $file->getRealPath(), $ext);

            return response()->json([
                'file_name' => $file->getClientOriginalName(),
                'extension' => $ext,
                'items' => $result['items'],
                'count' => count($result['items']),
                'mode' => $result['mode'],
                'warnings' => $result['warnings'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'تعذر قراءة الملف: ' . $e->getMessage(),
            ], 422);
        }
    }

    public function confirmCatalogImport(Request $request, CatalogImportService $importer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $cfg = CatalogSettings::forCompany($company);
        $enabledFields = array_values(array_filter($cfg['fields'], fn (array $f) => !empty($f['enabled'])));
        $defaultCurrency = $cfg['default_currency'];

        $replaceExisting = $request->boolean('replace_existing', false);
        $rawItems = [];

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $ext = strtolower((string) $file->getClientOriginalExtension());
            $allowed = ['pdf', 'xlsx', 'xls', 'csv', 'docx', 'doc', 'txt'];
            if (!in_array($ext, $allowed, true)) {
                return response()->json([
                    'message' => 'صيغة الملف غير مدعومة. الصيغ المدعومة: PDF, Excel (xlsx/xls/csv), Word (docx/doc), TXT.',
                ], 422);
            }
            $extracted = $importer->extractFromFile($company, $file->getRealPath(), $ext);
            $rawItems = $extracted['items'];
        } else {
            $validated = $request->validate([
                'items' => 'required|array|min:1|max:500',
                'replace_existing' => 'nullable|boolean',
            ]);
            $rawItems = $validated['items'];
        }

        $normalizedList = [];
        foreach ($rawItems as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $norm = $importer->normalizeItem($raw, $enabledFields, $defaultCurrency);
            if ($norm !== null) {
                $normalizedList[] = $norm;
            }
        }

        if (empty($normalizedList)) {
            return response()->json([
                'message' => 'لم يتم العثور على أصناف صالحة للاستيراد.',
            ], 422);
        }

        if ($replaceExisting) {
            CatalogItem::where('company_id', $company->id)->delete();
        }

        $nextOrder = (int) (CatalogItem::where('company_id', $company->id)->max('sort_order') ?? 0) + 1;
        $created = [];
        foreach ($normalizedList as $row) {
            $created[] = CatalogItem::create([
                'company_id' => $company->id,
                'name' => $row['name'],
                'category' => $row['category'],
                'sku' => $row['sku'],
                'price' => $row['price'],
                'currency' => $row['currency'],
                'description' => $row['description'],
                'extra_fields' => !empty($row['extra_fields']) ? $row['extra_fields'] : null,
                'is_available' => $row['is_available'],
                'sort_order' => $nextOrder++,
            ]);
        }

        return response()->json([
            'message' => 'تم استيراد ' . count($created) . ' صنف إلى الكتالوج بنجاح!',
            'imported_count' => count($created),
            'items' => $created,
        ], 201);
    }

    public function createCatalogItem(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $cfg = CatalogSettings::forCompany($company);
        $validated = $request->validate([
            'name' => 'required|string|max:180',
            'category' => 'nullable|string|max:100',
            'sku' => 'nullable|string|max:60',
            'price' => 'required|numeric|min:0',
            'currency' => 'nullable|string|max:20',
            'description' => 'nullable|string|max:1000',
            'image_url' => 'nullable|string|max:1000',
            'gallery_urls' => 'nullable|array|max:10',
            'gallery_urls.*' => 'nullable|string|max:1000',
            'stock_quantity' => 'nullable|integer|min:0|max:1000000',
            'variants' => 'nullable|array',
            'customization_options' => 'nullable|array|max:12',
            'extra_fields' => 'nullable|array',
            'is_available' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $extraIn = is_array($validated['extra_fields'] ?? null) ? $validated['extra_fields'] : [];
        $extraClean = [];
        foreach (CatalogSettings::customFields($company) as $cf) {
            $val = trim((string) ($extraIn[$cf['key']] ?? ''));
            if (!empty($cf['required']) && $val === '') {
                return response()->json([
                    'message' => "الحقل «{$cf['label']}» مطلوب حسب إعدادات الكتالوج.",
                ], 422);
            }
            if ($val !== '') {
                $extraClean[$cf['key']] = mb_substr($val, 0, 500);
            }
        }

        $gallery = array_values(array_filter(array_map('trim', (array) ($validated['gallery_urls'] ?? []))));
        $stockQty = array_key_exists('stock_quantity', $validated) && $validated['stock_quantity'] !== null
            ? (int) $validated['stock_quantity']
            : null;
        $isAvail = array_key_exists('is_available', $validated) ? (bool) $validated['is_available'] : true;
        if ($stockQty !== null && $stockQty === 0) {
            $isAvail = false;
        }

        $item = CatalogItem::create([
            'company_id' => $company->id,
            'name' => trim($validated['name']),
            'category' => !empty($validated['category']) ? trim($validated['category']) : null,
            'sku' => !empty($validated['sku']) ? trim($validated['sku']) : null,
            'price' => (float) $validated['price'],
            'currency' => !empty($validated['currency']) ? trim($validated['currency']) : $cfg['default_currency'],
            'description' => !empty($validated['description']) ? trim($validated['description']) : null,
            'image_url' => !empty($validated['image_url']) ? trim($validated['image_url']) : null,
            'gallery_urls' => !empty($gallery) ? $gallery : null,
            'stock_quantity' => $stockQty,
            'variants' => $this->sanitizeCatalogVariants($validated['variants'] ?? null),
            'customization_options' => ($cleanCust = CatalogCustomization::sanitizeOptions($validated['customization_options'] ?? [])) ? $cleanCust : null,
            'extra_fields' => !empty($extraClean) ? $extraClean : null,
            'is_available' => $isAvail,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        return response()->json([
            'message' => 'تم إضافة الصنف إلى الكتالوج بنجاح',
            'item' => $item,
        ], 201);
    }

    public function updateCatalogItem(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $item = CatalogItem::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:180',
            'category' => 'nullable|string|max:100',
            'sku' => 'nullable|string|max:60',
            'price' => 'sometimes|required|numeric|min:0',
            'currency' => 'nullable|string|max:20',
            'description' => 'nullable|string|max:1000',
            'image_url' => 'nullable|string|max:1000',
            'gallery_urls' => 'nullable|array|max:10',
            'gallery_urls.*' => 'nullable|string|max:1000',
            'stock_quantity' => 'nullable|integer|min:0|max:1000000',
            'variants' => 'nullable|array',
            'customization_options' => 'nullable|array|max:12',
            'extra_fields' => 'nullable|array',
            'is_available' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $extraClean = is_array($item->extra_fields) ? $item->extra_fields : [];
        if (array_key_exists('extra_fields', $validated)) {
            $extraIn = is_array($validated['extra_fields']) ? $validated['extra_fields'] : [];
            $extraClean = [];
            foreach (CatalogSettings::customFields($company) as $cf) {
                $val = trim((string) ($extraIn[$cf['key']] ?? ''));
                if ($val !== '') {
                    $extraClean[$cf['key']] = mb_substr($val, 0, 500);
                }
            }
        }

        $stockQty = array_key_exists('stock_quantity', $validated)
            ? ($validated['stock_quantity'] !== null ? (int) $validated['stock_quantity'] : null)
            : $item->stock_quantity;
        $isAvail = array_key_exists('is_available', $validated) ? (bool) $validated['is_available'] : $item->is_available;
        if ($stockQty !== null && $stockQty === 0) {
            $isAvail = false;
        }

        $gallery = array_key_exists('gallery_urls', $validated)
            ? array_values(array_filter(array_map('trim', (array) ($validated['gallery_urls'] ?? []))))
            : $item->gallery_urls;

        $item->update([
            'name' => isset($validated['name']) ? trim($validated['name']) : $item->name,
            'category' => array_key_exists('category', $validated) ? (trim((string) ($validated['category'] ?? '')) ?: null) : $item->category,
            'sku' => array_key_exists('sku', $validated) ? (trim((string) ($validated['sku'] ?? '')) ?: null) : $item->sku,
            'price' => array_key_exists('price', $validated) ? (float) $validated['price'] : $item->price,
            'currency' => array_key_exists('currency', $validated) ? (trim((string) ($validated['currency'] ?? '')) ?: 'ر.س') : $item->currency,
            'description' => array_key_exists('description', $validated) ? (trim((string) ($validated['description'] ?? '')) ?: null) : $item->description,
            'image_url' => array_key_exists('image_url', $validated) ? (trim((string) ($validated['image_url'] ?? '')) ?: null) : $item->image_url,
            'gallery_urls' => !empty($gallery) ? $gallery : null,
            'stock_quantity' => $stockQty,
            'variants' => array_key_exists('variants', $validated) ? $this->sanitizeCatalogVariants($validated['variants']) : $item->variants,
            'customization_options' => array_key_exists('customization_options', $validated)
                ? (($cleanCust = CatalogCustomization::sanitizeOptions($validated['customization_options'])) ? $cleanCust : null)
                : $item->customization_options,
            'extra_fields' => !empty($extraClean) ? $extraClean : null,
            'is_available' => $isAvail,
            'sort_order' => array_key_exists('sort_order', $validated) ? (int) $validated['sort_order'] : $item->sort_order,
        ]);

        return response()->json([
            'message' => 'تم تحديث الصنف بنجاح',
            'item' => $item->fresh(),
        ]);
    }

    public function uploadCatalogImage(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $item = CatalogItem::where('company_id', $company->id)->findOrFail($id);

        $request->validate([
            'image' => 'required|image|mimes:jpg,jpeg,png,webp,gif|max:8192',
        ]);

        $path = \App\Services\InstagramPublishingService::storeUploadedMediaFile(
            $request->file('image'),
            "catalog/{$company->id}"
        );
        $baseUrl = \App\Services\InstagramPublishingService::resolvePublicBaseUrl($request);
        $url = "{$baseUrl}/api/public-media/{$path}";

        if ($request->boolean('as_gallery')) {
            $gallery = is_array($item->gallery_urls) ? $item->gallery_urls : [];
            $gallery[] = $url;
            $item->update(['gallery_urls' => array_values(array_unique($gallery))]);
        } else {
            $item->update(['image_url' => $url]);
        }

        return response()->json([
            'message' => 'تم رفع صورة المنتج بنجاح',
            'image_url' => $url,
            'item' => $item->fresh(),
        ]);
    }

    public function generateCatalogCaption(Request $request, int $id, InstagramPublishingService $publisher): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $item = CatalogItem::where('company_id', $company->id)->findOrFail($id);

        return response()->json([
            'caption' => $publisher->generateProductCaption($company, $item),
        ]);
    }

    protected function sanitizeCatalogVariants($raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }

        $cleanList = function ($val): array {
            if (is_string($val)) {
                $val = preg_split('/[,،\n]+/u', $val) ?: [];
            }
            return array_values(array_unique(array_filter(array_map('trim', (array) $val))));
        };

        $colors = $cleanList($raw['colors'] ?? []);
        $sizes = $cleanList($raw['sizes'] ?? []);
        if (empty($colors) && empty($sizes)) {
            return null;
        }

        return [
            'colors' => $colors,
            'sizes' => $sizes,
        ];
    }

    public function deleteCatalogItem(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'catalog')) {
            return $resp;
        }

        $item = CatalogItem::where('company_id', $company->id)->findOrFail($id);
        $item->delete();

        return response()->json(['message' => 'تم حذف الصنف بنجاح']);
    }

    // ==================== REMINDERS MODULE ====================

    public function reminders(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'reminders')) {
            return $resp;
        }

        $settings = is_array($company->settings) ? $company->settings : [];
        $upcoming = Appointment::where('company_id', $company->id)
            ->where('status', 'approved')
            ->whereDate('appointment_date', '>=', Carbon::today()->toDateString())
            ->orderBy('appointment_date')
            ->orderBy('queue_number')
            ->limit(25)
            ->get()
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'booking_code' => $a->booking_code,
                'customer_name' => $a->customer_name,
                'customer_phone' => $a->customer_phone,
                'channel' => $a->channel ?: 'whatsapp',
                'appointment_date' => $a->appointment_date?->format('Y-m-d'),
                'appointment_time' => $a->appointment_time,
                'reminder_24h_sent_at' => $a->reminder_24h_sent_at?->format('Y-m-d H:i'),
                'reminder_2h_sent_at' => $a->reminder_2h_sent_at?->format('Y-m-d H:i'),
            ])
            ->all();

        $total24hSent = Appointment::where('company_id', $company->id)->whereNotNull('reminder_24h_sent_at')->count();
        $total2hSent = Appointment::where('company_id', $company->id)->whereNotNull('reminder_2h_sent_at')->count();

        return response()->json([
            'settings' => [
                'reminders_24h_enabled' => (bool) ($settings['reminders_24h_enabled'] ?? true),
                'reminders_2h_enabled' => (bool) ($settings['reminders_2h_enabled'] ?? true),
                'abandoned_followup_enabled' => (bool) ($settings['abandoned_followup_enabled'] ?? false),
                'reminder_template' => (string) ($settings['reminder_template'] ?? ''),
            ],
            'stats' => [
                'upcoming_count' => count($upcoming),
                'sent_24h_count' => $total24hSent,
                'sent_2h_count' => $total2hSent,
            ],
            'upcoming' => $upcoming,
        ]);
    }

    public function updateReminderSettings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'reminders')) {
            return $resp;
        }

        $validated = $request->validate([
            'reminders_24h_enabled' => 'required|boolean',
            'reminders_2h_enabled' => 'required|boolean',
            'abandoned_followup_enabled' => 'required|boolean',
            'reminder_template' => 'nullable|string|max:1000',
        ]);

        $settings = is_array($company->settings) ? $company->settings : [];
        $settings['reminders_24h_enabled'] = (bool) $validated['reminders_24h_enabled'];
        $settings['reminders_2h_enabled'] = (bool) $validated['reminders_2h_enabled'];
        $settings['abandoned_followup_enabled'] = (bool) $validated['abandoned_followup_enabled'];
        $settings['reminder_template'] = trim((string) ($validated['reminder_template'] ?? ''));

        $company->update(['settings' => $settings]);

        return response()->json([
            'message' => 'تم حفظ إعدادات التذكيرات التلقائية بنجاح',
        ]);
    }

    public function runRemindersNow(Request $request, AutomationService $automation): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'reminders')) {
            return $resp;
        }

        $counts = $automation->processDueReminders($company);
        $total = $counts['reminders_24h'] + $counts['reminders_2h'] + $counts['abandoned_followups'];

        return response()->json([
            'message' => $total > 0
                ? "تم فحص وإرسال {$total} تذكير بنجاح"
                : 'تم الفحص بنجاح — لا توجد تذكيرات مستحقة حالياً',
            'counts' => $counts,
        ]);
    }

    // ==================== FEEDBACK & GOOGLE REVIEWS MODULE ====================

    public function feedback(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'feedback')) {
            return $resp;
        }

        $all = CustomerFeedback::where('company_id', $company->id)->latest('id')->get();
        $rated = $all->whereNotNull('rating');

        $counts = [
            'all' => $all->count(),
            'pending' => $all->where('status', 'pending')->count(),
            'submitted' => $all->where('status', 'submitted')->count(),
            'alerted' => $all->where('status', 'alerted')->count(),
            'google_sent' => $all->where('google_review_sent', true)->count(),
            'avg_rating' => $rated->isNotEmpty() ? round((float) $rated->avg('rating'), 1) : 0.0,
        ];

        $statusFilter = (string) $request->query('status', 'all');
        $filtered = $all->filter(function (CustomerFeedback $f) use ($statusFilter) {
            if ($statusFilter !== '' && $statusFilter !== 'all' && $f->status !== $statusFilter) {
                return false;
            }

            return true;
        })->values();

        $settings = is_array($company->settings) ? $company->settings : [];

        return response()->json([
            'settings' => [
                'feedback_auto_send_on_complete' => (bool) ($settings['feedback_auto_send_on_complete'] ?? true),
                'feedback_min_rating_for_google' => (int) ($settings['feedback_min_rating_for_google'] ?? 4),
                'feedback_google_review_url' => (string) ($settings['feedback_google_review_url'] ?? $company->google_maps_url ?? ''),
                'feedback_prompt_template' => (string) ($settings['feedback_prompt_template'] ?? ''),
            ],
            'counts' => $counts,
            'feedbacks' => $filtered->map(fn (CustomerFeedback $f) => [
                'id' => $f->id,
                'customer_name' => $f->customer_name ?: 'عميل',
                'customer_phone' => $f->customer_phone,
                'channel' => $f->channel ?: 'whatsapp',
                'reference_type' => $f->reference_type,
                'reference_code' => $f->reference_code,
                'rating' => $f->rating,
                'comment' => $f->comment,
                'status' => $f->status,
                'status_label' => $f->statusLabelArabic(),
                'google_review_sent' => (bool) $f->google_review_sent,
                'requested_at_formatted' => $f->requested_at?->format('Y-m-d H:i'),
                'submitted_at_formatted' => $f->submitted_at?->format('Y-m-d H:i'),
                'created_at_human' => $f->created_at?->diffForHumans(),
            ])->all(),
        ]);
    }

    public function updateFeedbackSettings(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'feedback')) {
            return $resp;
        }

        $validated = $request->validate([
            'feedback_auto_send_on_complete' => 'required|boolean',
            'feedback_min_rating_for_google' => 'required|integer|min:1|max:5',
            'feedback_google_review_url' => 'nullable|string|max:500',
            'feedback_prompt_template' => 'nullable|string|max:1000',
        ]);

        $settings = is_array($company->settings) ? $company->settings : [];
        $settings['feedback_auto_send_on_complete'] = (bool) $validated['feedback_auto_send_on_complete'];
        $settings['feedback_min_rating_for_google'] = (int) $validated['feedback_min_rating_for_google'];
        $settings['feedback_google_review_url'] = trim((string) ($validated['feedback_google_review_url'] ?? ''));
        $settings['feedback_prompt_template'] = trim((string) ($validated['feedback_prompt_template'] ?? ''));

        $company->update(['settings' => $settings]);

        return response()->json([
            'message' => 'تم حفظ إعدادات التقييم وتوجيه خرائط قوقل بنجاح',
        ]);
    }

    public function sendFeedbackRequest(Request $request, AutomationService $automation): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'feedback')) {
            return $resp;
        }

        $validated = $request->validate([
            'customer_phone' => 'required|string|max:60',
            'customer_name' => 'nullable|string|max:150',
            'channel' => 'nullable|in:whatsapp,instagram,messenger',
            'reference_code' => 'nullable|string|max:60',
        ]);

        $fb = $automation->sendFeedbackRequest(
            $company,
            trim($validated['customer_phone']),
            !empty($validated['customer_name']) ? trim($validated['customer_name']) : null,
            $validated['channel'] ?? 'whatsapp',
            'manual',
            null,
            !empty($validated['reference_code']) ? trim($validated['reference_code']) : null
        );

        return response()->json([
            'message' => 'تم إرسال طلب التقييم إلى العميل بنجاح',
            'feedback' => $fb,
        ], 201);
    }

    public function deleteFeedback(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureModule($company, 'feedback')) {
            return $resp;
        }

        $fb = CustomerFeedback::where('company_id', $company->id)->findOrFail($id);
        $fb->delete();

        return response()->json(['message' => 'تم حذف التقييم بنجاح']);
    }
}
