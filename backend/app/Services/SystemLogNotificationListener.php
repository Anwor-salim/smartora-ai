<?php

namespace App\Services;

use App\Models\SystemNotification;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Throwable;

class SystemLogNotificationListener
{
    /**
     * Re-entrancy guard to avoid infinite loops if DB logging fails.
     */
    private static bool $recording = false;

    /**
     * Sensitive context keys that must be redacted before persisting.
     */
    private const SENSITIVE_KEYS = [
        'password',
        'passwd',
        'secret',
        'token',
        'api_key',
        'apikey',
        'authorization',
        'cookie',
        'private_key',
        'access_token',
        'refresh_token',
        'gemini_api_key',
        'openai_api_key',
    ];

    /**
     * Handle a Laravel MessageLogged event and forward important logs to Admin Notifications.
     */
    public function handle(MessageLogged $event): void
    {
        if (self::$recording) {
            return;
        }

        $level = strtolower(trim($event->level));
        $allowedLevels = $this->allowedLevels();

        if (!in_array($level, $allowedLevels, true)) {
            return;
        }

        // Skip if database container isn't ready yet (early boot / artisan helpers)
        if (!App::bound('db')) {
            return;
        }

        $rawMessage = $this->redactInlineSecrets(trim((string) $event->message));
        if ($rawMessage === '') {
            return;
        }

        self::$recording = true;

        try {
            $firstLine = trim(strtok($rawMessage, "\r\n") ?: $rawMessage);
            $summary = mb_substr($firstLine, 0, 500);
            $fingerprint = sha1($level . '|' . mb_substr($firstLine, 0, 220));
            $now = Carbon::now();

            $exceptionMeta = $this->extractException($event->context);
            $sanitizedContext = $this->sanitizeContext($event->context);
            $requestMeta = $this->extractRequestMeta();

            $notificationType = in_array($level, ['emergency', 'alert', 'critical', 'error'], true)
                ? 'danger'
                : 'warning';

            $levelLabel = $this->levelLabelArabic($level);
            $title = "سجل النظام [{$levelLabel}]";

            // Deduplicate identical unread log alerts within a 60-second window to prevent DB flooding
            $recentDuplicate = SystemNotification::query()
                ->whereNull('company_id')
                ->where('is_read', false)
                ->where('created_at', '>=', $now->copy()->subSeconds(60))
                ->latest('id')
                ->take(20)
                ->get()
                ->first(function (SystemNotification $notif) use ($fingerprint) {
                    $data = is_array($notif->data) ? $notif->data : [];

                    return ($data['source'] ?? null) === 'laravel_log'
                        && ($data['fingerprint'] ?? null) === $fingerprint;
                });

            if ($recentDuplicate) {
                $existingData = is_array($recentDuplicate->data) ? $recentDuplicate->data : [];
                $existingData['occurrences'] = ((int) ($existingData['occurrences'] ?? 1)) + 1;
                $existingData['last_seen_at'] = $now->toDateTimeString();
                if ($exceptionMeta) {
                    $existingData['exception'] = $exceptionMeta;
                }
                if (!empty($sanitizedContext)) {
                    $existingData['context'] = $sanitizedContext;
                }

                $recentDuplicate->update([
                    'data' => $existingData,
                    'updated_at' => $now,
                ]);

                return;
            }

            $payload = [
                'source' => 'laravel_log',
                'level' => $level,
                'fingerprint' => $fingerprint,
                'occurrences' => 1,
                'last_seen_at' => $now->toDateTimeString(),
                'full_message' => mb_substr($rawMessage, 0, 2000),
            ];

            if ($exceptionMeta !== null) {
                $payload['exception'] = $exceptionMeta;
            }

            if (!empty($sanitizedContext)) {
                $payload['context'] = $sanitizedContext;
            }

            if (!empty($requestMeta)) {
                $payload['request'] = $requestMeta;
            }

            SystemNotification::create([
                'company_id' => null,
                'title' => $title,
                'message' => $summary,
                'type' => $notificationType,
                'is_read' => false,
                'data' => $payload,
            ]);
        } catch (Throwable) {
            // Never allow notification persistence failures to break the application or recurse.
        } finally {
            self::$recording = false;
        }
    }

    /**
     * @return array<int, string>
     */
    protected function allowedLevels(): array
    {
        $configured = config('logging.admin_notification_levels', ['emergency', 'alert', 'critical', 'error', 'warning']);

        if (is_string($configured)) {
            $configured = array_filter(array_map('trim', explode(',', $configured)));
        }

        if (!is_array($configured) || empty($configured)) {
            return ['emergency', 'alert', 'critical', 'error', 'warning'];
        }

        return array_values(array_unique(array_map('strtolower', $configured)));
    }

    protected function levelLabelArabic(string $level): string
    {
        return match ($level) {
            'emergency' => 'طوارئ',
            'alert' => 'إنذار عاجل',
            'critical' => 'خطأ حرج',
            'error' => 'خطأ',
            'warning' => 'تحذير',
            default => strtoupper($level),
        };
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    protected function extractException(array $context): ?array
    {
        $exception = $context['exception'] ?? null;
        if (!$exception instanceof Throwable) {
            return null;
        }

        return [
            'class' => get_class($exception),
            'message' => mb_substr($this->redactInlineSecrets($exception->getMessage()), 0, 1000),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => mb_substr($this->redactInlineSecrets($exception->getTraceAsString()), 0, 3000),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function sanitizeContext(array $context, int $depth = 0): array
    {
        if ($depth > 3) {
            return ['_truncated' => true];
        }

        $clean = [];
        $count = 0;

        foreach ($context as $key => $value) {
            if ($key === 'exception' && $value instanceof Throwable) {
                continue;
            }

            if (++$count > 20) {
                $clean['_more'] = true;
                break;
            }

            $keyStr = (string) $key;
            if ($this->isSensitiveKey($keyStr)) {
                $clean[$keyStr] = '[REDACTED]';
                continue;
            }

            if (is_null($value) || is_bool($value) || is_int($value) || is_float($value)) {
                $clean[$keyStr] = $value;
            } elseif (is_string($value)) {
                $clean[$keyStr] = mb_substr($this->redactInlineSecrets($value), 0, 500);
            } elseif (is_array($value)) {
                $clean[$keyStr] = $this->sanitizeContext($value, $depth + 1);
            } elseif ($value instanceof Throwable) {
                $clean[$keyStr] = get_class($value) . ': ' . mb_substr($value->getMessage(), 0, 300);
            } elseif (is_object($value)) {
                $clean[$keyStr] = method_exists($value, '__toString')
                    ? mb_substr((string) $value, 0, 300)
                    : get_class($value);
            }
        }

        return $clean;
    }

    protected function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::SENSITIVE_KEYS as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return false;
    }

    protected function redactInlineSecrets(string $value): string
    {
        // Redact common API key patterns (Google AIza.../AQ...., OpenAI sk-..., Bearer tokens)
        $value = preg_replace('/AIza[0-9A-Za-z\-_]{16,}/', '[REDACTED_API_KEY]', $value) ?? $value;
        $value = preg_replace('/\bAQ\.[0-9A-Za-z\-_]{16,}/', '[REDACTED_API_KEY]', $value) ?? $value;
        $value = preg_replace('/sk-[0-9A-Za-z\-_]{16,}/', '[REDACTED_API_KEY]', $value) ?? $value;
        $value = preg_replace('/Bearer\s+[A-Za-z0-9._\-]{16,}/i', 'Bearer [REDACTED]', $value) ?? $value;

        return $value;
    }

    /**
     * @return array<string, string>
     */
    protected function extractRequestMeta(): array
    {
        if (App::runningInConsole()) {
            return ['source' => 'console'];
        }

        try {
            $req = request();
            if (!$req) {
                return [];
            }

            return array_filter([
                'method' => $req->method(),
                'path' => '/' . ltrim($req->path(), '/'),
                'ip' => $req->ip(),
            ]);
        } catch (Throwable) {
            return [];
        }
    }
}
