<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LogFixTicket;
use App\Models\SystemNotification;
use App\Services\LogFixBridgeService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminLogFixController extends Controller
{
    protected function ensureSuperAdmin(Request $request): ?JsonResponse
    {
        if (!$request->user()?->isSuperAdmin()) {
            return response()->json([
                'message' => 'غير مصرح لك بالوصول إلى إدارة إصلاح أخطاء النظام',
            ], 403);
        }

        return null;
    }

    protected function formatTicket(LogFixTicket $t, bool $detailed = false): array
    {
        $row = [
            'id' => $t->id,
            'log_fingerprint' => $t->log_fingerprint,
            'log_file' => $t->log_file,
            'log_level' => $t->log_level,
            'log_timestamp' => $t->log_timestamp,
            'log_message' => $t->log_message,
            'status' => $t->status,
            'severity' => $t->severity,
            'needs_code_fix' => (bool) $t->needs_code_fix,
            'analysis_summary' => $t->analysis_summary,
            'root_cause' => $t->root_cause,
            'proposed_plan' => $t->proposed_plan,
            'affected_files' => $t->affected_files ?? [],
            'admin_note' => $t->admin_note,
            'fix_mode' => $t->fix_mode ?: 'pr',
            'fix_summary' => $t->fix_summary,
            'git_branch' => $t->git_branch,
            'git_commit' => $t->git_commit,
            'pr_url' => $t->pr_url,
            'pr_number' => $t->pr_number,
            'error_message' => $t->error_message,
            'has_diff' => !empty($t->git_diff),
            'created_by_name' => $t->creator?->name,
            'approved_by_name' => $t->approver?->name,
            'analyzed_at' => $t->analyzed_at?->format('Y-m-d H:i:s'),
            'approved_at' => $t->approved_at?->format('Y-m-d H:i:s'),
            'completed_at' => $t->completed_at?->format('Y-m-d H:i:s'),
            'created_at_formatted' => $t->created_at?->format('Y-m-d H:i'),
            'created_at_human' => $t->created_at?->diffForHumans(),
        ];

        if ($detailed) {
            $row['log_context'] = $t->log_context;
            $row['git_diff'] = $t->git_diff;
            $row['verification_output'] = $t->verification_output;
            $row['agent_logs'] = $t->agent_logs;
        }

        return $row;
    }

    /**
     * List error analysis & fix tickets along with bridge health status.
     */
    public function index(Request $request, LogFixBridgeService $bridge): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $all = LogFixTicket::with(['creator:id,name', 'approver:id,name'])
            ->latest('id')
            ->take(100)
            ->get();

        $counts = [
            'all' => $all->count(),
            'analyzing' => $all->where('status', LogFixTicket::STATUS_ANALYZING)->count(),
            'awaiting_approval' => $all->where('status', LogFixTicket::STATUS_AWAITING_APPROVAL)->count(),
            'fixing' => $all->where('status', LogFixTicket::STATUS_FIXING)->count(),
            'pr_open' => $all->where('status', LogFixTicket::STATUS_PR_OPEN)->count(),
            'fixed' => $all->where('status', LogFixTicket::STATUS_FIXED)->count(),
            'failed' => $all->where('status', LogFixTicket::STATUS_FAILED)->count(),
            'rejected' => $all->where('status', LogFixTicket::STATUS_REJECTED)->count(),
        ];

        $statusFilter = trim((string) $request->query('status', 'all'));
        $filtered = $all->filter(function (LogFixTicket $t) use ($statusFilter) {
            if ($statusFilter === '' || $statusFilter === 'all') {
                return true;
            }

            return $t->status === $statusFilter;
        })->values();

        return response()->json([
            'tickets' => $filtered->map(fn (LogFixTicket $t) => $this->formatTicket($t, true))->all(),
            'counts' => $counts,
            'bridge' => $bridge->health(),
        ]);
    }

    /**
     * Show full details of a single ticket.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $ticket = LogFixTicket::with(['creator:id,name', 'approver:id,name'])->findOrFail($id);

        return response()->json([
            'ticket' => $this->formatTicket($ticket, true),
        ]);
    }

    /**
     * Step 1: Create a ticket from a log entry and dispatch read-only AI analysis.
     */
    public function analyze(Request $request, LogFixBridgeService $bridge): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $validated = $request->validate([
            'log_file' => 'nullable|string|max:160',
            'log_level' => 'nullable|string|max:32',
            'log_timestamp' => 'nullable|string|max:64',
            'log_message' => 'required|string|max:4000',
            'log_context' => 'nullable|string|max:20000',
        ]);

        $level = strtolower(trim((string) ($validated['log_level'] ?? 'error'))) ?: 'error';
        $message = trim((string) $validated['log_message']);
        $fingerprint = sha1($level . '|' . mb_substr($message, 0, 220));

        $ticket = LogFixTicket::create([
            'log_fingerprint' => $fingerprint,
            'log_file' => trim((string) ($validated['log_file'] ?? 'laravel.log')) ?: 'laravel.log',
            'log_level' => $level,
            'log_timestamp' => $validated['log_timestamp'] ?? null,
            'log_message' => $message,
            'log_context' => $validated['log_context'] ?? null,
            'status' => LogFixTicket::STATUS_ANALYZING,
            'created_by' => $request->user()?->id,
        ]);

        $dispatch = $bridge->dispatchAnalyze($ticket);
        if (!$dispatch['ok']) {
            $ticket->update([
                'status' => LogFixTicket::STATUS_FAILED,
                'error_message' => $dispatch['message'],
            ]);

            return response()->json([
                'message' => $dispatch['message'],
                'ticket' => $this->formatTicket($ticket->fresh(['creator:id,name', 'approver:id,name']), true),
            ], 502);
        }

        return response()->json([
            'message' => 'تم إرسال الخطأ إلى الوكيل البرمجي للتحليل والشرح أولاً (بدون تعديل أي كود)',
            'ticket' => $this->formatTicket($ticket->fresh(['creator:id,name', 'approver:id,name']), true),
        ], 201);
    }

    /**
     * Re-run Step 1 analysis on an existing ticket.
     */
    public function reanalyze(Request $request, int $id, LogFixBridgeService $bridge): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $ticket = LogFixTicket::findOrFail($id);
        $ticket->update([
            'status' => LogFixTicket::STATUS_ANALYZING,
            'error_message' => null,
        ]);

        $dispatch = $bridge->dispatchAnalyze($ticket);
        if (!$dispatch['ok']) {
            $ticket->update([
                'status' => LogFixTicket::STATUS_FAILED,
                'error_message' => $dispatch['message'],
            ]);

            return response()->json([
                'message' => $dispatch['message'],
                'ticket' => $this->formatTicket($ticket->fresh(['creator:id,name', 'approver:id,name']), true),
            ], 502);
        }

        return response()->json([
            'message' => 'تم إعادة إرسال الخطأ للتحليل',
            'ticket' => $this->formatTicket($ticket->fresh(['creator:id,name', 'approver:id,name']), true),
        ]);
    }

    /**
     * Step 2: Super Admin explicitly approves fixing the analyzed ticket.
     */
    public function approveFix(Request $request, int $id, LogFixBridgeService $bridge): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $ticket = LogFixTicket::findOrFail($id);

        if (!in_array($ticket->status, [LogFixTicket::STATUS_AWAITING_APPROVAL, LogFixTicket::STATUS_FAILED], true)) {
            return response()->json([
                'message' => 'لا يمكن تنفيذ الإصلاح للتذكرة في حالتها الحالية (' . $ticket->status . ')',
            ], 422);
        }

        if (empty($ticket->analysis_summary) && empty($ticket->proposed_plan)) {
            return response()->json([
                'message' => 'يجب اكتمال مرحلة التحليل أولاً قبل إصدار أمر الإصلاح',
            ], 422);
        }

        $validated = $request->validate([
            'admin_note' => 'nullable|string|max:2000',
            'fix_mode' => 'nullable|in:pr,direct_main',
        ]);

        $ticket->update([
            'status' => LogFixTicket::STATUS_FIXING,
            'admin_note' => isset($validated['admin_note']) ? trim((string) $validated['admin_note']) : $ticket->admin_note,
            'fix_mode' => $validated['fix_mode'] ?? 'pr',
            'approved_by' => $request->user()?->id,
            'approved_at' => Carbon::now(),
            'error_message' => null,
        ]);

        $dispatch = $bridge->dispatchFix($ticket->fresh());
        if (!$dispatch['ok']) {
            $ticket->update([
                'status' => LogFixTicket::STATUS_FAILED,
                'error_message' => $dispatch['message'],
            ]);

            return response()->json([
                'message' => $dispatch['message'],
                'ticket' => $this->formatTicket($ticket->fresh(['creator:id,name', 'approver:id,name']), true),
            ], 502);
        }

        return response()->json([
            'message' => 'تم اعتماد أمر الإصلاح وإرساله للوكيل البرمجي للتنفيذ والتحقق',
            'ticket' => $this->formatTicket($ticket->fresh(['creator:id,name', 'approver:id,name']), true),
        ]);
    }

    /**
     * Step 3 (PR mode): Merge the open Pull Request to deploy via GitHub Actions.
     */
    public function mergePr(Request $request, int $id, LogFixBridgeService $bridge): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $ticket = LogFixTicket::findOrFail($id);

        if ($ticket->status !== LogFixTicket::STATUS_PR_OPEN || !$ticket->pr_number) {
            return response()->json([
                'message' => 'لا يوجد Pull Request مفتوح لدمجه في هذه التذكرة',
            ], 422);
        }

        $ticket->update([
            'status' => LogFixTicket::STATUS_FIXING,
            'error_message' => null,
        ]);

        $dispatch = $bridge->dispatchMergePr($ticket);
        if (!$dispatch['ok']) {
            $ticket->update([
                'status' => LogFixTicket::STATUS_PR_OPEN,
                'error_message' => $dispatch['message'],
            ]);

            return response()->json([
                'message' => $dispatch['message'],
                'ticket' => $this->formatTicket($ticket->fresh(['creator:id,name', 'approver:id,name']), true),
            ], 502);
        }

        return response()->json([
            'message' => 'تم إرسال أمر دمج الـ Pull Request ونشر التحديث على السيرفر',
            'ticket' => $this->formatTicket($ticket->fresh(['creator:id,name', 'approver:id,name']), true),
        ]);
    }

    /**
     * Dismiss / reject a ticket without applying code changes.
     */
    public function reject(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $ticket = LogFixTicket::findOrFail($id);
        $note = trim((string) $request->input('admin_note', ''));

        $ticket->update([
            'status' => LogFixTicket::STATUS_REJECTED,
            'admin_note' => $note !== '' ? $note : $ticket->admin_note,
            'completed_at' => Carbon::now(),
        ]);

        return response()->json([
            'message' => 'تم إغلاق التذكرة بدون تعديل',
            'ticket' => $this->formatTicket($ticket->fresh(['creator:id,name', 'approver:id,name']), true),
        ]);
    }

    /**
     * Delete a ticket record.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $ticket = LogFixTicket::findOrFail($id);
        $ticket->delete();

        return response()->json([
            'message' => 'تم حذف التذكرة بنجاح',
        ]);
    }

    /**
     * Signed internal callback from the Host Fixer Bridge worker.
     */
    public function callback(Request $request, int $id, LogFixBridgeService $bridge): JsonResponse
    {
        $rawBody = (string) $request->getContent();
        $signature = $request->header('X-Fixer-Signature');

        if (!$bridge->verifySignature($rawBody, $signature)) {
            return response()->json(['message' => 'Invalid bridge signature'], 401);
        }

        $ticket = LogFixTicket::findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|in:analyzing,awaiting_approval,fixing,pr_open,fixed,failed',
            'severity' => 'nullable|string|max:32',
            'needs_code_fix' => 'nullable|boolean',
            'analysis_summary' => 'nullable|string|max:10000',
            'root_cause' => 'nullable|string|max:10000',
            'proposed_plan' => 'nullable|string|max:10000',
            'affected_files' => 'nullable|array',
            'affected_files.*' => 'string|max:300',
            'fix_summary' => 'nullable|string|max:10000',
            'git_branch' => 'nullable|string|max:160',
            'git_commit' => 'nullable|string|max:64',
            'git_diff' => 'nullable|string|max:100000',
            'pr_url' => 'nullable|string|max:500',
            'pr_number' => 'nullable|integer',
            'verification_output' => 'nullable|string|max:40000',
            'agent_logs' => 'nullable|string|max:40000',
            'error_message' => 'nullable|string|max:4000',
        ]);

        $update = array_filter($validated, fn ($v) => $v !== null);

        if ($validated['status'] === LogFixTicket::STATUS_AWAITING_APPROVAL) {
            $update['analyzed_at'] = Carbon::now();
            $update['error_message'] = null;
        } elseif ($validated['status'] === LogFixTicket::STATUS_FIXED) {
            $update['completed_at'] = Carbon::now();
            $update['error_message'] = null;
        }

        $ticket->update($update);

        // Push a helpful Super Admin notification on key milestones
        $notifMeta = match ($validated['status']) {
            LogFixTicket::STATUS_AWAITING_APPROVAL => [
                'title' => "تحليل الخطأ #{$ticket->id} جاهز للمراجعة",
                'message' => mb_substr((string) ($ticket->analysis_summary ?: $ticket->log_message), 0, 300),
                'type' => 'info',
            ],
            LogFixTicket::STATUS_PR_OPEN => [
                'title' => "تم تجهيز إصلاح الخطأ #{$ticket->id} (PR #{$ticket->pr_number})",
                'message' => mb_substr((string) ($ticket->fix_summary ?: 'التعديل جاهز ومُتحقّق منه وبانتظار الدمج.'), 0, 300),
                'type' => 'success',
            ],
            LogFixTicket::STATUS_FIXED => [
                'title' => "تم إصلاح ونشر الخطأ #{$ticket->id} بنجاح",
                'message' => mb_substr((string) ($ticket->fix_summary ?: 'تم رفع التعديل وتشغيل النشر التلقائي.'), 0, 300),
                'type' => 'success',
            ],
            LogFixTicket::STATUS_FAILED => [
                'title' => "تعذّر تحليل/إصلاح التذكرة #{$ticket->id}",
                'message' => mb_substr((string) ($ticket->error_message ?: 'حدث خطأ أثناء تشغيل الوكيل البرمجي.'), 0, 300),
                'type' => 'danger',
            ],
            default => null,
        };

        if ($notifMeta) {
            SystemNotification::create([
                'company_id' => null,
                'title' => $notifMeta['title'],
                'message' => $notifMeta['message'],
                'type' => $notifMeta['type'],
                'is_read' => false,
                'data' => [
                    'source' => 'log_fix_ticket',
                    'ticket_id' => $ticket->id,
                    'status' => $ticket->status,
                    'pr_url' => $ticket->pr_url,
                ],
            ]);
        }

        return response()->json([
            'ok' => true,
            'ticket_id' => $ticket->id,
            'status' => $ticket->status,
        ]);
    }
}
