<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Complaint;
use App\Models\FeatureRequest;
use App\Models\Lead;
use App\Models\Order;
use App\Models\SystemNotification;
use App\Services\ChannelMessageService;
use App\Support\FeatureCatalog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
            'shipped' => $all->where('status', 'shipped')->count(),
            'completed' => $all->where('status', 'completed')->count(),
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
                'customer_name' => $o->customer_name ?: 'عميل',
                'customer_phone' => $o->customer_phone,
                'items_summary' => $o->items_summary,
                'delivery_address' => $o->delivery_address,
                'payment_method' => $o->payment_method,
                'estimated_total' => $o->estimated_total,
                'notes' => $o->notes,
                'admin_notes' => $o->admin_notes,
                'status' => $o->status,
                'status_label' => $o->statusLabelArabic(),
                'created_at_formatted' => $o->created_at?->format('Y-m-d H:i'),
                'created_at_human' => $o->created_at?->diffForHumans(),
            ])->all(),
            'counts' => $counts,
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
            'status' => 'required|in:new,processing,shipped,completed,cancelled',
            'admin_notes' => 'nullable|string|max:1000',
            'notify_customer' => 'nullable|boolean',
        ]);

        $order->update([
            'status' => $validated['status'],
            'admin_notes' => array_key_exists('admin_notes', $validated)
                ? (trim((string) ($validated['admin_notes'] ?? '')) ?: null)
                : $order->admin_notes,
        ]);

        $delivered = false;
        if (($validated['notify_customer'] ?? true) && $order->customer_phone) {
            $statusLabel = $order->fresh()->statusLabelArabic();
            $msg = "📦 **تحديث حالة طلبك ({$order->order_code}) لدى {$company->name}:**\n"
                . "• الحالة الجديدة: **{$statusLabel}**"
                . ($order->admin_notes ? "\n• ملاحظة: {$order->admin_notes}" : '');
            $delivered = $channelMsg->sendToCustomer(
                $company,
                $order->customer_phone,
                $msg,
                $order->channel ?: 'whatsapp',
                $order->conversation
            );
        }

        return response()->json([
            'message' => 'تم تحديث حالة الطلب بنجاح',
            'delivered' => $delivered,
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
                $hay = mb_strtolower("{$c->ticket_code} {$c->customer_name} {$c->customer_phone} {$c->subject} {$c->details}");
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
                'priority' => $c->priority ?: 'normal',
                'priority_label' => $c->priorityLabelArabic(),
                'status' => $c->status,
                'status_label' => $c->statusLabelArabic(),
                'resolution_note' => $c->resolution_note,
                'created_at_formatted' => $c->created_at?->format('Y-m-d H:i'),
                'created_at_human' => $c->created_at?->diffForHumans(),
            ])->all(),
            'counts' => $counts,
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
        ]);

        $ticket = Complaint::create([
            'company_id' => $company->id,
            'ticket_code' => Complaint::generateCode($company->id),
            'channel' => 'whatsapp',
            'customer_name' => trim($validated['customer_name']),
            'customer_phone' => trim($validated['customer_phone']),
            'subject' => trim($validated['subject']),
            'details' => trim($validated['details']),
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

        return response()->json([
            'message' => 'تم تحديث حالة التذكرة بنجاح',
            'delivered' => $delivered,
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
}
