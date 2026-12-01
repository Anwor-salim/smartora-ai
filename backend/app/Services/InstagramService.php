<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\Company;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InstagramService
{
    protected string $apiVersion;

    public function __construct()
    {
        $this->apiVersion = env('META_GRAPH_API_VERSION', 'v21.0');
    }

    /**
     * Resolve Graph API base URL depending on token type (Instagram Login IGAA... vs Facebook Page EAAG...).
     */
    protected function resolveGraphBase(string $token): string
    {
        $trimmed = trim($token);
        if (str_starts_with($trimmed, 'IG')) {
            return "https://graph.instagram.com/{$this->apiVersion}";
        }

        return "https://graph.facebook.com/{$this->apiVersion}";
    }

    /**
     * Send a direct message (DM) to an Instagram user, automatically splitting replies > 950 chars.
     */
    public function sendDirectMessage(Company $company, string $recipientIgId, string $message): array
    {
        $accountId = trim((string) $company->instagram_account_id);
        $accessToken = trim((string) $company->instagram_access_token);

        if ($accountId === '' || $accessToken === '') {
            Log::warning("Instagram sendDirectMessage skipped: Missing credentials for company {$company->id}");
            return [
                'success' => false,
                'error' => 'Missing Instagram API credentials for this company',
            ];
        }

        $base = $this->resolveGraphBase($accessToken);
        $targetNode = str_starts_with($accessToken, 'IG') ? 'me' : $accountId;
        $url = "{$base}/{$targetNode}/messages";

        $chunks = $this->splitMessage($message, 950);
        $lastMessageId = null;

        foreach ($chunks as $chunk) {
            $payload = [
                'recipient' => ['id' => $recipientIgId],
                'message' => ['text' => $chunk],
            ];

            try {
                $response = Http::timeout(15)
                    ->withToken($accessToken)
                    ->withHeaders(['Accept' => 'application/json'])
                    ->post($url, $payload);

                if (!$response->successful()) {
                    $error = $response->json()['error']['message'] ?? $response->body();
                    Log::error("Instagram sendDirectMessage failed for company {$company->id}: {$error}", [
                        'status' => $response->status(),
                        'recipient' => $recipientIgId,
                    ]);

                    return [
                        'success' => false,
                        'error' => $error,
                        'status_code' => $response->status(),
                    ];
                }

                $data = $response->json();
                $lastMessageId = $data['message_id'] ?? $lastMessageId;
            } catch (\Throwable $e) {
                Log::error("Instagram sendDirectMessage exception for company {$company->id}: " . $e->getMessage());
                return [
                    'success' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        Log::info("Instagram DM sent successfully to {$recipientIgId} for company {$company->id}", [
            'chunks' => count($chunks),
            'message_id' => $lastMessageId,
        ]);

        return [
            'success' => true,
            'message_id' => $lastMessageId,
            'chunks' => count($chunks),
        ];
    }

    /**
     * Send a private DM reply triggered by a user's comment on an Instagram post or reel.
     */
    public function sendPrivateReplyToComment(Company $company, string $commentId, string $dmText): array
    {
        $accountId = trim((string) $company->instagram_account_id);
        $accessToken = trim((string) $company->instagram_access_token);

        if ($accountId === '' || $accessToken === '') {
            return ['success' => false, 'error' => 'Missing Instagram credentials'];
        }

        $base = $this->resolveGraphBase($accessToken);
        $targetNode = str_starts_with($accessToken, 'IG') ? 'me' : $accountId;
        $url = "{$base}/{$targetNode}/messages";

        $payload = [
            'recipient' => ['comment_id' => $commentId],
            'message' => ['text' => mb_substr(trim($dmText), 0, 950)],
        ];

        try {
            $response = Http::timeout(15)
                ->withToken($accessToken)
                ->withHeaders(['Accept' => 'application/json'])
                ->post($url, $payload);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            $error = $response->json()['error']['message'] ?? $response->body();
            Log::error("Instagram private reply to comment failed for company {$company->id}: {$error}");
            return ['success' => false, 'error' => $error];
        } catch (\Throwable $e) {
            Log::error("Instagram private reply exception for company {$company->id}: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Post a public reply to an Instagram comment.
     */
    public function replyToComment(Company $company, string $commentId, string $publicReplyText): array
    {
        $accessToken = trim((string) $company->instagram_access_token);
        if ($accessToken === '' || trim($publicReplyText) === '') {
            return ['success' => false, 'error' => 'Missing token or reply text'];
        }

        $base = $this->resolveGraphBase($accessToken);
        $url = "{$base}/{$commentId}/replies";

        try {
            $response = Http::timeout(10)
                ->withToken($accessToken)
                ->withHeaders(['Accept' => 'application/json'])
                ->post($url, ['message' => trim($publicReplyText)]);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            $error = $response->json()['error']['message'] ?? $response->body();
            Log::warning("Instagram public comment reply failed for company {$company->id}: {$error}");
            return ['success' => false, 'error' => $error];
        } catch (\Throwable $e) {
            Log::warning("Instagram public comment reply exception: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Verify credentials against Meta Instagram Graph API and return account metadata.
     */
    public function verifyConnection(string $accountId, string $accessToken): array
    {
        $accountId = trim($accountId);
        $accessToken = trim($accessToken);

        if ($accessToken === '') {
            return [
                'success' => false,
                'error' => 'Access Token is required',
            ];
        }

        $base = $this->resolveGraphBase($accessToken);
        $node = ($accountId !== '' && !str_starts_with($accessToken, 'IG')) ? $accountId : ($accountId ?: 'me');
        $fields = str_starts_with($accessToken, 'IG')
            ? 'id,user_id,username,name,followers_count,profile_picture_url'
            : 'id,username,name,followers_count,profile_picture_url';

        try {
            $response = Http::timeout(10)
                ->withToken($accessToken)
                ->withHeaders(['Accept' => 'application/json'])
                ->get("{$base}/{$node}", ['fields' => $fields]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $response->json(),
                ];
            }

            $error = $response->json()['error']['message'] ?? 'Failed to verify Instagram credentials';
            return [
                'success' => false,
                'error' => $error,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Best-effort lookup of an Instagram sender's name/username. Never throws.
     */
    public function getSenderProfile(Company $company, string $senderIgId): ?array
    {
        $accessToken = trim((string) $company->instagram_access_token);
        if ($accessToken === '' || $senderIgId === '') {
            return null;
        }

        try {
            $base = $this->resolveGraphBase($accessToken);
            $response = Http::timeout(3)
                ->withToken($accessToken)
                ->withHeaders(['Accept' => 'application/json'])
                ->get("{$base}/{$senderIgId}", ['fields' => 'name,username']);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'name' => $data['name'] ?? null,
                    'username' => $data['username'] ?? null,
                ];
            }
        } catch (\Throwable $e) {
            // Best-effort only
        }

        return null;
    }

    protected function getOAuthAppId(): string
    {
        return trim((string) (config('services.meta_instagram.app_id') ?: env('META_INSTAGRAM_APP_ID', '')));
    }

    protected function getOAuthAppSecret(): string
    {
        return trim((string) (config('services.meta_instagram.app_secret') ?: env('META_INSTAGRAM_APP_SECRET', '')));
    }

    protected function getOAuthConfigId(): string
    {
        return trim((string) (config('services.meta_instagram.config_id') ?: env('META_INSTAGRAM_CONFIG_ID', '')));
    }

    /**
     * Check whether 1-click Instagram OAuth App credentials are configured on the server.
     */
    public function isOAuthConfigured(): bool
    {
        return $this->getOAuthAppId() !== '' && $this->getOAuthAppSecret() !== '';
    }

    /**
     * Build the official Meta Instagram OAuth URL (Unified Login when config_id is set, otherwise Instagram Business Login).
     */
    public function buildOAuthUrl(Company $company): ?string
    {
        $appId = $this->getOAuthAppId();
        if ($appId === '') {
            return null;
        }

        $redirectUri = url('/company/instagram/oauth/callback');
        $state = Crypt::encryptString(json_encode([
            'company_id' => $company->id,
            'ts' => now()->timestamp,
        ]));

        $configId = $this->getOAuthConfigId();
        if ($configId !== '') {
            $query = http_build_query([
                'client_id' => $appId,
                'config_id' => $configId,
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'state' => $state,
                'prompt' => 'login',
            ]);

            return "https://www.facebook.com/{$this->apiVersion}/dialog/oauth?{$query}";
        }

        $query = http_build_query([
            'enable_fb_login' => '0',
            'force_authentication' => '1',
            'client_id' => $appId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'instagram_business_basic,instagram_business_manage_messages,instagram_business_manage_comments,instagram_business_content_publish',
            'state' => $state,
        ]);

        return "https://www.instagram.com/oauth/authorize?{$query}";
    }

    /**
     * Exchange OAuth authorization code for a token and resolve Instagram account metadata.
     */
    public function exchangeOAuthCode(string $code): array
    {
        $appId = $this->getOAuthAppId();
        $appSecret = $this->getOAuthAppSecret();

        if ($appId === '' || $appSecret === '') {
            return ['success' => false, 'error' => 'Instagram App ID / Secret not configured on server'];
        }

        $redirectUri = url('/company/instagram/oauth/callback');
        $configId = $this->getOAuthConfigId();

        if ($configId !== '') {
            return $this->exchangeUnifiedOAuthCode($code, $appId, $appSecret, $redirectUri);
        }

        try {
            // 1. Exchange code for short-lived token
            $tokenResp = Http::asForm()->timeout(15)->post('https://api.instagram.com/oauth/access_token', [
                'client_id' => $appId,
                'client_secret' => $appSecret,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri,
                'code' => $code,
            ]);

            if (!$tokenResp->successful()) {
                return [
                    'success' => false,
                    'error' => $tokenResp->json()['error_message'] ?? $tokenResp->body(),
                ];
            }

            $shortData = $tokenResp->json();
            $shortToken = $shortData['access_token'] ?? null;
            $igUserId = (string) ($shortData['user_id'] ?? '');

            if (!$shortToken) {
                return ['success' => false, 'error' => 'No access token returned by Instagram'];
            }

            // 2. Upgrade to 60-day Long-Lived token
            $longToken = $shortToken;
            $longResp = Http::timeout(15)->get('https://graph.instagram.com/access_token', [
                'grant_type' => 'ig_exchange_token',
                'client_secret' => $appSecret,
                'access_token' => $shortToken,
            ]);

            if ($longResp->successful() && !empty($longResp->json()['access_token'])) {
                $longToken = $longResp->json()['access_token'];
            }

            // 3. Fetch profile details (account ID + username)
            $profileResp = Http::timeout(10)
                ->withToken($longToken)
                ->get("https://graph.instagram.com/{$this->apiVersion}/me", [
                    'fields' => 'id,user_id,username,name',
                ]);

            $profile = $profileResp->successful() ? $profileResp->json() : [];

            return [
                'success' => true,
                'access_token' => $longToken,
                'account_id' => (string) ($profile['user_id'] ?? $profile['id'] ?? $igUserId),
                'username' => $profile['username'] ?? null,
                'name' => $profile['name'] ?? null,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Exchange Unified Login (Facebook Login for Business) code for a System User token & resolve IG account + subscribe webhooks.
     */
    protected function exchangeUnifiedOAuthCode(string $code, string $appId, string $appSecret, string $redirectUri): array
    {
        try {
            $tokenResp = Http::timeout(15)->get("https://graph.facebook.com/{$this->apiVersion}/oauth/access_token", [
                'client_id' => $appId,
                'client_secret' => $appSecret,
                'redirect_uri' => $redirectUri,
                'code' => $code,
            ]);

            if (!$tokenResp->successful()) {
                return [
                    'success' => false,
                    'error' => $tokenResp->json()['error']['message'] ?? $tokenResp->body(),
                ];
            }

            $accessToken = trim((string) ($tokenResp->json()['access_token'] ?? ''));
            if ($accessToken === '') {
                return ['success' => false, 'error' => 'No access token returned by Meta Unified Login'];
            }

            $accountId = '';
            $username = null;
            $name = null;

            // 1. Preferred Unified Login endpoint for assigned Instagram business accounts
            $assignedResp = Http::timeout(12)
                ->withToken($accessToken)
                ->get("https://graph.facebook.com/{$this->apiVersion}/me/assigned_instagram_accounts", [
                    'fields' => 'id,username,name',
                ]);

            if ($assignedResp->successful()) {
                $first = $assignedResp->json()['data'][0] ?? null;
                if (is_array($first) && !empty($first['id'])) {
                    $accountId = (string) $first['id'];
                    $username = $first['username'] ?? null;
                    $name = $first['name'] ?? null;
                }
            }

            // 2. Fallback: connected Facebook Page -> instagram_business_account
            if ($accountId === '') {
                $pagesResp = Http::timeout(12)
                    ->withToken($accessToken)
                    ->get("https://graph.facebook.com/{$this->apiVersion}/me/accounts", [
                        'fields' => 'id,name,access_token,instagram_business_account{id,username,name}',
                    ]);

                if ($pagesResp->successful()) {
                    foreach (($pagesResp->json()['data'] ?? []) as $page) {
                        $igAcc = $page['instagram_business_account'] ?? null;
                        if (is_array($igAcc) && !empty($igAcc['id'])) {
                            $accountId = (string) $igAcc['id'];
                            $username = $igAcc['username'] ?? null;
                            $name = $igAcc['name'] ?? null;
                            break;
                        }
                    }
                }
            }

            // 3. Fallback: /me
            if ($accountId === '') {
                $meResp = Http::timeout(10)
                    ->withToken($accessToken)
                    ->get("https://graph.facebook.com/{$this->apiVersion}/me", [
                        'fields' => 'id,username,name',
                    ]);

                if ($meResp->successful() && !empty($meResp->json()['id'])) {
                    $meData = $meResp->json();
                    $accountId = (string) $meData['id'];
                    $username = $meData['username'] ?? null;
                    $name = $meData['name'] ?? null;
                }
            }

            if ($accountId === '') {
                return ['success' => false, 'error' => 'لم يتم العثور على حساب إنستقرام احترافي مربوط بهذا التفويض.'];
            }

            // Best-effort auto-subscribe webhook events for this Instagram account
            try {
                Http::timeout(10)
                    ->withToken($accessToken)
                    ->post("https://graph.facebook.com/{$this->apiVersion}/{$accountId}/subscribed_apps", [
                        'subscribed_fields' => 'messages,messaging_postbacks,messaging_seen,message_reactions,comments,story_insights',
                    ]);
            } catch (\Throwable $e) {
                Log::warning("Instagram subscribed_apps best-effort skipped for {$accountId}: " . $e->getMessage());
            }

            return [
                'success' => true,
                'access_token' => $accessToken,
                'account_id' => $accountId,
                'username' => $username,
                'name' => $name,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Re-subscribe webhook fields for an already-connected Instagram account.
     * Call this after OAuth to ensure messages/comments/story_insights events are routed.
     */
    public function resubscribeWebhook(Company $company): array
    {
        $accountId   = trim((string) $company->instagram_account_id);
        $accessToken = trim((string) $company->instagram_access_token);

        if ($accountId === '' || $accessToken === '') {
            return ['success' => false, 'error' => 'بيانات الربط غير مكتملة'];
        }

        try {
            $resp = Http::timeout(15)
                ->withToken($accessToken)
                ->post("https://graph.facebook.com/{$this->apiVersion}/{$accountId}/subscribed_apps", [
                    'subscribed_fields' => 'messages,messaging_postbacks,messaging_seen,message_reactions,comments,story_insights',
                ]);

            $body = $resp->json();
            Log::info("Instagram resubscribeWebhook for company {$company->id}: ", $body);

            if ($resp->successful() && !empty($body['success'])) {
                return ['success' => true, 'message' => 'تم تجديد اشتراك Webhook بنجاح ✅'];
            }

            $errMsg = $body['error']['message'] ?? $resp->body();
            return ['success' => false, 'error' => $errMsg];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Split text cleanly into chunks within Instagram's 1000-char limit.
     */
    protected function splitMessage(string $text, int $maxLen = 950): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        if (mb_strlen($text) <= $maxLen) {
            return [$text];
        }

        $chunks = [];
        $remaining = $text;

        while (mb_strlen($remaining) > $maxLen) {
            $slice = mb_substr($remaining, 0, $maxLen);
            $splitPos = mb_strrpos($slice, "\n");
            if ($splitPos === false || $splitPos < (int) ($maxLen * 0.4)) {
                $splitPos = mb_strrpos($slice, ' ');
            }
            if ($splitPos === false || $splitPos < (int) ($maxLen * 0.3)) {
                $splitPos = $maxLen;
            }

            $chunks[] = trim(mb_substr($remaining, 0, $splitPos));
            $remaining = trim(mb_substr($remaining, $splitPos));
        }

        if ($remaining !== '') {
            $chunks[] = $remaining;
        }

        return $chunks;
    }

    /**
     * Publish a single feed image or Instagram Story using official Content Publishing Graph API.
     */
    public function publishSingleImage(Company $company, string $imageUrl, string $caption = '', bool $isStory = false): array
    {
        $accountId = trim((string) $company->instagram_account_id);
        $accessToken = trim((string) $company->instagram_access_token);

        if ($accountId === '' || $accessToken === '') {
            return ['success' => false, 'error' => 'حساب انستقرام غير مربوط أو التوكن مفقود'];
        }

        $base = $this->resolveGraphBase($accessToken);
        $targetNode = str_starts_with($accessToken, 'IG') ? 'me' : $accountId;

        $cleanUrl = trim($imageUrl);
        $pathExt = strtolower((string) pathinfo((string) parse_url($cleanUrl, PHP_URL_PATH), PATHINFO_EXTENSION));
        $isVideo = in_array($pathExt, ['mp4', 'mov'], true);

        $containerPayload = $isVideo
            ? [
                'video_url' => $cleanUrl,
                'media_type' => $isStory ? 'STORIES' : 'REELS',
            ]
            : ['image_url' => $cleanUrl];

        if ($isStory && !$isVideo) {
            $containerPayload['media_type'] = 'STORIES';
        } elseif (!$isStory && trim($caption) !== '') {
            $containerPayload['caption'] = mb_substr(trim($caption), 0, 2200);
        }

        try {
            $cResp = Http::timeout(20)
                ->withToken($accessToken)
                ->withHeaders(['Accept' => 'application/json'])
                ->post("{$base}/{$targetNode}/media", $containerPayload);

            // Meta's image crawler occasionally returns a transient media-type/fetch error on brand-new URLs; retry once.
            if (!$cResp->successful()) {
                $firstErr = (string) ($cResp->json()['error']['message'] ?? '');
                Log::warning("Instagram container attempt 1 failed for company {$company->id}", [
                    'media_url' => $cleanUrl,
                    'error' => $firstErr ?: $cResp->body(),
                ]);
                if (str_contains($firstErr, 'Only photo or video') || str_contains($firstErr, 'could not be fetched')) {
                    usleep(1200000);
                    $cResp = Http::timeout(20)
                        ->withToken($accessToken)
                        ->withHeaders(['Accept' => 'application/json'])
                        ->post("{$base}/{$targetNode}/media", $containerPayload);
                }
            }

            if (!$cResp->successful()) {
                $error = $cResp->json()['error']['message'] ?? $cResp->body();
                return ['success' => false, 'error' => "فشل إنشاء حاوية النشر: {$error}"];
            }

            $containerId = (string) ($cResp->json()['id'] ?? '');
            if ($containerId === '') {
                return ['success' => false, 'error' => 'لم يتم استلام معرف الحاوية من Meta'];
            }

            $pubResp = Http::timeout(20)
                ->withToken($accessToken)
                ->withHeaders(['Accept' => 'application/json'])
                ->post("{$base}/{$targetNode}/media_publish", [
                    'creation_id' => $containerId,
                ]);

            if (!$pubResp->successful()) {
                $error = $pubResp->json()['error']['message'] ?? $pubResp->body();
                return ['success' => false, 'container_id' => $containerId, 'error' => "فشل نشر المحتوى: {$error}"];
            }

            $mediaId = (string) ($pubResp->json()['id'] ?? '');
            $permalink = $mediaId !== '' ? $this->fetchMediaPermalink($base, $accessToken, $mediaId) : null;

            return [
                'success' => true,
                'container_id' => $containerId,
                'media_id' => $mediaId,
                'permalink' => $permalink,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Publish a multi-image Carousel post (2-10 images) via official Content Publishing Graph API.
     */
    public function publishCarousel(Company $company, array $imageUrls, string $caption = ''): array
    {
        $accountId = trim((string) $company->instagram_account_id);
        $accessToken = trim((string) $company->instagram_access_token);
        $cleanUrls = array_values(array_filter(array_map('trim', $imageUrls)));

        if ($accountId === '' || $accessToken === '') {
            return ['success' => false, 'error' => 'حساب انستقرام غير مربوط أو التوكن مفقود'];
        }
        if (count($cleanUrls) < 2) {
            return $this->publishSingleImage($company, $cleanUrls[0] ?? '', $caption, false);
        }
        $cleanUrls = array_slice($cleanUrls, 0, 10);

        $base = $this->resolveGraphBase($accessToken);
        $targetNode = str_starts_with($accessToken, 'IG') ? 'me' : $accountId;

        try {
            $childIds = [];
            foreach ($cleanUrls as $imgUrl) {
                $childResp = Http::timeout(20)
                    ->withToken($accessToken)
                    ->withHeaders(['Accept' => 'application/json'])
                    ->post("{$base}/{$targetNode}/media", [
                        'image_url' => $imgUrl,
                        'is_carousel_item' => true,
                    ]);

                if (!$childResp->successful()) {
                    $error = $childResp->json()['error']['message'] ?? $childResp->body();
                    return ['success' => false, 'error' => "فشل تجهيز صورة الألبوم: {$error}"];
                }
                $cid = (string) ($childResp->json()['id'] ?? '');
                if ($cid !== '') {
                    $childIds[] = $cid;
                }
            }

            if (empty($childIds)) {
                return ['success' => false, 'error' => 'تعذر إنشاء عناصر الألبوم'];
            }

            $parentPayload = [
                'media_type' => 'CAROUSEL',
                'children' => implode(',', $childIds),
            ];
            if (trim($caption) !== '') {
                $parentPayload['caption'] = mb_substr(trim($caption), 0, 2200);
            }

            $parentResp = Http::timeout(20)
                ->withToken($accessToken)
                ->withHeaders(['Accept' => 'application/json'])
                ->post("{$base}/{$targetNode}/media", $parentPayload);

            if (!$parentResp->successful()) {
                $error = $parentResp->json()['error']['message'] ?? $parentResp->body();
                return ['success' => false, 'error' => "فشل إنشاء حاوية الألبوم: {$error}"];
            }

            $containerId = (string) ($parentResp->json()['id'] ?? '');
            $pubResp = Http::timeout(20)
                ->withToken($accessToken)
                ->withHeaders(['Accept' => 'application/json'])
                ->post("{$base}/{$targetNode}/media_publish", [
                    'creation_id' => $containerId,
                ]);

            if (!$pubResp->successful()) {
                $error = $pubResp->json()['error']['message'] ?? $pubResp->body();
                return ['success' => false, 'container_id' => $containerId, 'error' => "فشل نشر الألبوم: {$error}"];
            }

            $mediaId = (string) ($pubResp->json()['id'] ?? '');
            $permalink = $mediaId !== '' ? $this->fetchMediaPermalink($base, $accessToken, $mediaId) : null;

            return [
                'success' => true,
                'container_id' => $containerId,
                'media_id' => $mediaId,
                'permalink' => $permalink,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Resolve account ID, token, Graph base URL, and target node cleanly.
     *
     * @return array{ok: bool, account_id?: string, token?: string, base?: string, node?: string, error?: string}
     */
    protected function resolveInstagramApiContext(Company $company): array
    {
        $accountId = trim((string) $company->instagram_account_id);
        $accessToken = trim((string) $company->instagram_access_token);
        if ($accountId === '' || $accessToken === '') {
            return ['ok' => false, 'error' => 'حساب انستقرام غير مربوط أو التوكن مفقود'];
        }

        $base = $this->resolveGraphBase($accessToken);
        $targetNode = str_starts_with($accessToken, 'IG') ? 'me' : $accountId;

        return [
            'ok' => true,
            'account_id' => $accountId,
            'token' => $accessToken,
            'base' => $base,
            'node' => $targetNode,
        ];
    }

    /**
     * Fetch recent Instagram feed media (with likes, comments_count, is_comment_enabled) from Meta Graph API.
     */
    public function fetchRecentMedia(Company $company, int $limit = 25): array
    {
        $ctx = $this->resolveInstagramApiContext($company);
        if (!$ctx['ok']) {
            return ['success' => false, 'error' => $ctx['error'], 'items' => []];
        }

        try {
            $resp = Http::timeout(15)
                ->withToken($ctx['token'])
                ->get("{$ctx['base']}/{$ctx['node']}/media", [
                    'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,like_count,comments_count,is_comment_enabled',
                    'limit' => max(1, min(50, $limit)),
                ]);

            if (!$resp->successful()) {
                $error = $resp->json()['error']['message'] ?? $resp->body();
                return ['success' => false, 'error' => $error, 'items' => []];
            }

            return [
                'success' => true,
                'items' => (array) ($resp->json()['data'] ?? []),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage(), 'items' => []];
        }
    }

    /**
     * Fetch currently active Instagram Stories (last 24h) for the connected business/creator account.
     */
    public function fetchActiveStories(Company $company, int $limit = 25): array
    {
        $ctx = $this->resolveInstagramApiContext($company);
        if (!$ctx['ok']) {
            return ['success' => false, 'error' => $ctx['error'], 'items' => []];
        }

        try {
            $resp = Http::timeout(15)
                ->withToken($ctx['token'])
                ->get("{$ctx['base']}/{$ctx['node']}/stories", [
                    'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp',
                    'limit' => max(1, min(50, $limit)),
                ]);

            if (!$resp->successful()) {
                $error = $resp->json()['error']['message'] ?? $resp->body();
                return ['success' => false, 'error' => $error, 'items' => []];
            }

            return [
                'success' => true,
                'items' => (array) ($resp->json()['data'] ?? []),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage(), 'items' => []];
        }
    }

    /**
     * Fetch Instagram Graph API insights metrics (views/impressions, reach, saved, shares, replies, exits).
     */
    public function fetchMediaInsights(Company $company, string $mediaId, string $postType = 'feed'): array
    {
        $ctx = $this->resolveInstagramApiContext($company);
        if (!$ctx['ok']) {
            return ['success' => false, 'error' => $ctx['error'], 'metrics' => []];
        }

        $metricLists = $postType === 'story'
            ? ['views,reach,replies,exits,shares', 'reach,replies,exits']
            : ['views,reach,saved,shares', 'reach,saved,shares'];

        foreach ($metricLists as $metricStr) {
            try {
                $resp = Http::timeout(10)
                    ->withToken($ctx['token'])
                    ->get("{$ctx['base']}/{$mediaId}/insights", ['metric' => $metricStr]);

                if ($resp->successful()) {
                    $metrics = [];
                    foreach ((array) ($resp->json()['data'] ?? []) as $row) {
                        $name = (string) ($row['name'] ?? '');
                        $val = (int) ($row['values'][0]['value'] ?? ($row['value'] ?? 0));
                        if ($name !== '') {
                            $metrics[$name] = $val;
                        }
                    }
                    return ['success' => true, 'metrics' => $metrics];
                }

                $errCode = (int) ($resp->json()['error']['code'] ?? 0);
                $errMsg = (string) ($resp->json()['error']['message'] ?? $resp->body());
                if ($errCode === 10 || str_contains($errMsg, 'Not enough viewers')) {
                    return ['success' => false, 'too_few_viewers' => true, 'error' => 'أقل من 5 مشاهدين حالياً', 'metrics' => []];
                }
            } catch (\Throwable $e) {
                return ['success' => false, 'error' => $e->getMessage(), 'metrics' => []];
            }
        }

        return ['success' => false, 'error' => 'تعذر جلب الإحصائيات (تأكد من صلاحية instagram_manage_insights)', 'metrics' => []];
    }

    /**
     * List comments & nested replies on an Instagram post.
     */
    public function fetchMediaComments(Company $company, string $mediaId, int $limit = 50): array
    {
        $ctx = $this->resolveInstagramApiContext($company);
        if (!$ctx['ok']) {
            return ['success' => false, 'error' => $ctx['error'], 'comments' => []];
        }

        try {
            $resp = Http::timeout(15)
                ->withToken($ctx['token'])
                ->get("{$ctx['base']}/{$mediaId}/comments", [
                    'fields' => 'id,text,username,timestamp,hidden,replies{id,text,username,timestamp}',
                    'limit' => max(1, min(100, $limit)),
                ]);

            if (!$resp->successful()) {
                $error = $resp->json()['error']['message'] ?? $resp->body();
                return ['success' => false, 'error' => $error, 'comments' => []];
            }

            return [
                'success' => true,
                'comments' => (array) ($resp->json()['data'] ?? []),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage(), 'comments' => []];
        }
    }

    /**
     * Hide or unhide a public comment using Meta's official `hide=true|false` mutation parameter.
     */
    public function toggleHideComment(Company $company, string $commentId, bool $hide): array
    {
        $ctx = $this->resolveInstagramApiContext($company);
        if (!$ctx['ok']) {
            return ['success' => false, 'error' => $ctx['error']];
        }

        try {
            $resp = Http::timeout(12)
                ->withToken($ctx['token'])
                ->post("{$ctx['base']}/{$commentId}?" . http_build_query(['hide' => $hide ? 'true' : 'false']));

            if ($resp->successful() && !empty($resp->json()['success'])) {
                return ['success' => true, 'hidden' => $hide];
            }

            return ['success' => false, 'error' => $resp->json()['error']['message'] ?? $resp->body()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Delete a comment via Meta Graph API.
     */
    public function deleteComment(Company $company, string $commentId): array
    {
        $ctx = $this->resolveInstagramApiContext($company);
        if (!$ctx['ok']) {
            return ['success' => false, 'error' => $ctx['error']];
        }

        try {
            $resp = Http::timeout(12)
                ->withToken($ctx['token'])
                ->delete("{$ctx['base']}/{$commentId}");

            if ($resp->successful() && !empty($resp->json()['success'])) {
                return ['success' => true];
            }

            return ['success' => false, 'error' => $resp->json()['error']['message'] ?? $resp->body()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Enable or disable public comments on an Instagram post.
     */
    public function updateMediaCommentStatus(Company $company, string $mediaId, bool $enabled): array
    {
        $ctx = $this->resolveInstagramApiContext($company);
        if (!$ctx['ok']) {
            return ['success' => false, 'error' => $ctx['error']];
        }

        try {
            $resp = Http::timeout(12)
                ->withToken($ctx['token'])
                ->post("{$ctx['base']}/{$mediaId}", [
                    'comment_enabled' => $enabled,
                ]);

            if ($resp->successful() && !empty($resp->json()['success'])) {
                return ['success' => true, 'comment_enabled' => $enabled];
            }

            return ['success' => false, 'error' => $resp->json()['error']['message'] ?? $resp->body()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Attempt deleting a published Instagram post/media via Meta Graph API (requires `instagram_manage_contents`).
     */
    public function deletePublishedMedia(Company $company, string $mediaId): array
    {
        $ctx = $this->resolveInstagramApiContext($company);
        if (!$ctx['ok']) {
            return ['success' => false, 'error' => $ctx['error']];
        }

        try {
            $resp = Http::timeout(15)
                ->withToken($ctx['token'])
                ->delete("{$ctx['base']}/{$mediaId}");

            if ($resp->successful() && (!isset($resp->json()['success']) || !empty($resp->json()['success']))) {
                return ['success' => true];
            }

            return ['success' => false, 'error' => $resp->json()['error']['message'] ?? $resp->body()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Rotate public comment reply variations (separated by newline or "|") to stay Meta anti-spam compliant.
     */
    public function pickRotatedPublicCommentReply(Company $company): string
    {
        $raw = trim((string) ($company->instagram_comment_public_reply ?? ''));
        if ($raw === '') {
            return '';
        }

        $variants = array_values(array_filter(array_map('trim', preg_split('/[\r\n|]+/u', $raw) ?: [])));
        if (empty($variants)) {
            return '';
        }

        return $variants[array_rand($variants)];
    }

    protected function fetchMediaPermalink(string $base, string $accessToken, string $mediaId): ?string
    {
        try {
            $resp = Http::timeout(8)
                ->withToken($accessToken)
                ->get("{$base}/{$mediaId}", ['fields' => 'id,permalink']);
            if ($resp->successful()) {
                $link = trim((string) ($resp->json()['permalink'] ?? ''));
                return $link !== '' ? $link : null;
            }
        } catch (\Throwable) {
        }

        return null;
    }

    /**
     * Send an official Meta Quick Replies message (up to 13 buttons, 20 chars max title).
     */
    public function sendQuickReplies(Company $company, string $recipientIgId, string $text, array $replies): array
    {
        $accountId = trim((string) $company->instagram_account_id);
        $accessToken = trim((string) $company->instagram_access_token);
        if ($accountId === '' || $accessToken === '') {
            return ['success' => false, 'error' => 'Missing Instagram credentials'];
        }

        $formattedReplies = [];
        foreach (array_slice($replies, 0, 13) as $r) {
            if (!is_array($r) || empty($r['title']) || empty($r['payload'])) {
                continue;
            }
            $formattedReplies[] = [
                'content_type' => 'text',
                'title' => mb_substr(trim((string) $r['title']), 0, 20),
                'payload' => mb_substr(trim((string) $r['payload']), 0, 1000),
            ];
        }

        $base = $this->resolveGraphBase($accessToken);
        $targetNode = str_starts_with($accessToken, 'IG') ? 'me' : $accountId;
        $url = "{$base}/{$targetNode}/messages";

        $messagePayload = ['text' => mb_substr(trim($text), 0, 950)];
        if (!empty($formattedReplies)) {
            $messagePayload['quick_replies'] = $formattedReplies;
        }

        try {
            $response = Http::timeout(15)
                ->withToken($accessToken)
                ->withHeaders(['Accept' => 'application/json'])
                ->post($url, [
                    'recipient' => ['id' => $recipientIgId],
                    'message' => $messagePayload,
                ]);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            $error = $response->json()['error']['message'] ?? $response->body();
            Log::warning("Instagram sendQuickReplies failed for company {$company->id}, falling back to plain DM: {$error}");
            return $this->sendDirectMessage($company, $recipientIgId, $text);
        } catch (\Throwable $e) {
            Log::warning("Instagram sendQuickReplies exception for company {$company->id}, falling back to plain DM: " . $e->getMessage());
            return $this->sendDirectMessage($company, $recipientIgId, $text);
        }
    }

    /**
     * Send an official Meta Product Generic Template card + Quick Replies for direct ordering.
     */
    public function sendProductCardWithQuickReplies(Company $company, string $recipientIgId, CatalogItem $item, ?string $introText = null): array
    {
        $accountId = trim((string) $company->instagram_account_id);
        $accessToken = trim((string) $company->instagram_access_token);
        if ($accountId === '' || $accessToken === '') {
            return ['success' => false, 'error' => 'Missing Instagram credentials'];
        }

        $quickReplies = [
            ['title' => 'اطلب الآن 🛒', 'payload' => "ORDER_ITEM:{$item->id}"],
            ['title' => 'أضف للسلة ➕', 'payload' => "ADD_TO_CART:{$item->id}"],
            ['title' => 'المقاسات والألوان', 'payload' => "VARIANTS_ITEM:{$item->id}"],
            ['title' => 'تواصل مع موظف', 'payload' => 'HUMAN_HANDOFF'],
        ];

        $price = rtrim(rtrim(number_format((float) $item->price, 2, '.', ''), '0'), '.');
        $subtitle = "{$price} {$item->currency}" . ($item->stock_quantity !== null ? " • متوفر ({$item->stock_quantity})" : ' • متوفر');

        $base = $this->resolveGraphBase($accessToken);
        $targetNode = str_starts_with($accessToken, 'IG') ? 'me' : $accountId;
        $url = "{$base}/{$targetNode}/messages";

        if (!empty($item->image_url)) {
            $element = [
                'title' => mb_substr($item->name, 0, 80),
                'image_url' => trim((string) $item->image_url),
                'subtitle' => mb_substr($subtitle, 0, 80),
                'buttons' => [
                    [
                        'type' => 'postback',
                        'title' => 'اطلب الآن 🛒',
                        'payload' => "ORDER_ITEM:{$item->id}",
                    ],
                    [
                        'type' => 'postback',
                        'title' => 'أضف للسلة ➕',
                        'payload' => "ADD_TO_CART:{$item->id}",
                    ],
                ],
            ];

            try {
                $cardResp = Http::timeout(15)
                    ->withToken($accessToken)
                    ->withHeaders(['Accept' => 'application/json'])
                    ->post($url, [
                        'recipient' => ['id' => $recipientIgId],
                        'message' => [
                            'attachment' => [
                                'type' => 'template',
                                'payload' => [
                                    'template_type' => 'generic',
                                    'elements' => [$element],
                                ],
                            ],
                        ],
                    ]);

                if ($cardResp->successful()) {
                    $followText = trim((string) ($introText ?: "تفاصيل {$item->name} جاهزة لك أعلاه. اضغط «اطلب الآن 🛒» للبدء:"));
                    $this->sendQuickReplies($company, $recipientIgId, $followText, $quickReplies);
                    return ['success' => true, 'card_sent' => true, 'data' => $cardResp->json()];
                }
                Log::warning("Instagram product card rejected for item {$item->id}: " . ($cardResp->json()['error']['message'] ?? $cardResp->body()));
            } catch (\Throwable $e) {
                Log::warning("Instagram product card fallback for item {$item->id}: " . $e->getMessage());
            }
        }

        $fallbackText = trim((string) ($introText ?: "{$item->name} — {$subtitle}"));
        return $this->sendQuickReplies($company, $recipientIgId, $fallbackText, $quickReplies);
    }

    /**
     * Send a swipeable Meta Generic Template carousel (up to 10 products) in Instagram DM.
     */
    public function sendCatalogCarousel(
        Company $company,
        string $recipientIgId,
        Collection $items,
        ?string $introText = null,
        ?array $quickReplies = null
    ): array {
        $accountId = trim((string) $company->instagram_account_id);
        $accessToken = trim((string) $company->instagram_access_token);
        if ($accountId === '' || $accessToken === '') {
            return ['success' => false, 'error' => 'Missing Instagram credentials'];
        }

        $base = $this->resolveGraphBase($accessToken);
        $targetNode = str_starts_with($accessToken, 'IG') ? 'me' : $accountId;
        $url = "{$base}/{$targetNode}/messages";

        $elements = [];
        foreach ($items->take(10) as $item) {
            if (!$item instanceof CatalogItem) {
                continue;
            }
            $price = rtrim(rtrim(number_format((float) $item->price, 2, '.', ''), '0'), '.');
            $subtitle = "{$price} {$item->currency}"
                . ($item->stock_quantity !== null ? " • متوفر ({$item->stock_quantity})" : ' • متوفر');

            $el = [
                'title' => mb_substr($item->name, 0, 80),
                'subtitle' => mb_substr($subtitle, 0, 80),
                'buttons' => [
                    [
                        'type' => 'postback',
                        'title' => 'أضف للسلة 🛒',
                        'payload' => "ADD_TO_CART:{$item->id}",
                    ],
                    [
                        'type' => 'postback',
                        'title' => 'التفاصيل والمقاسات',
                        'payload' => "VARIANTS_ITEM:{$item->id}",
                    ],
                ],
            ];
            if (!empty($item->image_url)) {
                $el['image_url'] = trim((string) $item->image_url);
            }
            $elements[] = $el;
        }

        $replies = !empty($quickReplies) ? $quickReplies : [
            ['title' => 'عرض السلة 🛒', 'payload' => 'VIEW_CART'],
            ['title' => 'إتمام الطلب ✅', 'payload' => 'CHECKOUT_CART'],
            ['title' => 'تواصل مع موظف', 'payload' => 'HUMAN_HANDOFF'],
        ];

        if (!empty($elements)) {
            try {
                $resp = Http::timeout(15)
                    ->withToken($accessToken)
                    ->withHeaders(['Accept' => 'application/json'])
                    ->post($url, [
                        'recipient' => ['id' => $recipientIgId],
                        'message' => [
                            'attachment' => [
                                'type' => 'template',
                                'payload' => [
                                    'template_type' => 'generic',
                                    'elements' => $elements,
                                ],
                            ],
                        ],
                    ]);

                if ($resp->successful()) {
                    $followText = trim((string) ($introText ?: 'تصفح المنتجات أعلاه واضغط «أضف للسلة 🛒» على أي منتج تريده:'));
                    $this->sendQuickReplies($company, $recipientIgId, $followText, $replies);
                    return ['success' => true, 'carousel_sent' => true, 'count' => count($elements)];
                }
                Log::warning("Instagram catalog carousel rejected for company {$company->id}: " . ($resp->json()['error']['message'] ?? $resp->body()));
            } catch (\Throwable $e) {
                Log::warning('Instagram catalog carousel failed: ' . $e->getMessage());
            }
        }

        $fallbackText = trim((string) ($introText ?: 'اختر المنتجات التي ترغب في إضافتها لطلبك:'));
        return $this->sendQuickReplies($company, $recipientIgId, $fallbackText, $replies);
    }
}
