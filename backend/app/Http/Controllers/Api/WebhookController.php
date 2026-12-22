<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessInboundWebhookJob;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\InstagramPost;
use App\Services\AiChatService;
use App\Services\AudioTranscriptionService;
use App\Services\InstagramService;
use App\Services\MediaAttachmentService;
use App\Services\MessengerService;
use App\Services\MetaWhatsAppService;
use App\Services\SendPulseInstagramService;
use App\Services\WahaWhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __construct(
        protected AiChatService $aiChatService,
        protected WahaWhatsAppService $wahaService
    ) {}

    /**
     * Inbound WhatsApp Webhook (From n8n / WAHA / Meta / Direct API).
     * Resolves the exact tenant company strictly by WAHA session or receiving WhatsApp number
     * and returns the reply + exact WAHA session to send from.
     */
    public function whatsapp(Request $request): JsonResponse
    {
        return $this->processInboundWebhook($request, autoSendViaWaha: false);
    }

    /**
     * Direct WAHA Inbound Webhook (WAHA -> Laravel directly without n8n).
     * Processes the message for the exact company owning the WAHA session
     * and sends the reply directly from that company's own WAHA session.
     */
    public function waha(Request $request): JsonResponse
    {
        $event = $request->input('event');
        if (is_string($event) && $event !== '' && !in_array($event, ['message', 'message.any'], true)) {
            return response()->json([
                'status' => 'ignored',
                'message' => "Non-message event ({$event}) ignored",
            ]);
        }

        if ($this->shouldQueueWebhooks($request)) {
            ProcessInboundWebhookJob::dispatch('waha', $request->all(), null);

            return response()->json(['status' => 'queued'], 200);
        }

        return $this->processInboundWebhook($request, autoSendViaWaha: true);
    }

    protected function shouldQueueWebhooks(Request $request): bool
    {
        if ($request->attributes->get('_from_queue') === true) {
            return false;
        }

        return config('queue.default', 'sync') !== 'sync';
    }

    /**
     * Meta WhatsApp Cloud API Webhook Verification (GET).
     * Validates the hub.verify_token and echoes back hub.challenge to Meta.
     */
    public function verifyMetaWebhook(Request $request, ?string $company = null): Response
    {
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $token = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        Log::info('Meta Webhook Verification received', [
            'mode' => $mode,
            'token' => $token,
            'company' => $company,
        ]);

        if ($mode === 'subscribe') {
            if ($company) {
                $targetCompany = Company::where('id', $company)
                    ->orWhere('slug', $company)
                    ->first();

                if ($targetCompany && ($token === $targetCompany->getEffectiveVerifyToken() || $token === $targetCompany->meta_verify_token)) {
                    return response($challenge, 200)->header('Content-Type', 'text/plain');
                }
            }

            // Global verification check
            $globalToken = env('META_VERIFY_TOKEN', 'smartora_meta_global_2026');
            if ($token === $globalToken || Company::where('meta_verify_token', $token)->exists()) {
                return response($challenge, 200)->header('Content-Type', 'text/plain');
            }
        }

        return response('Forbidden', 403);
    }

    /**
     * Resolve per-company App Secret (BYOA) or global secret, then validate X-Hub-Signature-256.
     */
    protected function resolveCompanySignatureSecret(?string $companyParam, string $column, callable $fallbackLookup): ?string
    {
        $resolved = null;
        if ($companyParam) {
            $resolved = Company::where('id', $companyParam)
                ->orWhere('slug', $companyParam)
                ->first();
        }
        if (!$resolved) {
            $resolved = $fallbackLookup();
        }

        $companySecret = $resolved ? trim((string) ($resolved->{$column} ?? '')) : '';
        return $companySecret !== '' ? $companySecret : null;
    }

    protected function isValidMetaSignature(Request $request, ?string $secret, bool $requireHeaderWhenSecretSet = true): bool
    {
        $secret = trim((string) $secret);
        if ($secret === '') {
            return true;
        }

        $signatureHeader = trim((string) $request->header('X-Hub-Signature-256', ''));
        if ($signatureHeader === '') {
            return !$requireHeaderWhenSecretSet;
        }

        $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);
        return hash_equals($expected, $signatureHeader);
    }

    /**
     * Meta WhatsApp Cloud API Inbound Messages (POST).
     * Receives message from Meta, finds tenant company, passes to AiChatService, and replies via Meta Graph API.
     */
    public function handleMetaWebhook(Request $request, ?string $company = null): JsonResponse
    {
        $payload = $request->all();
        $fromQueue = $request->attributes->get('_from_queue') === true;

        if (!$fromQueue) {
            $companySecret = $this->resolveCompanySignatureSecret($company, 'meta_app_secret', function () use ($payload) {
                $pid = (string) ($payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] ?? '');
                return $pid !== '' ? Company::where('meta_phone_number_id', $pid)->first() : null;
            });
            $globalWaSecret = trim((string) env('META_WHATSAPP_APP_SECRET', ''));

            if ($companySecret !== null) {
                if (!$this->isValidMetaSignature($request, $companySecret, true)) {
                    Log::warning('WhatsApp Meta webhook per-company signature mismatch rejected.');
                    return response()->json(['status' => 'forbidden'], 403);
                }
            } elseif ($globalWaSecret !== '' && !$this->isValidMetaSignature($request, $globalWaSecret, false)) {
                Log::warning('WhatsApp Meta webhook global signature mismatch rejected.');
                return response()->json(['status' => 'forbidden'], 403);
            }
        }

        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return response()->json(['status' => 'ignored'], 200);
        }

        if ($this->shouldQueueWebhooks($request)) {
            ProcessInboundWebhookJob::dispatch('meta_whatsapp', $payload, $company);

            return response()->json(['status' => 'queued'], 200);
        }

        $entries = $payload['entry'] ?? [];
        foreach ($entries as $entry) {
            $changes = $entry['changes'] ?? [];
            foreach ($changes as $change) {
                if (($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? [];
                $metadata = $value['metadata'] ?? [];
                $phoneNumberId = (string) ($metadata['phone_number_id'] ?? '');

                if (empty($value['messages']) || !is_array($value['messages'])) {
                    continue;
                }

                // Resolve company
                $targetCompany = null;
                if ($company) {
                    $targetCompany = Company::where('id', $company)
                        ->orWhere('slug', $company)
                        ->first();
                }

                if (!$targetCompany && $phoneNumberId) {
                    $targetCompany = Company::where('meta_phone_number_id', $phoneNumberId)->first();
                }

                if (!$targetCompany) {
                    Log::warning('Meta WhatsApp message received but company not resolved', [
                        'phone_number_id' => $phoneNumberId,
                        'company_param' => $company,
                    ]);
                    continue;
                }

                $metaService = app(MetaWhatsAppService::class);

                foreach ($value['messages'] as $msg) {
                    $from = $msg['from'] ?? null;
                    if (!$from) {
                        continue;
                    }

                    $text = '';
                    $isVoiceNote = false;
                    $mediaAttachment = null;
                    if (($msg['type'] ?? '') === 'text') {
                        $text = $msg['text']['body'] ?? '';
                    } elseif (($msg['type'] ?? '') === 'button') {
                        $text = $msg['button']['text'] ?? '';
                    } elseif (($msg['type'] ?? '') === 'interactive') {
                        $text = $msg['interactive']['button_reply']['title']
                            ?? ($msg['interactive']['list_reply']['title'] ?? '');
                    } elseif (($msg['type'] ?? '') === 'image') {
                        $mediaId = (string) ($msg['image']['id'] ?? '');
                        $mimeType = (string) ($msg['image']['mime_type'] ?? 'image/jpeg');
                        $mediaAttachment = app(MediaAttachmentService::class)->storeFromMetaWhatsApp($targetCompany, $mediaId, $mimeType);
                        $text = trim((string) ($msg['image']['caption'] ?? ''));
                        if ($text === '' && $mediaAttachment !== null) {
                            $text = '[مرفق صورة إيصال]';
                        }
                    } elseif (($msg['type'] ?? '') === 'audio' && $targetCompany->hasModule('voice_notes')) {
                        $mediaId = (string) ($msg['audio']['id'] ?? '');
                        $mimeType = (string) ($msg['audio']['mime_type'] ?? 'audio/ogg');
                        $tx = app(AudioTranscriptionService::class)->transcribeFromMeta($targetCompany, $mediaId, $mimeType);
                        if (!empty($tx['success']) && !empty($tx['text'])) {
                            $text = $tx['text'];
                            $isVoiceNote = true;
                        } else {
                            $metaService->sendText(
                                $targetCompany,
                                $from,
                                'عذراً، لم أتمكن من سماع الرسالة الصوتية بوضوح. يرجى كتابة رسالتك نصياً وسأخدمك فوراً.'
                            );
                            continue;
                        }
                    }

                    if (empty(trim($text)) && $mediaAttachment === null) {
                        continue;
                    }

                    $result = $this->aiChatService->handleCustomerMessage($targetCompany, $from, trim($text), 'whatsapp', null, $mediaAttachment);

                    if (!empty($result['reply'])) {
                        $metaService->sendText($targetCompany, $from, $result['reply']);
                    }
                }
            }
        }

        return response()->json(['status' => 'success'], 200);
    }

    /**
     * Official Meta Instagram Webhook Verification (GET).
     */
    public function verifyInstagramWebhook(Request $request, ?string $company = null): Response
    {
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $token = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        Log::info('Instagram Webhook Verification received', [
            'mode' => $mode,
            'token' => $token,
            'company' => $company,
        ]);

        if ($mode === 'subscribe') {
            if ($company) {
                $targetCompany = Company::where('id', $company)
                    ->orWhere('slug', $company)
                    ->first();

                if ($targetCompany && ($token === $targetCompany->getEffectiveInstagramVerifyToken() || $token === $targetCompany->instagram_verify_token)) {
                    return response($challenge, 200)->header('Content-Type', 'text/plain');
                }
            }

            $globalToken = (string) (config('services.meta_instagram.verify_token') ?: env('META_INSTAGRAM_VERIFY_TOKEN', 'smartora_ig_global_2026'));
            if ($token === $globalToken || Company::where('instagram_verify_token', $token)->exists()) {
                return response($challenge, 200)->header('Content-Type', 'text/plain');
            }
        }

        return response('Forbidden', 403);
    }

    /**
     * Official Meta Instagram Messaging & Comments Inbound Webhook (POST).
     * Handles Direct Messages (DM), Story Replies, and optional Comment-to-DM automation.
     */
    public function handleInstagramWebhook(Request $request, ?string $company = null): JsonResponse
    {
        $payload = $request->all();
        $fromQueue = $request->attributes->get('_from_queue') === true;

        if (!$fromQueue) {
            $signatureHeader = $request->header('X-Hub-Signature-256');
            Log::info('Instagram webhook received', [
                'company_param' => $company,
                'object' => $payload['object'] ?? null,
                'entries' => count($payload['entry'] ?? []),
                'has_sig' => !empty($signatureHeader),
            ]);

            // Per-company BYOA secret check first (strict), then optional global secret fallback
            $companySecret = $this->resolveCompanySignatureSecret($company, 'instagram_app_secret', function () use ($payload) {
                $entryId = (string) ($payload['entry'][0]['id'] ?? '');
                return $entryId !== '' ? Company::where('instagram_account_id', $entryId)->first() : null;
            });
            $globalIgSecret = trim((string) (config('services.meta_instagram.app_secret') ?: env('META_INSTAGRAM_APP_SECRET', '')));

            if ($companySecret !== null) {
                if (!$this->isValidMetaSignature($request, $companySecret, true)) {
                    Log::warning('Instagram webhook per-company signature mismatch rejected.');
                    return response()->json(['status' => 'forbidden'], 403);
                }
            } elseif ($globalIgSecret !== '' && !$this->isValidMetaSignature($request, $globalIgSecret, false)) {
                Log::warning('Instagram webhook signature mismatch rejected.');
                return response()->json(['status' => 'forbidden'], 403);
            }
        }

        if (($payload['object'] ?? null) !== 'instagram') {
            return response()->json(['status' => 'ignored'], 200);
        }

        if ($this->shouldQueueWebhooks($request)) {
            ProcessInboundWebhookJob::dispatch('instagram', $payload, $company);

            return response()->json(['status' => 'queued'], 200);
        }

        $instagramService = app(InstagramService::class);

        foreach (($payload['entry'] ?? []) as $entry) {
            $entryIgId = (string) ($entry['id'] ?? '');

            // Merge standard messaging[] events with changes[] when field === 'messages'
            $messagingEvents = is_array($entry['messaging'] ?? null) ? $entry['messaging'] : [];
            foreach (($entry['changes'] ?? []) as $chg) {
                if (($chg['field'] ?? null) === 'messages' && is_array($chg['value'] ?? null)) {
                    $messagingEvents[] = $chg['value'];
                }
            }

            // Branch A: Direct Messages, Story Replies, Postbacks, Quick Replies & Shared Posts
            foreach ($messagingEvents as $event) {
                $message = $event['message'] ?? null;
                $postback = $event['postback'] ?? null;
                if (!is_array($message) && !is_array($postback)) {
                    continue;
                }

                // Ignore echo messages sent by our own account or deleted messages
                if (is_array($message) && (!empty($message['is_echo']) || !empty($message['is_deleted']))) {
                    continue;
                }

                $quickReplyPayload = trim((string) ($message['quick_reply']['payload'] ?? ($postback['payload'] ?? '')));
                $text = $quickReplyPayload !== '' ? $quickReplyPayload : trim((string) ($message['text'] ?? ''));

                ['image_url' => $igImageUrl, 'audio_url' => $igAudioUrl, 'shared_media_id' => $sharedMediaId, 'shared_url' => $sharedUrl] = $this->extractMetaAttachmentUrls(
                    is_array($message) ? ($message['attachments'] ?? []) : []
                );
                $storyId = is_array($message) ? trim((string) ($message['reply_to']['story']['id'] ?? '')) : '';

                $senderId = (string) ($event['sender']['id'] ?? '');
                $recipientId = (string) ($event['recipient']['id'] ?? $entryIgId);

                if (($text === '' && $igImageUrl === '' && $igAudioUrl === '' && $storyId === '' && $sharedMediaId === '' && $sharedUrl === '') || $senderId === '') {
                    continue;
                }

                $targetCompany = $this->resolveInstagramCompany($company, $recipientId, $entryIgId);
                if (!$targetCompany) {
                    Log::warning('Instagram DM received but target company not found.', [
                        'recipient_id' => $recipientId,
                        'entry_id' => $entryIgId,
                        'company_param' => $company,
                    ]);
                    continue;
                }

                // Double safety check against self-reply echo loops
                if ($targetCompany->instagram_account_id && $senderId === (string) $targetCompany->instagram_account_id) {
                    continue;
                }

                $channelContext = null;
                $lookupMediaId = $storyId !== '' ? $storyId : $sharedMediaId;
                $linkedPost = $this->findInstagramPostForCompany($targetCompany, $lookupMediaId, $sharedUrl);
                if ($linkedPost) {
                    $linkedPost->increment('dm_inquiries_count');
                    $channelContext = [
                        'source' => $storyId !== '' ? 'instagram_story_reply' : 'instagram_share',
                        'instagram_post_id' => $linkedPost->id,
                        'instagram_media_id' => $linkedPost->instagram_media_id,
                        'catalog_item_id' => $linkedPost->catalog_item_id,
                    ];
                    if ($text === '' && $linkedPost->catalog_item_id) {
                        $text = 'تفاصيل هذا المنتج';
                    }
                }

                if ($text === '' && $igAudioUrl !== '') {
                    $audioResult = $this->handleDirectAudioAttachment(
                        $targetCompany,
                        'Instagram',
                        $igAudioUrl,
                        $targetCompany->instagram_access_token,
                        $targetCompany->isInstagramConnected(),
                        fn (string $fallback) => $instagramService->sendDirectMessage($targetCompany, $senderId, $fallback)
                    );
                    if ($audioResult['aborted']) {
                        continue;
                    }
                    $text = $audioResult['text'];
                }

                $mediaAttachment = null;
                if ($igImageUrl !== '') {
                    $mediaAttachment = app(MediaAttachmentService::class)->storeFromDirectUrl(
                        $targetCompany,
                        $igImageUrl,
                        $targetCompany->instagram_access_token
                    );
                    if ($mediaAttachment !== null) {
                        $existingConv = Conversation::where('company_id', $targetCompany->id)
                            ->where('customer_phone', 'ig:' . $senderId)
                            ->first();
                        $awaitingReceipt = $existingConv
                            && $existingConv->conversation_state === 'booking'
                            && !empty($existingConv->context_data['booking_draft']['awaiting_deposit']);

                        if (!$awaitingReceipt && $targetCompany->hasModule('catalog')) {
                            $mediaAttachment['purpose'] = 'product_inquiry';
                            if ($text === '') {
                                $text = '[صورة منتج]';
                            }
                        } elseif ($text === '') {
                            $text = '[مرفق صورة إيصال]';
                        }
                    }
                }
                if ($text === '') {
                    continue;
                }

                $profile = $instagramService->getSenderProfile($targetCompany, $senderId);
                $senderLabel = null;
                if ($profile) {
                    $senderLabel = !empty($profile['username'])
                        ? '@' . $profile['username']
                        : ($profile['name'] ?? null);
                }

                $result = $this->aiChatService->handleCustomerMessage(
                    $targetCompany,
                    'ig:' . $senderId,
                    $text,
                    'instagram',
                    $senderLabel,
                    $mediaAttachment,
                    $channelContext
                );

                if (!$targetCompany->isInstagramConnected()) {
                    Log::warning('Instagram DM ignored because company is not connected.', [
                        'company_id' => $targetCompany->id,
                        'status' => $targetCompany->instagram_status,
                        'has_token' => !empty($targetCompany->instagram_access_token),
                    ]);
                }

                if (!empty($result['reply']) && $targetCompany->isInstagramConnected()) {
                    $carouselIds = array_values(array_filter(array_map('intval', (array) ($result['instagram_carousel_item_ids'] ?? []))));
                    $cardItemId = (int) ($result['instagram_product_card_item_id'] ?? 0);
                    $quickReplies = is_array($result['instagram_quick_replies'] ?? null) ? $result['instagram_quick_replies'] : [];

                    if (!empty($carouselIds)) {
                        $fetched = CatalogItem::where('company_id', $targetCompany->id)
                            ->whereIn('id', $carouselIds)
                            ->get()
                            ->keyBy('id');
                        $ordered = collect($carouselIds)->map(fn (int $id) => $fetched->get($id))->filter()->values();
                        if ($ordered->isNotEmpty()) {
                            $instagramService->sendCatalogCarousel($targetCompany, $senderId, $ordered, $result['reply'], $quickReplies ?: null);
                        } else {
                            $instagramService->sendDirectMessage($targetCompany, $senderId, $result['reply']);
                        }
                    } elseif ($cardItemId > 0 && ($cardItem = CatalogItem::where('company_id', $targetCompany->id)->find($cardItemId))) {
                        $instagramService->sendProductCardWithQuickReplies($targetCompany, $senderId, $cardItem, $result['reply']);
                    } elseif (!empty($quickReplies)) {
                        $instagramService->sendQuickReplies($targetCompany, $senderId, $result['reply'], $quickReplies);
                    } else {
                        $instagramService->sendDirectMessage($targetCompany, $senderId, $result['reply']);
                    }
                }
            }

            // Branch B: Comments Automation & Story Insights Archiving
            foreach (($entry['changes'] ?? []) as $change) {
                $field = $change['field'] ?? null;

                if ($field === 'story_insights') {
                    $sv = is_array($change['value'] ?? null) ? $change['value'] : [];
                    $sMediaId = trim((string) ($sv['media_id'] ?? ''));
                    if ($sMediaId !== '') {
                        $sCompany = $this->resolveInstagramCompany($company, $entryIgId, $entryIgId);
                        if ($sCompany) {
                            $storyPost = InstagramPost::firstOrNew([
                                'company_id' => $sCompany->id,
                                'instagram_media_id' => $sMediaId,
                            ]);
                            if (!$storyPost->exists) {
                                $storyPost->post_type = 'story';
                                $storyPost->status = 'published';
                                $storyPost->published_at = now();
                            }
                            $views = (int) ($sv['views'] ?? $sv['impressions'] ?? $storyPost->views_count);
                            $storyPost->views_count = max((int) $storyPost->views_count, $views);
                            $storyPost->reach_count = max((int) $storyPost->reach_count, (int) ($sv['reach'] ?? 0));
                            $storyPost->replies_count = max((int) $storyPost->replies_count, (int) ($sv['replies'] ?? 0));
                            $storyPost->shares_count = max((int) $storyPost->shares_count, (int) ($sv['shares'] ?? 0));
                            $storyPost->exits_count = max((int) $storyPost->exits_count, (int) ($sv['exits'] ?? 0));
                            $storyPost->is_story_expired = true;
                            $storyPost->last_synced_at = now();
                            $storyPost->save();
                        }
                    }
                    continue;
                }

                if ($field !== 'comments') {
                    continue;
                }

                $value = $change['value'] ?? [];
                $commentId = (string) ($value['id'] ?? '');
                $commentText = trim((string) ($value['text'] ?? ''));
                $mediaId = trim((string) ($value['media']['id'] ?? ''));
                $fromId = (string) ($value['from']['id'] ?? '');
                $fromUsername = (string) ($value['from']['username'] ?? '');

                if ($commentId === '' || $commentText === '') {
                    continue;
                }

                $targetCompany = $this->resolveInstagramCompany($company, $entryIgId, $entryIgId);
                if (!$targetCompany || !$targetCompany->instagram_comment_reply_enabled) {
                    continue;
                }

                // Ignore comments authored by the business account itself
                if (
                    ($targetCompany->instagram_account_id && $fromId === (string) $targetCompany->instagram_account_id)
                    || ($targetCompany->instagram_username && strcasecmp($fromUsername, ltrim($targetCompany->instagram_username, '@')) === 0)
                ) {
                    continue;
                }

                // Optional keyword trigger filter
                $keywordsRaw = trim((string) ($targetCompany->instagram_comment_keywords ?? ''));
                if ($keywordsRaw !== '') {
                    $keywords = array_filter(array_map('trim', preg_split('/[,،\n]+/u', $keywordsRaw)));
                    $matched = false;
                    $lowerComment = mb_strtolower($commentText);
                    foreach ($keywords as $kw) {
                        if ($kw !== '' && mb_strpos($lowerComment, mb_strtolower($kw)) !== false) {
                            $matched = true;
                            break;
                        }
                    }
                    if (!$matched) {
                        continue;
                    }
                }

                $commentChannelContext = null;
                $linkedPost = $mediaId !== ''
                    ? InstagramPost::where('company_id', $targetCompany->id)->where('instagram_media_id', $mediaId)->first()
                    : null;
                if ($linkedPost) {
                    $linkedPost->increment('comments_count');
                    $commentChannelContext = [
                        'source' => 'instagram_comment',
                        'instagram_post_id' => $linkedPost->id,
                        'instagram_media_id' => $linkedPost->instagram_media_id,
                        'catalog_item_id' => $linkedPost->catalog_item_id,
                    ];
                }

                $customerKey = 'ig:' . ($fromId ?: $commentId);
                $senderLabel = $fromUsername !== '' ? '@' . ltrim($fromUsername, '@') : null;

                $result = $this->aiChatService->handleCustomerMessage(
                    $targetCompany,
                    $customerKey,
                    $commentText,
                    'instagram',
                    $senderLabel,
                    null,
                    $commentChannelContext
                );

                if (!$targetCompany->isInstagramConnected()) {
                    Log::warning('Instagram DM ignored because company is not connected.', [
                        'company_id' => $targetCompany->id,
                        'status' => $targetCompany->instagram_status,
                        'has_token' => !empty($targetCompany->instagram_access_token),
                    ]);
                }

                if (!empty($result['reply']) && $targetCompany->isInstagramConnected()) {
                    $instagramService->sendPrivateReplyToComment($targetCompany, $commentId, $result['reply']);

                    $publicReply = $instagramService->pickRotatedPublicCommentReply($targetCompany);
                    if ($publicReply !== '') {
                        $instagramService->replyToComment($targetCompany, $commentId, $publicReply);
                    }
                }
            }
        }

        return response()->json(['status' => 'success'], 200);
    }

    /**
     * Resolve the exact tenant company owning an Instagram Business/Creator account.
     */
    protected function resolveInstagramCompany(?string $companyIdentifier, string $recipientId, string $entryId): ?Company
    {
        $ids = array_values(array_unique(array_filter([$recipientId, $entryId])));

        $byParam = null;
        if ($companyIdentifier) {
            $byParam = Company::where('id', $companyIdentifier)
                ->orWhere('slug', $companyIdentifier)
                ->first();

            // Prefer the URL-specified company when it is actively connected and owns (or matches) this IG ID
            if ($byParam && $byParam->isInstagramConnected()) {
                if (empty($ids) || in_array((string) $byParam->instagram_account_id, $ids, true)) {
                    return $byParam;
                }
            }
        }

        // Otherwise match by the actual Instagram Account ID from Meta payload (handles moved accounts cleanly)
        if (!empty($ids)) {
            $byIgId = Company::whereIn('instagram_account_id', $ids)->first();
            if ($byIgId) {
                return $byIgId;
            }
        }

        return $byParam;
    }

    /**
     * Extract image, audio, and shared Instagram post/story attachment hints from Meta payloads.
     *
     * @return array{image_url: string, audio_url: string, shared_media_id: string, shared_url: string}
     */
    protected function extractMetaAttachmentUrls(array $attachments): array
    {
        $imageUrl = '';
        $audioUrl = '';
        $sharedMediaId = '';
        $sharedUrl = '';

        foreach ($attachments as $att) {
            if (!is_array($att)) {
                continue;
            }
            $type = strtolower((string) ($att['type'] ?? ''));
            $payload = is_array($att['payload'] ?? null) ? $att['payload'] : [];
            $url = (string) ($payload['url'] ?? '');

            if ($type === 'image' && $imageUrl === '' && $url !== '') {
                $imageUrl = $url;
            } elseif ($type === 'audio' && $audioUrl === '' && $url !== '') {
                $audioUrl = $url;
            } elseif (in_array($type, ['ig_post', 'share', 'story_mention', 'reel', 'ephemeral_share'], true)) {
                if ($sharedMediaId === '' && !empty($payload['ig_post_media_id'])) {
                    $sharedMediaId = (string) $payload['ig_post_media_id'];
                } elseif ($sharedMediaId === '' && !empty($payload['id'])) {
                    $sharedMediaId = (string) $payload['id'];
                }
                if ($sharedUrl === '' && $url !== '') {
                    $sharedUrl = $url;
                }
            }
        }

        return [
            'image_url' => $imageUrl,
            'audio_url' => $audioUrl,
            'shared_media_id' => $sharedMediaId,
            'shared_url' => $sharedUrl,
        ];
    }

    protected function findInstagramPostForCompany(Company $company, string $mediaId = '', string $sharedUrl = ''): ?InstagramPost
    {
        if ($mediaId !== '') {
            $post = InstagramPost::where('company_id', $company->id)
                ->where('instagram_media_id', $mediaId)
                ->first();
            if ($post) {
                return $post;
            }
        }

        if ($sharedUrl !== '' && preg_match('/instagram\.com\/(?:p|reel|tv)\/([A-Za-z0-9_-]+)/i', $sharedUrl, $sm)) {
            return InstagramPost::where('company_id', $company->id)
                ->where('permalink', 'like', '%' . $sm[1] . '%')
                ->first();
        }

        return null;
    }

    /**
     * Transcribe an inbound audio attachment URL for Instagram or Messenger when voice_notes is enabled.
     *
     * @return array{aborted: bool, text: string}
     */
    protected function handleDirectAudioAttachment(
        Company $company,
        string $channelLabel,
        string $audioUrl,
        ?string $accessToken,
        bool $canSendReply,
        callable $sendReply
    ): array {
        if (!$company->hasModule('voice_notes')) {
            return ['aborted' => false, 'text' => ''];
        }

        $tx = app(AudioTranscriptionService::class)->transcribeFromDirectUrl($company, $audioUrl, $accessToken);
        if (!empty($tx['success']) && !empty($tx['text'])) {
            return ['aborted' => false, 'text' => trim((string) $tx['text'])];
        }

        Log::warning("Inbound {$channelLabel} voice note could not be transcribed for company {$company->id}", [
            'error' => $tx['error'] ?? null,
        ]);

        if ($canSendReply) {
            $sendReply('عذراً، لم أتمكن من سماع الرسالة الصوتية بوضوح. يرجى كتابة رسالتك نصياً وسأخدمك فوراً.');
        }

        return ['aborted' => true, 'text' => ''];
    }

    /**
     * Official Meta Facebook Messenger Webhook Verification (GET).
     */
    public function verifyMessengerWebhook(Request $request, ?string $company = null): Response
    {
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $token = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        Log::info('Messenger Webhook Verification received', [
            'mode' => $mode,
            'token' => $token,
            'company' => $company,
        ]);

        if ($mode === 'subscribe') {
            if ($company) {
                $targetCompany = Company::where('id', $company)
                    ->orWhere('slug', $company)
                    ->first();

                if ($targetCompany && ($token === $targetCompany->getEffectiveMessengerVerifyToken() || $token === $targetCompany->messenger_verify_token)) {
                    return response($challenge, 200)->header('Content-Type', 'text/plain');
                }
            }

            $globalToken = env('META_MESSENGER_VERIFY_TOKEN', 'smartora_fb_global_2026');
            if ($token === $globalToken || Company::where('messenger_verify_token', $token)->exists()) {
                return response($challenge, 200)->header('Content-Type', 'text/plain');
            }
        }

        return response('Forbidden', 403);
    }

    /**
     * Official Meta Facebook Messenger & Page Comments Inbound Webhook (POST).
     * Handles Direct Messages (DM), Postbacks, and optional Page Comment-to-DM automation.
     */
    public function handleMessengerWebhook(Request $request, ?string $company = null): JsonResponse
    {
        $payload = $request->all();
        $fromQueue = $request->attributes->get('_from_queue') === true;

        if (!$fromQueue) {
            // Per-company BYOA secret check first (strict), fallback to global META_MESSENGER_APP_SECRET
            $companySecret = $this->resolveCompanySignatureSecret($company, 'messenger_app_secret', function () use ($payload) {
                $entryPage = (string) ($payload['entry'][0]['id'] ?? '');
                return $entryPage !== '' ? Company::where('messenger_page_id', $entryPage)->first() : null;
            });
            $globalFbSecret = trim((string) env('META_MESSENGER_APP_SECRET', ''));

            if ($companySecret !== null) {
                if (!$this->isValidMetaSignature($request, $companySecret, true)) {
                    Log::warning('Messenger webhook per-company signature mismatch or missing header rejected.');
                    return response()->json(['status' => 'forbidden'], 403);
                }
            } elseif ($globalFbSecret !== '' && !$this->isValidMetaSignature($request, $globalFbSecret, true)) {
                Log::warning('Messenger webhook signature mismatch or missing header rejected.');
                return response()->json(['status' => 'forbidden'], 403);
            }
        }

        if (($payload['object'] ?? null) !== 'page') {
            return response()->json(['status' => 'ignored'], 200);
        }

        if ($this->shouldQueueWebhooks($request)) {
            ProcessInboundWebhookJob::dispatch('messenger', $payload, $company);

            return response()->json(['status' => 'queued'], 200);
        }

        $messengerService = app(MessengerService::class);

        foreach (($payload['entry'] ?? []) as $entry) {
            $entryPageId = (string) ($entry['id'] ?? '');

            // Branch A: Direct Messages & Postbacks
            foreach (($entry['messaging'] ?? []) as $event) {
                $text = '';
                $fbImageUrl = '';
                $fbAudioUrl = '';

                if (isset($event['message']) && is_array($event['message'])) {
                    $message = $event['message'];
                    if (!empty($message['is_echo']) || !empty($message['is_deleted'])) {
                        continue;
                    }
                    $text = trim((string) ($message['text'] ?? ($message['quick_reply']['payload'] ?? '')));
                    ['image_url' => $fbImageUrl, 'audio_url' => $fbAudioUrl] = $this->extractMetaAttachmentUrls(
                        $message['attachments'] ?? []
                    );
                } elseif (isset($event['postback']) && is_array($event['postback'])) {
                    $text = trim((string) ($event['postback']['title'] ?? ($event['postback']['payload'] ?? '')));
                } else {
                    continue;
                }

                $senderId = (string) ($event['sender']['id'] ?? '');
                $recipientId = (string) ($event['recipient']['id'] ?? $entryPageId);

                if (($text === '' && $fbImageUrl === '' && $fbAudioUrl === '') || $senderId === '') {
                    continue;
                }

                $targetCompany = $this->resolveMessengerCompany($company, $recipientId, $entryPageId);
                if (!$targetCompany) {
                    Log::warning('Messenger event received but target company not found.', [
                        'recipient_id' => $recipientId,
                        'entry_id' => $entryPageId,
                        'company_param' => $company,
                    ]);
                    continue;
                }

                // Safety check against self-reply echo loops
                if ($targetCompany->messenger_page_id && $senderId === (string) $targetCompany->messenger_page_id) {
                    continue;
                }

                if ($text === '' && $fbAudioUrl !== '') {
                    $audioResult = $this->handleDirectAudioAttachment(
                        $targetCompany,
                        'Messenger',
                        $fbAudioUrl,
                        $targetCompany->messenger_access_token,
                        $targetCompany->isMessengerConnected(),
                        fn (string $fallback) => $messengerService->sendDirectMessage($targetCompany, $senderId, $fallback)
                    );
                    if ($audioResult['aborted']) {
                        continue;
                    }
                    $text = $audioResult['text'];
                }

                $mediaAttachment = null;
                if ($fbImageUrl !== '') {
                    $mediaAttachment = app(MediaAttachmentService::class)->storeFromDirectUrl(
                        $targetCompany,
                        $fbImageUrl,
                        $targetCompany->messenger_access_token
                    );
                    if ($text === '' && $mediaAttachment !== null) {
                        $text = '[مرفق صورة إيصال]';
                    }
                }
                if ($text === '') {
                    continue;
                }

                $profile = $messengerService->getSenderProfile($targetCompany, $senderId);
                $senderLabel = $profile['name'] ?? null;

                $result = $this->aiChatService->handleCustomerMessage(
                    $targetCompany,
                    'fb:' . $senderId,
                    $text,
                    'messenger',
                    $senderLabel,
                    $mediaAttachment
                );

                if (!empty($result['reply']) && $targetCompany->isMessengerConnected()) {
                    $messengerService->sendDirectMessage($targetCompany, $senderId, $result['reply']);
                }
            }

            // Branch B: Facebook Page Feed Comments Automation (Comment-to-DM)
            foreach (($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? null) !== 'feed') {
                    continue;
                }

                $value = $change['value'] ?? [];
                if (($value['item'] ?? null) !== 'comment' || ($value['verb'] ?? null) !== 'add') {
                    continue;
                }

                $commentId = (string) ($value['comment_id'] ?? '');
                $commentText = trim((string) ($value['message'] ?? ''));
                $fromId = (string) ($value['from']['id'] ?? '');
                $fromName = trim((string) ($value['from']['name'] ?? ''));

                if ($commentId === '' || $commentText === '') {
                    continue;
                }

                $targetCompany = $this->resolveMessengerCompany($company, $entryPageId, $entryPageId);
                if (!$targetCompany || !$targetCompany->messenger_comment_reply_enabled) {
                    continue;
                }

                // Ignore comments authored by the Page itself
                if ($targetCompany->messenger_page_id && $fromId === (string) $targetCompany->messenger_page_id) {
                    continue;
                }

                // Optional keyword trigger filter
                $keywordsRaw = trim((string) ($targetCompany->messenger_comment_keywords ?? ''));
                if ($keywordsRaw !== '') {
                    $keywords = array_filter(array_map('trim', preg_split('/[,،\n]+/u', $keywordsRaw)));
                    $matched = false;
                    $lowerComment = mb_strtolower($commentText);
                    foreach ($keywords as $kw) {
                        if ($kw !== '' && mb_strpos($lowerComment, mb_strtolower($kw)) !== false) {
                            $matched = true;
                            break;
                        }
                    }
                    if (!$matched) {
                        continue;
                    }
                }

                $customerKey = 'fb:' . ($fromId ?: $commentId);
                $senderLabel = $fromName !== '' ? $fromName : null;

                $result = $this->aiChatService->handleCustomerMessage(
                    $targetCompany,
                    $customerKey,
                    $commentText,
                    'messenger',
                    $senderLabel
                );

                if (!empty($result['reply']) && $targetCompany->isMessengerConnected()) {
                    $messengerService->sendPrivateReplyToComment($targetCompany, $commentId, $result['reply']);

                    $publicReply = trim((string) ($targetCompany->messenger_comment_public_reply ?? ''));
                    if ($publicReply !== '') {
                        $messengerService->replyToComment($targetCompany, $commentId, $publicReply);
                    }
                }
            }
        }

        return response()->json(['status' => 'success'], 200);
    }

    /**
     * Resolve the exact tenant company owning a Facebook Page for Messenger.
     */
    protected function resolveMessengerCompany(?string $companyIdentifier, string $recipientId, string $entryId): ?Company
    {
        if ($companyIdentifier) {
            $byParam = Company::where('id', $companyIdentifier)
                ->orWhere('slug', $companyIdentifier)
                ->first();
            if ($byParam) {
                return $byParam;
            }
        }

        $ids = array_values(array_unique(array_filter([$recipientId, $entryId])));
        if (!empty($ids)) {
            return Company::whereIn('messenger_page_id', $ids)->first();
        }

        return null;
    }

    /**
     * Shared multi-tenant inbound WhatsApp webhook processor.
     */
    protected function processInboundWebhook(Request $request, bool $autoSendViaWaha): JsonResponse
    {
        $payload = $request->input('payload');
        if (!is_array($payload)) {
            $payload = [];
        }

        // 1. Ignore non-message WAHA webhook events (e.g. session.status, message.ack)
        $event = $request->input('event');
        if (is_string($event) && $event !== '' && !in_array($event, ['message', 'message.any'], true)) {
            return response()->json([
                'status' => 'ignored',
                'message' => "Non-message event ({$event}) ignored",
            ]);
        }

        // 2. Ignore outgoing messages sent by the bot / connected account itself
        $fromMe = $request->input('fromMe')
            ?? ($payload['fromMe'] ?? null)
            ?? ($payload['_data']['key']['fromMe'] ?? false);

        if ($fromMe) {
            return response()->json([
                'status' => 'ignored',
                'message' => 'Outgoing bot message ignored',
            ]);
        }

        // 3. Ignore group chats, status broadcasts, and channels/newsletters
        $rawSenderJid = (string) (
            $request->input('from')
            ?? ($payload['from'] ?? null)
            ?? ($payload['_data']['key']['remoteJid'] ?? '')
        );

        if (
            str_contains($rawSenderJid, '@g.us')
            || str_contains($rawSenderJid, '@broadcast')
            || str_contains($rawSenderJid, '@newsletter')
        ) {
            return response()->json([
                'status' => 'ignored',
                'message' => 'Group or broadcast message ignored',
            ]);
        }

        // 4. Extract customer phone, reply chatId, message text, or optional audio/image attachment
        [$customerPhone, $customerChatId] = $this->extractCustomerIdentity($request, $payload);
        $messageText = $this->extractMessageText($request, $payload);
        $imageMedia = $this->extractWahaImageMedia($request, $payload);
        $audioMedia = ($messageText === '' && $imageMedia === null) ? $this->extractWahaAudioMedia($request, $payload) : null;

        if (!$customerPhone || ($messageText === '' && $audioMedia === null && $imageMedia === null)) {
            if ($autoSendViaWaha) {
                return response()->json([
                    'status' => 'ignored',
                    'message' => 'Missing customer phone or text body',
                ]);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Missing customer phone or message body',
            ], 400);
        }

        // 5. Resolve the exact receiving company (strict multi-tenant isolation)
        $incomingSession = $request->input('session') ?? ($payload['session'] ?? null);
        $incomingSession = is_string($incomingSession) ? trim($incomingSession) : null;

        $company = $this->resolveCompany($incomingSession, $request, $payload);

        if (!$company) {
            Log::warning('WhatsApp webhook could not resolve target company (cross-tenant fallback blocked).', [
                'session' => $incomingSession,
                'me_id' => $request->input('me.id') ?? ($payload['me']['id'] ?? null),
                'company_whatsapp' => $request->input('company_whatsapp'),
                'to' => $request->input('to') ?? ($payload['to'] ?? null),
                'company_id' => $request->input('company_id'),
                'company_slug' => $request->input('company_slug'),
                'customer_phone' => $customerPhone,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Company not found for this WhatsApp session or number',
            ], 404);
        }

        // Always reply via the exact company's WAHA session
        $replySession = $incomingSession ?: $company->getWahaSessionName();

        // 5b. Store image attachment if customer uploaded a receipt / photo
        $mediaAttachment = null;
        if ($imageMedia !== null) {
            $attService = app(MediaAttachmentService::class);
            if (!empty($imageMedia['base64'])) {
                $mediaAttachment = $attService->storeFromBase64($company, $imageMedia['base64'], $imageMedia['mimetype'] ?? null);
            } elseif (!empty($imageMedia['url'])) {
                $mediaAttachment = $attService->storeFromWaha($company, $imageMedia['url'], $imageMedia['mimetype'] ?? null);
            } elseif (!empty($imageMedia['message_id'])) {
                $mediaAttachment = $attService->fetchAndStoreFromWahaMessage(
                    $company,
                    $replySession,
                    $customerChatId,
                    $imageMedia['message_id'],
                    $imageMedia['mimetype'] ?? null
                );
            }

            if ($messageText === '') {
                $messageText = $mediaAttachment !== null ? '[مرفق صورة إيصال]' : 'أرسلت صورة الإيصال';
            }
        }

        // 5c. Transcribe voice note when message text is empty and voice_notes module is enabled
        $isVoiceNote = false;
        if ($messageText === '' && $audioMedia !== null) {
            if (!$company->hasModule('voice_notes')) {
                return response()->json([
                    'status' => $autoSendViaWaha ? 'ignored' : 'error',
                    'message' => 'Voice note received but voice_notes module is disabled for this company',
                ], $autoSendViaWaha ? 200 : 400);
            }

            $transcriber = app(AudioTranscriptionService::class);
            if (!empty($audioMedia['base64'])) {
                $tx = $transcriber->transcribeFromBase64(
                    $company,
                    $audioMedia['base64'],
                    $audioMedia['mimetype'] ?? null
                );
            } elseif (!empty($audioMedia['url'])) {
                $tx = $transcriber->transcribeFromWaha(
                    $company,
                    $audioMedia['url'],
                    $audioMedia['mimetype'] ?? null
                );
            } else {
                $tx = $transcriber->fetchAndTranscribeWahaMessage(
                    $company,
                    $replySession,
                    $customerChatId,
                    (string) ($audioMedia['message_id'] ?? ''),
                    $audioMedia['mimetype'] ?? null
                );
            }

            if (!empty($tx['success']) && !empty($tx['text'])) {
                $messageText = $tx['text'];
                $isVoiceNote = true;
            } else {
                Log::warning("Inbound WhatsApp voice note could not be transcribed for company {$company->id}", [
                    'session' => $replySession,
                    'customer_phone' => $customerPhone,
                    'error' => $tx['error'] ?? null,
                ]);
                $fallbackReply = 'عذراً، لم أتمكن من سماع الرسالة الصوتية بوضوح. يرجى كتابة رسالتك نصياً وسأخدمك فوراً.';
                $sentFallback = null;
                if ($autoSendViaWaha) {
                    if ($company->whatsapp_provider === 'meta_cloud' && $company->isMetaConnected()) {
                        $sentFallback = app(MetaWhatsAppService::class)->sendText($company, $customerPhone, $fallbackReply);
                    } else {
                        $sentFallback = $this->wahaService->sendText($customerChatId, $fallbackReply, $replySession);
                    }
                }

                return response()->json([
                    'status' => 'voice_unreadable',
                    'reply' => $fallbackReply,
                    'voice_error' => $tx['error'] ?? null,
                    'session' => $replySession,
                    'customer_chat_id' => $customerChatId,
                    'sent' => $sentFallback,
                ]);
            }
        }

        $rawCustomerName = $request->input('customer_name')
            ?? ($payload['pushName'] ?? ($payload['_data']['pushName'] ?? null));
        $customerName = is_string($rawCustomerName)
            ? trim((string) preg_replace('/^~+|~+$/u', '', trim($rawCustomerName)))
            : null;
        if ($customerName === '') {
            $customerName = null;
        }

        // Process message through AI Multi-tenant Engine
        $result = $this->aiChatService->handleCustomerMessage($company, $customerPhone, $messageText, 'whatsapp', $customerName, $mediaAttachment);

        if (!empty($result['conversation_id']) && $customerChatId !== '') {
            $conv = Conversation::find((int) $result['conversation_id']);
            if ($conv) {
                $ctx = is_array($conv->context_data) ? $conv->context_data : [];
                if (($ctx['whatsapp_chat_id'] ?? null) !== $customerChatId) {
                    $ctx['whatsapp_chat_id'] = $customerChatId;
                    $conv->update(['context_data' => $ctx]);
                }
            }
        }

        $sent = null;
        if ($autoSendViaWaha && !empty($result['reply'])) {
            if ($company->whatsapp_provider === 'meta_cloud' && $company->isMetaConnected()) {
                $sent = app(MetaWhatsAppService::class)->sendText($company, $customerPhone, $result['reply']);
            } else {
                $sent = $this->wahaService->sendText($customerChatId, $result['reply'], $replySession);
            }
        }

        $response = [
            'status' => $result['status'],
            'reply' => $result['reply'],
            'session' => $replySession,
            'customer_phone' => $customerPhone,
            'customer_chat_id' => $customerChatId,
            'transcribed_voice' => $isVoiceNote ? $messageText : null,
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'whatsapp_number' => $company->whatsapp_number,
                'session' => $replySession,
                'is_active' => $company->isSubscriptionActive(),
            ],
            'is_new_customer' => $result['is_new_customer'] ?? false,
        ];

        if ($autoSendViaWaha) {
            $response['sent'] = $sent;
        }

        return response()->json($response);
    }

    /**
     * Resolve the exact company that owns the receiving WhatsApp session or number.
     * Strict multi-tenant isolation: NEVER falls back to Company::first() or smartora-main.
     */
    protected function resolveCompany(?string $sessionName, Request $request, array $payload): ?Company
    {
        // 1. WAHA multi-tenant session name: "company_{id}" (highest priority, strict)
        if ($sessionName && preg_match('/^company_(\d+)$/', $sessionName, $matches)) {
            return Company::find((int) $matches[1]);
        }

        // 2. Custom non-default WAHA session configured on a company
        if ($sessionName && $sessionName !== 'default') {
            $byCustomSession = Company::all()->first(
                fn (Company $company) => $company->getWahaSessionName() === $sessionName
            );
            if ($byCustomSession) {
                return $byCustomSession;
            }
        }

        // 3. Explicit company_id or company_slug
        $explicitId = $request->input('company_id');
        if ($explicitId !== null && $explicitId !== '' && is_numeric($explicitId)) {
            return Company::find((int) $explicitId);
        }

        $explicitSlug = $request->input('company_slug');
        if (is_string($explicitSlug) && trim($explicitSlug) !== '') {
            return Company::where('slug', trim($explicitSlug))->first();
        }

        // 4. Receiving WhatsApp account identifier (WAHA me.id, company_whatsapp, to, recipient)
        $receivingCandidates = array_filter([
            $request->input('me.id'),
            $payload['me']['id'] ?? null,
            $request->input('company_whatsapp'),
            $request->input('to'),
            $request->input('recipient'),
            $payload['to'] ?? null,
            $payload['recipient'] ?? null,
        ], fn ($val) => is_scalar($val) && trim((string) $val) !== '');

        foreach ($receivingCandidates as $candidate) {
            $candidateStr = trim((string) $candidate);

            // Allow passing a company slug in company_whatsapp/recipient if non-JID alphabetic
            if (!str_contains($candidateStr, '@') && preg_match('/[a-zA-Z]/', $candidateStr)) {
                $bySlug = Company::where('slug', $candidateStr)->first();
                if ($bySlug) {
                    return $bySlug;
                }
            }

            $normalizedCandidate = $this->normalizePhone($candidateStr);
            if (strlen($normalizedCandidate) >= 7) {
                $matched = $this->findCompanyByPhone($normalizedCandidate);
                if ($matched) {
                    return $matched;
                }
            }
        }

        // 5. Legacy WAHA "default" session resolution (only when session === "default")
        if ($sessionName === 'default') {
            $defaultCompany = Company::all()->first(
                fn (Company $company) => $company->getWahaSessionName() === 'default'
            );
            if ($defaultCompany) {
                return $defaultCompany;
            }
        }

        return null;
    }

    /**
     * Find a company by normalized WhatsApp number (preferred) or phone number.
     */
    protected function findCompanyByPhone(string $normalizedNumber): ?Company
    {
        $companies = Company::all(['id', 'whatsapp_number', 'phone', 'name', 'slug', 'status', 'subscription_expires_at', 'settings', 'about_us', 'services_offered', 'support_phone', 'email', 'address', 'google_maps_url', 'working_hours', 'custom_system_prompt', 'whatsapp_session_status', 'whatsapp_connected_at']);

        // Exact normalized whatsapp_number match
        foreach ($companies as $company) {
            $wa = $this->normalizePhone((string) $company->whatsapp_number);
            if ($wa !== '' && $wa === $normalizedNumber) {
                return $company;
            }
        }

        // Suffix match (last 9 digits) on whatsapp_number to handle local vs country-code formats
        $tail = strlen($normalizedNumber) >= 9 ? substr($normalizedNumber, -9) : $normalizedNumber;
        if (strlen($tail) >= 7) {
            foreach ($companies as $company) {
                $wa = $this->normalizePhone((string) $company->whatsapp_number);
                if (strlen($wa) >= 7 && (str_ends_with($wa, $tail) || str_ends_with($normalizedNumber, $wa))) {
                    return $company;
                }
            }
        }

        // Exact normalized phone match
        foreach ($companies as $company) {
            $phone = $this->normalizePhone((string) $company->phone);
            if ($phone !== '' && $phone === $normalizedNumber) {
                return $company;
            }
        }

        // Suffix match on phone
        if (strlen($tail) >= 7) {
            foreach ($companies as $company) {
                $phone = $this->normalizePhone((string) $company->phone);
                if (strlen($phone) >= 7 && (str_ends_with($phone, $tail) || str_ends_with($normalizedNumber, $phone))) {
                    return $company;
                }
            }
        }

        return null;
    }

    /**
     * Extract normalized customer phone and WhatsApp chatId (supporting @c.us, @s.whatsapp.net, and @lid with remoteJidAlt).
     *
     * @return array{0: string, 1: string}
     */
    protected function extractCustomerIdentity(Request $request, array $payload): array
    {
        $explicitChatId = $request->input('customer_chatId')
            ?? $request->input('customer_chat_id')
            ?? $request->input('chatId');

        $remoteJid = (string) ($payload['_data']['key']['remoteJid'] ?? $payload['from'] ?? '');
        $remoteJidAlt = (string) ($payload['_data']['key']['remoteJidAlt'] ?? '');
        $payloadFrom = (string) ($payload['from'] ?? '');
        $requestFrom = (string) ($request->input('from') ?? '');
        $rawFrom = (string) ($request->input('raw_from') ?? ($payloadFrom !== '' ? $payloadFrom : $remoteJid));

        $isPhoneJid = fn (string $jid): bool => str_contains($jid, '@s.whatsapp.net') || str_contains($jid, '@c.us');
        $isLidJid = fn (string $jid): bool => str_contains($jid, '@lid');

        $phoneJid = '';
        foreach ([$remoteJidAlt, $remoteJid, $payloadFrom, $requestFrom] as $candidate) {
            if ($candidate !== '' && $isPhoneJid($candidate)) {
                $phoneJid = $candidate;
                break;
            }
        }

        $rawPhone = $request->input('customer_phone')
            ?? $request->input('phone')
            ?? $request->input('sender')
            ?? $request->input('from');

        if (!$rawPhone) {
            $rawPhone = $phoneJid !== '' ? $phoneJid : ($payloadFrom !== '' ? $payloadFrom : $remoteJid);
        } elseif (is_string($rawPhone) && $isLidJid($rawPhone) && $phoneJid !== '') {
            $rawPhone = $phoneJid;
        }

        $customerPhone = $this->normalizePhone((string) $rawPhone);

        $lidSource = '';
        foreach ([$rawFrom, $payloadFrom, $remoteJid, $requestFrom, is_string($explicitChatId) ? $explicitChatId : ''] as $candidate) {
            if ($candidate !== '' && $isLidJid($candidate)) {
                $lidSource = $candidate;
                break;
            }
        }

        $isLidOnly = $phoneJid === '' && $lidSource !== '';

        if ($isLidOnly) {
            $lidDigits = $this->normalizePhone($lidSource) ?: $customerPhone;
            $customerChatId = $lidDigits !== '' ? ($lidDigits . '@lid') : $lidSource;
        } elseif (is_string($explicitChatId) && trim($explicitChatId) !== '') {
            $customerChatId = trim($explicitChatId);
        } elseif ($customerPhone !== '') {
            $customerChatId = $customerPhone . '@c.us';
        } elseif ($payloadFrom !== '') {
            $customerChatId = $payloadFrom;
        } elseif ($remoteJid !== '') {
            $customerChatId = $remoteJid;
        } else {
            $customerChatId = '';
        }

        return [$customerPhone, $customerChatId];
    }

    /**
     * Extract message text from Direct, n8n, or nested WAHA payloads.
     */
    protected function extractMessageText(Request $request, array $payload): string
    {
        $candidates = [
            $request->input('message'),
            $request->input('body'),
            $request->input('text'),
            $payload['body'] ?? null,
            $payload['text'] ?? null,
            $payload['message']['conversation'] ?? null,
            $payload['_data']['message']['conversation'] ?? null,
            $payload['_data']['message']['extendedTextMessage']['text'] ?? null,
            $request->input('caption'),
            $payload['caption'] ?? null,
            $payload['_data']['message']['imageMessage']['caption'] ?? null,
        ];

        foreach ($candidates as $text) {
            if (is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        }

        return '';
    }

    /**
     * Detect an inbound WAHA audio / voice-note (ptt) attachment and return its URL, base64 data, or messageId + MIME type.
     */
    protected function extractWahaAudioMedia(Request $request, array $payload): ?array
    {
        $mediaUrl = trim((string) (
            $request->input('media_url')
            ?? ($payload['media']['url'] ?? '')
            ?: ($payload['mediaUrl'] ?? '')
        ));
        $mediaBase64 = trim((string) (
            $request->input('media_base64')
            ?? ($payload['media']['data'] ?? '')
        ));
        $messageId = trim((string) (
            $request->input('message_id')
            ?? ($payload['id'] ?? '')
            ?: ($payload['_data']['key']['id'] ?? '')
        ));
        $mimeType = trim((string) (
            $request->input('media_mimetype')
            ?? ($payload['media']['mimetype'] ?? '')
            ?: ($payload['_data']['message']['audioMessage']['mimetype'] ?? '')
        ));
        $msgType = strtolower(trim((string) (
            $request->input('type')
            ?? ($payload['type'] ?? '')
            ?: ($payload['_data']['type'] ?? '')
        )));
        $hasAudioNode = !empty($payload['_data']['message']['audioMessage']) || in_array($msgType, ['ptt', 'audio'], true);
        $isAudioMime = str_starts_with(strtolower($mimeType), 'audio/');

        if (($hasAudioNode || $isAudioMime) && ($mediaUrl !== '' || $mediaBase64 !== '' || $messageId !== '')) {
            return [
                'url' => $mediaUrl,
                'base64' => $mediaBase64,
                'message_id' => $messageId,
                'mimetype' => $mimeType !== '' ? $mimeType : 'audio/ogg',
            ];
        }

        return null;
    }

    /**
     * Detect an inbound WAHA image attachment and return its URL, base64 data, or messageId + MIME type.
     */
    protected function extractWahaImageMedia(Request $request, array $payload): ?array
    {
        $mediaUrl = trim((string) (
            $request->input('media_url')
            ?? ($payload['media']['url'] ?? '')
            ?: ($payload['mediaUrl'] ?? '')
        ));
        $mediaBase64 = trim((string) (
            $request->input('media_base64')
            ?? ($payload['media']['data'] ?? '')
        ));
        $messageId = trim((string) (
            $request->input('message_id')
            ?? ($payload['id'] ?? '')
            ?: ($payload['_data']['key']['id'] ?? '')
        ));
        $mimeType = trim((string) (
            $request->input('media_mimetype')
            ?? ($payload['media']['mimetype'] ?? '')
            ?: ($payload['_data']['message']['imageMessage']['mimetype'] ?? '')
        ));
        $msgType = strtolower(trim((string) (
            $request->input('type')
            ?? ($payload['type'] ?? '')
            ?: ($payload['_data']['type'] ?? '')
        )));
        $hasImageNode = !empty($payload['_data']['message']['imageMessage']) || $msgType === 'image';
        $isImageMime = str_starts_with(strtolower($mimeType), 'image/');

        if (($hasImageNode || $isImageMime) && ($mediaUrl !== '' || $mediaBase64 !== '' || $messageId !== '')) {
            return [
                'url' => $mediaUrl,
                'base64' => $mediaBase64,
                'message_id' => $messageId,
                'mimetype' => $mimeType !== '' ? $mimeType : 'image/jpeg',
            ];
        }

        return null;
    }

    /**
     * Normalize a WhatsApp JID or phone string into clean digits (stripping @domain, :deviceId, +, spaces, leading 00).
     */
    protected function normalizePhone(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (str_contains($value, '@')) {
            $value = explode('@', $value)[0];
        }

        if (str_contains($value, ':')) {
            $value = explode(':', $value)[0];
        }

        $digits = preg_replace('/\D/', '', $value) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    /**
     * Inbound SendPulse Webhook (Global multi-tenant by bot_id OR per-company /api/webhook/sendpulse/{company}).
     * Supports both Global Incoming Message Webhooks (auto-sends reply via SendPulse REST API)
     * and Flow Builder External API Requests (?mode=flow returns synchronous JSON { reply } without double-sending).
     */
    public function handleSendPulseWebhook(
        Request $request,
        SendPulseInstagramService $sendPulse,
        ?int $companyId = null
    ): JsonResponse {
        $raw = $request->all();
        $events = $sendPulse->parseIncomingEvents($raw);

        if (empty($events)) {
            return response()->json([
                'status' => 'ignored',
                'reply' => '',
                'processed' => 0,
            ], 200);
        }

        $mode = strtolower(trim((string) $request->query('mode', 'webhook')));
        $channelQuery = $sendPulse->normalizeServiceName((string) $request->query('channel', ''));
        $providedToken = trim((string) ($request->query('token') ?: $request->header('X-SendPulse-Token', '')));

        $lastReply = '';
        $lastConversationId = null;
        $processed = 0;

        foreach ($events as $ev) {
            $company = null;
            $effectiveChannel = $channelQuery ?: ($ev['service'] ?: 'instagram');

            if ($companyId !== null) {
                $company = Company::find($companyId);
                if ($company) {
                    $settingsKey = $sendPulse->settingsKeyForChannel($effectiveChannel);
                    $expectedToken = (string) ($company->settings[$settingsKey]['webhook_token'] ?? '');
                    if ($expectedToken !== '' && $providedToken !== '' && !hash_equals($expectedToken, $providedToken)) {
                        return response()->json(['message' => 'Unauthorized SendPulse webhook token'], 403);
                    }
                }
            } elseif ($ev['bot_id'] !== '') {
                $matched = $sendPulse->resolveCompanyAndChannelByBotId($ev['bot_id'], $channelQuery ?: ($ev['service'] ?? ''));
                if ($matched) {
                    $company = $matched['company'];
                    $effectiveChannel = $matched['channel'];
                }
            }

            if (!$company || !$company->isSubscriptionActive()) {
                continue;
            }

            $settingsKey = $sendPulse->settingsKeyForChannel($effectiveChannel);
            $spCfg = is_array($company->settings[$settingsKey] ?? null) ? $company->settings[$settingsKey] : [];
            if (empty($spCfg['enabled'])) {
                continue;
            }

            $isMessenger = $effectiveChannel === 'messenger';
            $customerKey = ($isMessenger ? 'sp_fb:' : 'sp:') . $ev['contact_id'];
            $senderLabel = $ev['username'] !== '' ? '@' . $ev['username'] : ($ev['name'] ?: null);
            $channelContext = [
                'source' => $isMessenger
                    ? ($ev['is_comment'] ? 'messenger_comment' : 'sendpulse_messenger_dm')
                    : ($ev['is_comment'] ? 'instagram_comment' : 'sendpulse_instagram_dm'),
                'sendpulse_channel' => $effectiveChannel,
                'sendpulse_bot_id' => $ev['bot_id'] ?: ($spCfg['bot_id'] ?? null),
                'sendpulse_contact_id' => $ev['contact_id'],
            ];

            $result = $this->aiChatService->handleCustomerMessage(
                $company,
                $customerKey,
                $ev['text'],
                $effectiveChannel,
                $senderLabel,
                null,
                $channelContext
            );

            $reply = trim(str_replace('**', '', (string) ($result['reply'] ?? '')));
            $lastReply = $reply;
            $lastConversationId = $result['conversation_id'] ?? null;
            $processed++;

            // Record last inbound message timestamp
            $freshSettings = is_array($company->fresh()->settings) ? $company->fresh()->settings : [];
            $freshSp = is_array($freshSettings[$settingsKey] ?? null) ? $freshSettings[$settingsKey] : [];
            $freshSp['last_message_at'] = now()->format('Y-m-d H:i:s');
            $freshSettings[$settingsKey] = $freshSp;
            $company->update(['settings' => $freshSettings]);

            // Auto-send via SendPulse REST API when called as a Global Webhook (skip in ?mode=flow where Flow Builder sends $.reply itself)
            if ($mode !== 'flow' && $reply !== '' && ($spCfg['auto_reply_dm'] ?? true)) {
                $sendPulse->sendRichAiReply(
                    $company,
                    $ev['contact_id'],
                    $result,
                    $ev['bot_id'] ?: ($spCfg['bot_id'] ?? null),
                    $effectiveChannel
                );
            }
        }

        return response()->json([
            'status' => 'success',
            'reply' => $lastReply,
            'conversation_id' => $lastConversationId,
            'processed' => $processed,
        ], 200);
    }

    /**
     * Test Chat for Dashboard preview.
     */
    public function testChat(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string',
            'company_id' => 'nullable|integer',
        ]);

        $user = $request->user();
        $company = null;

        if ($user && $user->role === 'super_admin' && $request->company_id) {
            $company = Company::find($request->company_id);
        } elseif ($user && $user->company) {
            $company = $user->company;
        } else {
            $company = Company::first();
        }

        if (!$company) {
            return response()->json(['message' => 'الشركة غير موجودة'], 404);
        }

        $testPhone = '967' . ($user->phone ?: '771314738');
        $result = $this->aiChatService->handleCustomerMessage($company, $testPhone, $request->message);

        return response()->json([
            'reply' => $result['reply'],
            'status' => $result['status'],
            'company_name' => $company->name,
            'is_subscription_active' => $company->isSubscriptionActive(),
        ]);
    }
}
