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
        } elseif (preg_match('#^https?://(?:localhost|127\.0\.0\.1)(:\d+)?(/.*)$#i', $mediaUrl, $m)) {
            $resolvedUrl = $wahaBase . ($m[2] ?? '');
        }

        try {
            $response = Http::timeout(20)
                ->withHeaders(['X-Api-Key' => $wahaKey])
                ->get($resolvedUrl);

            if (!$response->successful() || $response->body() === '') {
                return [
                    'success' => false,
                    'text' => null,
                    'error' => 'Failed downloading WAHA audio: HTTP ' . $response->status(),
                ];
            }

            $detectedMime = $mimeType
                ?: $response->header('Content-Type')
                ?: 'audio/ogg';

            return $this->transcribeAudioBytes($company, $response->body(), $detectedMime);
        } catch (\Throwable $e) {
            Log::warning("WAHA audio download/transcription error for company {$company->id}: " . $e->getMessage());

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
            $detectedMime = $mimeType ?: (string) ($metaLookup->json('mime_type') ?: 'audio/ogg');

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
     * Transcribe raw audio bytes using Gemini multimodal audio understanding or OpenAI Whisper.
     */
    public function transcribeAudioBytes(Company $company, string $audioBytes, string $mimeType = 'audio/ogg'): array
    {
        if ($audioBytes === '') {
            return ['success' => false, 'text' => null, 'error' => 'Empty audio payload'];
        }

        $cleanMime = strtolower(trim(explode(';', $mimeType)[0]));
        if ($cleanMime === '' || !str_starts_with($cleanMime, 'audio/')) {
            $cleanMime = 'audio/ogg';
        }

        $geminiKey = $this->resolveApiKey('GEMINI_API_KEY', $company->settings['gemini_api_key'] ?? null);
        if ($geminiKey) {
            try {
                $response = Http::timeout(25)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$geminiKey}",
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
                                            'data' => base64_encode($audioBytes),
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
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Gemini audio transcription failed for company {$company->id}: " . $e->getMessage());
            }
        }

        $openaiKey = $this->resolveApiKey('OPENAI_API_KEY', $company->settings['openai_api_key'] ?? null);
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
                }
            } catch (\Throwable $e) {
                Log::warning("OpenAI Whisper transcription failed for company {$company->id}: " . $e->getMessage());
            }
        }

        return [
            'success' => false,
            'text' => null,
            'error' => 'No speech transcription engine succeeded',
        ];
    }
}
