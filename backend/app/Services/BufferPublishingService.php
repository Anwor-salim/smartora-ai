<?php

namespace App\Services;

use App\Models\BufferCommentLog;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\SocialPost;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

class BufferPublishingService
{
    private const GRAPHQL_ENDPOINT = 'https://api.buffer.com';

    /**
     * Return safe, sanitized Buffer configuration for the frontend (never exposes raw API key).
     *
     * @return array<string, mixed>
     */
    public function getSafeConfig(Company $company): array
    {
        $cfg = is_array($company->settings['buffer'] ?? null) ? $company->settings['buffer'] : [];
        $hasKey = !empty($cfg['api_key_encrypted']);

        $rateLimitedUntil = $cfg['rate_limited_until'] ?? null;
        if (is_string($rateLimitedUntil) && $rateLimitedUntil !== '') {
            try {
                if (Carbon::parse($rateLimitedUntil)->isPast()) {
                    $rateLimitedUntil = null;
                }
            } catch (Throwable) {
                $rateLimitedUntil = null;
            }
        } else {
            $rateLimitedUntil = null;
        }

        return [
            'connected' => $hasKey,
            'api_key_masked' => $cfg['api_key_masked'] ?? null,
            'account_email' => $cfg['account_email'] ?? null,
            'organizations' => $cfg['organizations'] ?? [],
            'channels' => $cfg['channels'] ?? [],
            'auto_include_store_url' => (bool) ($cfg['auto_include_store_url'] ?? true),
            'auto_reply_comments' => (bool) ($cfg['auto_reply_comments'] ?? false),
            'auto_reply_interval_minutes' => (int) ($cfg['auto_reply_interval_minutes'] ?? 30),
            'auto_reply_keywords' => (string) ($cfg['auto_reply_keywords'] ?? ''),
            'auto_reply_channels' => is_array($cfg['auto_reply_channels'] ?? null) ? $cfg['auto_reply_channels'] : [],
            'auto_reply_n8n_webhook_url' => (string) ($cfg['auto_reply_n8n_webhook_url'] ?? ''),
            'auto_reply_enabled_at' => $cfg['auto_reply_enabled_at'] ?? null,
            'auto_reply_last_run_at' => $cfg['auto_reply_last_run_at'] ?? null,
            'auto_reply_count' => (int) ($cfg['auto_reply_count'] ?? 0),
            'rate_limited_until' => $rateLimitedUntil,
            'rate_limit_remaining' => $cfg['rate_limit_remaining'] ?? null,
            'rate_limit_limit' => $cfg['rate_limit_limit'] ?? null,
            'connected_at' => $cfg['connected_at'] ?? null,
            'last_synced_at' => $cfg['last_synced_at'] ?? null,
            'storefront_url' => $this->storefrontUrl($company),
        ];
    }

    public function storefrontUrl(Company $company): ?string
    {
        if (empty($company->slug)) {
            return null;
        }

        $base = rtrim((string) config('app.url', 'https://smartora.orderssoft.com'), '/');

        return "{$base}/store/{$company->slug}";
    }

    public function getApiKey(Company $company): ?string
    {
        $encrypted = $company->settings['buffer']['api_key_encrypted'] ?? null;
        if (!is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Validate a Buffer API key, fetch organizations & connected channels, and save encrypted credentials.
     *
     * @return array{ok: bool, message: string, config?: array<string, mixed>}
     */
    public function connectAndSync(Company $company, string $apiKey, bool $autoIncludeStoreUrl = true): array
    {
        $apiKey = trim($apiKey);
        if ($apiKey === '' || strlen($apiKey) < 10) {
            return [
                'ok' => false,
                'message' => 'يرجى إدخال مفتاح Buffer API Key صالح.',
            ];
        }

        $sync = $this->fetchAccountAndChannels($apiKey);
        if (!$sync['ok']) {
            return [
                'ok' => false,
                'message' => $sync['message'],
            ];
        }

        $settings = is_array($company->settings) ? $company->settings : [];
        $existing = is_array($settings['buffer'] ?? null) ? $settings['buffer'] : [];
        $now = Carbon::now()->format('Y-m-d H:i:s');

        $settings['buffer'] = array_merge($existing, [
            'api_key_encrypted' => Crypt::encryptString($apiKey),
            'api_key_masked' => $this->maskKey($apiKey),
            'account_email' => $sync['account_email'],
            'organizations' => $sync['organizations'],
            'channels' => $sync['channels'],
            'auto_include_store_url' => $autoIncludeStoreUrl,
            'connected_at' => $existing['connected_at'] ?? $now,
            'last_synced_at' => $now,
        ]);

        $company->update(['settings' => $settings]);

        $count = count($sync['channels']);

        return [
            'ok' => true,
            'message' => $count > 0
                ? "تم ربط حساب Buffer بنجاح ومزامنة {$count} قناة نشر."
                : 'تم ربط حساب Buffer بنجاح، لكن لا توجد قنوات تواصل مرتبطة به حالياً داخل Buffer.',
            'config' => $this->getSafeConfig($company->fresh()),
        ];
    }

    /**
     * Re-sync channels using the already stored encrypted Buffer API key.
     *
     * @return array{ok: bool, message: string, config?: array<string, mixed>}
     */
    public function syncExisting(Company $company): array
    {
        $apiKey = $this->getApiKey($company);
        if (!$apiKey) {
            return [
                'ok' => false,
                'message' => 'حساب Buffer غير مربوط حالياً. أضف مفتاح API Key أولاً.',
            ];
        }

        $autoInclude = (bool) ($company->settings['buffer']['auto_include_store_url'] ?? true);

        return $this->connectAndSync($company, $apiKey, $autoInclude);
    }

    public function disconnect(Company $company): void
    {
        $settings = is_array($company->settings) ? $company->settings : [];
        unset($settings['buffer']);
        $company->update(['settings' => $settings]);
    }

    /**
     * Query Buffer GraphQL API for the account's organizations and their connected channels.
     *
     * @return array<string, mixed>
     */
    public function fetchAccountAndChannels(string $apiKey): array
    {
        $orgQuery = <<<'GQL'
query SmartoraGetOrganizations {
  account {
    id
    email
    organizations {
      id
      name
    }
  }
}
GQL;

        $orgResp = $this->graphql($apiKey, $orgQuery);
        if (!$orgResp['ok']) {
            return [
                'ok' => false,
                'message' => $orgResp['message'],
            ];
        }

        $account = $orgResp['data']['account'] ?? null;
        if (!is_array($account)) {
            return [
                'ok' => false,
                'message' => 'تعذر قراءة بيانات حساب Buffer. تأكد من صحة مفتاح API Key وصلاحياته.',
            ];
        }

        $orgs = is_array($account['organizations'] ?? null) ? $account['organizations'] : [];
        $channels = [];

        foreach ($orgs as $org) {
            $orgId = (string) ($org['id'] ?? '');
            $orgName = (string) ($org['name'] ?? '');
            if ($orgId === '') {
                continue;
            }

            $orgIdLiteral = json_encode($orgId, JSON_UNESCAPED_SLASHES);
            $chQuery = <<<GQL
query SmartoraGetChannels {
  channels(input: { organizationId: {$orgIdLiteral} }) {
    id
    name
    displayName
    service
    avatar
    isDisconnected
  }
}
GQL;

            $chResp = $this->graphql($apiKey, $chQuery);
            if (!$chResp['ok']) {
                // Retry with minimal fields in case schema differs slightly
                $fallbackQuery = <<<GQL
query SmartoraGetChannelsFallback {
  channels(input: { organizationId: {$orgIdLiteral} }) {
    id
    name
    service
  }
}
GQL;
                $chResp = $this->graphql($apiKey, $fallbackQuery);
            }

            if ($chResp['ok'] && is_array($chResp['data']['channels'] ?? null)) {
                foreach ($chResp['data']['channels'] as $ch) {
                    if (!is_array($ch) || empty($ch['id'])) {
                        continue;
                    }
                    $channels[] = [
                        'id' => (string) $ch['id'],
                        'name' => (string) ($ch['displayName'] ?? $ch['name'] ?? $ch['id']),
                        'handle' => (string) ($ch['name'] ?? ''),
                        'service' => strtolower((string) ($ch['service'] ?? 'social')),
                        'avatar' => $ch['avatar'] ?? null,
                        'is_disconnected' => (bool) ($ch['isDisconnected'] ?? false),
                        'organization_id' => $orgId,
                        'organization_name' => $orgName,
                    ];
                }
            }
        }

        return [
            'ok' => true,
            'account_email' => $account['email'] ?? null,
            'organizations' => array_values(array_map(fn ($o) => [
                'id' => (string) ($o['id'] ?? ''),
                'name' => (string) ($o['name'] ?? ''),
            ], $orgs)),
            'channels' => $channels,
        ];
    }

    /**
     * Dispatch a SocialPost to Buffer GraphQL API (createPost mutation).
     */
    public function publishPost(Company $company, SocialPost $post): SocialPost
    {
        $apiKey = $this->getApiKey($company);
        if (!$apiKey) {
            $post->update([
                'status' => SocialPost::STATUS_FAILED,
                'error_message' => 'حساب Buffer غير مربوط أو مفتاح API Key مفقود.',
            ]);

            return $post->fresh();
        }

        $mediaUrls = array_values(array_filter(
            is_array($post->media_urls) ? $post->media_urls : [],
            fn ($u) => is_string($u) && filter_var(trim($u), FILTER_VALIDATE_URL)
        ));

        $mode = $post->scheduling_mode ?: 'addToQueue';
        $saveToDraft = $mode === 'saveToDraft';
        $graphqlMode = match ($mode) {
            'shareNow' => 'shareNow',
            'customScheduled' => 'customScheduled',
            default => 'addToQueue',
        };

        $dueAtIso = null;
        if ($graphqlMode === 'customScheduled' && $post->scheduled_at) {
            $dueAtIso = $post->scheduled_at->copy()->utc()->toIso8601String();
        }

        $postType = strtolower((string) ($post->post_type ?: 'post'));
        $service = strtolower((string) ($post->channel_service ?: ''));
        $metadata = is_array($post->metadata) ? $post->metadata : [];

        // For single Instagram feed post, story, or reel, keep primary media item; carousels & TikTok keep up to 10
        if ($service === 'instagram' && in_array($postType, ['post', 'story', 'reel'], true) && count($mediaUrls) > 1) {
            $mediaUrls = [$mediaUrls[0]];
        }

        // Convert image(s) into a vertical 1080x1920 MP4 video for TikTok automatic publishing when enabled
        $hasExistingVideo = collect($mediaUrls)->contains(
            fn (string $u) => preg_match('/\.(mp4|mov|webm)(\?.*)?$/i', $u) === 1
        );
        $isTikTokAutoPhotoToVideo = $service === 'tiktok'
            && (($metadata['scheduling_type'] ?? 'automatic') === 'automatic')
            && !empty($metadata['tiktok_photo_to_video'])
            && !empty($mediaUrls)
            && !$hasExistingVideo;

        if ($isTikTokAutoPhotoToVideo) {
            $convertedUrl = $this->convertImagesToTikTokVideo($company, $mediaUrls);
            if (!$convertedUrl) {
                $post->update([
                    'status' => SocialPost::STATUS_FAILED,
                    'error_message' => 'تعذر تحويل الصورة إلى فيديو MP4 لنشرها على تيك توك. يرجى التأكد من صلاحية الصورة والمحاولة مرة أخرى.',
                ]);

                return $post->fresh();
            }

            $mediaUrls = [$convertedUrl];
            $metadata['generated_video_url'] = $convertedUrl;
            $post->update(['metadata' => $metadata]);
        }

        // Attempt 1: send with assets.images/videos object + channel metadata
        $attempt = $this->executeCreatePost(
            $apiKey,
            $post->channel_id,
            $post->text,
            $graphqlMode,
            $saveToDraft,
            $dueAtIso,
            $mediaUrls,
            'images_object',
            $service,
            $postType,
            $metadata
        );

        // Fallback shape if Buffer schema expects array-style assets
        if (!$attempt['ok'] && !empty($mediaUrls) && str_contains(strtolower($attempt['message']), 'asset')) {
            $attempt = $this->executeCreatePost(
                $apiKey,
                $post->channel_id,
                $post->text,
                $graphqlMode,
                $saveToDraft,
                $dueAtIso,
                $mediaUrls,
                'assets_list',
                $service,
                $postType,
                $metadata
            );
        }

        if (!$attempt['ok']) {
            Log::warning("Buffer createPost failed for company {$company->id}, post {$post->id}: {$attempt['message']}");
            $post->update([
                'status' => SocialPost::STATUS_FAILED,
                'error_message' => mb_substr($attempt['message'], 0, 1000),
                'raw_response' => $attempt['raw'] ?? null,
            ]);

            return $post->fresh();
        }

        $created = $attempt['post'] ?? [];
        $bufferStatus = strtolower((string) ($created['status'] ?? ''));
        $bufferError = trim((string) ($created['error']['message'] ?? $created['error']['rawError'] ?? ''));

        if ($bufferStatus === 'error' || $bufferError !== '') {
            $errMsg = $bufferError !== ''
                ? $bufferError
                : 'رفضت المنصة نشر هذا المنشور داخل Buffer (status: error).';
            Log::warning("Buffer post {$post->id} returned status=error for company {$company->id}: {$errMsg}");
            $post->update([
                'status' => SocialPost::STATUS_FAILED,
                'buffer_post_id' => $created['id'] ?? $post->buffer_post_id,
                'buffer_due_at' => $created['dueAt'] ?? $dueAtIso,
                'error_message' => mb_substr($errMsg, 0, 1000),
                'raw_response' => $created,
            ]);

            return $post->fresh();
        }

        $newStatus = match ($mode) {
            'shareNow' => SocialPost::STATUS_PUBLISHED,
            'customScheduled' => SocialPost::STATUS_SCHEDULED,
            'saveToDraft' => SocialPost::STATUS_DRAFT,
            default => SocialPost::STATUS_QUEUED,
        };

        $post->update([
            'status' => $newStatus,
            'buffer_post_id' => $created['id'] ?? null,
            'buffer_due_at' => $created['dueAt'] ?? $dueAtIso,
            'error_message' => null,
            'raw_response' => $created,
            'published_at' => $newStatus === SocialPost::STATUS_PUBLISHED ? Carbon::now() : $post->published_at,
        ]);

        return $post->fresh();
    }

    /**
     * Generate a persuasive Arabic social media marketing caption via Gemini (with data-driven fallback).
     *
     * @param  array<string, mixed>  $options
     */
    public function generateSmartCaption(Company $company, ?CatalogItem $item = null, array $options = []): string
    {
        $platform = strtolower(trim((string) ($options['platform'] ?? 'general')));
        $tone = strtolower(trim((string) ($options['tone'] ?? 'engaging')));
        $customPrompt = trim((string) ($options['topic'] ?? ''));
        $includeLink = (bool) ($options['include_store_url'] ?? ($company->settings['buffer']['auto_include_store_url'] ?? true));
        $storeUrl = $includeLink ? $this->storefrontUrl($company) : null;

        $platformHint = match ($platform) {
            'twitter', 'x' => 'منصة X (تويتر): اجعل النص مختصراً وجذاباً أقل من 240 حرفاً.',
            'instagram' => 'منصة إنستقرام: نص تسويقي جذاب مع إيموجي متوازنة و5-7 هاشتاجات عربية مناسبة.',
            'tiktok' => 'منصة تيك توك: نص شبابي سريع ومشوق مع 4-5 هاشتاجات.',
            'facebook' => 'منصة فيسبوك: نص تسويقي واضح يبرز المميزات والسعر ودعوة صريحة للطلب.',
            'linkedin' => 'منصة لينكدإن: أسلوب احترافي ومهني.',
            default => 'منصات التواصل الاجتماعي: نص تسويقي عربي جذاب ومنظم مع 4-6 هاشتاجات.',
        };

        $toneHint = match ($tone) {
            'luxury' => 'نبرة فاخرة وراقية.',
            'promo' => 'نبرة عرض خاص وتخفيض تحفّز على الطلب السريع.',
            'short' => 'نبرة مختصرة ومباشرة جداً (سطرين أو ثلاثة فقط).',
            default => 'نبرة تفاعلية وودودة تشجع العميل على التواصل والشراء.',
        };

        $productContext = '';
        if ($item) {
            $currency = $item->currency ?: ($company->settings['catalog_currency'] ?? 'ر.س');
            $details = [
                "اسم المنتج: {$item->name}",
                "السعر: {$item->price} {$currency}",
            ];
            if (!empty($item->category)) {
                $details[] = "التصنيف: {$item->category}";
            }
            if (!empty($item->description)) {
                $details[] = 'الوصف: ' . mb_substr((string) $item->description, 0, 500);
            }
            if (!empty($item->colors) && is_array($item->colors)) {
                $details[] = 'الألوان المتوفرة: ' . implode('، ', $item->colors);
            }
            if (!empty($item->sizes) && is_array($item->sizes)) {
                $details[] = 'المقاسات المتوفرة: ' . implode('، ', $item->sizes);
            }
            $productContext = implode("\n", $details);
        }

        $geminiKey = trim((string) ($company->settings['gemini_api_key'] ?? env('GEMINI_API_KEY', '')));
        if ($geminiKey !== '' && strlen($geminiKey) >= 25) {
            $prompt = "أنت كاتب محتوى تسويقي محترف لمتجر «{$company->name}».\n"
                . "المطلوب: اكتب منشوراً تسويقياً جاهزاً للنشر مباشرة باللغة العربية (بدون مقدمات مثل 'إليك المنشور').\n"
                . "- {$platformHint}\n"
                . "- {$toneHint}\n"
                . ($productContext !== '' ? "\nبيانات المنتج:\n{$productContext}\n" : '')
                . ($customPrompt !== '' ? "\nفكرة/ملاحظة إضافية من صاحب المتجر: {$customPrompt}\n" : '')
                . ($storeUrl ? "\nأضف رابط المتجر للطلب المباشر في نهاية المنشور: {$storeUrl}\n" : '');

            foreach (['models/gemini-flash-lite-latest', 'models/gemini-3.5-flash-lite', 'models/gemini-flash-latest'] as $model) {
                try {
                    $resp = Http::timeout(15)
                        ->acceptJson()
                        ->post("https://generativelanguage.googleapis.com/v1beta/{$model}:generateContent?key={$geminiKey}", [
                            'contents' => [
                                ['role' => 'user', 'parts' => [['text' => $prompt]]],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.7,
                                'maxOutputTokens' => 500,
                            ],
                        ]);

                    if ($resp->successful()) {
                        $parts = data_get($resp->json(), 'candidates.0.content.parts', []);
                        $text = '';
                        foreach ($parts as $p) {
                            if (!empty($p['thought'])) {
                                continue;
                            }
                            if (!empty($p['text'])) {
                                $text .= $p['text'];
                            }
                        }
                        $text = trim($text);
                        if ($text !== '') {
                            return $text;
                        }
                    }
                } catch (Throwable $e) {
                    Log::warning("Buffer caption generation failed on {$model}: " . $e->getMessage());
                }
            }
        }

        // Clean Arabic data-driven fallback
        if ($item) {
            $currency = $item->currency ?: ($company->settings['catalog_currency'] ?? 'ر.س');
            $lines = [
                "✨ متوفر الآن لدى {$company->name}: {$item->name}",
                "💰 السعر: {$item->price} {$currency}",
            ];
            if (!empty($item->description)) {
                $lines[] = mb_substr((string) $item->description, 0, 220);
            }
            $lines[] = '📩 اطلب الآن بسهولة وتواصل معنا فوراً!';
            if ($storeUrl) {
                $lines[] = "🛒 رابط المتجر: {$storeUrl}";
            }

            return implode("\n\n", $lines);
        }

        $fallback = "✨ عروض ومنتجات مميزة بانتظارك في {$company->name}!\n"
            . ($customPrompt !== '' ? "{$customPrompt}\n" : '')
            . '📩 تواصل معنا الآن للطلب والاستفسار.';

        if ($storeUrl) {
            $fallback .= "\n🛒 تصفح المتجر: {$storeUrl}";
        }

        return $fallback;
    }

    /**
     * @param  array<int, string>  $mediaUrls
     * @return array{ok: bool, message: string, post?: array<string, mixed>, raw?: mixed}
     */
    protected function executeCreatePost(
        string $apiKey,
        string $channelId,
        string $text,
        string $graphqlMode,
        bool $saveToDraft,
        ?string $dueAtIso,
        array $mediaUrls,
        string $assetShape,
        string $channelService = '',
        string $postType = 'post',
        array $metadata = []
    ): array {
        $schedulingType = ($channelService === 'tiktok' && ($metadata['scheduling_type'] ?? '') === 'notification')
            ? 'notification'
            : 'automatic';

        $fields = [
            'text: ' . json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'channelId: ' . json_encode($channelId, JSON_UNESCAPED_SLASHES),
            'schedulingType: ' . $schedulingType,
            'mode: ' . $graphqlMode,
        ];

        if ($saveToDraft) {
            $fields[] = 'saveToDraft: true';
        }

        if ($dueAtIso !== null) {
            $fields[] = 'dueAt: ' . json_encode($dueAtIso, JSON_UNESCAPED_SLASHES);
        }

        $videoUrls = [];
        $imageUrls = [];
        if (!empty($mediaUrls)) {
            foreach (array_slice($mediaUrls, 0, 10) as $u) {
                if (preg_match('/\.(mp4|mov|webm)(\?.*)?$/i', $u) === 1 || ($channelService === 'instagram' && $postType === 'reel')) {
                    $videoUrls[] = $u;
                } else {
                    $imageUrls[] = $u;
                }
            }
        }

        if ($channelService === 'instagram') {
            $igType = match ($postType) {
                'story' => 'story',
                'reel' => 'reel',
                default => 'post',
            };
            $shareToFeed = $igType === 'story' ? 'false' : 'true';
            $fields[] = "metadata: { instagram: { type: {$igType}, shouldShareToFeed: {$shareToFeed} } }";
        } elseif ($channelService === 'tiktok') {
            $tt = is_array($metadata['tiktok'] ?? null) ? $metadata['tiktok'] : [];
            $ttFields = [];
            // Buffer/TikTok title applies to photo posts only
            if (empty($videoUrls) && !empty($tt['title']) && is_string($tt['title'])) {
                $ttFields[] = 'title: ' . json_encode(trim($tt['title']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            if (!empty($tt['isAiGenerated'])) {
                $ttFields[] = 'isAiGenerated: true';
            }
            // Buffer TikTok schema notes that branded/promotional flags do not apply to notification-scheduled posts
            if ($schedulingType === 'automatic') {
                if (!empty($tt['isBrandedContent'])) {
                    $ttFields[] = 'isBrandedContent: true';
                } elseif (!empty($tt['isBrandOrganic'])) {
                    $ttFields[] = 'isBrandOrganic: true';
                }
            }
            if (!empty($ttFields)) {
                $fields[] = 'metadata: { tiktok: { ' . implode(', ', $ttFields) . ' } }';
            }
        }

        if (!empty($mediaUrls)) {
            if ($assetShape === 'images_object') {
                $assetSections = [];
                if (!empty($imageUrls)) {
                    $imgs = array_map(fn (string $u) => '{ url: ' . json_encode($u, JSON_UNESCAPED_SLASHES) . ' }', $imageUrls);
                    $assetSections[] = 'images: [' . implode(', ', $imgs) . ']';
                }
                if (!empty($videoUrls)) {
                    $vids = array_map(fn (string $u) => '{ url: ' . json_encode($u, JSON_UNESCAPED_SLASHES) . ' }', $videoUrls);
                    $assetSections[] = 'videos: [' . implode(', ', $vids) . ']';
                }
                if (!empty($assetSections)) {
                    $fields[] = 'assets: { ' . implode(', ', $assetSections) . ' }';
                }
            } else {
                $items = [];
                foreach ($imageUrls as $u) {
                    $items[] = '{ image: { url: ' . json_encode($u, JSON_UNESCAPED_SLASHES) . ' } }';
                }
                foreach ($videoUrls as $u) {
                    $items[] = '{ video: { url: ' . json_encode($u, JSON_UNESCAPED_SLASHES) . ' } }';
                }
                if (!empty($items)) {
                    $fields[] = 'assets: [' . implode(', ', $items) . ']';
                }
            }
        }

        $inputBlock = implode("\n      ", $fields);

        $mutation = <<<GQL
mutation SmartoraCreatePost {
  createPost(
    input: {
      {$inputBlock}
    }
  ) {
    ... on PostActionSuccess {
      post {
        id
        status
        dueAt
        error {
          message
          rawError
        }
      }
    }
    ... on MutationError {
      message
    }
  }
}
GQL;

        $resp = $this->graphql($apiKey, $mutation);
        if (!$resp['ok']) {
            return $resp;
        }

        $result = $resp['data']['createPost'] ?? null;
        if (!is_array($result)) {
            return [
                'ok' => false,
                'message' => 'استجابة غير متوقعة من Buffer createPost.',
                'raw' => $resp['raw'] ?? null,
            ];
        }

        if (!empty($result['message']) && empty($result['post'])) {
            return [
                'ok' => false,
                'message' => (string) $result['message'],
                'raw' => $result,
            ];
        }

        if (!empty($result['post'])) {
            return [
                'ok' => true,
                'message' => 'تم إرسال المنشور إلى Buffer بنجاح.',
                'post' => $result['post'],
                'raw' => $result,
            ];
        }

        return [
            'ok' => false,
            'message' => 'لم يرجع Buffer بيانات المنشور المنشأ.',
            'raw' => $result,
        ];
    }

    /**
     * Poll unreplied Buffer comments for a company and automatically reply via SmartOra AiChatService.
     *
     * @return array{ok: bool, checked: int, replied: int, skipped: int, failed: int, message?: string}
     */
    public function processAutoReplyComments(Company $company, AiChatService $ai, bool $ignoreCutoff = false, bool $force = false): array
    {
        $cfg = is_array($company->settings['buffer'] ?? null) ? $company->settings['buffer'] : [];
        if (empty($cfg['api_key_encrypted']) || empty($cfg['auto_reply_comments'])) {
            return [
                'ok' => false,
                'checked' => 0,
                'replied' => 0,
                'skipped' => 0,
                'failed' => 0,
                'message' => 'الرد الآلي على تعليقات Buffer غير مفعّل لهذا المتجر.',
            ];
        }

        if (!$company->isSubscriptionActive()) {
            return [
                'ok' => false,
                'checked' => 0,
                'replied' => 0,
                'skipped' => 0,
                'failed' => 0,
                'message' => 'اشتراك المنشأة غير نشط.',
            ];
        }

        // Respect active Buffer API 429 cooldown and configured polling interval on scheduled runs
        if (!$force) {
            if (!empty($cfg['rate_limited_until'])) {
                try {
                    if (Carbon::parse($cfg['rate_limited_until'])->isFuture()) {
                        return [
                            'ok' => true,
                            'checked' => 0,
                            'replied' => 0,
                            'skipped' => 0,
                            'failed' => 0,
                            'deferred' => 'rate_limited',
                        ];
                    }
                } catch (Throwable) {
                }
            }

            $intervalMinutes = max(5, min(120, (int) ($cfg['auto_reply_interval_minutes'] ?? 30)));
            if (!empty($cfg['auto_reply_last_run_at'])) {
                try {
                    $lastRun = Carbon::parse($cfg['auto_reply_last_run_at']);
                    if ($lastRun->copy()->addMinutes($intervalMinutes)->subSeconds(30)->isFuture()) {
                        return [
                            'ok' => true,
                            'checked' => 0,
                            'replied' => 0,
                            'skipped' => 0,
                            'failed' => 0,
                            'deferred' => 'interval',
                        ];
                    }
                } catch (Throwable) {
                }
            }
        }

        $inbox = $this->fetchCommentsInbox($company, ['status' => 'unreplied']);
        if (!$inbox['ok']) {
            return [
                'ok' => false,
                'checked' => 0,
                'replied' => 0,
                'skipped' => 0,
                'failed' => 0,
                'message' => $inbox['message'] ?? 'تعذر جلب التعليقات من Buffer.',
            ];
        }

        $unreplied = is_array($inbox['comments'] ?? null) ? $inbox['comments'] : [];
        $allowedChannels = is_array($cfg['auto_reply_channels'] ?? null) ? array_filter($cfg['auto_reply_channels']) : [];
        $keywordsRaw = trim((string) ($cfg['auto_reply_keywords'] ?? ''));
        $keywords = $keywordsRaw !== ''
            ? array_values(array_filter(array_map(fn ($k) => mb_strtolower(trim($k)), preg_split('/[,،\n]+/u', $keywordsRaw) ?: [])))
            : [];
        $enabledAt = !empty($cfg['auto_reply_enabled_at']) ? Carbon::parse($cfg['auto_reply_enabled_at']) : null;
        $n8nWebhook = trim((string) ($cfg['auto_reply_n8n_webhook_url'] ?? ''));

        $checked = 0;
        $replied = 0;
        $skipped = 0;
        $failed = 0;

        // Process oldest unreplied first (chronological order)
        $ordered = array_reverse($unreplied);

        foreach ($ordered as $c) {
            $checked++;
            $engagementId = (string) ($c['id'] ?? '');
            $commentText = trim((string) ($c['text'] ?? ''));

            if ($engagementId === '' || $commentText === '' || !empty($c['is_own'])) {
                $skipped++;
                continue;
            }

            // Deduplication guard: never process the same Buffer engagement twice
            if (BufferCommentLog::where('company_id', $company->id)->where('engagement_id', $engagementId)->exists()) {
                $skipped++;
                continue;
            }

            // Skip historical comments published before auto-reply was enabled
            if (!$ignoreCutoff && $enabledAt && !empty($c['published_at'])) {
                try {
                    if (Carbon::parse($c['published_at'])->lt($enabledAt)) {
                        $skipped++;
                        continue;
                    }
                } catch (Throwable) {
                }
            }

            // Optional channel filter
            if (!empty($allowedChannels) && !in_array((string) ($c['channel_id'] ?? ''), $allowedChannels, true)) {
                $skipped++;
                continue;
            }

            // Optional keywords filter
            if (!empty($keywords)) {
                $lower = mb_strtolower($commentText);
                $matched = false;
                foreach ($keywords as $kw) {
                    if ($kw !== '' && mb_strpos($lower, $kw) !== false) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    $skipped++;
                    continue;
                }
            }

            $service = strtolower((string) ($c['channel_service'] ?? 'instagram'));
            $username = ltrim((string) ($c['author_username'] ?? ''), '@');
            $authorName = trim((string) ($c['author_name'] ?? ''));
            $customerKey = "buf_{$service}:" . ($username !== '' ? $username : $engagementId);
            $senderLabel = $username !== '' ? "@{$username}" : ($authorName !== '' ? $authorName : null);

            $channelContext = [
                'source' => 'buffer_comment',
                'catalog_item_id' => $c['catalog_item_id'] ?? null,
                'buffer_post_id' => $c['post_id'] ?? null,
                'buffer_post_text' => $c['post_text'] ?? null,
            ];

            try {
                $aiResult = $ai->handleCustomerMessage(
                    $company,
                    $customerKey,
                    $commentText,
                    in_array($service, ['instagram', 'tiktok', 'facebook', 'messenger'], true) ? $service : 'instagram',
                    $senderLabel,
                    null,
                    $channelContext
                );

                $replyText = trim((string) ($aiResult['reply'] ?? ''));
                if (($aiResult['status'] ?? '') === 'paused' || $replyText === '') {
                    BufferCommentLog::create([
                        'company_id' => $company->id,
                        'engagement_id' => $engagementId,
                        'channel_id' => (string) ($c['channel_id'] ?? ''),
                        'channel_service' => $service,
                        'post_id' => $c['post_id'] ?? null,
                        'author_username' => $username ?: $authorName,
                        'comment_text' => $commentText,
                        'status' => BufferCommentLog::STATUS_SKIPPED,
                        'conversation_id' => $aiResult['conversation_id'] ?? null,
                    ]);
                    $skipped++;
                    continue;
                }

                // Clean Markdown bold formatting for social comments
                $cleanReply = str_replace('**', '', $replyText);
                $cleanReply = mb_substr(trim($cleanReply), 0, 1500);

                $sendRes = $this->replyToComment($company, $engagementId, $cleanReply);

                if ($sendRes['ok']) {
                    BufferCommentLog::create([
                        'company_id' => $company->id,
                        'engagement_id' => $engagementId,
                        'channel_id' => (string) ($c['channel_id'] ?? ''),
                        'channel_service' => $service,
                        'post_id' => $c['post_id'] ?? null,
                        'author_username' => $username ?: $authorName,
                        'comment_text' => $commentText,
                        'reply_text' => $cleanReply,
                        'status' => BufferCommentLog::STATUS_REPLIED,
                        'conversation_id' => $aiResult['conversation_id'] ?? null,
                        'replied_at' => Carbon::now(),
                    ]);
                    $replied++;

                    // Optional n8n webhook forward (best-effort)
                    if ($n8nWebhook !== '' && filter_var($n8nWebhook, FILTER_VALIDATE_URL)) {
                        try {
                            Http::timeout(5)->post($n8nWebhook, [
                                'event' => 'buffer_comment_replied',
                                'company_id' => $company->id,
                                'company_name' => $company->name,
                                'channel_service' => $service,
                                'channel_name' => $c['channel_name'] ?? '',
                                'engagement_id' => $engagementId,
                                'author' => $senderLabel,
                                'comment' => $commentText,
                                'reply' => $cleanReply,
                                'conversation_id' => $aiResult['conversation_id'] ?? null,
                            ]);
                        } catch (Throwable $we) {
                            Log::warning("Buffer n8n webhook notify failed for company {$company->id}: " . $we->getMessage());
                        }
                    }
                } else {
                    BufferCommentLog::create([
                        'company_id' => $company->id,
                        'engagement_id' => $engagementId,
                        'channel_id' => (string) ($c['channel_id'] ?? ''),
                        'channel_service' => $service,
                        'post_id' => $c['post_id'] ?? null,
                        'author_username' => $username ?: $authorName,
                        'comment_text' => $commentText,
                        'reply_text' => $cleanReply,
                        'status' => BufferCommentLog::STATUS_FAILED,
                        'error_message' => mb_substr((string) ($sendRes['message'] ?? 'فشل الإرسال'), 0, 500),
                        'conversation_id' => $aiResult['conversation_id'] ?? null,
                    ]);
                    $failed++;
                }
            } catch (Throwable $e) {
                Log::warning("Buffer auto-reply exception for company {$company->id}, comment {$engagementId}: " . $e->getMessage());
                $failed++;
            }
        }

        // Persist last run timestamp and total counter
        $freshSettings = is_array($company->fresh()->settings) ? $company->fresh()->settings : [];
        $freshBuf = is_array($freshSettings['buffer'] ?? null) ? $freshSettings['buffer'] : [];
        $freshBuf['auto_reply_last_run_at'] = Carbon::now()->format('Y-m-d H:i:s');
        $freshBuf['auto_reply_count'] = (int) ($freshBuf['auto_reply_count'] ?? 0) + $replied;
        $freshSettings['buffer'] = $freshBuf;
        $company->update(['settings' => $freshSettings]);

        return [
            'ok' => true,
            'checked' => $checked,
            'replied' => $replied,
            'skipped' => $skipped,
            'failed' => $failed,
        ];
    }

    /**
     * Fetch unified comments inbox across all connected Buffer channels (last 12 months).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function fetchCommentsInbox(Company $company, array $filters = []): array
    {
        $apiKey = $this->getApiKey($company);
        if (!$apiKey) {
            return [
                'ok' => false,
                'message' => 'حساب Buffer غير مربوط حالياً.',
                'comments' => [],
                'counts' => ['all' => 0, 'unreplied' => 0, 'replied' => 0, 'dismissed' => 0],
            ];
        }

        $buf = is_array($company->settings['buffer'] ?? null) ? $company->settings['buffer'] : [];
        $channels = is_array($buf['channels'] ?? null) ? $buf['channels'] : [];
        $channelsById = collect($channels)->keyBy('id');

        $orgs = is_array($buf['organizations'] ?? null) ? $buf['organizations'] : [];
        if (empty($orgs)) {
            $orgIds = collect($channels)->pluck('organization_id')->filter()->unique()->values()->all();
            $orgs = array_map(fn ($id) => ['id' => (string) $id], $orgIds);
        }

        if (empty($orgs)) {
            return [
                'ok' => true,
                'comments' => [],
                'counts' => ['all' => 0, 'unreplied' => 0, 'replied' => 0, 'dismissed' => 0],
            ];
        }

        $channelFilter = trim((string) ($filters['channel_id'] ?? ''));
        $statusFilter = trim((string) ($filters['status'] ?? 'all'));

        $allComments = [];
        $lastError = null;

        foreach ($orgs as $org) {
            $orgId = (string) ($org['id'] ?? '');
            if ($orgId === '') {
                continue;
            }

            $orgIdLit = json_encode($orgId, JSON_UNESCAPED_SLASHES);
            $channelArg = '';
            if ($channelFilter !== '') {
                $chMeta = $channelsById->get($channelFilter);
                if ($chMeta && !empty($chMeta['organization_id']) && (string) $chMeta['organization_id'] !== $orgId) {
                    continue;
                }
                $channelArg = ', channelIds: [' . json_encode($channelFilter, JSON_UNESCAPED_SLASHES) . ']';
            }

            $query = <<<GQL
query SmartoraCommentsInbox {
  engagementInboxByChannelIds(
    input: {
      organizationId: {$orgIdLit}
      engagementType: comment{$channelArg}
    }
    first: 50
  ) {
    edges {
      node {
        ... on Comment {
          id
          channelId
          postId
          text
          status
          serviceType
          publicUrl
          publishedAt
          repliedAt
          dismissedAt
          isHidden
          isDeleted
          isOwnEngagement
          author {
            name
            username
            avatar
          }
        }
      }
    }
  }
}
GQL;

            $resp = $this->graphql($apiKey, $query);
            if (!$resp['ok']) {
                $lastError = $resp['message'] ?? 'تعذر جلب التعليقات من Buffer';
                if (!empty($resp['rate_limited'])) {
                    $retryAfter = max(900, min(86400, (int) ($resp['retry_after'] ?? 3600)));
                    $until = Carbon::now()->addSeconds($retryAfter);
                    $this->persistRateLimitState($company, $until->toIso8601String(), 0, $resp['rate_limit_limit'] ?? null);
                    $hours = round($retryAfter / 3600, 1);
                    $lastError = "تم بلوغ حد طلبات Buffer المجاني مؤقتاً — سيعاود الفحص تلقائياً بعد حوالي {$hours} ساعة لتجنب استهلاك الحصة.";
                    break;
                }
                continue;
            }

            if (array_key_exists('rate_limit_remaining', $resp) && $resp['rate_limit_remaining'] !== null) {
                $this->persistRateLimitState($company, null, $resp['rate_limit_remaining'], $resp['rate_limit_limit'] ?? null);
            } elseif (!empty($buf['rate_limited_until'])) {
                $this->persistRateLimitState($company, null, null, null);
            }

            $edges = $resp['data']['engagementInboxByChannelIds']['edges'] ?? [];
            if (!is_array($edges)) {
                continue;
            }

            foreach ($edges as $edge) {
                $node = is_array($edge['node'] ?? null) ? $edge['node'] : null;
                if (!$node || empty($node['id']) || !empty($node['isDeleted'])) {
                    continue;
                }
                $chId = (string) ($node['channelId'] ?? '');
                $chMeta = $channelsById->get($chId);
                $publishedAt = !empty($node['publishedAt']) ? Carbon::parse($node['publishedAt']) : null;
                $author = is_array($node['author'] ?? null) ? $node['author'] : [];

                $allComments[] = [
                    'id' => (string) $node['id'],
                    'channel_id' => $chId,
                    'channel_name' => (string) ($chMeta['name'] ?? $chId),
                    'channel_service' => strtolower((string) ($chMeta['service'] ?? $node['serviceType'] ?? 'social')),
                    'post_id' => (string) ($node['postId'] ?? ''),
                    'text' => (string) ($node['text'] ?? ''),
                    'status' => strtolower((string) ($node['status'] ?? 'unreplied')),
                    'public_url' => $node['publicUrl'] ?? null,
                    'is_hidden' => (bool) ($node['isHidden'] ?? false),
                    'is_own' => (bool) ($node['isOwnEngagement'] ?? false),
                    'author_name' => (string) ($author['name'] ?: ($author['username'] ?: 'مستخدم')),
                    'author_username' => (string) ($author['username'] ?? ''),
                    'author_avatar' => $author['avatar'] ?? null,
                    'published_at' => $node['publishedAt'] ?? null,
                    'published_at_formatted' => $publishedAt?->format('Y-m-d H:i'),
                    'published_at_human' => $publishedAt?->diffForHumans(),
                    'replied_at' => $node['repliedAt'] ?? null,
                    'dismissed_at' => $node['dismissedAt'] ?? null,
                ];
            }
        }

        // Enrich with linked local SocialPost & catalog product if published from SmartOra
        $postIds = array_values(array_unique(array_filter(array_column($allComments, 'post_id'))));
        $localPosts = !empty($postIds)
            ? SocialPost::with('catalogItem:id,name,price,currency')
                ->where('company_id', $company->id)
                ->whereIn('buffer_post_id', $postIds)
                ->get()
                ->keyBy('buffer_post_id')
            : collect();

        foreach ($allComments as &$c) {
            $lp = $c['post_id'] !== '' ? $localPosts->get($c['post_id']) : null;
            $c['post_text'] = $lp?->text ? mb_substr((string) $lp->text, 0, 220) : null;
            $c['post_media_url'] = is_array($lp?->media_urls) && !empty($lp->media_urls) ? $lp->media_urls[0] : null;
            $c['catalog_item_id'] = $lp?->catalog_item_id;
            $c['catalog_item_name'] = $lp?->catalogItem?->name;
        }
        unset($c);

        // Sort newest first
        usort($allComments, fn ($a, $b) => strcmp((string) ($b['published_at'] ?? ''), (string) ($a['published_at'] ?? '')));

        $counts = [
            'all' => count($allComments),
            'unreplied' => count(array_filter($allComments, fn ($c) => $c['status'] === 'unreplied')),
            'replied' => count(array_filter($allComments, fn ($c) => in_array($c['status'], ['replied', 'replying'], true))),
            'dismissed' => count(array_filter($allComments, fn ($c) => $c['status'] === 'dismissed')),
        ];

        $filtered = $allComments;
        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $filtered = array_values(array_filter($allComments, function ($c) use ($statusFilter) {
                if ($statusFilter === 'replied') {
                    return in_array($c['status'], ['replied', 'replying'], true);
                }

                return $c['status'] === $statusFilter;
            }));
        }

        if (empty($allComments) && $lastError !== null) {
            return [
                'ok' => false,
                'message' => $lastError,
                'comments' => [],
                'counts' => $counts,
            ];
        }

        return [
            'ok' => true,
            'comments' => $filtered,
            'counts' => $counts,
        ];
    }

    /**
     * Send a public reply to a Buffer engagement comment.
     *
     * @return array<string, mixed>
     */
    public function replyToComment(Company $company, string $engagementId, string $text): array
    {
        $apiKey = $this->getApiKey($company);
        if (!$apiKey) {
            return ['ok' => false, 'message' => 'حساب Buffer غير مربوط حالياً.'];
        }

        $idLit = json_encode($engagementId, JSON_UNESCAPED_SLASHES);
        $textLit = json_encode(trim($text), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $mutation = <<<GQL
mutation SmartoraReplyToComment {
  replyToEngagement(
    input: {
      engagementId: {$idLit}
      engagementType: comment
      text: {$textLit}
    }
  ) {
    ... on ReplyToEngagementSuccess {
      engagement {
        ... on Comment {
          id
          status
          repliedAt
        }
      }
    }
    ... on LimitReachedError {
      message
    }
    ... on VoidMutationError {
      message
    }
  }
}
GQL;

        $resp = $this->graphql($apiKey, $mutation);
        if (!$resp['ok']) {
            return $resp;
        }

        $payload = $resp['data']['replyToEngagement'] ?? null;
        if (!is_array($payload)) {
            return ['ok' => false, 'message' => 'استجابة غير متوقعة من Buffer عند إرسال الرد.'];
        }

        if (!empty($payload['message']) && empty($payload['engagement'])) {
            return ['ok' => false, 'message' => (string) $payload['message']];
        }

        if (!empty($payload['engagement'])) {
            return [
                'ok' => true,
                'message' => 'تم إرسال الرد على التعليق بنجاح',
                'engagement' => $payload['engagement'],
            ];
        }

        return ['ok' => false, 'message' => 'لم يؤكد Buffer إرسال الرد.'];
    }

    /**
     * Dismiss or undismiss a comment in Buffer's engagement inbox.
     *
     * @return array<string, mixed>
     */
    public function dismissComment(Company $company, string $engagementId, bool $undismiss = false): array
    {
        $apiKey = $this->getApiKey($company);
        if (!$apiKey) {
            return ['ok' => false, 'message' => 'حساب Buffer غير مربوط حالياً.'];
        }

        $idLit = json_encode($engagementId, JSON_UNESCAPED_SLASHES);
        $op = $undismiss ? 'undismissEngagement' : 'dismissEngagement';
        $successType = $undismiss ? 'UndismissEngagementSuccess' : 'DismissEngagementSuccess';

        $mutation = <<<GQL
mutation SmartoraToggleDismissComment {
  {$op}(
    input: {
      engagementId: {$idLit}
      engagementType: comment
    }
  ) {
    ... on {$successType} {
      engagement {
        ... on Comment {
          id
          status
          dismissedAt
        }
      }
    }
    ... on VoidMutationError {
      message
    }
  }
}
GQL;

        $resp = $this->graphql($apiKey, $mutation);
        if (!$resp['ok']) {
            return $resp;
        }

        $payload = $resp['data'][$op] ?? null;
        if (!is_array($payload)) {
            return ['ok' => false, 'message' => 'استجابة غير متوقعة من Buffer.'];
        }

        if (!empty($payload['message']) && empty($payload['engagement'])) {
            return ['ok' => false, 'message' => (string) $payload['message']];
        }

        return [
            'ok' => true,
            'message' => $undismiss ? 'تمت إعادة فتح التعليق بنجاح' : 'تم إغلاق التعليق بنجاح',
            'engagement' => $payload['engagement'] ?? null,
        ];
    }

    /**
     * Generate a persuasive, concise Arabic public comment reply via Gemini using the store's catalog & links.
     *
     * @param  array<string, mixed>  $options
     */
    public function generateCommentAiReply(Company $company, string $commentText, ?CatalogItem $item = null, array $options = []): string
    {
        $platform = strtolower(trim((string) ($options['platform'] ?? 'instagram')));
        $authorName = trim((string) ($options['author_name'] ?? ''));
        $postText = trim((string) ($options['post_text'] ?? ''));
        $includeStoreUrl = (bool) ($options['include_store_url'] ?? true);
        $storeUrl = $includeStoreUrl ? $this->storefrontUrl($company) : null;

        $cleanWa = preg_replace('/\D+/', '', (string) ($company->whatsapp_number ?? ''));
        $waUrl = strlen($cleanWa) >= 8 ? "https://wa.me/{$cleanWa}" : null;

        $currency = (string) ($company->settings['catalog_currency'] ?? 'ر.س');
        $catalogBlock = '';
        if ($item) {
            $itemCurr = $item->currency ?: $currency;
            $catalogBlock = "المنتج المحدد للرد عنه:\n- الاسم: {$item->name}\n- السعر: {$item->price} {$itemCurr}"
                . (!empty($item->description) ? "\n- الوصف: " . mb_substr((string) $item->description, 0, 300) : '');
        } else {
            $topItems = CatalogItem::where('company_id', $company->id)
                ->where('is_available', true)
                ->latest('id')
                ->take(20)
                ->get(['name', 'price', 'currency', 'category']);

            if ($topItems->isNotEmpty()) {
                $lines = $topItems->map(fn ($i) => "- {$i->name}: {$i->price} " . ($i->currency ?: $currency))->all();
                $catalogBlock = "قائمة منتجات المتجر المتوفرة وأسعارها:\n" . implode("\n", $lines);
            }
        }

        $geminiKey = trim((string) ($company->settings['gemini_api_key'] ?? env('GEMINI_API_KEY', '')));
        if ($geminiKey !== '' && strlen($geminiKey) >= 25) {
            $prompt = "أنت موظف مبيعات وخدمة عملاء ودود ومحترف لمتجر «{$company->name}».\n"
                . "المطلوب: اكتب رداً عاماً قصيراً ومباشراً ومقنعاً باللغة العربية على تعليق عميل على منصة {$platform} (بدون مقدمات مثل 'إليك الرد'، وبحد أقصى 3-4 أسطر).\n"
                . ($authorName !== '' ? "- اسم المعلّق: {$authorName}\n" : '')
                . "- نص تعليق العميل: \"{$commentText}\"\n"
                . ($postText !== '' ? "- نص المنشور المرتبط: \"" . mb_substr($postText, 0, 300) . "\"\n" : '')
                . ($catalogBlock !== '' ? "\n{$catalogBlock}\n" : '')
                . ($storeUrl ? "\n- رابط المتجر للطلب المباشر: {$storeUrl}\n" : '')
                . ($waUrl ? "- رابط واتساب المتجر للتواصل والطلب: {$waUrl}\n" : '')
                . "\nتعليمات مهمة:\n"
                . "1. إن سأل عن السعر وكان المنتج واضحاً من البيانات، اذكر السعر بدقة.\n"
                . "2. إن لم يكن المنتج محدداً، رحّب به بلطف وادعه للطلب عبر رابط المتجر أو مراسلتنا على الخاص/واتساب.\n"
                . "3. لا تطلب رقم جواله أو عنوانه في التعليق العام حفاظاً على خصوصيته، بل وجّهه للرابط أو الخاص.\n";

            foreach (['models/gemini-flash-lite-latest', 'models/gemini-3.5-flash-lite', 'models/gemini-flash-latest'] as $model) {
                try {
                    $resp = Http::timeout(15)
                        ->acceptJson()
                        ->post("https://generativelanguage.googleapis.com/v1beta/{$model}:generateContent?key={$geminiKey}", [
                            'contents' => [
                                ['role' => 'user', 'parts' => [['text' => $prompt]]],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.6,
                                'maxOutputTokens' => 300,
                            ],
                        ]);

                    if ($resp->successful()) {
                        $parts = data_get($resp->json(), 'candidates.0.content.parts', []);
                        $text = '';
                        foreach ($parts as $p) {
                            if (!empty($p['thought'])) {
                                continue;
                            }
                            if (!empty($p['text'])) {
                                $text .= $p['text'];
                            }
                        }
                        $text = trim($text);
                        if ($text !== '') {
                            return $text;
                        }
                    }
                } catch (Throwable $e) {
                    Log::warning("Buffer comment AI reply failed on {$model}: " . $e->getMessage());
                }
            }
        }

        // Clean Arabic fallback
        $greeting = $authorName !== '' ? "أهلاً بك {$authorName} 🌿" : 'أهلاً بك 🌿';
        if ($item) {
            $itemCurr = $item->currency ?: $currency;
            $reply = "{$greeting}\nسعر «{$item->name}» هو {$item->price} {$itemCurr} ✨";
        } else {
            $reply = "{$greeting}\nيسعدنا خدمتك في {$company->name}! تواصل معنا على الخاص أو اطلب مباشرة عبر متجرنا:";
        }
        if ($storeUrl) {
            $reply .= "\n🛍️ للطلب المباشر: {$storeUrl}";
        } elseif ($waUrl) {
            $reply .= "\n📲 للطلب عبر واتساب: {$waUrl}";
        }

        return $reply;
    }

    /**
     * Convert 1-10 product/post images into a TikTok-ready vertical 1080x1920 H.264/AAC MP4 video.
     *
     * @param  array<int, string>  $imageUrls
     */
    public function convertImagesToTikTokVideo(Company $company, array $imageUrls): ?string
    {
        $tmpFiles = [];
        $localInputs = [];

        try {
            $disk = Storage::disk('public');

            foreach (array_slice($imageUrls, 0, 10) as $url) {
                $localPath = $this->resolvePublicMediaLocalPath($url);
                if ($localPath && is_file($localPath)) {
                    $localInputs[] = $localPath;
                    continue;
                }

                // Download external image URL to temp file
                $resp = Http::timeout(20)->get($url);
                if (!$resp->successful() || empty($resp->body())) {
                    Log::warning("TikTok photo-to-video: failed to download image {$url}");
                    continue;
                }
                $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'jpg');
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $ext = 'jpg';
                }
                $tmpPath = sys_get_temp_dir() . '/smartora_tt_' . Str::random(10) . ".{$ext}";
                file_put_contents($tmpPath, $resp->body());
                $tmpFiles[] = $tmpPath;
                $localInputs[] = $tmpPath;
            }

            if (empty($localInputs)) {
                return null;
            }

            $relOutput = "social_posts/company_{$company->id}/tiktok_" . date('Ymd_His') . '_' . Str::random(8) . '.mp4';
            $disk->makeDirectory(dirname($relOutput));
            $absOutput = $disk->path($relOutput);

            $count = count($localInputs);
            $durationPerImage = $count === 1 ? 5.0 : 2.5;
            $totalDuration = $count * $durationPerImage;

            $cmd = ['ffmpeg', '-y'];
            $filterParts = [];
            $concatRefs = [];

            foreach ($localInputs as $idx => $path) {
                $cmd[] = '-loop';
                $cmd[] = '1';
                $cmd[] = '-t';
                $cmd[] = (string) $durationPerImage;
                $cmd[] = '-i';
                $cmd[] = $path;

                $filterParts[] = "[{$idx}:v]fps=30,split[bg{$idx}][fg{$idx}];"
                    . "[bg{$idx}]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,boxblur=25:5,eq=brightness=-0.12[b{$idx}];"
                    . "[fg{$idx}]scale=1080:1920:force_original_aspect_ratio=decrease[f{$idx}];"
                    . "[b{$idx}][f{$idx}]overlay=(W-w)/2:(H-h)/2,setsar=1,format=yuv420p[v{$idx}]";
                $concatRefs[] = "[v{$idx}]";
            }

            // Silent AAC audio track (TikTok API works more reliably when an audio stream is present)
            $audioInputIdx = $count;
            $cmd[] = '-f';
            $cmd[] = 'lavfi';
            $cmd[] = '-t';
            $cmd[] = (string) $totalDuration;
            $cmd[] = '-i';
            $cmd[] = 'anullsrc=channel_layout=stereo:sample_rate=44100';

            if ($count === 1) {
                $filterComplex = $filterParts[0];
                $videoMap = '[v0]';
            } else {
                $filterComplex = implode(';', $filterParts)
                    . ';' . implode('', $concatRefs) . "concat=n={$count}:v=1:a=0[vout]";
                $videoMap = '[vout]';
            }

            $cmd = array_merge($cmd, [
                '-filter_complex', $filterComplex,
                '-map', $videoMap,
                '-map', "{$audioInputIdx}:a",
                '-c:v', 'libx264',
                '-preset', 'veryfast',
                '-crf', '24',
                '-pix_fmt', 'yuv420p',
                '-c:a', 'aac',
                '-b:a', '128k',
                '-shortest',
                '-movflags', '+faststart',
                $absOutput,
            ]);

            $process = new Process($cmd);
            $process->setTimeout(60);
            $process->run();

            if (!$process->isSuccessful() || !is_file($absOutput) || filesize($absOutput) < 1024) {
                Log::warning('TikTok photo-to-video ffmpeg failed: ' . mb_substr($process->getErrorOutput(), 0, 800));
                if (is_file($absOutput)) {
                    @unlink($absOutput);
                }

                return null;
            }

            $base = rtrim((string) config('app.url', ''), '/');

            return "{$base}/api/public-media/{$relOutput}";
        } catch (Throwable $e) {
            Log::warning('TikTok photo-to-video exception: ' . $e->getMessage());

            return null;
        } finally {
            foreach ($tmpFiles as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }
    }

    /**
     * If a media URL points to our own /api/public-media/{path}, resolve its local storage path directly.
     */
    protected function resolvePublicMediaLocalPath(string $url): ?string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $prefix = '/api/public-media/';
        if (!str_starts_with($path, $prefix)) {
            return null;
        }

        $rel = ltrim(urldecode(substr($path, strlen($prefix))), '/');
        if ($rel === '' || str_contains($rel, '..')) {
            return null;
        }

        $disk = Storage::disk('public');

        return $disk->exists($rel) ? $disk->path($rel) : null;
    }

    /**
     * Execute a GraphQL request against Buffer API.
     *
     * @return array{ok: bool, message: string, data?: array<string, mixed>, raw?: mixed}
     */
    protected function graphql(string $apiKey, string $query): array
    {
        try {
            $resp = Http::timeout(20)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                ->post(self::GRAPHQL_ENDPOINT, [
                    'query' => $query,
                ]);

            $json = $resp->json();
            $rlRemaining = $resp->header('x-ratelimit-remaining');
            $rlLimit = $resp->header('x-ratelimit-limit');
            $meta = [
                'rate_limit_remaining' => is_numeric($rlRemaining) ? (int) $rlRemaining : null,
                'rate_limit_limit' => is_numeric($rlLimit) ? (int) $rlLimit : null,
            ];

            if ($resp->status() === 401 || $resp->status() === 403) {
                return array_merge($meta, [
                    'ok' => false,
                    'message' => 'مفتاح Buffer API Key غير صالح أو منتهي الصلاحية (HTTP ' . $resp->status() . ').',
                    'raw' => $json,
                ]);
            }

            if ($resp->status() === 429) {
                $retryAfterRaw = $resp->header('Retry-After');
                $retryAfter = is_numeric($retryAfterRaw) ? (int) $retryAfterRaw : 3600;
                $err = data_get($json, 'errors.0.message') ?? data_get($json, 'message') ?? 'Too many requests';

                return array_merge($meta, [
                    'ok' => false,
                    'rate_limited' => true,
                    'retry_after' => max(900, min(86400, $retryAfter)),
                    'message' => 'خطأ من خادم Buffer: ' . mb_substr((string) $err, 0, 300),
                    'raw' => $json,
                ]);
            }

            if (!$resp->successful()) {
                $err = data_get($json, 'errors.0.message') ?? data_get($json, 'message') ?? ('HTTP ' . $resp->status());

                return array_merge($meta, [
                    'ok' => false,
                    'message' => 'خطأ من خادم Buffer: ' . mb_substr((string) $err, 0, 300),
                    'raw' => $json,
                ]);
            }

            if (!empty($json['errors']) && is_array($json['errors'])) {
                $firstErr = (string) ($json['errors'][0]['message'] ?? 'Buffer GraphQL error');

                return array_merge($meta, [
                    'ok' => false,
                    'message' => $firstErr,
                    'raw' => $json,
                ]);
            }

            return array_merge($meta, [
                'ok' => true,
                'message' => 'OK',
                'data' => is_array($json['data'] ?? null) ? $json['data'] : [],
                'raw' => $json,
            ]);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => 'تعذر الاتصال بخادم Buffer: ' . mb_substr($e->getMessage(), 0, 220),
            ];
        }
    }

    protected function persistRateLimitState(Company $company, ?string $untilIso, ?int $remaining, ?int $limit): void
    {
        try {
            $freshSettings = is_array($company->fresh()->settings) ? $company->fresh()->settings : [];
            $freshBuf = is_array($freshSettings['buffer'] ?? null) ? $freshSettings['buffer'] : [];
            if ($untilIso !== null) {
                $freshBuf['rate_limited_until'] = $untilIso;
            } else {
                unset($freshBuf['rate_limited_until']);
            }
            if ($remaining !== null) {
                $freshBuf['rate_limit_remaining'] = $remaining;
            }
            if ($limit !== null) {
                $freshBuf['rate_limit_limit'] = $limit;
            }
            $freshSettings['buffer'] = $freshBuf;
            $company->update(['settings' => $freshSettings]);
        } catch (Throwable) {
        }
    }

    protected function maskKey(string $apiKey): string
    {
        $len = strlen($apiKey);
        if ($len <= 10) {
            return str_repeat('•', $len);
        }

        return substr($apiKey, 0, 6) . '••••••' . substr($apiKey, -4);
    }
}
