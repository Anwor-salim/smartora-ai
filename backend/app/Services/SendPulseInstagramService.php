<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\Company;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SendPulseInstagramService
{
    private const API_BASE = 'https://api.sendpulse.com';
    private const AGENCY_STORE_PATH = 'sendpulse_agency_credentials.enc';

    /**
     * Save encrypted shared Agency SendPulse credentials (used across multiple stores under 1 master account).
     */
    public function saveAgencyCredentials(string $clientId, string $clientSecret): void
    {
        $payload = json_encode([
            'client_id' => trim($clientId),
            'client_secret' => trim($clientSecret),
            'updated_at' => Carbon::now()->toIso8601String(),
        ], JSON_UNESCAPED_SLASHES);

        Storage::disk('local')->put(self::AGENCY_STORE_PATH, Crypt::encryptString((string) $payload));
        Cache::forget($this->tokenCacheKey(trim($clientId)));
    }

    /**
     * Read shared Agency SendPulse credentials (encrypted file first, then .env fallback).
     *
     * @return array{client_id: string, client_secret: string}|null
     */
    public function getAgencyCredentials(): ?array
    {
        try {
            if (Storage::disk('local')->exists(self::AGENCY_STORE_PATH)) {
                $raw = Storage::disk('local')->get(self::AGENCY_STORE_PATH);
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode(Crypt::decryptString($raw), true);
                    if (is_array($decoded) && !empty($decoded['client_id']) && !empty($decoded['client_secret'])) {
                        return [
                            'client_id' => (string) $decoded['client_id'],
                            'client_secret' => (string) $decoded['client_secret'],
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('Failed to decrypt SendPulse agency credentials: ' . $e->getMessage());
        }

        $envId = trim((string) config('services.sendpulse.client_id', ''));
        $envSecret = trim((string) config('services.sendpulse.client_secret', ''));
        if ($envId !== '' && $envSecret !== '') {
            return ['client_id' => $envId, 'client_secret' => $envSecret];
        }

        return null;
    }

    public function settingsKeyForChannel(string $channel = 'instagram'): string
    {
        return strtolower(trim($channel)) === 'messenger' ? 'sendpulse_messenger' : 'sendpulse';
    }

    /**
     * Resolve effective SendPulse credentials for a company (either shared agency credentials or per-store credentials).
     *
     * @return array{client_id: string, client_secret: string, source: string}|null
     */
    public function resolveCredentials(Company $company, string $channel = 'instagram'): ?array
    {
        $key = $this->settingsKeyForChannel($channel);
        $cfg = is_array($company->settings[$key] ?? null) ? $company->settings[$key] : [];
        $fallbackCfg = $key !== 'sendpulse' && is_array($company->settings['sendpulse'] ?? null)
            ? $company->settings['sendpulse']
            : [];
        $mode = (string) ($cfg['credential_mode'] ?? 'agency');

        if ($mode === 'custom') {
            $custom = $this->extractCustomCredentials($cfg) ?? $this->extractCustomCredentials($fallbackCfg);
            if ($custom !== null) {
                return $custom;
            }
        }

        $agency = $this->getAgencyCredentials();
        if ($agency) {
            return [
                'client_id' => $agency['client_id'],
                'client_secret' => $agency['client_secret'],
                'source' => 'agency',
            ];
        }

        // Fallback to custom even if mode wasn't explicitly 'custom'
        return $this->extractCustomCredentials($cfg) ?? $this->extractCustomCredentials($fallbackCfg);
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array{client_id: string, client_secret: string, source: string}|null
     */
    protected function extractCustomCredentials(array $cfg): ?array
    {
        $cid = trim((string) ($cfg['client_id'] ?? ''));
        $enc = (string) ($cfg['client_secret_encrypted'] ?? '');
        if ($cid !== '' && $enc !== '') {
            try {
                $sec = Crypt::decryptString($enc);
                if ($sec !== '') {
                    return ['client_id' => $cid, 'client_secret' => $sec, 'source' => 'custom'];
                }
            } catch (Throwable) {
            }
        }

        return null;
    }

    public function isConnected(Company $company, string $channel = 'instagram'): bool
    {
        $key = $this->settingsKeyForChannel($channel);
        $cfg = is_array($company->settings[$key] ?? null) ? $company->settings[$key] : [];

        return !empty($cfg['enabled'])
            && !empty($cfg['bot_id'])
            && $this->resolveCredentials($company, $channel) !== null;
    }

    /**
     * Return safe, sanitized SendPulse config for the company dashboard (never exposes raw secret).
     *
     * @return array<string, mixed>
     */
    public function getSafeConfig(Company $company, string $channel = 'instagram'): array
    {
        $normalizedChannel = strtolower(trim($channel)) === 'messenger' ? 'messenger' : 'instagram';
        $key = $this->settingsKeyForChannel($normalizedChannel);
        $cfg = is_array($company->settings[$key] ?? null) ? $company->settings[$key] : [];
        $agency = $this->getAgencyCredentials();
        $resolved = $this->resolveCredentials($company, $normalizedChannel);
        $base = rtrim((string) config('app.url', 'https://smartora.orderssoft.com'), '/');

        $webhookToken = (string) ($cfg['webhook_token'] ?? '');
        if ($webhookToken === '') {
            $webhookToken = $this->ensureWebhookToken($company, $normalizedChannel);
        }

        $channelParam = $normalizedChannel === 'messenger' ? 'channel=messenger&' : '';

        return [
            'channel' => $normalizedChannel,
            'enabled' => (bool) ($cfg['enabled'] ?? false),
            'connected' => $this->isConnected($company, $normalizedChannel),
            'credential_mode' => (string) ($cfg['credential_mode'] ?? ($agency ? 'agency' : 'custom')),
            'agency_configured' => $agency !== null,
            'agency_client_id_masked' => $agency ? $this->maskSecret($agency['client_id']) : null,
            'has_credentials' => $resolved !== null,
            'client_id' => (string) ($cfg['client_id'] ?? ''),
            'client_secret_masked' => !empty($cfg['client_secret_masked']) ? (string) $cfg['client_secret_masked'] : null,
            'bot_id' => (string) ($cfg['bot_id'] ?? ''),
            'bot_alt_id' => (string) ($cfg['bot_alt_id'] ?? ''),
            'bot_name' => (string) ($cfg['bot_name'] ?? ''),
            'bots' => is_array($cfg['bots'] ?? null) ? $cfg['bots'] : [],
            'auto_reply_dm' => (bool) ($cfg['auto_reply_dm'] ?? true),
            'last_synced_at' => $cfg['last_synced_at'] ?? null,
            'last_polled_at' => $cfg['last_polled_at'] ?? null,
            'last_message_at' => $cfg['last_message_at'] ?? null,
            'webhook_token' => $webhookToken,
            'global_webhook_url' => "{$base}/api/webhook/sendpulse",
            'store_webhook_url' => "{$base}/api/webhook/sendpulse/{$company->id}?{$channelParam}token={$webhookToken}",
            'flow_webhook_url' => "{$base}/api/webhook/sendpulse/{$company->id}?{$channelParam}mode=flow&token={$webhookToken}",
        ];
    }

    public function ensureWebhookToken(Company $company, string $channel = 'instagram'): string
    {
        $key = $this->settingsKeyForChannel($channel);
        $settings = is_array($company->settings) ? $company->settings : [];
        $cfg = is_array($settings[$key] ?? null) ? $settings[$key] : [];
        if (!empty($cfg['webhook_token']) && is_string($cfg['webhook_token'])) {
            return $cfg['webhook_token'];
        }

        $token = 'sp_' . Str::random(28);
        $cfg['webhook_token'] = $token;
        $settings[$key] = $cfg;
        $company->update(['settings' => $settings]);

        return $token;
    }

    /**
     * Exchange Client ID & Secret for an OAuth2 Bearer access token (cached for 50 minutes).
     *
     * @return array{ok: bool, token?: string, message?: string}
     */
    public function requestAccessToken(string $clientId, string $clientSecret, bool $forceRefresh = false): array
    {
        $clientId = trim($clientId);
        $clientSecret = trim($clientSecret);
        $cacheKey = $this->tokenCacheKey($clientId);

        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return ['ok' => true, 'token' => $cached];
            }
        }

        try {
            $resp = Http::timeout(15)
                ->acceptJson()
                ->asJson()
                ->post(self::API_BASE . '/oauth/access_token', [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                ]);

            if (!$resp->successful()) {
                $err = (string) ($resp->json('message') ?? $resp->json('error_description') ?? $resp->body());

                return [
                    'ok' => false,
                    'message' => 'فشل التحقق من مفاتيح SendPulse (HTTP ' . $resp->status() . '): ' . mb_substr(trim($err), 0, 220),
                ];
            }

            $token = (string) ($resp->json('access_token') ?? '');
            if ($token === '') {
                return ['ok' => false, 'message' => 'لم يرجع SendPulse رمز دخول access_token صالح.'];
            }

            $ttl = max(300, min(3000, ((int) ($resp->json('expires_in') ?? 3600)) - 300));
            Cache::put($cacheKey, $token, $ttl);

            return ['ok' => true, 'token' => $token];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'تعذر الاتصال بخادم SendPulse: ' . $e->getMessage()];
        }
    }

    /**
     * List all Instagram bots connected to the SendPulse account.
     *
     * @return array{ok: bool, bots: array<int, array<string, mixed>>, message?: string}
     */
    public function listInstagramBots(string $clientId, string $clientSecret): array
    {
        return $this->listBots($clientId, $clientSecret, 'instagram');
    }

    /**
     * List all Facebook Messenger bots connected to the SendPulse account.
     *
     * @return array{ok: bool, bots: array<int, array<string, mixed>>, message?: string}
     */
    public function listMessengerBots(string $clientId, string $clientSecret): array
    {
        return $this->listBots($clientId, $clientSecret, 'messenger');
    }

    /**
     * List bots for a SendPulse channel ('instagram' or 'messenger').
     *
     * @return array{ok: bool, bots: array<int, array<string, mixed>>, message?: string}
     */
    public function listBots(string $clientId, string $clientSecret, string $channel = 'instagram'): array
    {
        $normalized = strtolower(trim($channel)) === 'messenger' ? 'messenger' : 'instagram';
        $endpoint = $normalized === 'messenger' ? '/messenger/bots' : '/instagram/bots';
        $label = $normalized === 'messenger' ? 'ماسنجر فيسبوك' : 'إنستقرام';

        $auth = $this->requestAccessToken($clientId, $clientSecret);
        if (!$auth['ok']) {
            return ['ok' => false, 'bots' => [], 'message' => $auth['message'] ?? 'فشل المصادقة مع SendPulse'];
        }

        try {
            $resp = Http::timeout(15)
                ->acceptJson()
                ->withToken($auth['token'])
                ->get(self::API_BASE . $endpoint);

            if ($resp->status() === 401) {
                $auth = $this->requestAccessToken($clientId, $clientSecret, true);
                if (!$auth['ok']) {
                    return ['ok' => false, 'bots' => [], 'message' => $auth['message'] ?? 'انتهت صلاحية التوكن'];
                }
                $resp = Http::timeout(15)
                    ->acceptJson()
                    ->withToken($auth['token'])
                    ->get(self::API_BASE . $endpoint);
            }

            if (!$resp->successful()) {
                return [
                    'ok' => false,
                    'bots' => [],
                    'message' => "تعذر جلب بوتات {$label} من SendPulse (HTTP " . $resp->status() . ').',
                ];
            }

            $json = $resp->json();
            $rawBots = $json['data'] ?? $json['result'] ?? (is_array($json) && array_is_list($json) ? $json : []);
            $bots = [];

            if (is_array($rawBots)) {
                foreach ($rawBots as $b) {
                    if (!is_array($b)) {
                        continue;
                    }
                    $primaryId = trim((string) ($b['id'] ?? $b['_id'] ?? ''));
                    $altId = trim((string) ($b['_id'] ?? ''));
                    if ($primaryId === '') {
                        continue;
                    }

                    // SendPulse Messenger numeric status: 4 = deleted, 8 = ready to delete
                    $rawStatus = $b['status'] ?? 'active';
                    if (is_int($rawStatus) && in_array($rawStatus, [4, 8], true)) {
                        continue;
                    }
                    $statusLabel = match ($rawStatus) {
                        3, '3', 'active' => 'active',
                        1, '1' => 'new',
                        2, '2' => 'reconnect_required',
                        5, '5', 12, '12' => 'inactive',
                        default => (string) $rawStatus,
                    };

                    $channelData = is_array($b['channel_data'] ?? null) ? $b['channel_data'] : [];
                    $pageId = trim((string) ($channelData['id'] ?? ''));
                    $bots[] = [
                        'id' => $primaryId,
                        'alt_id' => $altId !== '' && $altId !== $primaryId ? $altId : '',
                        'page_id' => $pageId,
                        'name' => (string) ($channelData['name'] ?? $b['name'] ?? $channelData['username'] ?? $primaryId),
                        'username' => (string) ($b['username'] ?? $channelData['username'] ?? ''),
                        'status' => $statusLabel,
                    ];
                }
            }

            return ['ok' => true, 'bots' => $bots];
        } catch (Throwable $e) {
            return ['ok' => false, 'bots' => [], 'message' => 'خطأ أثناء جلب البوتات: ' . $e->getMessage()];
        }
    }

    /**
     * Send an outbound DM to a SendPulse contact_id on Instagram or Facebook Messenger.
     *
     * @return array{ok: bool, message?: string, raw?: mixed}
     */
    public function sendTextMessage(
        Company $company,
        string $contactId,
        string $text,
        ?string $botId = null,
        string $channel = 'instagram'
    ): array {
        $normalized = strtolower(trim($channel)) === 'messenger' ? 'messenger' : 'instagram';

        $creds = $this->resolveCredentials($company, $normalized);
        if (!$creds) {
            return ['ok' => false, 'message' => 'مفاتيح SendPulse غير مضبوطة لهذا المتجر.'];
        }

        $auth = $this->requestAccessToken($creds['client_id'], $creds['client_secret']);
        if (!$auth['ok']) {
            return ['ok' => false, 'message' => $auth['message'] ?? 'تعذر الحصول على توكن SendPulse'];
        }

        $cleanText = trim(str_replace(['**', '`'], '', $text));
        if ($cleanText === '') {
            return ['ok' => false, 'message' => 'نص الرسالة فارغ.'];
        }

        // Messenger allows up to 2000 chars per bubble; Instagram DM ~1000 chars
        $chunks = $this->splitMessage($cleanText, $normalized === 'messenger' ? 1900 : 950);
        $lastRaw = null;

        foreach ($chunks as $chunk) {
            if ($normalized === 'messenger') {
                $endpoint = self::API_BASE . '/messenger/contacts/sendText';
                $payload = [
                    'contact_id' => $contactId,
                    'message_type' => 'RESPONSE',
                    'text' => $chunk,
                ];
            } else {
                $endpoint = self::API_BASE . '/instagram/contacts/send';
                $payload = [
                    'contact_id' => $contactId,
                    'messages' => [
                        [
                            'type' => 'text',
                            'message' => [
                                'text' => $chunk,
                            ],
                        ],
                    ],
                ];
            }

            try {
                $resp = Http::timeout(15)
                    ->acceptJson()
                    ->asJson()
                    ->withToken($auth['token'])
                    ->post($endpoint, $payload);

                if ($resp->status() === 401) {
                    $auth = $this->requestAccessToken($creds['client_id'], $creds['client_secret'], true);
                    if ($auth['ok']) {
                        $resp = Http::timeout(15)
                            ->acceptJson()
                            ->asJson()
                            ->withToken($auth['token'])
                            ->post($endpoint, $payload);
                    }
                }

                // For Messenger proactive notifications outside the 24h window, retry once with HUMAN_AGENT tag
                if ($normalized === 'messenger' && !$resp->successful() && in_array($resp->status(), [400, 422], true)) {
                    $bodyLower = strtolower((string) $resp->body());
                    if (str_contains($bodyLower, '24') || str_contains($bodyLower, 'window') || str_contains($bodyLower, 'tag')) {
                        $resp = Http::timeout(15)
                            ->acceptJson()
                            ->asJson()
                            ->withToken($auth['token'])
                            ->post($endpoint, [
                                'contact_id' => $contactId,
                                'message_type' => 'MESSAGE_TAG',
                                'message_tag' => 'HUMAN_AGENT',
                                'text' => $chunk,
                            ]);
                    }
                }

                $lastRaw = $resp->json() ?? $resp->body();
                if (!$resp->successful()) {
                    $errMsg = (string) ($resp->json('message') ?? $resp->body());
                    Log::warning("SendPulse {$normalized} send failed for company {$company->id}, contact {$contactId}: HTTP {$resp->status()} {$errMsg}");

                    return [
                        'ok' => false,
                        'message' => 'فشل إرسال الرسالة عبر SendPulse: ' . mb_substr(trim($errMsg), 0, 250),
                        'raw' => $lastRaw,
                    ];
                }
            } catch (Throwable $e) {
                Log::warning("SendPulse {$normalized} send exception: {$e->getMessage()}");

                return ['ok' => false, 'message' => $e->getMessage()];
            }
        }

        return ['ok' => true, 'raw' => $lastRaw];
    }

    /**
     * Send a best-effort "typing..." indicator so the customer sees immediate responsiveness.
     */
    public function sendTypingIndicator(Company $company, string $contactId, string $channel = 'instagram'): void
    {
        $normalized = strtolower(trim($channel)) === 'messenger' ? 'messenger' : 'instagram';
        $creds = $this->resolveCredentials($company, $normalized);
        if (!$creds) {
            return;
        }
        $auth = $this->requestAccessToken($creds['client_id'], $creds['client_secret']);
        if (!$auth['ok']) {
            return;
        }

        $endpoint = self::API_BASE . ($normalized === 'messenger' ? '/messenger/contacts/sendTyping' : '/instagram/contacts/sendTyping');
        try {
            Http::timeout(2.0)
                ->connectTimeout(1.5)
                ->acceptJson()
                ->asJson()
                ->withToken($auth['token'])
                ->post($endpoint, ['contact_id' => $contactId]);
        } catch (Throwable) {
        }
    }

    /**
     * Send a rich AI reply via SendPulse (Instagram Product Carousel, Product Image, Quick Reply Buttons + Text).
     * Automatically falls back to plain text if SendPulse rejects a rich attachment/template.
     *
     * @param  array<string, mixed>  $aiResult
     * @return array{ok: bool, message?: string, raw?: mixed}
     */
    public function sendRichAiReply(
        Company $company,
        string $contactId,
        array $aiResult,
        ?string $botId = null,
        string $channel = 'instagram'
    ): array {
        $normalized = strtolower(trim($channel)) === 'messenger' ? 'messenger' : 'instagram';
        $rawReply = (string) ($aiResult['reply'] ?? '');
        $replyText = trim((string) preg_replace('/\*+([^*\n]+)\*+/u', '$1', $rawReply));
        $replyText = trim(str_replace(['**', '`'], '', $replyText));

        if ($replyText === '') {
            return ['ok' => false, 'message' => 'نص الرسالة فارغ.'];
        }

        if ($normalized !== 'instagram') {
            return $this->sendTextMessage($company, $contactId, $replyText, $botId, $normalized);
        }

        $creds = $this->resolveCredentials($company, 'instagram');
        if (!$creds) {
            return ['ok' => false, 'message' => 'مفاتيح SendPulse غير مضبوطة لهذا المتجر.'];
        }
        $auth = $this->requestAccessToken($creds['client_id'], $creds['client_secret']);
        if (!$auth['ok']) {
            return ['ok' => false, 'message' => $auth['message'] ?? 'تعذر الحصول على توكن SendPulse'];
        }

        $base = rtrim((string) config('app.url', 'https://smartora.orderssoft.com'), '/');
        $storeUrl = !empty($company->slug) ? "{$base}/store/{$company->slug}" : null;

        $messages = [];

        // 1. Optional Product Carousel (generic_template) for catalog browsing
        $carouselIds = is_array($aiResult['instagram_carousel_item_ids'] ?? null)
            ? array_values(array_filter(array_map('intval', $aiResult['instagram_carousel_item_ids'])))
            : [];
        $productCardId = !empty($aiResult['instagram_product_card_item_id'])
            ? (int) $aiResult['instagram_product_card_item_id']
            : null;

        if (!empty($carouselIds)) {
            $items = CatalogItem::where('company_id', $company->id)
                ->whereIn('id', $carouselIds)
                ->get()
                ->keyBy('id');

            $elements = [];
            foreach ($carouselIds as $cid) {
                $item = $items->get($cid);
                if (!$item) {
                    continue;
                }
                $img = trim((string) ($item->image_url ?? ''));
                if ($img === '' || !str_starts_with($img, 'https://')) {
                    continue;
                }
                $priceStr = rtrim(rtrim(number_format((float) $item->price, 2, '.', ''), '0'), '.');
                $currency = $item->currency ?: 'ر.س';
                $subParts = ["{$priceStr} {$currency}"];
                if (!empty($item->category)) {
                    $subParts[] = (string) $item->category;
                } elseif (!empty($item->description)) {
                    $subParts[] = mb_substr(trim((string) $item->description), 0, 50);
                }

                $element = [
                    'title' => mb_substr((string) $item->name, 0, 78),
                    'subtitle' => mb_substr(implode(' • ', $subParts), 0, 78),
                    'image_url' => $img,
                    'is_external_attachment' => true,
                ];
                if ($storeUrl) {
                    $element['buttons'] = [[
                        'type' => 'web_url',
                        'title' => 'افتح المتجر 🛒',
                        'url' => $storeUrl,
                    ]];
                }
                $elements[] = $element;
                if (count($elements) >= 10) {
                    break;
                }
            }

            if (!empty($elements)) {
                $messages[] = [
                    'type' => 'generic_template',
                    'message' => [
                        'attachment' => [
                            'payload' => [
                                'elements' => $elements,
                            ],
                        ],
                    ],
                ];
            }
        } elseif ($productCardId) {
            $item = CatalogItem::where('company_id', $company->id)->find($productCardId);
            $img = trim((string) ($item?->image_url ?? ''));
            if ($img !== '' && str_starts_with($img, 'https://')) {
                $messages[] = [
                    'type' => 'image',
                    'message' => [
                        'attachment' => [
                            'type' => 'image',
                            'payload' => [
                                'is_external_attachment' => true,
                                'url' => $img,
                            ],
                        ],
                    ],
                ];
            }
        }

        // 2. Sanitized Quick Replies (Instagram max 13 buttons, max 20 chars each)
        $quickReplies = [];
        if (is_array($aiResult['instagram_quick_replies'] ?? null)) {
            foreach ($aiResult['instagram_quick_replies'] as $qr) {
                $title = trim((string) ($qr['title'] ?? ''));
                if ($title === '') {
                    continue;
                }
                $title = mb_substr($title, 0, 20);
                $quickReplies[] = [
                    'content_type' => 'text',
                    'title' => $title,
                    'payload' => mb_substr(trim((string) ($qr['payload'] ?? $title)), 0, 80),
                    'data' => new \stdClass(),
                ];
                if (count($quickReplies) >= 13) {
                    break;
                }
            }
        }

        // 3. Text bubble(s) — attach quick_replies to the final bubble
        $chunks = $this->splitMessage($replyText, 950);
        $lastIdx = count($chunks) - 1;
        foreach ($chunks as $idx => $chunk) {
            $msgObj = ['text' => $chunk];
            if ($idx === $lastIdx && !empty($quickReplies)) {
                $msgObj['quick_replies'] = $quickReplies;
            }
            $messages[] = [
                'type' => 'text',
                'message' => $msgObj,
            ];
        }

        // If no rich attachments or quick replies were built, use standard plain sender
        if (count($messages) === count($chunks) && empty($quickReplies)) {
            return $this->sendTextMessage($company, $contactId, $replyText, $botId, 'instagram');
        }

        try {
            $resp = Http::timeout(15)
                ->acceptJson()
                ->asJson()
                ->withToken($auth['token'])
                ->post(self::API_BASE . '/instagram/contacts/send', [
                    'contact_id' => $contactId,
                    'messages' => $messages,
                ]);

            if ($resp->status() === 401) {
                $auth = $this->requestAccessToken($creds['client_id'], $creds['client_secret'], true);
                if ($auth['ok']) {
                    $resp = Http::timeout(15)
                        ->acceptJson()
                        ->asJson()
                        ->withToken($auth['token'])
                        ->post(self::API_BASE . '/instagram/contacts/send', [
                            'contact_id' => $contactId,
                            'messages' => $messages,
                        ]);
                }
            }

            if ($resp->successful()) {
                return ['ok' => true, 'raw' => $resp->json() ?? $resp->body()];
            }

            // Fallback: send text + quick replies without image/carousel, or plain text if still rejected
            Log::warning("SendPulse rich IG send returned HTTP {$resp->status()} for company {$company->id}: " . mb_substr($resp->body(), 0, 260));
            if (!empty($quickReplies)) {
                $textOnlyWithQr = [];
                foreach ($chunks as $idx => $chunk) {
                    $mObj = ['text' => $chunk];
                    if ($idx === $lastIdx) {
                        $mObj['quick_replies'] = $quickReplies;
                    }
                    $textOnlyWithQr[] = ['type' => 'text', 'message' => $mObj];
                }
                $retryResp = Http::timeout(15)
                    ->acceptJson()
                    ->asJson()
                    ->withToken($auth['token'])
                    ->post(self::API_BASE . '/instagram/contacts/send', [
                        'contact_id' => $contactId,
                        'messages' => $textOnlyWithQr,
                    ]);
                if ($retryResp->successful()) {
                    return ['ok' => true, 'raw' => $retryResp->json() ?? $retryResp->body()];
                }
            }

            return $this->sendTextMessage($company, $contactId, $replyText, $botId, 'instagram');
        } catch (Throwable $e) {
            Log::warning('SendPulse rich IG send exception, falling back to plain text: ' . $e->getMessage());

            return $this->sendTextMessage($company, $contactId, $replyText, $botId, 'instagram');
        }
    }

    /**
     * Poll recent chats via SendPulse FREE REST API (GET /{channel}/chats) and auto-reply to new inbound customer DMs.
     * Works on SendPulse's $0 Free plan without requiring paid Webhooks!
     *
     * @return array{ok: bool, checked: int, replied: int, skipped: int, message?: string}
     */
    public function pollAndAutoReply(Company $company, AiChatService $ai, string $channel = 'instagram'): array
    {
        $normalized = strtolower(trim($channel)) === 'messenger' ? 'messenger' : 'instagram';
        $key = $this->settingsKeyForChannel($normalized);
        $cfg = is_array($company->settings[$key] ?? null) ? $company->settings[$key] : [];

        if (empty($cfg['enabled']) || empty($cfg['bot_id']) || !($cfg['auto_reply_dm'] ?? true)) {
            return ['ok' => false, 'checked' => 0, 'replied' => 0, 'skipped' => 0, 'message' => 'القناة غير مفعلة.'];
        }

        if (!$company->isSubscriptionActive()) {
            return ['ok' => false, 'checked' => 0, 'replied' => 0, 'skipped' => 0, 'message' => 'الاشتراك غير نشط.'];
        }

        $creds = $this->resolveCredentials($company, $normalized);
        if (!$creds) {
            return ['ok' => false, 'checked' => 0, 'replied' => 0, 'skipped' => 0, 'message' => 'لا توجد مفاتيح SendPulse.'];
        }

        $auth = $this->requestAccessToken($creds['client_id'], $creds['client_secret']);
        if (!$auth['ok']) {
            return ['ok' => false, 'checked' => 0, 'replied' => 0, 'skipped' => 0, 'message' => $auth['message'] ?? 'فشل التوكن.'];
        }

        $botId = (string) $cfg['bot_id'];
        $endpoint = self::API_BASE . ($normalized === 'messenger' ? '/messenger/chats' : '/instagram/chats');

        try {
            $resp = Http::timeout(12)
                ->acceptJson()
                ->withToken($auth['token'])
                ->get($endpoint, ['bot_id' => $botId, 'size' => 25]);

            if ($resp->status() === 401) {
                $auth = $this->requestAccessToken($creds['client_id'], $creds['client_secret'], true);
                if ($auth['ok']) {
                    $resp = Http::timeout(12)
                        ->acceptJson()
                        ->withToken($auth['token'])
                        ->get($endpoint, ['bot_id' => $botId, 'size' => 25]);
                }
            }

            if (!$resp->successful()) {
                return [
                    'ok' => false,
                    'checked' => 0,
                    'replied' => 0,
                    'skipped' => 0,
                    'message' => 'HTTP ' . $resp->status(),
                ];
            }

            $chats = $resp->json('data') ?? [];
            if (!is_array($chats)) {
                $chats = [];
            }
        } catch (Throwable $e) {
            Log::warning("SendPulse {$normalized} poll exception for company {$company->id}: " . $e->getMessage());

            return ['ok' => false, 'checked' => 0, 'replied' => 0, 'skipped' => 0, 'message' => $e->getMessage()];
        }

        $processedIds = is_array($cfg['processed_message_ids'] ?? null) ? $cfg['processed_message_ids'] : [];
        $processedSet = array_flip($processedIds);
        $processedComments = is_array($cfg['processed_comment_keys'] ?? null) ? $cfg['processed_comment_keys'] : [];
        $processedCommentSet = array_flip($processedComments);
        $cutoff = Carbon::now()->subMinutes(15);

        $checked = 0;
        $replied = 0;
        $skipped = 0;
        $newIds = [];
        $newCommentKeys = [];

        foreach ($chats as $chat) {
            if (!is_array($chat)) {
                continue;
            }
            $checked++;

            $lastMsg = is_array($chat['inbox_last_message'] ?? null) ? $chat['inbox_last_message'] : null;
            $contact = is_array($chat['contact'] ?? null) ? $chat['contact'] : [];

            $chData = is_array($contact['channel_data'] ?? null) ? $contact['channel_data'] : [];
            $username = ltrim(trim((string) ($chData['user_name'] ?? $chData['username'] ?? '')), '@');
            $name = trim((string) ($chData['name'] ?? $chData['first_name'] ?? ''));
            $senderLabel = $username !== '' ? '@' . $username : ($name !== '' ? $name : null);
            $contactId = trim((string) (($lastMsg['contact_id'] ?? '') ?: ($contact['id'] ?? $contact['_id'] ?? '')));

            // Branch A: Fresh Instagram post comment (detected via SendPulse contact.last_comment_at)
            $lastCommentAt = trim((string) ($contact['last_comment_at'] ?? ''));
            if ($normalized === 'instagram' && $contactId !== '' && $lastCommentAt !== '') {
                $commentKey = "{$contactId}:{$lastCommentAt}";
                if (!isset($processedCommentSet[$commentKey])) {
                    try {
                        $commentTime = Carbon::parse($lastCommentAt);
                        $hasNewerInboundDm = $lastMsg
                            && (int) ($lastMsg['direction'] ?? 0) === 1
                            && !empty($lastMsg['created_at'])
                            && Carbon::parse($lastMsg['created_at'])->gt($commentTime);

                        if ($commentTime->gte($cutoff) && !$hasNewerInboundDm) {
                            $cLock = "sp_poll_comment:{$company->id}:{$commentKey}";
                            if (Cache::add($cLock, 1, now()->addDays(7))) {
                                $aiResult = $ai->handleCustomerMessage(
                                    $company,
                                    'sp:' . $contactId,
                                    'بكم السعر',
                                    'instagram',
                                    $senderLabel,
                                    null,
                                    [
                                        'source' => 'instagram_comment',
                                        'sendpulse_channel' => 'instagram',
                                        'sendpulse_bot_id' => $botId,
                                        'sendpulse_contact_id' => $contactId,
                                        'via' => 'rest_comment_poll',
                                    ]
                                );
                                $newCommentKeys[] = $commentKey;
                                if (!empty($aiResult['reply'])) {
                                    $sendRes = $this->sendRichAiReply($company, $contactId, $aiResult, $botId, 'instagram');
                                    if (!empty($sendRes['ok'])) {
                                        $replied++;
                                    }
                                }
                                continue;
                            }
                        }
                    } catch (Throwable $ce) {
                        Log::warning("SendPulse comment poll error for company {$company->id}, contact {$contactId}: " . $ce->getMessage());
                    }
                }
            }

            if (!$lastMsg) {
                $skipped++;
                continue;
            }

            // direction: 1 = incoming from customer, 2 = outgoing from bot/agent
            if ((int) ($lastMsg['direction'] ?? 0) !== 1) {
                $skipped++;
                continue;
            }

            $msgData = is_array($lastMsg['data'] ?? null) ? $lastMsg['data'] : [];
            if (!empty($msgData['is_echo']) || !empty($msgData['is_deleted'])) {
                $skipped++;
                continue;
            }

            $messageId = trim((string) ($lastMsg['id'] ?? $msgData['message_id'] ?? ''));
            $text = trim((string) ($msgData['text'] ?? data_get($msgData, 'message.text') ?? ''));

            // Extract optional inbound product image/screenshot for Gemini Vision lookup
            $inboundImageUrl = '';
            $rawAttachments = $lastMsg['attachments'] ?? $msgData['attachments'] ?? [];
            if (is_array($rawAttachments)) {
                foreach ($rawAttachments as $att) {
                    if (!is_array($att)) {
                        continue;
                    }
                    $attType = strtolower((string) ($att['type'] ?? ''));
                    $attUrl = trim((string) (data_get($att, 'payload.url') ?? $att['url'] ?? ''));
                    if ($attUrl !== '' && ($attType === 'image' || $attType === '' || str_contains(strtolower($attUrl), '.jpg') || str_contains(strtolower($attUrl), '.png') || str_contains(strtolower($attUrl), '.webp'))) {
                        $inboundImageUrl = $attUrl;
                        break;
                    }
                }
            }
            if ($inboundImageUrl === '' && strtolower((string) ($lastMsg['type'] ?? '')) === 'image') {
                $inboundImageUrl = trim((string) (data_get($msgData, 'attachment.payload.url') ?? $msgData['url'] ?? ''));
            }

            if ($messageId === '' || $contactId === '' || ($text === '' && $inboundImageUrl === '')) {
                $skipped++;
                continue;
            }

            // Skip already-processed messages (persisted ring buffer + atomic cache lock)
            if (isset($processedSet[$messageId])) {
                $skipped++;
                continue;
            }

            // Skip historical messages older than 15 minutes
            if (!empty($lastMsg['created_at'])) {
                try {
                    if (Carbon::parse($lastMsg['created_at'])->lt($cutoff)) {
                        $skipped++;
                        continue;
                    }
                } catch (Throwable) {
                }
            }

            $lockKey = "sp_poll_msg:{$company->id}:{$normalized}:{$messageId}";
            if (!Cache::add($lockKey, 1, now()->addDays(7))) {
                $skipped++;
                continue;
            }

            $this->sendTypingIndicator($company, $contactId, $normalized);

            $mediaAttachment = null;
            if ($inboundImageUrl !== '') {
                try {
                    $mediaAttachment = app(MediaAttachmentService::class)->storeFromDirectUrl($company, $inboundImageUrl);
                    if (is_array($mediaAttachment)) {
                        $mediaAttachment['purpose'] = 'product_inquiry';
                    }
                } catch (Throwable $me) {
                    Log::warning("SendPulse image download failed: " . $me->getMessage());
                }
                if ($text === '') {
                    $text = 'بكم سعر هذا المنتج؟';
                }
            }

            $isMessenger = $normalized === 'messenger';
            $customerKey = ($isMessenger ? 'sp_fb:' : 'sp:') . $contactId;
            $channelContext = [
                'source' => $isMessenger ? 'sendpulse_messenger_dm' : 'sendpulse_instagram_dm',
                'sendpulse_channel' => $normalized,
                'sendpulse_bot_id' => $botId,
                'sendpulse_contact_id' => $contactId,
                'via' => 'rest_poll',
            ];

            try {
                $aiResult = $ai->handleCustomerMessage(
                    $company,
                    $customerKey,
                    $text,
                    $normalized,
                    $senderLabel,
                    $mediaAttachment,
                    $channelContext
                );

                $newIds[] = $messageId;

                if (!empty($aiResult['reply'])) {
                    $sendRes = $this->sendRichAiReply($company, $contactId, $aiResult, $botId, $normalized);
                    if (!empty($sendRes['ok'])) {
                        $replied++;
                    }
                }
            } catch (Throwable $e) {
                Log::warning("SendPulse {$normalized} poll AI/send error for company {$company->id}, contact {$contactId}: " . $e->getMessage());
            }
        }

        // Persist processed IDs & timestamps if anything changed (avoid unnecessary DB writes on idle polls)
        if (!empty($newIds) || !empty($newCommentKeys)) {
            $freshSettings = is_array($company->fresh()->settings) ? $company->fresh()->settings : [];
            $freshCfg = is_array($freshSettings[$key] ?? null) ? $freshSettings[$key] : [];
            if (!empty($newIds)) {
                $mergedIds = array_values(array_unique(array_merge($processedIds, $newIds)));
                if (count($mergedIds) > 150) {
                    $mergedIds = array_slice($mergedIds, -150);
                }
                $freshCfg['processed_message_ids'] = $mergedIds;
            }
            if (!empty($newCommentKeys)) {
                $mergedComments = array_values(array_unique(array_merge($processedComments, $newCommentKeys)));
                if (count($mergedComments) > 150) {
                    $mergedComments = array_slice($mergedComments, -150);
                }
                $freshCfg['processed_comment_keys'] = $mergedComments;
            }
            $freshCfg['last_polled_at'] = Carbon::now()->format('Y-m-d H:i:s');
            if ($replied > 0) {
                $freshCfg['last_message_at'] = Carbon::now()->format('Y-m-d H:i:s');
            }
            $freshSettings[$key] = $freshCfg;
            $company->update(['settings' => $freshSettings]);
        }

        return [
            'ok' => true,
            'checked' => $checked,
            'replied' => $replied,
            'skipped' => $skipped,
        ];
    }

    /**
     * Resolve a company from a SendPulse bot_id (backward-compatible helper for Instagram).
     */
    public function findCompanyByBotId(string $botId, ?string $channel = null): ?Company
    {
        $resolved = $this->resolveCompanyAndChannelByBotId($botId, $channel);

        return $resolved['company'] ?? null;
    }

    /**
     * Resolve both the Company and channel ('instagram' or 'messenger') from a SendPulse bot_id / _id / page_id.
     *
     * @return array{company: Company, channel: string}|null
     */
    public function resolveCompanyAndChannelByBotId(string $botId, ?string $serviceHint = null): ?array
    {
        $botId = trim($botId);
        if ($botId === '') {
            return null;
        }

        $hint = $this->normalizeServiceName((string) $serviceHint);
        $channelsToCheck = match ($hint) {
            'messenger' => ['messenger', 'instagram'],
            'instagram' => ['instagram', 'messenger'],
            default => ['instagram', 'messenger'],
        };

        $companies = Company::where('status', 'active')->get();

        foreach ($channelsToCheck as $ch) {
            $key = $this->settingsKeyForChannel($ch);
            foreach ($companies as $company) {
                $cfg = is_array($company->settings[$key] ?? null) ? $company->settings[$key] : [];
                if (empty($cfg['enabled'])) {
                    continue;
                }

                $candidateIds = array_filter([
                    trim((string) ($cfg['bot_id'] ?? '')),
                    trim((string) ($cfg['bot_alt_id'] ?? '')),
                    trim((string) ($cfg['bot_page_id'] ?? '')),
                ]);

                if (in_array($botId, $candidateIds, true)) {
                    return ['company' => $company, 'channel' => $ch];
                }
            }
        }

        return null;
    }

    public function normalizeServiceName(string $service): string
    {
        $s = strtolower(trim($service));
        if (in_array($s, ['messenger', 'facebook', 'fb', 'fb_messenger'], true)) {
            return 'messenger';
        }
        if (in_array($s, ['instagram', 'ig'], true)) {
            return 'instagram';
        }

        return '';
    }

    /**
     * Parse both SendPulse Global Webhook payloads (array or object) and Flow Builder API Request payloads
     * for Instagram and Facebook Messenger.
     *
     * @param  array<string, mixed>  $rawPayload
     * @return array<int, array{service: string, bot_id: string, contact_id: string, username: string, name: string, text: string, event: string, is_comment: bool}>
     */
    public function parseIncomingEvents(array $rawPayload): array
    {
        // SendPulse global webhooks frequently wrap events in a top-level list: [ { ... } ]
        $items = array_is_list($rawPayload) ? $rawPayload : [$rawPayload];
        $events = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $eventTitle = strtolower(trim((string) ($item['title'] ?? $item['event'] ?? 'incoming_message')));
            // Ignore outbound echoes and unsubscribes
            if (in_array($eventTitle, ['outgoing_message', 'unsubscribe', 'bot_block', 'message_delivered', 'message_read'], true)) {
                continue;
            }

            $service = $this->normalizeServiceName((string) (
                $item['service']
                ?? $item['channel']
                ?? data_get($item, 'bot.channel')
                ?? ''
            ));

            $botId = trim((string) (
                data_get($item, 'bot.id')
                ?? data_get($item, 'bot._id')
                ?? $item['bot_id']
                ?? data_get($item, 'info.bot.id')
                ?? ''
            ));

            $contactId = trim((string) (
                data_get($item, 'contact.id')
                ?? data_get($item, 'contact._id')
                ?? $item['contact_id']
                ?? data_get($item, 'subscriber.id')
                ?? data_get($item, 'contact.instagram_id')
                ?? data_get($item, 'contact.channel_id')
                ?? ''
            ));

            $username = trim((string) (
                data_get($item, 'contact.username')
                ?? $item['username']
                ?? data_get($item, 'contact.variables.username')
                ?? ''
            ));

            $name = trim((string) (
                data_get($item, 'contact.name')
                ?? data_get($item, 'info.sender.name')
                ?? $item['name']
                ?? $username
                ?? ''
            ));

            $text = trim((string) (
                data_get($item, 'info.message.channel_data.message.text')
                ?? data_get($item, 'info.message.text')
                ?? data_get($item, 'data.message.text')
                ?? data_get($item, 'data.text')
                ?? $item['comment_text']
                ?? $item['text']
                ?? $item['message']
                ?? $item['last_message']
                ?? ''
            ));

            if ($contactId === '' || $text === '') {
                continue;
            }

            $isComment = str_contains($eventTitle, 'comment') || !empty($item['comment_text']);

            $events[] = [
                'service' => $service,
                'bot_id' => $botId,
                'contact_id' => $contactId,
                'username' => ltrim($username, '@'),
                'name' => $name,
                'text' => $text,
                'event' => $eventTitle,
                'is_comment' => $isComment,
            ];
        }

        return $events;
    }

    public function maskSecret(string $secret): string
    {
        $len = strlen($secret);
        if ($len <= 8) {
            return str_repeat('*', max(4, $len));
        }

        return substr($secret, 0, 4) . str_repeat('*', min(12, $len - 8)) . substr($secret, -4);
    }

    protected function tokenCacheKey(string $clientId): string
    {
        return 'sendpulse_oauth_token_' . sha1($clientId);
    }

    /**
     * @return array<int, string>
     */
    protected function splitMessage(string $text, int $maxLen = 950): array
    {
        if (mb_strlen($text) <= $maxLen) {
            return [$text];
        }

        $chunks = [];
        $remaining = $text;
        while (mb_strlen($remaining) > $maxLen) {
            $slice = mb_substr($remaining, 0, $maxLen);
            $cut = mb_strrpos($slice, "\n");
            if ($cut === false || $cut < (int) ($maxLen * 0.5)) {
                $cut = mb_strrpos($slice, ' ');
            }
            if ($cut === false || $cut < (int) ($maxLen * 0.4)) {
                $cut = $maxLen;
            }
            $chunks[] = trim(mb_substr($remaining, 0, $cut));
            $remaining = trim(mb_substr($remaining, $cut));
        }
        if ($remaining !== '') {
            $chunks[] = $remaining;
        }

        return $chunks;
    }
}
