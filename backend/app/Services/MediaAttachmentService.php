<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaAttachmentService
{
    public const MAX_IMAGE_BYTES = 10485760; // 10 MB

    /**
     * Validate & store raw image bytes on local storage for a company's booking receipt.
     *
     * @return array{type: string, path: string, mime: string}|null
     */
    public function storeImageBytes(Company $company, string $bytes, ?string $mimeType = 'image/jpeg'): ?array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        $cleanMime = strtolower(trim(explode(';', (string) $mimeType)[0]));
        if ($cleanMime === 'image/jpg') {
            $cleanMime = 'image/jpeg';
        }

        if (!in_array($cleanMime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            if (str_starts_with($bytes, "\x89PNG")) {
                $cleanMime = 'image/png';
            } elseif (str_starts_with($bytes, "\xFF\xD8\xFF")) {
                $cleanMime = 'image/jpeg';
            } elseif (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
                $cleanMime = 'image/webp';
            } elseif (str_starts_with($bytes, 'GIF8')) {
                $cleanMime = 'image/gif';
            } else {
                $cleanMime = 'image/jpeg';
            }
        }

        $ext = match ($cleanMime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => 'jpg',
        };

        $path = sprintf('booking-receipts/company_%d/%s.%s', $company->id, Str::uuid()->toString(), $ext);

        try {
            Storage::disk('local')->put($path, $bytes);

            return [
                'type' => 'image',
                'path' => $path,
                'mime' => $cleanMime,
            ];
        } catch (\Throwable $e) {
            Log::warning("Failed storing receipt image for company {$company->id}: " . $e->getMessage());

            return null;
        }
    }

    public function storeUploadedFile(Company $company, UploadedFile $file): ?array
    {
        $bytes = @file_get_contents($file->getRealPath());
        if ($bytes === false || $bytes === '') {
            return null;
        }

        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'image/jpeg');

        return $this->storeImageBytes($company, $bytes, $mime);
    }

    public function storeFromBase64(Company $company, string $base64Data, ?string $mimeType = null): ?array
    {
        $raw = trim($base64Data);
        if ($raw === '') {
            return null;
        }

        if (preg_match('#^data:([^;]+);base64,(.*)$#is', $raw, $m)) {
            $mimeType = $mimeType ?: $m[1];
            $raw = $m[2];
        }

        $decoded = base64_decode($raw, true);
        if ($decoded === false || $decoded === '') {
            return null;
        }

        return $this->storeImageBytes($company, $decoded, $mimeType ?: 'image/jpeg');
    }

    public function storeFromWaha(Company $company, string $mediaUrl, ?string $mimeType = null): ?array
    {
        $mediaUrl = trim($mediaUrl);
        if ($mediaUrl === '') {
            return null;
        }

        $wahaBase = rtrim((string) env('WAHA_API_URL', 'http://smartora-waha:3000'), '/');
        $wahaKey = (string) env('WAHA_API_KEY', 'smartora_secret_api_key_2026');

        $resolvedUrl = $mediaUrl;
        if (str_starts_with($mediaUrl, '/')) {
            $resolvedUrl = $wahaBase . $mediaUrl;
        } elseif (preg_match('#^https?://(?:localhost|127\.0\.0\.1|0\.0\.0\.0)(:\d+)?(/.*)$#i', $mediaUrl, $m)) {
            $resolvedUrl = $wahaBase . ($m[2] ?? '');
        }

        try {
            $res = Http::timeout(20)
                ->withHeaders(['X-Api-Key' => $wahaKey])
                ->get($resolvedUrl);

            if (!$res->successful() || $res->body() === '') {
                Log::warning("WAHA receipt image download failed for company {$company->id}: HTTP {$res->status()}");

                return null;
            }

            $mime = $mimeType ?: $res->header('Content-Type') ?: 'image/jpeg';

            return $this->storeImageBytes($company, $res->body(), $mime);
        } catch (\Throwable $e) {
            Log::warning("WAHA receipt image error for company {$company->id}: " . $e->getMessage());

            return null;
        }
    }

    public function fetchAndStoreFromWahaMessage(
        Company $company,
        string $session,
        string $chatId,
        string $messageId,
        ?string $mimeType = null
    ): ?array {
        $session = trim($session);
        $chatId = trim($chatId);
        $messageId = trim($messageId);
        if ($session === '' || $chatId === '' || $messageId === '') {
            return null;
        }

        $wahaBase = rtrim((string) env('WAHA_API_URL', 'http://smartora-waha:3000'), '/');
        $wahaKey = (string) env('WAHA_API_KEY', 'smartora_secret_api_key_2026');
        $url = sprintf(
            '%s/api/%s/chats/%s/messages/%s?downloadMedia=true',
            $wahaBase,
            rawurlencode($session),
            rawurlencode($chatId),
            rawurlencode($messageId)
        );

        try {
            $res = Http::timeout(20)
                ->withHeaders(['X-Api-Key' => $wahaKey, 'Accept' => 'application/json'])
                ->get($url);

            if (!$res->successful()) {
                return null;
            }

            $data = $res->json() ?? [];
            $mime = $mimeType
                ?: ($data['media']['mimetype'] ?? $data['_data']['message']['imageMessage']['mimetype'] ?? 'image/jpeg');

            if (!empty($data['media']['data']) && is_string($data['media']['data'])) {
                return $this->storeFromBase64($company, $data['media']['data'], $mime);
            }

            if (!empty($data['media']['url']) && is_string($data['media']['url'])) {
                return $this->storeFromWaha($company, $data['media']['url'], $mime);
            }

            return null;
        } catch (\Throwable $e) {
            Log::warning("WAHA on-demand receipt fetch failed for company {$company->id}: " . $e->getMessage());

            return null;
        }
    }

    public function storeFromMetaWhatsApp(Company $company, string $mediaId, ?string $mimeType = null): ?array
    {
        $mediaId = trim($mediaId);
        $accessToken = trim((string) ($company->meta_access_token ?? ''));
        if ($mediaId === '' || $accessToken === '') {
            return null;
        }

        $version = env('META_GRAPH_API_VERSION', 'v21.0');

        try {
            $lookup = Http::timeout(10)
                ->withToken($accessToken)
                ->get("https://graph.facebook.com/{$version}/{$mediaId}");

            if (!$lookup->successful() || empty($lookup->json('url'))) {
                return null;
            }

            $downloadUrl = (string) $lookup->json('url');
            $mime = $mimeType ?: (string) ($lookup->json('mime_type') ?: 'image/jpeg');

            $imgRes = Http::timeout(20)
                ->withToken($accessToken)
                ->get($downloadUrl);

            if (!$imgRes->successful() || $imgRes->body() === '') {
                return null;
            }

            return $this->storeImageBytes($company, $imgRes->body(), $mime);
        } catch (\Throwable $e) {
            Log::warning("Meta receipt download failed for company {$company->id}: " . $e->getMessage());

            return null;
        }
    }

    public function storeFromDirectUrl(Company $company, string $url, ?string $bearerToken = null, ?string $mimeType = null): ?array
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }

        try {
            $req = Http::timeout(20);
            if (!empty($bearerToken)) {
                $req = $req->withToken($bearerToken);
            }
            $res = $req->get($url);

            if (!$res->successful() || $res->body() === '') {
                return null;
            }

            $mime = $mimeType ?: $res->header('Content-Type') ?: 'image/jpeg';

            return $this->storeImageBytes($company, $res->body(), $mime);
        } catch (\Throwable $e) {
            Log::warning("Direct receipt image download failed for company {$company->id}: " . $e->getMessage());

            return null;
        }
    }
}
