<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WahaWhatsAppService
{
    protected string $baseUrl;
    protected string $apiKey;

    public function __construct()
    {
        $this->baseUrl = rtrim(env('WAHA_API_URL', 'http://smartora-waha:3000'), '/');
        $this->apiKey = env('WAHA_API_KEY', 'smartora_secret_api_key_2026');
    }

    protected function client()
    {
        return Http::timeout(10)->withHeaders([
            'X-Api-Key' => $this->apiKey,
            'Accept' => 'application/json',
        ]);
    }

    /**
     * Create a new session in WAHA (attaching per-session webhook if WAHA_WEBHOOK_URL is configured).
     */
    public function createSession(string $session = 'default'): bool
    {
        try {
            $payload = [
                'name' => $session,
            ];

            $webhookUrl = env('WAHA_WEBHOOK_URL');
            if (!empty($webhookUrl)) {
                $payload['config'] = [
                    'webhooks' => [
                        [
                            'url' => $webhookUrl,
                            'events' => ['message'],
                        ],
                    ],
                ];
            }

            $response = $this->client()->post("{$this->baseUrl}/api/sessions", $payload);
            return $response->successful();
        } catch (\Throwable $e) {
            Log::error("WAHA createSession failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * List all sessions in WAHA.
     */
    public function listSessions(): array
    {
        try {
            $response = $this->client()->get("{$this->baseUrl}/api/sessions?all=true");
            if ($response->successful()) {
                return $response->json() ?? [];
            }
        } catch (\Throwable $e) {
            Log::error("WAHA listSessions failed: " . $e->getMessage());
        }

        return [];
    }

    /**
     * Update webhook configuration for an existing WAHA session.
     */
    public function updateSessionWebhook(string $session, string $webhookUrl, array $events = ['message']): bool
    {
        try {
            $existing = $this->getSession($session);
            $config = $existing['config'] ?? [];
            $config['webhooks'] = [
                [
                    'url' => $webhookUrl,
                    'events' => $events,
                ],
            ];

            $response = $this->client()->put("{$this->baseUrl}/api/sessions/{$session}", [
                'name' => $session,
                'config' => $config,
            ]);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::error("WAHA updateSessionWebhook failed for {$session}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Ensure session exists and is started.
     */
    public function ensureSession(string $session = 'default'): void
    {
        try {
            $data = $this->getSession($session);
            if (!$data) {
                $this->createSession($session);
                $this->startSession($session);
            } elseif (in_array($data['status'] ?? '', ['STOPPED', 'FAILED', ''])) {
                $this->startSession($session);
            }
        } catch (\Throwable $e) {
            Log::error("WAHA ensureSession failed: " . $e->getMessage());
        }
    }

    /**
     * Get details of a session (status, me, pushName, etc.)
     */
    public function getSession(string $session = 'default'): ?array
    {
        try {
            $response = $this->client()->get("{$this->baseUrl}/api/sessions/{$session}");
            if ($response->successful()) {
                return $response->json();
            }
        } catch (\Throwable $e) {
            Log::error("WAHA getSession failed: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Check if the session is currently WORKING.
     */
    public function isWorking(string $session = 'default'): bool
    {
        $data = $this->getSession($session);
        return ($data['status'] ?? '') === 'WORKING';
    }

    /**
     * Get the connected phone number if connected.
     */
    public function getConnectedPhone(string $session = 'default'): ?string
    {
        $data = $this->getSession($session);
        if (($data['status'] ?? '') === 'WORKING' && !empty($data['me']['id'])) {
            $rawId = $data['me']['id'];
            $phone = explode('@', $rawId)[0];
            return preg_replace('/\D/', '', $phone);
        }

        return null;
    }

    /**
     * Get the push name / profile name.
     */
    public function getPushName(string $session = 'default'): ?string
    {
        $data = $this->getSession($session);
        return $data['me']['pushName'] ?? null;
    }

    /**
     * Get the real WhatsApp Web pairing QR code.
     * Returns base64 image data URI: 'data:image/png;base64,...' or QR server URL or null if already WORKING.
     */
    public function getQrCode(string $session = 'default'): ?string
    {
        try {
            $this->ensureSession($session);
            $sessionData = $this->getSession($session);
            $status = $sessionData['status'] ?? '';

            if ($status === 'WORKING') {
                return null;
            }

            // If session is STOPPED or FAILED, start/restart it and re-check if it reconnected automatically
            if (in_array($status, ['STOPPED', 'FAILED', ''])) {
                $this->restartSession($session);
                usleep(800000);
                $rechecked = $this->getSession($session);
                if (($rechecked['status'] ?? '') === 'WORKING') {
                    return null;
                }
            }

            // Request QR as image from WAHA (extended timeout for busy WAHA sync)
            $response = Http::timeout(15)->withHeaders([
                'X-Api-Key' => $this->apiKey,
                'Accept' => 'image/png',
            ])->get("{$this->baseUrl}/api/{$session}/auth/qr?format=image");

            if ($response->successful()) {
                $body = $response->body();
                if (str_starts_with($body, "\x89PNG") || str_starts_with($body, "\xFF\xD8\xFF")) {
                    return 'data:image/png;base64,' . base64_encode($body);
                }
            }

            // Fallback: check if raw string or value JSON returned
            $rawResponse = $this->client()->get("{$this->baseUrl}/api/{$session}/auth/qr?format=raw");
            if ($rawResponse->successful()) {
                $raw = $rawResponse->json('value') ?? $rawResponse->json('qr') ?? $rawResponse->body();
                if ($raw && !str_contains($raw, 'error')) {
                    return "https://api.qrserver.com/v1/create-qr-code/?size=260x260&data=" . urlencode($raw);
                }
            }
        } catch (\Throwable $e) {
            Log::error("WAHA getQrCode failed: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Start the session.
     */
    public function startSession(string $session = 'default'): bool
    {
        try {
            $response = $this->client()->post("{$this->baseUrl}/api/sessions/{$session}/start");
            return $response->successful();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Restart the session to generate a fresh QR code.
     */
    public function restartSession(string $session = 'default'): bool
    {
        try {
            $existing = $this->getSession($session);
            if (!$existing) {
                return $this->createSession($session) && $this->startSession($session);
            }
            $response = $this->client()->post("{$this->baseUrl}/api/sessions/{$session}/restart");
            return $response->successful();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Logout from WhatsApp.
     */
    public function logoutSession(string $session = 'default'): bool
    {
        try {
            $response = $this->client()->post("{$this->baseUrl}/api/sessions/{$session}/logout");
            return $response->successful();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Delete a session completely from WAHA.
     */
    public function deleteSession(string $session): bool
    {
        try {
            $response = $this->client()->delete("{$this->baseUrl}/api/sessions/" . rawurlencode($session));
            return $response->successful() || $response->status() === 404;
        } catch (\Throwable $e) {
            Log::warning("WAHA deleteSession failed for {$session}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Lightweight health probe for Super Admin System Health dashboard.
     *
     * @return array<string, mixed>
     */
    public function healthProbe(): array
    {
        $started = microtime(true);

        try {
            $response = Http::timeout(4)
                ->withHeaders([
                    'X-Api-Key' => $this->apiKey,
                    'Accept' => 'application/json',
                ])
                ->get("{$this->baseUrl}/api/sessions?all=true");

            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            if ($response->successful()) {
                $sessions = $response->json();

                return [
                    'online' => true,
                    'http_status' => $response->status(),
                    'latency_ms' => $latencyMs,
                    'sessions' => is_array($sessions) ? $sessions : [],
                    'error' => null,
                ];
            }

            return [
                'online' => false,
                'http_status' => $response->status(),
                'latency_ms' => $latencyMs,
                'sessions' => [],
                'error' => "HTTP {$response->status()}",
            ];
        } catch (\Throwable $e) {
            return [
                'online' => false,
                'http_status' => null,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'sessions' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Send message via WAHA.
     */
    public function sendText(string $chatId, string $text, string $session = 'default'): bool
    {
        try {
            $cleanChatId = str_contains($chatId, '@') ? $chatId : (preg_replace('/\D/', '', $chatId) . '@c.us');
            $response = $this->client()->post("{$this->baseUrl}/api/sendText", [
                'session' => $session,
                'chatId' => $cleanChatId,
                'text' => $text,
            ]);

            if ($response->successful()) {
                return true;
            }

            Log::warning("WAHA sendText failed for {$cleanChatId} on session {$session}: HTTP {$response->status()} " . $response->body());
            return false;
        } catch (\Throwable $e) {
            Log::error("WAHA sendText failed: " . $e->getMessage());
            return false;
        }
    }
}
