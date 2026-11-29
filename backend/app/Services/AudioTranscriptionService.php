<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AudioTranscriptionService
{
    protected function resolveApiKey(string $envKey, ?string $companySetting): ?string
    {
        $raw = $companySetting ?: (getenv($envKey) ?: ($_ENV[$envKey] ?? env($envKey)));
        $raw = is_string($raw) ? trim($raw) : '';

        return $raw !== '' ? $raw : null;
    }

    /**
     * Check whether the company or platform has a speech-to-text API key configured.
     */
    public function hasConfiguredEngine(Company $company): bool
    {
        $gemini = $this->resolveApiKey('GEMINI_API_KEY', $company->settings['gemini_api_key'] ?? null);
        $openai = $this->resolveApiKey('OPENAI_API_KEY', $company->settings['openai_api_key'] ?? null);

        return $gemini !== null || $openai !== null;
    }

    /**
     * Normalize audio MIME types (strip codec params and map WhatsApp/Meta aliases to standard MIME types).
     */
    public function normalizeMimeType(?string $mimeType): string
    {
        $clean = strtolower(trim(explode(';', (string) $mimeType)[0]));

        return match ($clean) {
            'audio/oga', 'audio/opus', 'application/ogg' => 'audio/ogg',
            'audio/x-m4a', 'audio/m4a', 'audio/mp4a-latm', 'video/mp4' => 'audio/mp4',
            'audio/mp3' => 'audio/mpeg',
            'audio/x-wav' => 'audio/wav',
            'audio/x-aac' => 'audio/aac',
            default => str_starts_with($clean, 'audio/') ? $clean : 'audio/ogg',
        };
    }

    /**
     * Resolve an audio MIME type from explicit hint, HTTP Content-Type, URL extension, or file magic bytes.
     */
    protected function detectAudioMimeType(
        string $bytes,
        ?string $explicitMime,
        ?string $headerMime,
        string $url,
        string $default = 'audio/mp4'
    ): string {
        $cleanExplicit = strtolower(trim(explode(';', (string) $explicitMime)[0]));
        if ($cleanExplicit !== '' && (str_starts_with($cleanExplicit, 'audio/') || $cleanExplicit === 'application/ogg' || $cleanExplicit === 'video/mp4')) {
            return $this->normalizeMimeType($cleanExplicit);
        }

        $cleanHeader = strtolower(trim(explode(';', (string) $headerMime)[0]));
        if (
            $cleanHeader !== ''
            && !in_array($cleanHeader, ['application/octet-stream', 'binary/octet-stream'], true)
            && (str_starts_with($cleanHeader, 'audio/') || $cleanHeader === 'application/ogg' || $cleanHeader === 'video/mp4')
        ) {
            return $this->normalizeMimeType($cleanHeader);
        }

        $path = strtolower((string) parse_url($url, PHP_URL_PATH));
        if (preg_match('/\.(mp4|m4a)(?:$|\?)/', $path)) {
            return 'audio/mp4';
        }
        if (str_ends_with($path, '.mp3')) {
            return 'audio/mpeg';
        }
        if (preg_match('/\.(ogg|oga|opus)$/', $path)) {
            return 'audio/ogg';
        }
        if (str_ends_with($path, '.wav')) {
            return 'audio/wav';
        }
        if (str_ends_with($path, '.webm')) {
            return 'audio/webm';
        }
        if (str_ends_with($path, '.aac')) {
            return 'audio/aac';
        }

        if (strlen($bytes) >= 8 && substr($bytes, 4, 4) === 'ftyp') {
            return 'audio/mp4';
        }
        if (str_starts_with($bytes, 'OggS')) {
            return 'audio/ogg';
        }
        if (strlen($bytes) >= 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WAVE') {
            return 'audio/wav';
        }
        if (str_starts_with($bytes, 'ID3') || (strlen($bytes) >= 2 && (ord($bytes[0]) === 0xFF && (ord($bytes[1]) & 0xE0) === 0xE0))) {
            return 'audio/mpeg';
        }
        if (str_starts_with($bytes, "\x1A\x45\xDF\xA3")) {
            return 'audio/webm';
        }

        return $this->normalizeMimeType($default);
    }

    /**
     * Decode a raw base64 (or data-URI) audio payload and transcribe it.
     */
    public function transcribeFromBase64(Company $company, string $base64Data, ?string $mimeType = null): array
    {
        $raw = trim($base64Data);
        if ($raw === '') {
            return ['success' => false, 'text' => null, 'error' => 'Empty base64 audio payload'];
        }

        if (preg_match('#^data:([^;]+);base64,(.*)$#is', $raw, $m)) {
            $mimeType = $mimeType ?: $m[1];
            $raw = $m[2];
        }

        $decoded = base64_decode($raw, true);
        if ($decoded === false || $decoded === '') {
            return ['success' => false, 'text' => null, 'error' => 'Invalid base64 audio payload'];
        }

        return $this->transcribeAudioBytes($company, $decoded, $this->normalizeMimeType($mimeType));
    }

    /**
     * Download an inbound WAHA audio/voice-note attachment and transcribe it to text.
     */
    public function transcribeFromWaha(Company $company, string $mediaUrl, ?string $mimeType = null): array
    {
        $mediaUrl = trim($mediaUrl);
        if ($mediaUrl === '') {
            return ['success' => false, 'text' => null, 'error' => 'Empty media URL'];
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
            $response = Http::timeout(20)
                ->withHeaders(['X-Api-Key' => $wahaKey])
                ->get($resolvedUrl);

            if (!$response->successful() || $response->body() === '') {
                $preview = mb_substr($response->body(), 0, 200);
                Log::warning("WAHA audio download failed for company {$company->id}", [
                    'url' => $resolvedUrl,
                    'status' => $response->status(),
                    'body' => $preview,
                ]);

                return [
                    'success' => false,
                    'text' => null,
                    'error' => 'Failed downloading WAHA audio: HTTP ' . $response->status(),
                ];
            }

            $detectedMime = $this->normalizeMimeType(
                $mimeType ?: $response->header('Content-Type') ?: 'audio/ogg'
            );

            return $this->transcribeAudioBytes($company, $response->body(), $detectedMime);
        } catch (\Throwable $e) {
            Log::warning("WAHA audio download/transcription error for company {$company->id}: " . $e->getMessage());

            return ['success' => false, 'text' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * Fetch and download media on demand from WAHA by session, chatId, and messageId.
     */
    public function fetchAndTranscribeWahaMessage(
        Company $company,
        string $session,
        string $chatId,
        string $messageId,
        ?string $mimeType = null
    ): array {
        $session = trim($session);
        $chatId = trim($chatId);
        $messageId = trim($messageId);
        if ($session === '' || $chatId === '' || $messageId === '') {
            return ['success' => false, 'text' => null, 'error' => 'Missing WAHA message identifiers'];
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
                ->withHeaders([
                    'X-Api-Key' => $wahaKey,
                    'Accept' => 'application/json',
                ])
                ->get($url);

            if (!$res->successful()) {
                Log::warning("WAHA on-demand media fetch failed for company {$company->id}", [
                    'url' => $url,
                    'status' => $res->status(),
                ]);

                return ['success' => false, 'text' => null, 'error' => 'WAHA media fetch HTTP ' . $res->status()];
            }

            $data = $res->json() ?? [];
            $fetchedMime = $mimeType
                ?: ($data['media']['mimetype'] ?? $data['_data']['message']['audioMessage']['mimetype'] ?? 'audio/ogg');

            if (!empty($data['media']['data']) && is_string($data['media']['data'])) {
                return $this->transcribeFromBase64($company, $data['media']['data'], $fetchedMime);
            }

            if (!empty($data['media']['url']) && is_string($data['media']['url'])) {
                return $this->transcribeFromWaha($company, $data['media']['url'], $fetchedMime);
            }

            return ['success' => false, 'text' => null, 'error' => 'WAHA message response had no audio media'];
        } catch (\Throwable $e) {
            Log::warning("WAHA on-demand media error for company {$company->id}: " . $e->getMessage());

            return ['success' => false, 'text' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * Download an inbound Meta WhatsApp Cloud API audio media by ID and transcribe it.
     */
    public function transcribeFromMeta(Company $company, string $mediaId, ?string $mimeType = null): array
    {
        $mediaId = trim($mediaId);
        $accessToken = trim((string) ($company->meta_access_token ?? ''));
        if ($mediaId === '' || $accessToken === '') {
            return ['success' => false, 'text' => null, 'error' => 'Missing Meta mediaId or token'];
        }

        $version = env('META_GRAPH_API_VERSION', 'v21.0');

        try {
            $metaLookup = Http::timeout(10)
                ->withToken($accessToken)
                ->get("https://graph.facebook.com/{$version}/{$mediaId}");

            if (!$metaLookup->successful() || empty($metaLookup->json('url'))) {
                return ['success' => false, 'text' => null, 'error' => 'Meta media lookup failed'];
            }

            $downloadUrl = (string) $metaLookup->json('url');
            $detectedMime = $this->normalizeMimeType(
                $mimeType ?: (string) ($metaLookup->json('mime_type') ?: 'audio/ogg')
            );

            $audioRes = Http::timeout(20)
                ->withToken($accessToken)
                ->get($downloadUrl);

            if (!$audioRes->successful() || $audioRes->body() === '') {
                return ['success' => false, 'text' => null, 'error' => 'Meta media download failed'];
            }

            return $this->transcribeAudioBytes($company, $audioRes->body(), $detectedMime);
        } catch (\Throwable $e) {
            Log::warning("Meta audio transcription error for company {$company->id}: " . $e->getMessage());

            return ['success' => false, 'text' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * Download a direct audio attachment URL (e.g. Instagram DM or Facebook Messenger CDN) and transcribe it.
     */
    public function transcribeFromDirectUrl(
        Company $company,
        string $url,
        ?string $bearerToken = null,
        ?string $mimeType = null
    ): array {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return ['success' => false, 'text' => null, 'error' => 'Invalid audio URL'];
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $preferBearer = str_contains($host, 'graph.facebook.com') && !empty($bearerToken);

        try {
            $sendRequest = function (bool $useBearer) use ($url, $bearerToken) {
                $req = Http::timeout(20)->connectTimeout(5);
                if ($useBearer && !empty($bearerToken)) {
                    $req = $req->withToken($bearerToken);
                }

                return $req->get($url);
            };

            $response = $sendRequest($preferBearer);

            if ((!$response->successful() || $response->body() === '') && !$preferBearer && !empty($bearerToken)) {
                $response = $sendRequest(true);
            } elseif ((!$response->successful() || $response->body() === '') && $preferBearer) {
                $response = $sendRequest(false);
            }

            if (!$response->successful() || $response->body() === '') {
                Log::warning("Direct audio download failed for company {$company->id}", [
                    'host' => $host,
                    'status' => $response->status(),
                ]);

                return [
                    'success' => false,
                    'text' => null,
                    'error' => 'Failed downloading audio attachment: HTTP ' . $response->status(),
                ];
            }

            $body = $response->body();
            if (strlen($body) > 15 * 1024 * 1024) {
                return ['success' => false, 'text' => null, 'error' => 'Audio attachment exceeds 15MB limit'];
            }

            $detectedMime = $this->detectAudioMimeType(
                $body,
                $mimeType,
                $response->header('Content-Type'),
                $url,
                'audio/mp4'
            );

            return $this->transcribeAudioBytes($company, $body, $detectedMime);
        } catch (\Throwable $e) {
            Log::warning("Direct audio transcription error for company {$company->id}: " . $e->getMessage());

            return ['success' => false, 'text' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * Transcribe raw audio bytes using Gemini multimodal audio understanding or OpenAI Whisper.
     */
    public function transcribeAudioBytes(Company $company, string $audioBytes, string $mimeType = 'audio/ogg'): array
    {
        if ($audioBytes === '') {
            return ['success' => false, 'text' => null, 'error' => 'Empty audio payload'];
        }

        $cleanMime = $this->normalizeMimeType($mimeType);
        $geminiKey = $this->resolveApiKey('GEMINI_API_KEY', $company->settings['gemini_api_key'] ?? null);
        $openaiKey = $this->resolveApiKey('OPENAI_API_KEY', $company->settings['openai_api_key'] ?? null);

        if (!$geminiKey && !$openaiKey) {
            return [
                'success' => false,
                'text' => null,
                'error' => 'لم يتم ضبط مفتاح Gemini أو OpenAI للتحليل الصوتي',
            ];
        }

        $lastError = null;

        if ($geminiKey) {
            $configured = trim((string) ($company->settings['gemini_model'] ?? ''));
            $candidates = [];
            if ($configured !== '') {
                $candidates[] = str_starts_with($configured, 'models/') ? $configured : ('models/' . $configured);
            }
            foreach ([
                'models/gemini-flash-lite-latest',
                'models/gemini-3.5-flash-lite',
                'models/gemini-3.8-flash',
                'models/gemini-flash-latest',
            ] as $fallbackModel) {
                $candidates[] = $fallbackModel;
            }
            $models = array_values(array_unique($candidates));

            $b64 = base64_encode($audioBytes);

            foreach ($models as $model) {
                try {
                    $response = Http::timeout(12)->connectTimeout(4)->post(
                        "https://generativelanguage.googleapis.com/v1beta/{$model}:generateContent?key={$geminiKey}",
                        [
                            'contents' => [
                                [
                                    'role' => 'user',
                                    'parts' => [
                                        [
                                            'text' => 'استمع إلى هذه الرسالة الصوتية واكتب نصها الحرفي بدقة باللغة الأصلية (العربية أو الإنجليزية) بدون أي مقدمات أو شرح إضافي.',
                                        ],
                                        [
                                            'inline_data' => [
                                                'mime_type' => $cleanMime,
                                                'data' => $b64,
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.1,
                            ],
                        ]
                    );

                    if ($response->successful()) {
                        $text = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
                        if ($text !== '') {
                            return [
                                'success' => true,
                                'text' => $text,
                                'engine' => 'gemini',
                                'model' => $model,
                            ];
                        }
                        $lastError = "Gemini ({$model}) returned empty transcription";
                    } else {
                        $errMsg = (string) ($response->json('error.message') ?? $response->status());
                        $lastError = "Gemini ({$model}) HTTP {$response->status()}: {$errMsg}";
                        Log::warning("Gemini audio transcription model {$model} failed for company {$company->id}: {$lastError}");
                    }
                } catch (\Throwable $e) {
                    $lastError = $e->getMessage();
                    Log::warning("Gemini audio transcription exception ({$model}) for company {$company->id}: {$lastError}");
                }
            }
        }

        if ($openaiKey) {
            $ext = match ($cleanMime) {
                'audio/mpeg', 'audio/mp3' => 'mp3',
                'audio/mp4', 'audio/m4a' => 'm4a',
                'audio/wav' => 'wav',
                'audio/webm' => 'webm',
                default => 'ogg',
            };

            try {
                $response = Http::timeout(25)
                    ->withToken($openaiKey)
                    ->attach('file', $audioBytes, "voice.{$ext}")
                    ->post('https://api.openai.com/v1/audio/transcriptions', [
                        'model' => 'whisper-1',
                    ]);

                if ($response->successful()) {
                    $text = trim((string) ($response->json('text') ?? ''));
                    if ($text !== '') {
                        return [
                            'success' => true,
                            'text' => $text,
                            'engine' => 'openai_whisper',
                        ];
                    }
                    $lastError = 'OpenAI Whisper returned empty transcription';
                } else {
                    $errMsg = (string) ($response->json('error.message') ?? $response->status());
                    $lastError = "OpenAI Whisper HTTP {$response->status()}: {$errMsg}";
                    Log::warning("OpenAI Whisper transcription failed for company {$company->id}: {$lastError}");
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                Log::warning("OpenAI Whisper exception for company {$company->id}: {$lastError}");
            }
        }

        return [
            'success' => false,
            'text' => null,
            'error' => $lastError ?: 'No speech transcription engine succeeded',
        ];
    }
}
