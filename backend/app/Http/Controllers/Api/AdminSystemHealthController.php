<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SystemHealthService;
use App\Services\WahaWhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSystemHealthController extends Controller
{
    protected function ensureSuperAdmin(Request $request): ?JsonResponse
    {
        if (!$request->user()?->isSuperAdmin()) {
            return response()->json([
                'message' => 'غير مصرح لك بالوصول إلى صحة النظام',
            ], 403);
        }

        return null;
    }

    /**
     * Return full real-time health snapshot for Super Admin dashboard.
     */
    public function index(Request $request, SystemHealthService $healthService): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        return response()->json($healthService->snapshot());
    }

    /**
     * Run a live Gemini text-generation test to confirm API key + quota.
     */
    public function testGemini(Request $request, SystemHealthService $healthService): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $result = $healthService->testGeminiGeneration();

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    /**
     * Restart a specific WAHA session.
     */
    public function restartWahaSession(Request $request, string $session, WahaWhatsAppService $waha): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        if (preg_match('/^[A-Za-z0-9._-]+$/', $session) !== 1) {
            return response()->json(['message' => 'اسم الجلسة غير صالح'], 422);
        }

        $ok = $waha->restartSession($session);

        return response()->json([
            'ok' => $ok,
            'message' => $ok
                ? "تم إرسال أمر إعادة تشغيل الجلسة ({$session}) بنجاح"
                : "تعذر إعادة تشغيل الجلسة ({$session})",
        ], $ok ? 200 : 502);
    }

    /**
     * Delete a specific WAHA session (useful for removing stale FAILED sessions).
     */
    public function deleteWahaSession(Request $request, string $session, WahaWhatsAppService $waha): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        if (preg_match('/^[A-Za-z0-9._-]+$/', $session) !== 1) {
            return response()->json(['message' => 'اسم الجلسة غير صالح'], 422);
        }

        if ($session === 'default') {
            return response()->json(['message' => 'لا يمكن حذف الجلسة الافتراضية (default) من هنا'], 422);
        }

        $ok = $waha->deleteSession($session);

        return response()->json([
            'ok' => $ok,
            'message' => $ok
                ? "تم حذف الجلسة ({$session}) من WAHA بنجاح"
                : "تعذر حذف الجلسة ({$session})",
        ], $ok ? 200 : 502);
    }

    /**
     * Clean up all stale FAILED WAHA sessions (never touches WORKING or default).
     */
    public function cleanupFailedWahaSessions(Request $request, WahaWhatsAppService $waha): JsonResponse
    {
        if ($resp = $this->ensureSuperAdmin($request)) {
            return $resp;
        }

        $probe = $waha->healthProbe();
        if (!$probe['online']) {
            return response()->json(['message' => 'خدمة WAHA غير متصلة حالياً'], 502);
        }

        $deleted = [];
        $failed = [];

        foreach ($probe['sessions'] as $raw) {
            $name = (string) ($raw['name'] ?? '');
            $status = strtoupper((string) ($raw['status'] ?? ''));

            if ($name === '' || $name === 'default' || $status !== 'FAILED') {
                continue;
            }

            if ($waha->deleteSession($name)) {
                $deleted[] = $name;
            } else {
                $failed[] = $name;
            }
        }

        return response()->json([
            'deleted_count' => count($deleted),
            'deleted' => $deleted,
            'failed' => $failed,
            'message' => count($deleted) > 0
                ? 'تم تنظيف ' . count($deleted) . ' جلسة متوقفة (FAILED) بنجاح'
                : 'لا توجد جلسات متوقفة (FAILED) لتنظيفها',
        ]);
    }
}
