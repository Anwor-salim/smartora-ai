<?php

namespace App\Services;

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

    /**
     * Resolve effective SendPulse credentials for a company (either shared agency credentials or per-store credentials).
     *
     * @return array{client_id: string, client_secret: string, source: string}|null
     */
    public function resolveCredentials(Company $company): ?array
    {
        $cfg = is_array($company->settings['sendpulse'] ?? null) ? $company->settings['sendpulse'] : [];
        $mode = (string) ($cfg['credential_mode'] ?? 'agency');

        if ($mode === 'custom') {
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

    public function isConnected(Company $company): bool
    {
        $cfg = is_array($company->settings['sendpulse'] ?? null) ? $company->settings['sendpulse'] : [];

        return !empty($cfg['enabled'])
            && !empty($cfg['bot_id'])
            && $this->resolveCredentials($company) !== null;
    }

    /**
     * Return safe, sanitized SendPulse config for the company dashboard (never exposes raw secret).
     *
     * @return array<string, mixed>
     */
    public function getSafeConfig(Company $company): array
    {
        $cfg = is_array($company->settings['sendpulse'] ?? null) ? $company->settings['sendpulse'] : [];
        $agency = $this->getAgencyCredentials();
        $resolved = $this->resolveCredentials($company);
        $base = rtrim((string) config('app.url', 'https://smartora.orderssoft.com'), '/');

        $webhookToken = (string) ($cfg['webhook_token'] ?? '');
        if ($webhookToken === '') {
            $webhookToken = $this->ensureWebhookToken($company);
        }

        return [
            'enabled' => (bool) ($cfg['enabled'] ?? false),
            'connected' => $this->isConnected($company),
            'credential_mode' => (string) ($cfg['credential_mode'] ?? ($agency ? 'agency' : 'custom')),
            'agency_configured' => $agency !== null,
            'agency_client_id_masked' => $agency ? $this->maskSecret($agency['client_id']) : null,
            'has_credentials' => $resolved !== null,
            'client_id' => (string) ($cfg['client_id'] ?? ''),
            'client_secret_masked' => !empty($cfg['client_secret_masked']) ? (string) $cfg['client_secret_masked'] : null,
            'bot_id' => (string) ($cfg['bot_id'] ?? ''),
            'bot_name' => (string) ($cfg['bot_name'] ?? ''),
            'bots' => is_array($cfg['bots'] ?? null) ? $cfg['bots'] : [],
            'auto_reply_dm' => (bool) ($cfg['auto_reply_dm'] ?? true),
            'last_synced_at' => $cfg['last_synced_at'] ?? null,
            'last_message_at' => $cfg['last_message_at'] ?? null,
            'webhook_token' => $webhookToken,
            'global_webhook_url' => "{$base}/api/webhook/sendpulse",
            'store_webhook_url' => "{$base}/api/webhook/sendpulse/{$company->id}?token={$webhookToken}",
            'flow_webhook_url' => "{$base}/api/webhook/sendpulse/{$company->id}?mode=flow&token={$webhookToken}",
        ];
    }

    public function ensureWebhookToken(Company $company): string
    {
        $settings = is_array($company->settings) ? $company->settings : [];
        $cfg = is_array($settings['sendpulse'] ?? null) ? $settings['sendpulse'] : [];
        if (!empty($cfg['webhook_token']) && is_string($cfg['webhook_token'])) {
            return $cfg['webhook_token'];
        }

        $token = 'sp_' . Str::random(28);
        $cfg['webhook_token'] = $token;
        $settings['sendpulse'] = $cfg;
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
        $auth = $this->requestAccessToken($clientId, $clientSecret);
        if (!$auth['ok']) {
            return ['ok' => false, 'bots' => [], 'message' => $auth['message'] ?? 'فشل المصادقة مع SendPulse'];
        }

        try {
            $resp = Http::timeout(15)
                ->acceptJson()
                ->withToken($auth['token'])
                ->get(self::API_BASE . '/instagram/bots');

            if ($resp->status() === 401) {
                $auth = $this->requestAccessToken($clientId, $clientSecret, true);
                if (!$auth['ok']) {
                    return ['ok' => false, 'bots' => [], 'message' => $auth['message'] ?? 'انتهت صلاحية التوكن'];
                }
                $resp = Http::timeout(15)
                    ->acceptJson()
                    ->withToken($auth['token'])
                    ->get(self::API_BASE . '/instagram/bots');
            }

            if (!$resp->successful()) {
                return [
                    'ok' => false,
                    'bots' => [],
                    'message' => 'تعذر جلب بوتات إنستقرام من SendPulse (HTTP ' . $resp->status() . ').',
                ];
            }

            $json = $resp->json();
            $rawBots = $json['data'] ?? $json['result'] ?? (is_array($json) && array_is_list($json) ? $json : []);
            $bots = [];

            if (is_array($rawBots)) {
                foreach ($rawBots as $b) {
                    if (!is_array($b) || empty($b['id'])) {
                        continue;
                    }
                    $channelData = is_array($b['channel_data'] ?? null) ? $b['channel_data'] : [];
                    $bots[] = [
                        'id' => (string) $b['id'],
                        'name' => (string) ($b['name'] ?? $channelData['name'] ?? $channelData['username'] ?? $b['id']),
                        'username' => (string) ($b['username'] ?? $channelData['username'] ?? ''),
                        'status' => (string) ($b['status'] ?? 'active'),
                    ];
                }
            }

            return ['ok' => true, 'bots' => $bots];
        } catch (Throwable $e) {
            return ['ok' => false, 'bots' => [], 'message' => 'خطأ أثناء جلب البوتات: ' . $e->getMessage()];
        }
    }

    /**
     * Send an outbound Instagram DM to a SendPulse contact_id.
     *
     * @return array{ok: bool, message?: string, raw?: mixed}
     */
    public function sendTextMessage(Company $company, string $contactId, string $text, ?string $botId = null): array
    {
        $creds = $this->resolveCredentials($company);
        if (!$creds) {
            return ['ok' => false, 'message' => 'مفاتيح SendPulse غير مضبوطة لهذا المتجر.'];
        }

        $auth = $this->requestAccessToken($creds['client_id'], $creds['client_secret']);
        if (!$auth['ok']) {
            return ['ok' => false, 'message' => $auth['message'] ?? 'تعذر الحصول على توكن SendPulse'];
        }

        $cleanText = trim(str_replace('**', '', $text));
        if ($cleanText === '') {
            return ['ok' => false, 'message' => 'نص الرسالة فارغ.'];
        }

        // Instagram DM limit is ~1000 chars per bubble; split cleanly if needed
        $chunks = $this->splitMessage($cleanText, 950);
        $lastRaw = null;

        foreach ($chunks as $chunk) {
            $payload = [
                'contact_id' => $contactId,
                'message' => [
                    'type' => 'text',
                    'text' => $chunk,
                ],
            ];
            if ($botId) {
                $payload['bot_id'] = $botId;
            }

            try {
                $resp = Http::timeout(15)
                    ->acceptJson()
                    ->asJson()
                    ->withToken($auth['token'])
                    ->post(self::API_BASE . '/instagram/contacts/send', $payload);

                if ($resp->status() === 401) {
                    $auth = $this->requestAccessToken($creds['client_id'], $creds['client_secret'], true);
                    if ($auth['ok']) {
                        $resp = Http::timeout(15)
                            ->acceptJson()
                            ->asJson()
                            ->withToken($auth['token'])
                            ->post(self::API_BASE . '/instagram/contacts/send', $payload);
                    }
                }

                $lastRaw = $resp->json() ?? $resp->body();
                if (!$resp->successful()) {
                    $errMsg = (string) ($resp->json('message') ?? $resp->body());
                    Log::warning("SendPulse Instagram send failed for company {$company->id}, contact {$contactId}: HTTP {$resp->status()} {$errMsg}");

                    return [
                        'ok' => false,
                        'message' => 'فشل إرسال الرسالة عبر SendPulse: ' . mb_substr(trim($errMsg), 0, 250),
                        'raw' => $lastRaw,
                    ];
                }
            } catch (Throwable $e) {
                Log::warning("SendPulse Instagram send exception: {$e->getMessage()}");

                return ['ok' => false, 'message' => $e->getMessage()];
            }
        }

        return ['ok' => true, 'raw' => $lastRaw];
    }

    /**
     * Resolve a company from a SendPulse bot_id (enables 1 global webhook for 10+ stores!).
     */
    public function findCompanyByBotId(string $botId): ?Company
    {
        $botId = trim($botId);
        if ($botId === '') {
            return null;
        }

        foreach (Company::where('status', 'active')->get() as $company) {
            $cfg = is_array($company->settings['sendpulse'] ?? null) ? $company->settings['sendpulse'] : [];
            if (!empty($cfg['enabled']) && (string) ($cfg['bot_id'] ?? '') === $botId) {
                return $company;
            }
        }

        return null;
    }

    /**
     * Parse both SendPulse Global Webhook payloads (array or object) and Flow Builder API Request payloads.
     *
     * @param  array<string, mixed>  $rawPayload
     * @return array<int, array{bot_id: string, contact_id: string, username: string, name: string, text: string, event: string, is_comment: bool}>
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

            $botId = trim((string) (
                data_get($item, 'bot.id')
                ?? $item['bot_id']
                ?? data_get($item, 'info.bot.id')
                ?? ''
            ));

            $contactId = trim((string) (
                data_get($item, 'contact.id')
                ?? $item['contact_id']
                ?? data_get($item, 'subscriber.id')
                ?? data_get($item, 'contact.instagram_id')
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
