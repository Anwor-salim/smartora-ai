<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\InstagramPost;
use App\Services\AiChatService;
use App\Services\AudioTranscriptionService;
use App\Services\InstagramPublishingService;
use App\Services\InstagramService;
use App\Services\MessengerService;
use App\Services\MetaWhatsAppService;
use App\Services\SendPulseInstagramService;
use App\Services\WahaWhatsAppService;
use App\Support\FeatureCatalog;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CompanyChannelsController extends Controller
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

    protected function ensureChannel(Company $company, string $channel): ?JsonResponse
    {
        if (!$company->hasChannel($channel)) {
            $meta = FeatureCatalog::channels()[$channel] ?? ['label' => $channel];

            return response()->json([
                'message' => "قناة «{$meta['label']}» غير مفعّلة لمنشأتك حالياً. يمكنك طلب تفعيلها من قسم الإضافات.",
                'feature_locked' => true,
                'feature_type' => 'channel',
                'feature_key' => $channel,
            ], 403);
        }

        return null;
    }

    protected function buildWhatsAppPayload(Company $company, WahaWhatsAppService $waha, bool $fetchQr = true): array
    {
        $provider = $company->whatsapp_provider ?: 'waha';
        $connectionStatus = 'disconnected';
        $qrCodeUrl = null;
        $pushName = null;
        $connectedAt = null;
        $whatsappNumber = $company->whatsapp_number;

        if ($provider === 'meta_cloud') {
            if ($company->isMetaConnected()) {
                $connectionStatus = 'connected';
                $pushName = 'واتساب معتمد (Meta Cloud API)';
                $connectedAt = $company->whatsapp_connected_at?->format('d/m/Y H:i') ?? 'اتصال دائم';
            }
        } else {
            $session = $company->getWahaSessionName();
            if ($waha->isWorking($session)) {
                $connectedPhone = $waha->getConnectedPhone($session) ?? $company->whatsapp_number;
                $pushName = $waha->getPushName($session);
                $whatsappNumber = $connectedPhone;
                $connectionStatus = 'connected';
                $connectedAt = $company->whatsapp_connected_at?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i');

                if ($company->whatsapp_session_status !== 'connected' || ($connectedPhone && $company->whatsapp_number !== $connectedPhone)) {
                    $updateData = [
                        'whatsapp_session_status' => 'connected',
                        'whatsapp_connected_at' => $company->whatsapp_connected_at ?? now(),
                    ];

                    $numberBelongsToAnother = $connectedPhone
                        && Company::where('id', '!=', $company->id)
                        ->where('whatsapp_number', $connectedPhone)
                        ->exists();

                    if ($connectedPhone && !$numberBelongsToAnother) {
                        $updateData['whatsapp_number'] = $connectedPhone;
                    }

                    try {
                        $company->update($updateData);
                    } catch (\Throwable $e) {
                        Log::warning("Could not sync whatsapp_number for company {$company->id}: " . $e->getMessage());
                    }
                }
            } else {
                if ($company->whatsapp_session_status !== 'disconnected') {
                    try {
                        $company->update(['whatsapp_session_status' => 'disconnected']);
                    } catch (\Throwable) {
                    }
                }

                if ($fetchQr) {
                    $qr = $waha->getQrCode($session);
                    if ($qr) {
                        $qrCodeUrl = $qr;
                        $connectionStatus = 'scanning';
                    }
                }
            }
        }

        return [
            'whatsapp_provider' => $provider,
            'connection_status' => $connectionStatus,
            'whatsapp_number' => $whatsappNumber,
            'support_phone' => $company->support_phone,
            'push_name' => $pushName,
            'connected_at' => $connectedAt,
            'qr_code_url' => $qrCodeUrl,
            'waha_session' => $company->getWahaSessionName(),
            'meta_phone_number_id' => $company->meta_phone_number_id,
            'meta_waba_id' => $company->meta_waba_id,
            'meta_access_token' => $company->meta_access_token,
            'meta_verify_token' => $company->getEffectiveVerifyToken(),
            'meta_app_secret' => $company->meta_app_secret,
            'meta_webhook_url' => url("/api/webhook/meta/{$company->id}"),
            'voice_notes_enabled' => $company->hasModule('voice_notes'),
            'voice_engine_ready' => app(AudioTranscriptionService::class)->hasConfiguredEngine($company),
        ];
    }

    public function whatsappStatus(Request $request, WahaWhatsAppService $waha): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'whatsapp')) {
            return $resp;
        }

        return response()->json($this->buildWhatsAppPayload($company, $waha, true));
    }

    public function switchWhatsappProvider(Request $request, WahaWhatsAppService $waha): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'whatsapp')) {
            return $resp;
        }

        $validated = $request->validate([
            'provider' => 'required|in:waha,meta_cloud',
        ]);

        $company->update(['whatsapp_provider' => $validated['provider']]);
        $company->refresh();

        return response()->json(array_merge(
            ['message' => 'تم تفعيل: ' . ($validated['provider'] === 'meta_cloud' ? 'Meta Cloud API الرسمي' : 'ربط الباركود الفوري (QR)')],
            $this->buildWhatsAppPayload($company, $waha, true)
        ));
    }

    public function generateWhatsappQr(Request $request, WahaWhatsAppService $waha): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'whatsapp')) {
            return $resp;
        }

        $waha->restartSession($company->getWahaSessionName());
        usleep(400000);

        return response()->json(array_merge(
            ['message' => 'تم تحديث وتوليد رمز QR جديد'],
            $this->buildWhatsAppPayload($company, $waha, true)
        ));
    }

    public function checkWhatsappConnection(Request $request, WahaWhatsAppService $waha): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'whatsapp')) {
            return $resp;
        }

        $payload = $this->buildWhatsAppPayload($company, $waha, true);
        $payload['message'] = $payload['connection_status'] === 'connected'
            ? 'الواتساب متصل بنجاح!'
            : 'لم يكتمل مسح الباركود بعد، يرجى مسح الرمز من تطبيق واتساب.';

        return response()->json($payload);
    }

    public function disconnectWhatsapp(Request $request, WahaWhatsAppService $waha): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'whatsapp')) {
            return $resp;
        }

        if (($company->whatsapp_provider ?: 'waha') === 'meta_cloud') {
            $company->update([
                'meta_phone_number_id' => null,
                'meta_access_token' => null,
                'meta_waba_id' => null,
                'whatsapp_session_status' => 'disconnected',
                'whatsapp_connected_at' => null,
            ]);

            return response()->json(array_merge(
                ['message' => 'تم فصل اتصال Meta Cloud API'],
                $this->buildWhatsAppPayload($company->fresh(), $waha, false)
            ));
        }

        $waha->logoutSession($company->getWahaSessionName());
        try {
            $company->update([
                'whatsapp_session_status' => 'disconnected',
                'whatsapp_connected_at' => null,
            ]);
        } catch (\Throwable) {
        }

        usleep(400000);

        return response()->json(array_merge(
            ['message' => 'تم تسجيل الخروج وفصل الجلسة بنجاح'],
            $this->buildWhatsAppPayload($company->fresh(), $waha, true)
        ));
    }

    public function saveWhatsappNumbers(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'whatsapp')) {
            return $resp;
        }

        $validated = $request->validate([
            'whatsapp_number' => 'nullable|string|max:40',
            'support_phone' => 'nullable|string|max:40',
        ]);

        try {
            $company->update([
                'whatsapp_number' => PhoneNormalizer::normalize($validated['whatsapp_number'] ?? null),
                'support_phone' => PhoneNormalizer::normalize($validated['support_phone'] ?? null),
            ]);

            return response()->json([
                'message' => 'تم حفظ وتحديث الأرقام بنجاح',
                'whatsapp_number' => $company->whatsapp_number,
                'support_phone' => $company->support_phone,
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'رقم الواتساب هذا مسجل مسبقاً لشركة أخرى',
            ], 422);
        }
    }

    public function saveMetaCredentials(Request $request, MetaWhatsAppService $metaService, WahaWhatsAppService $waha): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'whatsapp')) {
            return $resp;
        }

        $validated = $request->validate([
            'meta_phone_number_id' => 'nullable|string|max:100',
            'meta_waba_id' => 'nullable|string|max:100',
            'meta_access_token' => 'nullable|string',
            'meta_verify_token' => 'nullable|string|max:100',
            'meta_app_secret' => 'nullable|string|max:160',
        ]);

        $phoneId = trim((string) ($validated['meta_phone_number_id'] ?? ''));
        $token = trim((string) ($validated['meta_access_token'] ?? ''));

        $updates = [
            'whatsapp_provider' => 'meta_cloud',
            'meta_phone_number_id' => $phoneId ?: null,
            'meta_waba_id' => trim((string) ($validated['meta_waba_id'] ?? '')) ?: null,
            'meta_access_token' => $token ?: null,
            'meta_verify_token' => trim((string) ($validated['meta_verify_token'] ?? '')) ?: null,
        ];
        if ($request->exists('meta_app_secret')) {
            $updates['meta_app_secret'] = trim((string) ($validated['meta_app_secret'] ?? '')) ?: null;
        }
        $company->update($updates);

        $verifiedInfo = null;
        if ($phoneId !== '' && $token !== '') {
            $res = $metaService->verifyConnection($phoneId, $token);
            if (!empty($res['success'])) {
                $data = $res['data'] ?? [];
                $displayPhone = $data['display_phone_number'] ?? null;
                $verifiedInfo = [
                    'verified_name' => $data['verified_name'] ?? null,
                    'quality_rating' => $data['quality_rating'] ?? null,
                ];
                $updateData = [
                    'whatsapp_session_status' => 'connected',
                    'whatsapp_connected_at' => now(),
                ];
                if ($displayPhone) {
                    $updateData['whatsapp_number'] = preg_replace('/\D/', '', $displayPhone);
                }
                $company->update($updateData);
            } else {
                return response()->json(array_merge(
                    ['message' => 'تم حفظ البيانات لكن تعذر التحقق من Meta: ' . ($res['error'] ?? 'بيانات غير صحيحة')],
                    $this->buildWhatsAppPayload($company->fresh(), $waha, false)
                ), 422);
            }
        }

        return response()->json(array_merge(
            [
                'message' => 'تم حفظ بيانات Meta Cloud API بنجاح',
                'verified_info' => $verifiedInfo,
            ],
            $this->buildWhatsAppPayload($company->fresh(), $waha, false)
        ));
    }

    public function sendWhatsappTestMessage(Request $request, AiChatService $aiService, MetaWhatsAppService $metaService, WahaWhatsAppService $waha): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'whatsapp')) {
            return $resp;
        }

        $validated = $request->validate([
            'phone' => 'nullable|string|max:40',
            'message' => 'required|string|max:2000',
        ]);

        $target = PhoneNormalizer::normalize($validated['phone'] ?: $company->whatsapp_number) ?? '';
        if ($target === '') {
            return response()->json(['message' => 'يرجى تحديد رقم هاتف لإرسال الرسالة التجريبية إليه'], 422);
        }

        $res = $aiService->handleCustomerMessage($company, $target, $validated['message']);
        $delivered = false;

        if (($company->whatsapp_provider ?: 'waha') === 'meta_cloud') {
            if ($company->isMetaConnected() && !empty($res['reply'])) {
                $sendRes = $metaService->sendText($company, $target, $res['reply']);
                $delivered = (bool) ($sendRes['success'] ?? false);
            }
        } else {
            $session = $company->getWahaSessionName();
            if ($waha->isWorking($session) && !empty($res['reply'])) {
                $delivered = $waha->sendText($target, $res['reply'], $session);
            }
        }

        return response()->json([
            'message' => 'تمت معالجة الرسالة التجريبية بنجاح: ' . Str::limit((string) ($res['reply'] ?? ''), 120),
            'reply' => $res['reply'] ?? '',
            'delivered' => $delivered,
        ]);
    }

    public function testVoiceNote(Request $request, AudioTranscriptionService $transcriber, AiChatService $aiService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'whatsapp')) {
            return $resp;
        }
        if (!$company->hasModule('voice_notes')) {
            $meta = FeatureCatalog::modules()['voice_notes'] ?? ['label' => 'فهم الرسائل الصوتية'];

            return response()->json([
                'message' => "ميزة «{$meta['label']}» غير مفعّلة لمنشأتك حالياً. يمكنك طلب تفعيلها من قسم الإضافات.",
                'feature_locked' => true,
                'feature_type' => 'module',
                'feature_key' => 'voice_notes',
            ], 403);
        }

        $validated = $request->validate([
            'audio' => 'required|file|max:10240',
            'run_ai' => 'nullable|boolean',
        ]);

        $file = $request->file('audio');
        $bytes = $file ? file_get_contents($file->getRealPath()) : '';
        if ($bytes === false || $bytes === '') {
            return response()->json(['message' => 'ملف الصوت فارغ أو غير صالح'], 422);
        }

        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'audio/ogg');
        $tx = $transcriber->transcribeAudioBytes($company, $bytes, $mime);

        if (empty($tx['success']) || empty($tx['text'])) {
            return response()->json([
                'message' => 'تعذر تحليل المقطع الصوتي: ' . ($tx['error'] ?? 'تأكد من ضبط مفتاح Gemini أو OpenAI أو وضوح التسجيل'),
                'error' => $tx['error'] ?? null,
            ], 422);
        }

        $runAi = array_key_exists('run_ai', $validated) ? (bool) $validated['run_ai'] : true;
        $aiReply = null;
        if ($runAi) {
            $aiRes = $aiService->handleCustomerMessage($company, '967000000001', $tx['text'], 'whatsapp', 'اختبار صوتي');
            $aiReply = $aiRes['reply'] ?? null;
        }

        return response()->json([
            'message' => 'تم تفريغ الرسالة الصوتية ومعالجتها بنجاح',
            'transcribed_text' => $tx['text'],
            'engine' => $tx['engine'] ?? null,
            'model' => $tx['model'] ?? null,
            'ai_reply' => $aiReply,
        ]);
    }

    protected function buildInstagramPayload(Company $company, InstagramService $igService): array
    {
        $isOAuthConfigured = $igService->isOAuthConfigured();

        return [
            'connection_status' => $company->isInstagramConnected() ? 'connected' : 'disconnected',
            'connected_at' => $company->isInstagramConnected()
                ? ($company->instagram_connected_at?->format('d/m/Y H:i') ?? 'متصل')
                : null,
            'instagram_account_id' => $company->instagram_account_id,
            'instagram_username' => $company->instagram_username,
            'instagram_access_token' => $company->instagram_access_token,
            'instagram_verify_token' => $company->getEffectiveInstagramVerifyToken(),
            'instagram_app_secret' => $company->instagram_app_secret,
            'webhook_url' => url("/api/webhook/instagram/{$company->id}"),
            'comment_reply_enabled' => (bool) $company->instagram_comment_reply_enabled,
            'comment_keywords' => $company->instagram_comment_keywords ?? '',
            'comment_public_reply' => $company->instagram_comment_public_reply ?: 'أهلاً بك! تم إرسال كافة التفاصيل على الخاص 📩',
            'is_oauth_configured' => $isOAuthConfigured,
            'oauth_url' => $isOAuthConfigured ? $igService->buildOAuthUrl($company) : null,
        ];
    }

    public function instagramStatus(Request $request, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        return response()->json($this->buildInstagramPayload($company, $igService));
    }

    public function saveInstagramCredentials(Request $request, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $validated = $request->validate([
            'instagram_account_id' => 'nullable|string|max:100',
            'instagram_username' => 'nullable|string|max:100',
            'instagram_access_token' => 'nullable|string',
            'instagram_verify_token' => 'nullable|string|max:120',
            'instagram_app_secret' => 'nullable|string|max:160',
        ]);

        $accountId = trim((string) ($validated['instagram_account_id'] ?? ''));
        $token = trim((string) ($validated['instagram_access_token'] ?? ''));

        $updates = [
            'instagram_account_id' => $accountId ?: null,
            'instagram_username' => trim((string) ($validated['instagram_username'] ?? ''), "@ \t\n\r") ?: null,
            'instagram_access_token' => $token ?: null,
            'instagram_verify_token' => trim((string) ($validated['instagram_verify_token'] ?? '')) ?: null,
        ];
        if ($request->exists('instagram_app_secret')) {
            $updates['instagram_app_secret'] = trim((string) ($validated['instagram_app_secret'] ?? '')) ?: null;
        }
        $company->update($updates);

        $followersCount = null;
        if ($token !== '') {
            $res = $igService->verifyConnection($accountId, $token);
            if (!empty($res['success'])) {
                $data = $res['data'] ?? [];
                $resolvedId = (string) ($data['user_id'] ?? $data['id'] ?? $accountId);
                $resolvedUsername = $data['username'] ?? $company->instagram_username;
                $followersCount = isset($data['followers_count']) ? (int) $data['followers_count'] : null;

                $company->update([
                    'instagram_account_id' => $resolvedId ?: null,
                    'instagram_username' => $resolvedUsername ? ltrim((string) $resolvedUsername, '@') : null,
                    'instagram_status' => 'connected',
                    'instagram_connected_at' => $company->instagram_connected_at ?? now(),
                ]);
            } else {
                $company->update(['instagram_status' => 'disconnected']);

                return response()->json(array_merge(
                    ['message' => 'تعذر التحقق من حساب انستقرام: ' . ($res['error'] ?? 'بيانات غير صحيحة')],
                    $this->buildInstagramPayload($company->fresh(), $igService)
                ), 422);
            }
        }

        return response()->json(array_merge(
            [
                'message' => 'تم حفظ وربط حساب انستقرام بنجاح!',
                'followers_count' => $followersCount,
            ],
            $this->buildInstagramPayload($company->fresh(), $igService)
        ));
    }

    public function disconnectInstagram(Request $request, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $company->update([
            'instagram_account_id' => null,
            'instagram_username' => null,
            'instagram_access_token' => null,
            'instagram_status' => 'disconnected',
            'instagram_connected_at' => null,
        ]);

        return response()->json(array_merge(
            ['message' => 'تم فصل حساب انستقرام بنجاح'],
            $this->buildInstagramPayload($company->fresh(), $igService)
        ));
    }

    public function saveInstagramComments(Request $request, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $validated = $request->validate([
            'comment_reply_enabled' => 'required|boolean',
            'comment_keywords' => 'nullable|string|max:1000',
            'comment_public_reply' => 'nullable|string|max:500',
        ]);

        $company->update([
            'instagram_comment_reply_enabled' => (bool) $validated['comment_reply_enabled'],
            'instagram_comment_keywords' => trim((string) ($validated['comment_keywords'] ?? '')) ?: null,
            'instagram_comment_public_reply' => trim((string) ($validated['comment_public_reply'] ?? '')) ?: null,
        ]);

        return response()->json(array_merge(
            ['message' => 'تم حفظ إعدادات الرد على التعليقات بنجاح'],
            $this->buildInstagramPayload($company->fresh(), $igService)
        ));
    }

    public function simulateInstagramReply(Request $request, AiChatService $aiService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $validated = $request->validate([
            'message' => 'required|string|max:2000',
        ]);

        $res = $aiService->handleCustomerMessage(
            $company,
            'ig:simulator_preview',
            trim($validated['message']),
            'instagram',
            '@test_visitor'
        );

        return response()->json([
            'reply' => $res['reply'] ?? '',
            'engine' => $res['engine'] ?? null,
        ]);
    }

    public function instagramPosts(Request $request, InstagramPublishingService $publisher): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $postsQuery = InstagramPost::where('company_id', $company->id);
        $summary = [
            'total_posts' => (clone $postsQuery)->count(),
            'stories_count' => (clone $postsQuery)->where('post_type', 'story')->count(),
            'total_likes' => (int) (clone $postsQuery)->sum('likes_count'),
            'total_comments' => (int) (clone $postsQuery)->sum('comments_count'),
            'total_views' => (int) (clone $postsQuery)->sum('views_count'),
            'total_orders' => (int) (clone $postsQuery)->sum('orders_count'),
            'total_revenue' => round((float) (clone $postsQuery)->sum('orders_revenue'), 2),
        ];

        $posts = InstagramPost::with('catalogItem:id,name,price,currency,image_url,is_available,stock_quantity')
            ->where('company_id', $company->id)
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (InstagramPost $p) {
                $arr = $p->toArray();
                $arr['status_label'] = $p->statusLabelArabic();
                return $arr;
            });

        $catalogItems = $company->hasModule('catalog')
            ? CatalogItem::where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'category', 'price', 'currency', 'image_url', 'gallery_urls', 'is_available', 'stock_quantity'])
            : collect();

        return response()->json([
            'posts' => $posts,
            'summary' => $summary,
            'catalog_items' => $catalogItems,
            'published_last_24h' => $publisher->countPublishedLast24Hours($company),
            'daily_limit' => InstagramPublishingService::MAX_DAILY_POSTS,
        ]);
    }

    public function createInstagramPost(Request $request, InstagramPublishingService $publisher): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $validated = $request->validate([
            'catalog_item_id' => 'nullable|integer',
            'post_type' => 'required|in:feed,carousel,story',
            'caption' => 'nullable|string|max:2200',
            'media_urls' => 'nullable|array|min:1|max:10',
            'media_urls.*' => 'required|string|max:1000',
            'action' => 'required|in:publish_now,schedule,draft',
            'scheduled_at' => 'nullable|date',
        ]);

        $catalogItem = null;
        if (!empty($validated['catalog_item_id'])) {
            $catalogItem = CatalogItem::where('company_id', $company->id)->findOrFail((int) $validated['catalog_item_id']);
        }

        $mediaUrls = array_values(array_filter(array_map('trim', (array) ($validated['media_urls'] ?? []))));
        if (empty($mediaUrls) && $catalogItem) {
            if ($catalogItem->image_url) {
                $mediaUrls[] = $catalogItem->image_url;
            }
            foreach ((array) ($catalogItem->gallery_urls ?? []) as $g) {
                if (trim((string) $g) !== '') {
                    $mediaUrls[] = trim((string) $g);
                }
            }
            $mediaUrls = array_values(array_unique($mediaUrls));
        }

        if (empty($mediaUrls)) {
            return response()->json(['message' => 'يرجى إضافة رابط صورة واحد على الأقل (أو حفظ صورة في بطاقة المنتج)'], 422);
        }

        $caption = trim((string) ($validated['caption'] ?? ''));
        if ($caption === '' && $catalogItem && $validated['post_type'] !== 'story') {
            $caption = $publisher->generateProductCaption($company, $catalogItem);
        }

        $action = $validated['action'];
        $scheduledAt = null;
        if ($action === 'schedule') {
            $tz = trim((string) ($company->settings['booking_timezone'] ?? 'Asia/Riyadh')) ?: 'Asia/Riyadh';
            $scheduledAt = !empty($validated['scheduled_at'])
                ? Carbon::parse($validated['scheduled_at'], $tz)->setTimezone(config('app.timezone', 'UTC'))
                : Carbon::now()->addHour();
        }

        $post = InstagramPost::create([
            'company_id' => $company->id,
            'catalog_item_id' => $catalogItem?->id,
            'post_type' => $validated['post_type'],
            'caption' => $caption !== '' ? $caption : null,
            'media_urls' => $mediaUrls,
            'status' => $action === 'schedule' ? 'scheduled' : 'draft',
            'scheduled_at' => $scheduledAt,
        ]);

        if ($action === 'publish_now') {
            $pubRes = $publisher->publishPost($post);
            if (empty($pubRes['ok'])) {
                return response()->json([
                    'message' => $pubRes['error'] ?? 'تعذر النشر على انستقرام',
                    'post' => $post->fresh('catalogItem'),
                ], 422);
            }

            return response()->json([
                'message' => 'تم نشر المحتوى على انستقرام وربطه بالمنتج بنجاح!',
                'post' => $pubRes['post'],
            ], 201);
        }

        return response()->json([
            'message' => $action === 'schedule' ? 'تمت جدولة المنشور للنشر التلقائي بنجاح' : 'تم حفظ المسودة بنجاح',
            'post' => $post->load('catalogItem'),
        ], 201);
    }

    public function publishInstagramPostNow(Request $request, int $id, InstagramPublishingService $publisher): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $post = InstagramPost::where('company_id', $company->id)->findOrFail($id);
        $res = $publisher->publishPost($post);

        if (empty($res['ok'])) {
            return response()->json([
                'message' => $res['error'] ?? 'تعذر النشر الآن',
                'post' => $post->fresh('catalogItem'),
            ], 422);
        }

        return response()->json([
            'message' => 'تم النشر على انستقرام بنجاح',
            'post' => $res['post'],
        ]);
    }

    public function linkInstagramPostProduct(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $post = InstagramPost::where('company_id', $company->id)->findOrFail($id);
        $validated = $request->validate([
            'catalog_item_id' => 'nullable|integer',
        ]);

        $itemId = null;
        if (!empty($validated['catalog_item_id'])) {
            $item = CatalogItem::where('company_id', $company->id)->findOrFail((int) $validated['catalog_item_id']);
            $itemId = $item->id;
        }

        $post->update(['catalog_item_id' => $itemId]);

        return response()->json([
            'message' => $itemId ? 'تم ربط المنشور بالمنتج بنجاح' : 'تم فك ربط المنتج',
            'post' => $post->fresh('catalogItem'),
        ]);
    }

    public function importInstagramPosts(Request $request, InstagramPublishingService $publisher): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $res = $publisher->importExistingMedia($company);
        if (empty($res['ok'])) {
            return response()->json(['message' => $res['error'] ?? 'تعذر استيراد المنشورات'], 422);
        }

        return response()->json([
            'message' => "تم فحص الحساب واستيراد {$res['imported']} منشور جديد بنجاح",
            'imported' => $res['imported'],
        ]);
    }

    public function syncInstagramPosts(Request $request, InstagramPublishingService $publisher): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $res = $publisher->syncAllMediaAndMetrics($company);
        if (empty($res['ok'])) {
            return response()->json(['message' => $res['error'] ?? 'تعذر مزامنة المنشورات والستوري'], 422);
        }

        $parts = [];
        if (($res['synced'] ?? 0) > 0) {
            $parts[] = "{$res['synced']} منشور جديد";
        }
        if (($res['stories_synced'] ?? 0) > 0) {
            $parts[] = "{$res['stories_synced']} ستوري جديدة";
        }
        $summaryText = !empty($parts) ? implode(' و ', $parts) : 'تحديث كافة الأرقام والإحصاءات';

        return response()->json([
            'message' => "تمت المزامنة بنجاح: {$summaryText} (تم تحديث {$res['updated']} سجل)",
            'synced' => $res['synced'] ?? 0,
            'stories_synced' => $res['stories_synced'] ?? 0,
            'updated' => $res['updated'] ?? 0,
            'warnings' => $res['warnings'] ?? [],
        ]);
    }

    public function updateInstagramPost(Request $request, int $id, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $post = InstagramPost::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'admin_notes' => 'nullable|string|max:2000',
            'catalog_item_id' => 'nullable|integer',
            'comments_enabled' => 'nullable|boolean',
            'caption' => 'nullable|string|max:2200',
            'media_urls' => 'nullable|array|min:1|max:10',
            'media_urls.*' => 'required|string|max:1000',
            'post_type' => 'nullable|in:feed,carousel,story',
            'scheduled_at' => 'nullable|date',
            'status' => 'nullable|in:draft,scheduled',
        ]);

        $updates = [];

        if ($request->exists('admin_notes')) {
            $notes = trim((string) ($validated['admin_notes'] ?? ''));
            $updates['admin_notes'] = $notes !== '' ? $notes : null;
        }

        if ($request->exists('catalog_item_id')) {
            if (!empty($validated['catalog_item_id'])) {
                $item = CatalogItem::where('company_id', $company->id)->findOrFail((int) $validated['catalog_item_id']);
                $updates['catalog_item_id'] = $item->id;
            } else {
                $updates['catalog_item_id'] = null;
            }
        }

        if ($post->status !== 'published') {
            if ($request->exists('caption')) {
                $caption = trim((string) ($validated['caption'] ?? ''));
                $updates['caption'] = $caption !== '' ? $caption : null;
            }
            if ($request->exists('media_urls') && !empty($validated['media_urls'])) {
                $updates['media_urls'] = array_values(array_filter(array_map('trim', (array) $validated['media_urls'])));
            }
            if ($request->exists('post_type') && !empty($validated['post_type'])) {
                $updates['post_type'] = $validated['post_type'];
            }
            if ($request->exists('scheduled_at')) {
                if (!empty($validated['scheduled_at'])) {
                    $tz = trim((string) ($company->settings['booking_timezone'] ?? 'Asia/Riyadh')) ?: 'Asia/Riyadh';
                    $updates['scheduled_at'] = Carbon::parse($validated['scheduled_at'], $tz)->setTimezone(config('app.timezone', 'UTC'));
                } else {
                    $updates['scheduled_at'] = null;
                }
            }
            if ($request->exists('status') && !empty($validated['status'])) {
                $updates['status'] = $validated['status'];
            }
            if ($request->exists('comments_enabled')) {
                $updates['comments_enabled'] = (bool) $validated['comments_enabled'];
            }
        } elseif ($request->exists('comments_enabled') && (bool) $validated['comments_enabled'] !== (bool) $post->comments_enabled) {
            if ($post->instagram_media_id) {
                $igRes = $igService->updateMediaCommentStatus(
                    $company,
                    (string) $post->instagram_media_id,
                    (bool) $validated['comments_enabled']
                );
                if (empty($igRes['success'])) {
                    return response()->json([
                        'message' => $igRes['error'] ?? 'تعذر تحديث حالة التعليقات على إنستقرام',
                    ], 422);
                }
            }
            $updates['comments_enabled'] = (bool) $validated['comments_enabled'];
        }

        if (!empty($updates)) {
            $post->update($updates);
        }

        $fresh = $post->fresh('catalogItem');
        $arr = $fresh->toArray();
        $arr['status_label'] = $fresh->statusLabelArabic();

        return response()->json([
            'message' => 'تم حفظ تعديلات المنشور بنجاح',
            'post' => $arr,
        ]);
    }

    public function republishInstagramPost(Request $request, int $id, InstagramPublishingService $publisher): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $source = InstagramPost::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'caption' => 'nullable|string|max:2200',
            'catalog_item_id' => 'nullable|integer',
            'media_urls' => 'nullable|array|min:1|max:10',
            'media_urls.*' => 'required|string|max:1000',
            'post_type' => 'nullable|in:feed,carousel,story',
            'action' => 'nullable|in:publish_now,schedule,draft',
            'scheduled_at' => 'nullable|date',
            'admin_notes' => 'nullable|string|max:2000',
        ]);

        $catalogItemId = $source->catalog_item_id;
        if ($request->exists('catalog_item_id')) {
            $catalogItemId = !empty($validated['catalog_item_id'])
                ? CatalogItem::where('company_id', $company->id)->findOrFail((int) $validated['catalog_item_id'])->id
                : null;
        }

        $mediaUrls = $request->exists('media_urls') && !empty($validated['media_urls'])
            ? array_values(array_filter(array_map('trim', (array) $validated['media_urls'])))
            : array_values((array) ($source->media_urls ?? []));

        if (empty($mediaUrls)) {
            return response()->json(['message' => 'لا توجد صور أو وسائط في هذا المنشور لإعادة نشرها'], 422);
        }

        $action = $validated['action'] ?? 'publish_now';
        $scheduledAt = null;
        if ($action === 'schedule') {
            $tz = trim((string) ($company->settings['booking_timezone'] ?? 'Asia/Riyadh')) ?: 'Asia/Riyadh';
            $scheduledAt = !empty($validated['scheduled_at'])
                ? Carbon::parse($validated['scheduled_at'], $tz)->setTimezone(config('app.timezone', 'UTC'))
                : Carbon::now()->addHour();
        }

        $caption = $request->exists('caption')
            ? trim((string) ($validated['caption'] ?? ''))
            : trim((string) ($source->caption ?? ''));

        $adminNotes = $request->exists('admin_notes')
            ? trim((string) ($validated['admin_notes'] ?? ''))
            : trim((string) ($source->admin_notes ?? ''));

        $clone = InstagramPost::create([
            'company_id' => $company->id,
            'catalog_item_id' => $catalogItemId,
            'post_type' => $validated['post_type'] ?? $source->post_type ?? 'feed',
            'caption' => $caption !== '' ? $caption : null,
            'media_urls' => $mediaUrls,
            'admin_notes' => $adminNotes !== '' ? $adminNotes : null,
            'status' => $action === 'schedule' ? 'scheduled' : 'draft',
            'scheduled_at' => $scheduledAt,
        ]);

        if ($action === 'publish_now') {
            $pubRes = $publisher->publishPost($clone);
            if (empty($pubRes['ok'])) {
                return response()->json([
                    'message' => $pubRes['error'] ?? 'تعذر إعادة النشر على إنستقرام',
                    'post' => $clone->fresh('catalogItem'),
                ], 422);
            }

            return response()->json([
                'message' => 'تم استنساخ المنشور ونشره على إنستقرام بنجاح!',
                'post' => $pubRes['post'],
            ], 201);
        }

        return response()->json([
            'message' => $action === 'schedule' ? 'تم استنساخ وجدولة المنشور بنجاح' : 'تم حفظ نسخة مسودة جديدة بنجاح',
            'post' => $clone->load('catalogItem'),
        ], 201);
    }

    public function instagramPostComments(Request $request, int $id, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $post = InstagramPost::where('company_id', $company->id)->findOrFail($id);
        if (!$post->instagram_media_id) {
            return response()->json([
                'comments' => [],
                'comments_enabled' => (bool) $post->comments_enabled,
                'message' => 'هذا المنشور لم يُنشر بعد على إنستقرام',
            ]);
        }

        $res = $igService->fetchMediaComments($company, (string) $post->instagram_media_id);
        if (empty($res['success'])) {
            return response()->json(['message' => $res['error'] ?? 'تعذر جلب التعليقات'], 422);
        }

        $comments = (array) ($res['comments'] ?? []);
        if (count($comments) > (int) $post->comments_count) {
            $post->update(['comments_count' => count($comments)]);
        }

        return response()->json([
            'post_id' => $post->id,
            'comments_enabled' => (bool) $post->comments_enabled,
            'comments' => $comments,
        ]);
    }

    public function replyInstagramPostComment(Request $request, int $id, string $commentId, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $post = InstagramPost::where('company_id', $company->id)->findOrFail($id);
        $validated = $request->validate([
            'reply' => 'required|string|max:1000',
        ]);

        $res = $igService->replyToComment($company, $commentId, $validated['reply']);
        if (empty($res['success'])) {
            return response()->json(['message' => $res['error'] ?? 'تعذر إرسال الرد على التعليق'], 422);
        }

        $post->increment('comments_count');

        return response()->json([
            'message' => 'تم إرسال الرد على التعليق بنجاح',
            'reply_id' => $res['data']['id'] ?? $res['reply_id'] ?? null,
        ]);
    }

    public function toggleHideInstagramPostComment(Request $request, int $id, string $commentId, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        InstagramPost::where('company_id', $company->id)->findOrFail($id);
        $validated = $request->validate([
            'hide' => 'required|boolean',
        ]);

        $hide = (bool) $validated['hide'];
        $res = $igService->toggleHideComment($company, $commentId, $hide);
        if (empty($res['success'])) {
            return response()->json(['message' => $res['error'] ?? 'تعذر تحديث حالة إخفاء التعليق'], 422);
        }

        return response()->json([
            'message' => $hide ? 'تم إخفاء التعليق عن المتابعين' : 'تم إظهار التعليق للجميع',
            'hidden' => $hide,
        ]);
    }

    public function deleteInstagramPostComment(Request $request, int $id, string $commentId, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $post = InstagramPost::where('company_id', $company->id)->findOrFail($id);
        $res = $igService->deleteComment($company, $commentId);
        if (empty($res['success'])) {
            return response()->json(['message' => $res['error'] ?? 'تعذر حذف التعليق من إنستقرام'], 422);
        }

        if ($post->comments_count > 0) {
            $post->decrement('comments_count');
        }

        return response()->json(['message' => 'تم حذف التعليق بنجاح']);
    }

    public function deleteInstagramPost(Request $request, int $id, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $post = InstagramPost::where('company_id', $company->id)->findOrFail($id);
        $deleteFromIg = $request->boolean('delete_from_instagram', false);
        $forceLocal = $request->boolean('force_local', false);
        $deletedFromInstagram = false;

        if ($deleteFromIg && $post->instagram_media_id) {
            $delRes = $igService->deletePublishedMedia($company, (string) $post->instagram_media_id);
            if (empty($delRes['success'])) {
                if (!$forceLocal) {
                    return response()->json([
                        'message' => $delRes['error'] ?? 'تعذر الحذف من إنستقرام (قد يتطلب حساب إنستقرام مربوطاً بصفحة فيسبوك أو لا يدعم حذف الستوري).',
                        'instagram_delete_failed' => true,
                    ], 422);
                }
            } else {
                $deletedFromInstagram = true;
            }
        }

        $post->delete();

        return response()->json([
            'message' => $deletedFromInstagram
                ? 'تم حذف المنشور من إنستقرام ومن لوحة SmartOra بنجاح'
                : 'تم حذف السجل من لوحة SmartOra بنجاح',
            'deleted_from_instagram' => $deletedFromInstagram,
        ]);
    }

    public function instagramAnalytics(Request $request, InstagramPublishingService $publisher): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $posts = InstagramPost::with('catalogItem:id,name,price,currency,image_url')
            ->where('company_id', $company->id)
            ->get();

        $totalLikes = (int) $posts->sum('likes_count');
        $totalViews = (int) $posts->sum('views_count');
        $totalReach = (int) $posts->sum('reach_count');
        $totalSaved = (int) $posts->sum('saved_count');
        $totalShares = (int) $posts->sum('shares_count');
        $totalComments = (int) $posts->sum('comments_count');
        $totalDm = (int) $posts->sum('dm_inquiries_count');
        $totalOrders = (int) $posts->sum('orders_count');
        $totalRevenue = round((float) $posts->sum('orders_revenue'), 2);
        $totalEngagements = $totalLikes + $totalComments + $totalDm;

        $topPosts = $posts->sortByDesc(fn(InstagramPost $p) => ($p->orders_revenue * 1000) + $p->views_count + ($p->likes_count * 5) + $p->comments_count + $p->dm_inquiries_count)
            ->take(20)
            ->values()
            ->map(function (InstagramPost $p) {
                $eng = $p->comments_count + $p->dm_inquiries_count;
                return [
                    'id' => $p->id,
                    'post_type' => $p->post_type,
                    'caption' => $p->caption,
                    'permalink' => $p->permalink,
                    'status' => $p->status,
                    'status_label' => $p->statusLabelArabic(),
                    'is_story_expired' => (bool) $p->is_story_expired,
                    'catalog_item' => $p->catalogItem,
                    'likes_count' => (int) $p->likes_count,
                    'views_count' => (int) $p->views_count,
                    'reach_count' => (int) $p->reach_count,
                    'saved_count' => (int) $p->saved_count,
                    'shares_count' => (int) $p->shares_count,
                    'replies_count' => (int) $p->replies_count,
                    'exits_count' => (int) $p->exits_count,
                    'comments_count' => (int) $p->comments_count,
                    'dm_inquiries_count' => (int) $p->dm_inquiries_count,
                    'orders_count' => (int) $p->orders_count,
                    'orders_revenue' => (float) $p->orders_revenue,
                    'conversion_rate' => $eng > 0 ? round(($p->orders_count / $eng) * 100, 1) : 0,
                    'published_at' => $p->published_at?->format('Y-m-d H:i'),
                ];
            });

        return response()->json([
            'summary' => [
                'total_posts' => $posts->count(),
                'stories_count' => $posts->where('post_type', 'story')->count(),
                'published_posts' => $posts->where('status', 'published')->count(),
                'scheduled_posts' => $posts->where('status', 'scheduled')->count(),
                'published_last_24h' => $publisher->countPublishedLast24Hours($company),
                'daily_limit' => InstagramPublishingService::MAX_DAILY_POSTS,
                'total_likes' => $totalLikes,
                'total_views' => $totalViews,
                'total_reach' => $totalReach,
                'total_saved' => $totalSaved,
                'total_shares' => $totalShares,
                'total_comments' => $totalComments,
                'total_dm_inquiries' => $totalDm,
                'total_orders' => $totalOrders,
                'total_revenue' => $totalRevenue,
                'conversion_rate' => $totalEngagements > 0 ? round(($totalOrders / $totalEngagements) * 100, 1) : 0,
            ],
            'top_posts' => $topPosts,
        ]);
    }

    protected function buildMessengerPayload(Company $company, MessengerService $messengerService): array
    {
        $isOAuthConfigured = $messengerService->isOAuthConfigured();

        return [
            'connection_status' => $company->isMessengerConnected() ? 'connected' : 'disconnected',
            'connected_at' => $company->isMessengerConnected()
                ? ($company->messenger_connected_at?->format('d/m/Y H:i') ?? 'متصل')
                : null,
            'messenger_page_id' => $company->messenger_page_id,
            'messenger_page_name' => $company->messenger_page_name,
            'messenger_access_token' => $company->messenger_access_token,
            'messenger_verify_token' => $company->getEffectiveMessengerVerifyToken(),
            'messenger_app_secret' => $company->messenger_app_secret,
            'webhook_url' => url("/api/webhook/messenger/{$company->id}"),
            'comment_reply_enabled' => (bool) $company->messenger_comment_reply_enabled,
            'comment_keywords' => $company->messenger_comment_keywords ?? '',
            'comment_public_reply' => $company->messenger_comment_public_reply ?: 'أهلاً بك! تم إرسال كافة التفاصيل على ماسنجر 📩',
            'is_oauth_configured' => $isOAuthConfigured,
            'oauth_url' => $isOAuthConfigured ? $messengerService->buildOAuthUrl($company) : null,
        ];
    }

    public function messengerStatus(Request $request, MessengerService $messengerService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'messenger')) {
            return $resp;
        }

        return response()->json($this->buildMessengerPayload($company, $messengerService));
    }

    public function saveMessengerCredentials(Request $request, MessengerService $messengerService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'messenger')) {
            return $resp;
        }

        $validated = $request->validate([
            'messenger_page_id' => 'nullable|string|max:100',
            'messenger_page_name' => 'nullable|string|max:150',
            'messenger_access_token' => 'nullable|string',
            'messenger_verify_token' => 'nullable|string|max:120',
            'messenger_app_secret' => 'nullable|string|max:160',
        ]);

        $pageId = trim((string) ($validated['messenger_page_id'] ?? ''));
        $token = trim((string) ($validated['messenger_access_token'] ?? ''));

        $updates = [
            'messenger_page_id' => $pageId ?: null,
            'messenger_page_name' => trim((string) ($validated['messenger_page_name'] ?? '')) ?: null,
            'messenger_access_token' => $token ?: null,
            'messenger_verify_token' => trim((string) ($validated['messenger_verify_token'] ?? '')) ?: null,
        ];
        if ($request->exists('messenger_app_secret')) {
            $updates['messenger_app_secret'] = trim((string) ($validated['messenger_app_secret'] ?? '')) ?: null;
        }
        $company->update($updates);

        $fanCount = null;
        if ($token !== '') {
            $res = $messengerService->verifyConnection($pageId, $token);
            if (!empty($res['success'])) {
                $data = $res['data'] ?? [];
                $resolvedId = (string) ($data['id'] ?? $pageId);
                $resolvedName = $data['name'] ?? $company->messenger_page_name;
                $fanCount = isset($data['fan_count']) ? (int) $data['fan_count'] : null;

                $company->update([
                    'messenger_page_id' => $resolvedId ?: null,
                    'messenger_page_name' => $resolvedName ?: null,
                    'messenger_status' => 'connected',
                    'messenger_connected_at' => $company->messenger_connected_at ?? now(),
                ]);
            } else {
                $company->update(['messenger_status' => 'disconnected']);

                return response()->json(array_merge(
                    ['message' => 'تعذر التحقق من صفحة فيسبوك: ' . ($res['error'] ?? 'بيانات غير صحيحة')],
                    $this->buildMessengerPayload($company->fresh(), $messengerService)
                ), 422);
            }
        }

        return response()->json(array_merge(
            [
                'message' => 'تم حفظ وربط صفحة ماسنجر فيسبوك بنجاح!',
                'fan_count' => $fanCount,
            ],
            $this->buildMessengerPayload($company->fresh(), $messengerService)
        ));
    }

    public function disconnectMessenger(Request $request, MessengerService $messengerService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'messenger')) {
            return $resp;
        }

        $company->update([
            'messenger_page_id' => null,
            'messenger_page_name' => null,
            'messenger_access_token' => null,
            'messenger_status' => 'disconnected',
            'messenger_connected_at' => null,
        ]);

        return response()->json(array_merge(
            ['message' => 'تم فصل صفحة ماسنجر فيسبوك بنجاح'],
            $this->buildMessengerPayload($company->fresh(), $messengerService)
        ));
    }

    public function resubscribeMessengerWebhook(Request $request, MessengerService $messengerService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'messenger')) {
            return $resp;
        }

        $res = $messengerService->subscribePageWebhook($company);
        if (empty($res['success'])) {
            return response()->json(['message' => $res['error'] ?? 'تعذر تجديد اشتراك Webhook لفيسبوك'], 422);
        }

        return response()->json(array_merge(
            ['message' => $res['message']],
            $this->buildMessengerPayload($company->fresh(), $messengerService)
        ));
    }

    public function saveMessengerComments(Request $request, MessengerService $messengerService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'messenger')) {
            return $resp;
        }

        $validated = $request->validate([
            'comment_reply_enabled' => 'required|boolean',
            'comment_keywords' => 'nullable|string|max:1000',
            'comment_public_reply' => 'nullable|string|max:500',
        ]);

        $company->update([
            'messenger_comment_reply_enabled' => (bool) $validated['comment_reply_enabled'],
            'messenger_comment_keywords' => trim((string) ($validated['comment_keywords'] ?? '')) ?: null,
            'messenger_comment_public_reply' => trim((string) ($validated['comment_public_reply'] ?? '')) ?: null,
        ]);

        return response()->json(array_merge(
            ['message' => 'تم حفظ إعدادات الرد على تعليقات فيسبوك بنجاح'],
            $this->buildMessengerPayload($company->fresh(), $messengerService)
        ));
    }

    public function resubscribeInstagramWebhook(Request $request, InstagramService $igService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        if (!$company->isInstagramConnected()) {
            return response()->json(['message' => 'الحساب غير متصل. يرجى إتمام الربط أولاً.'], 422);
        }

        $result = $igService->resubscribeWebhook($company);

        return response()->json(array_merge(
            ['message' => $result['success'] ? '✅ تم تجديد اشتراك Webhook — البوت سيرد الآن على الرسائل' : ('⚠️ فشل الاشتراك: ' . ($result['error'] ?? 'خطأ غير معروف'))],
            $this->buildInstagramPayload($company->fresh(), $igService)
        ), $result['success'] ? 200 : 422);
    }

    public function uploadInstagramMedia(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'instagram')) {
            return $resp;
        }

        $request->validate([
            'file' => 'required|file|mimes:jpeg,jpg,png,webp,gif,mp4,mov|max:51200', // 50 MB
        ]);

        $path = InstagramPublishingService::storeUploadedMediaFile(
            $request->file('file'),
            "instagram-media/{$company->id}"
        );

        $baseUrl = InstagramPublishingService::resolvePublicBaseUrl($request);
        $publicUrl = "{$baseUrl}/api/public-media/{$path}";

        return response()->json([
            'message' => 'تم رفع الملف بنجاح',
            'url'     => $publicUrl,
        ]);
    }

    public function servePublicMedia(string $path)
    {
        $clean = ltrim(str_replace('\\', '/', $path), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            abort(404);
        }

        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        if (!$disk->exists($clean)) {
            abort(404);
        }

        $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'mp4' => 'video/mp4',
            'mov' => 'video/quicktime',
            'webm' => 'video/webm',
            default => $disk->mimeType($clean) ?: 'application/octet-stream',
        };

        return response()->file($disk->path($clean), [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function simulateMessengerReply(Request $request, AiChatService $aiService): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureChannel($company, 'messenger')) {
            return $resp;
        }

        $validated = $request->validate([
            'message' => 'required|string|max:2000',
        ]);

        $res = $aiService->handleCustomerMessage(
            $company,
            'fb:simulator_preview',
            trim($validated['message']),
            'messenger',
            'عميل ماسنجر تجريبي'
        );

        return response()->json([
            'reply' => $res['reply'] ?? '',
            'engine' => $res['engine'] ?? null,
        ]);
    }

    /**
     * Return safe SendPulse Instagram DM configuration for the active store.
     */
    public function sendpulseStatus(Request $request, SendPulseInstagramService $sendPulse): JsonResponse
    {
        return $this->handleSendpulseStatus($request, $sendPulse, 'instagram');
    }

    public function sendpulseMessengerStatus(Request $request, SendPulseInstagramService $sendPulse): JsonResponse
    {
        return $this->handleSendpulseStatus($request, $sendPulse, 'messenger');
    }

    protected function handleSendpulseStatus(Request $request, SendPulseInstagramService $sendPulse, string $channel): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }

        return response()->json([
            'sendpulse' => $sendPulse->getSafeConfig($company, $channel),
            'is_super_admin' => $request->user()?->role === 'super_admin',
        ]);
    }

    /**
     * Save SendPulse credentials (Agency master or per-store), verify OAuth2 token, sync bots, and bind store bot_id.
     */
    public function saveSendpulseCredentials(Request $request, SendPulseInstagramService $sendPulse): JsonResponse
    {
        return $this->handleSaveSendpulseCredentials($request, $sendPulse, 'instagram');
    }

    public function saveSendpulseMessengerCredentials(Request $request, SendPulseInstagramService $sendPulse): JsonResponse
    {
        return $this->handleSaveSendpulseCredentials($request, $sendPulse, 'messenger');
    }

    protected function handleSaveSendpulseCredentials(Request $request, SendPulseInstagramService $sendPulse, string $channel): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }

        $validated = $request->validate([
            'credential_mode' => 'required|in:agency,custom',
            'client_id' => 'nullable|string|max:200',
            'client_secret' => 'nullable|string|max:300',
            'bot_id' => 'nullable|string|max:160',
            'bot_name' => 'nullable|string|max:160',
            'enabled' => 'nullable|boolean',
            'auto_reply_dm' => 'nullable|boolean',
        ]);

        $key = $sendPulse->settingsKeyForChannel($channel);
        $channelLabel = $channel === 'messenger' ? 'ماسنجر فيسبوك' : 'إنستقرام';
        $isSuperAdmin = $request->user()?->role === 'super_admin';
        $mode = $validated['credential_mode'];
        $inputClientId = trim((string) ($validated['client_id'] ?? ''));
        $inputClientSecret = trim((string) ($validated['client_secret'] ?? ''));

        $settings = is_array($company->settings) ? $company->settings : [];
        $cfg = is_array($settings[$key] ?? null) ? $settings[$key] : [];
        $cfg['credential_mode'] = $mode;

        if ($mode === 'agency') {
            // Super admin can save/update shared Agency master credentials directly from UI
            if ($inputClientId !== '' && $inputClientSecret !== '') {
                if (!$isSuperAdmin) {
                    return response()->json([
                        'message' => 'تحديث مفاتيح حساب الوكالة الموحّد متاح للسوبر أدمن فقط.',
                    ], 403);
                }
                $authCheck = $sendPulse->requestAccessToken($inputClientId, $inputClientSecret, true);
                if (!$authCheck['ok']) {
                    return response()->json(['message' => $authCheck['message']], 422);
                }
                $sendPulse->saveAgencyCredentials($inputClientId, $inputClientSecret);
            }
        } else {
            if ($inputClientId !== '') {
                $cfg['client_id'] = $inputClientId;
            }
            if ($inputClientSecret !== '') {
                $effectiveId = $cfg['client_id'] ?? '';
                if ($effectiveId === '') {
                    return response()->json(['message' => 'يرجى إدخال Client ID الخاص بـ SendPulse.'], 422);
                }
                $authCheck = $sendPulse->requestAccessToken($effectiveId, $inputClientSecret, true);
                if (!$authCheck['ok']) {
                    return response()->json(['message' => $authCheck['message']], 422);
                }
                $cfg['client_secret_encrypted'] = Crypt::encryptString($inputClientSecret);
                $cfg['client_secret_masked'] = $sendPulse->maskSecret($inputClientSecret);
            }
        }

        if (array_key_exists('bot_id', $validated)) {
            $cfg['bot_id'] = trim((string) ($validated['bot_id'] ?? ''));
        }
        if (array_key_exists('bot_name', $validated)) {
            $cfg['bot_name'] = trim((string) ($validated['bot_name'] ?? ''));
        }
        if (array_key_exists('enabled', $validated) && $validated['enabled'] !== null) {
            $cfg['enabled'] = (bool) $validated['enabled'];
        }
        if (array_key_exists('auto_reply_dm', $validated) && $validated['auto_reply_dm'] !== null) {
            $cfg['auto_reply_dm'] = (bool) $validated['auto_reply_dm'];
        }

        $settings[$key] = $cfg;
        $company->update(['settings' => $settings]);

        // Fetch live bots from SendPulse if credentials are available
        $creds = $sendPulse->resolveCredentials($company->fresh(), $channel);
        $botsSynced = 0;
        if ($creds) {
            $botsRes = $sendPulse->listBots($creds['client_id'], $creds['client_secret'], $channel);
            if ($botsRes['ok']) {
                $bots = $botsRes['bots'];
                $botsSynced = count($bots);
                $freshSettings = is_array($company->fresh()->settings) ? $company->fresh()->settings : [];
                $freshCfg = is_array($freshSettings[$key] ?? null) ? $freshSettings[$key] : [];
                $freshCfg['bots'] = $bots;
                $freshCfg['last_synced_at'] = Carbon::now()->format('Y-m-d H:i:s');

                if (empty($freshCfg['bot_id']) && count($bots) === 1) {
                    $freshCfg['bot_id'] = $bots[0]['id'];
                    $freshCfg['bot_alt_id'] = (string) ($bots[0]['alt_id'] ?? '');
                    $freshCfg['bot_page_id'] = (string) ($bots[0]['page_id'] ?? '');
                    $freshCfg['bot_name'] = $bots[0]['name'];
                } elseif (!empty($freshCfg['bot_id'])) {
                    $matched = collect($bots)->firstWhere('id', $freshCfg['bot_id'])
                        ?? collect($bots)->firstWhere('alt_id', $freshCfg['bot_id']);
                    if ($matched) {
                        $freshCfg['bot_name'] = $matched['name'];
                        $freshCfg['bot_alt_id'] = (string) ($matched['alt_id'] ?? '');
                        $freshCfg['bot_page_id'] = (string) ($matched['page_id'] ?? '');
                    }
                }

                $freshSettings[$key] = $freshCfg;
                $company->update(['settings' => $freshSettings]);
            }
        }

        return response()->json([
            'message' => $botsSynced > 0
                ? "تم حفظ إعدادات SendPulse ومزامنة {$botsSynced} بوت {$channelLabel} بنجاح"
                : 'تم حفظ إعدادات SendPulse بنجاح',
            'sendpulse' => $sendPulse->getSafeConfig($company->fresh(), $channel),
        ]);
    }

    /**
     * Re-sync bots list from SendPulse account.
     */
    public function syncSendpulseBots(Request $request, SendPulseInstagramService $sendPulse): JsonResponse
    {
        return $this->handleSyncSendpulseBots($request, $sendPulse, 'instagram');
    }

    public function syncSendpulseMessengerBots(Request $request, SendPulseInstagramService $sendPulse): JsonResponse
    {
        return $this->handleSyncSendpulseBots($request, $sendPulse, 'messenger');
    }

    protected function handleSyncSendpulseBots(Request $request, SendPulseInstagramService $sendPulse, string $channel): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }

        $creds = $sendPulse->resolveCredentials($company, $channel);
        if (!$creds) {
            return response()->json(['message' => 'يرجى حفظ مفاتيح SendPulse API أولاً.'], 422);
        }

        $botsRes = $sendPulse->listBots($creds['client_id'], $creds['client_secret'], $channel);
        if (!$botsRes['ok']) {
            return response()->json(['message' => $botsRes['message'] ?? 'تعذرت مزامنة البوتات'], 422);
        }

        $key = $sendPulse->settingsKeyForChannel($channel);
        $settings = is_array($company->settings) ? $company->settings : [];
        $cfg = is_array($settings[$key] ?? null) ? $settings[$key] : [];
        $cfg['bots'] = $botsRes['bots'];
        $cfg['last_synced_at'] = Carbon::now()->format('Y-m-d H:i:s');

        if (!empty($cfg['bot_id'])) {
            $matched = collect($botsRes['bots'])->firstWhere('id', $cfg['bot_id'])
                ?? collect($botsRes['bots'])->firstWhere('alt_id', $cfg['bot_id']);
            if ($matched) {
                $cfg['bot_name'] = $matched['name'];
                $cfg['bot_alt_id'] = (string) ($matched['alt_id'] ?? '');
                $cfg['bot_page_id'] = (string) ($matched['page_id'] ?? '');
            }
        }

        $settings[$key] = $cfg;
        $company->update(['settings' => $settings]);

        return response()->json([
            'message' => 'تم تحديث قائمة بوتات SendPulse (' . count($botsRes['bots']) . ' بوت)',
            'sendpulse' => $sendPulse->getSafeConfig($company->fresh(), $channel),
        ]);
    }

    /**
     * Disconnect SendPulse from this store (does not delete shared agency keys).
     */
    public function disconnectSendpulse(Request $request, SendPulseInstagramService $sendPulse): JsonResponse
    {
        return $this->handleDisconnectSendpulse($request, $sendPulse, 'instagram');
    }

    public function disconnectSendpulseMessenger(Request $request, SendPulseInstagramService $sendPulse): JsonResponse
    {
        return $this->handleDisconnectSendpulse($request, $sendPulse, 'messenger');
    }

    protected function handleDisconnectSendpulse(Request $request, SendPulseInstagramService $sendPulse, string $channel): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }

        $key = $sendPulse->settingsKeyForChannel($channel);
        $settings = is_array($company->settings) ? $company->settings : [];
        $cfg = is_array($settings[$key] ?? null) ? $settings[$key] : [];
        $cfg['enabled'] = false;
        $cfg['bot_id'] = '';
        $cfg['bot_alt_id'] = '';
        $cfg['bot_page_id'] = '';
        $cfg['bot_name'] = '';
        unset($cfg['client_secret_encrypted'], $cfg['client_secret_masked']);
        $settings[$key] = $cfg;
        $company->update(['settings' => $settings]);

        return response()->json([
            'message' => 'تم فصل ربط SendPulse عن هذا المتجر بنجاح',
            'sendpulse' => $sendPulse->getSafeConfig($company->fresh(), $channel),
        ]);
    }

    /**
     * Simulate an incoming SendPulse DM through AiChatService.
     */
    public function simulateSendpulseMessage(Request $request, AiChatService $aiService): JsonResponse
    {
        return $this->handleSimulateSendpulseMessage($request, $aiService, 'instagram');
    }

    public function simulateSendpulseMessengerMessage(Request $request, AiChatService $aiService): JsonResponse
    {
        return $this->handleSimulateSendpulseMessage($request, $aiService, 'messenger');
    }

    protected function handleSimulateSendpulseMessage(Request $request, AiChatService $aiService, string $channel): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }

        $validated = $request->validate([
            'message' => 'required|string|max:2000',
        ]);

        $isMessenger = $channel === 'messenger';
        $res = $aiService->handleCustomerMessage(
            $company,
            $isMessenger ? 'sp_fb:simulator_preview' : 'sp:simulator_preview',
            trim($validated['message']),
            $isMessenger ? 'messenger' : 'instagram',
            $isMessenger ? 'عميل ماسنجر تجريبي' : '@عميل_تجريبي',
            null,
            ['source' => $isMessenger ? 'sendpulse_messenger_dm' : 'sendpulse_instagram_dm']
        );

        return response()->json([
            'reply' => trim(str_replace('**', '', (string) ($res['reply'] ?? ''))),
            'engine' => $res['engine'] ?? null,
            'conversation_id' => $res['conversation_id'] ?? null,
        ]);
    }
}
