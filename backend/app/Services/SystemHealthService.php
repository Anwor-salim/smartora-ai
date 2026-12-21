<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\LogFixTicket;
use App\Models\Message;
use App\Models\SystemNotification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class SystemHealthService
{
    public function __construct(
        protected WahaWhatsAppService $waha,
        protected LogFixBridgeService $fixerBridge,
        protected SystemLogService $logService,
    ) {}

    /**
     * Collect live health status across all core Smartora services.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $db = $this->checkDatabase();
        $waha = $this->checkWaha();
        $n8n = $this->checkN8n();
        $gemini = $this->checkGeminiKey();
        $fixer = $this->fixerBridge->health();
        $storage = $this->checkStorageAndDisk();
        $scheduler = $this->checkSchedulerHeartbeat();
        $logsSummary = $this->logService->summary(5);

        $coreOk = $db['online'] && $waha['online'] && $gemini['online'];
        $hasWarnings = !$n8n['online']
            || !($fixer['online'] ?? false)
            || ($waha['counts']['failed'] ?? 0) > 0
            || ($storage['disk_used_percent'] ?? 0) >= 85
            || ($logsSummary['errors_count'] ?? 0) > 0;

        $overallStatus = !$coreOk ? 'degraded' : ($hasWarnings ? 'warning' : 'healthy');

        return [
            'overall_status' => $overallStatus,
            'checked_at' => Carbon::now()->format('Y-m-d H:i:s'),
            'services' => [
                'database' => $db,
                'gemini' => $gemini,
                'waha' => $waha,
                'n8n' => $n8n,
                'fixer_bridge' => $fixer,
                'scheduler' => $scheduler,
            ],
            'storage' => $storage,
            'logs' => [
                'channel' => config('logging.default'),
                'daily_days' => (int) config('logging.channels.daily.max_files', 14),
                'current_file' => $logsSummary['file'] ?? 'laravel.log',
                'errors_count' => $logsSummary['errors_count'] ?? 0,
                'warnings_count' => $logsSummary['warnings_count'] ?? 0,
                'total_entries' => $logsSummary['total_entries'] ?? 0,
            ],
            'runtime' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'app_env' => (string) config('app.env'),
                'app_debug' => (bool) config('app.debug'),
                'timezone' => (string) config('app.timezone'),
                'queue_connection' => (string) config('queue.default'),
                'cache_store' => (string) config('cache.default'),
            ],
        ];
    }

    /**
     * Live generation probe against Gemini API (called on explicit admin button click).
     *
     * @return array<string, mixed>
     */
    public function testGeminiGeneration(): array
    {
        $apiKey = $this->resolveGeminiKey();
        if ($apiKey === '') {
            return [
                'ok' => false,
                'status' => 'missing',
                'message' => 'مفتاح GEMINI_API_KEY غير مضبوط في بيئة الخادم.',
            ];
        }

        $models = [
            'models/gemini-flash-lite-latest',
            'models/gemini-3.5-flash-lite',
            'models/gemini-flash-latest',
        ];

        $lastStatus = null;
        $lastError = '';

        foreach ($models as $model) {
            $started = microtime(true);
            try {
                $resp = Http::timeout(12)
                    ->acceptJson()
                    ->post("https://generativelanguage.googleapis.com/v1beta/{$model}:generateContent?key={$apiKey}", [
                        'contents' => [
                            ['role' => 'user', 'parts' => [['text' => 'Reply with only OK']]],
                        ],
                        'generationConfig' => [
                            'temperature' => 0,
                            'maxOutputTokens' => 16,
                        ],
                    ]);

                $latencyMs = (int) round((microtime(true) - $started) * 1000);
                $lastStatus = $resp->status();

                if ($resp->successful()) {
                    $replyText = trim((string) data_get($resp->json(), 'candidates.0.content.parts.0.text', 'OK'));

                    return [
                        'ok' => true,
                        'status' => 'ok',
                        'http_status' => $resp->status(),
                        'model' => $model,
                        'latency_ms' => $latencyMs,
                        'reply' => mb_substr($replyText, 0, 80),
                        'message' => "الاتصال وتوليد الرد من Gemini يعمل بنجاح ({$latencyMs} ms)",
                    ];
                }

                $errMsg = (string) (data_get($resp->json(), 'error.message') ?? $resp->body());
                $lastError = mb_substr($errMsg, 0, 300);

                if (in_array($resp->status(), [401, 403], true)) {
                    return [
                        'ok' => false,
                        'status' => 'invalid_key',
                        'http_status' => $resp->status(),
                        'model' => $model,
                        'latency_ms' => $latencyMs,
                        'message' => 'مفتاح Gemini غير صالح أو ملغي (HTTP ' . $resp->status() . '): ' . $lastError,
                    ];
                }

                if ($resp->status() === 429) {
                    return [
                        'ok' => false,
                        'status' => 'quota_exceeded',
                        'http_status' => 429,
                        'model' => $model,
                        'latency_ms' => $latencyMs,
                        'message' => 'انتهى رصيد أو حد الطلبات اليومي لـ Gemini (HTTP 429): ' . $lastError,
                    ];
                }
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        return [
            'ok' => false,
            'status' => 'error',
            'http_status' => $lastStatus,
            'message' => 'فشل اختبار Gemini: ' . ($lastError ?: 'خطأ غير معروف'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function checkDatabase(): array
    {
        $started = microtime(true);
        $driver = (string) config('database.default');
        $dbPath = (string) config("database.connections.{$driver}.database", '');

        try {
            DB::select('SELECT 1');
            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            $sizeBytes = ($driver === 'sqlite' && $dbPath !== '' && $dbPath !== ':memory:' && is_file($dbPath))
                ? (int) (filesize($dbPath) ?: 0)
                : null;

            $journalMode = null;
            if ($driver === 'sqlite') {
                try {
                    $row = DB::selectOne('PRAGMA journal_mode');
                    $journalMode = is_object($row) ? strtoupper((string) ($row->journal_mode ?? '')) : null;
                } catch (Throwable) {
                    $journalMode = null;
                }
            }

            $pendingJobs = 0;
            $failedJobs = 0;
            try {
                $pendingJobs = (int) DB::table('jobs')->count();
                $failedJobs = (int) DB::table('failed_jobs')->count();
            } catch (Throwable) {
                // tables may not exist in minimal setups
            }

            return [
                'online' => true,
                'driver' => $driver,
                'journal_mode' => $journalMode,
                'latency_ms' => $latencyMs,
                'size_bytes' => $sizeBytes,
                'size_formatted' => $sizeBytes !== null ? $this->formatBytes($sizeBytes) : null,
                'queue' => [
                    'connection' => (string) config('queue.default'),
                    'pending_jobs' => $pendingJobs,
                    'failed_jobs' => $failedJobs,
                ],
                'tables' => [
                    'companies' => Company::count(),
                    'users' => User::count(),
                    'conversations' => Conversation::count(),
                    'messages' => Message::count(),
                    'appointments' => Appointment::count(),
                    'notifications' => SystemNotification::count(),
                    'fix_tickets' => LogFixTicket::count(),
                ],
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'online' => false,
                'driver' => $driver,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'size_bytes' => null,
                'size_formatted' => null,
                'tables' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Non-billable key validity check against Gemini models list endpoint.
     *
     * @return array<string, mixed>
     */
    protected function checkGeminiKey(): array
    {
        $apiKey = $this->resolveGeminiKey();
        if ($apiKey === '') {
            return [
                'configured' => false,
                'online' => false,
                'status' => 'missing',
                'masked_key' => null,
                'latency_ms' => null,
                'message' => 'مفتاح GEMINI_API_KEY غير مضبوط',
            ];
        }

        $masked = substr($apiKey, 0, 6) . '••••••' . substr($apiKey, -4);
        $started = microtime(true);

        try {
            $resp = Http::timeout(5)
                ->acceptJson()
                ->get("https://generativelanguage.googleapis.com/v1beta/models?pageSize=1&key={$apiKey}");

            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            if ($resp->successful()) {
                return [
                    'configured' => true,
                    'online' => true,
                    'status' => 'valid',
                    'http_status' => $resp->status(),
                    'masked_key' => $masked,
                    'latency_ms' => $latencyMs,
                    'message' => 'مفتاح Gemini صالح ومتصل',
                ];
            }

            $code = $resp->status();
            $status = $code === 429 ? 'quota_exceeded' : (in_array($code, [400, 401, 403], true) ? 'invalid_key' : 'error');
            $errMsg = (string) (data_get($resp->json(), 'error.message') ?? "HTTP {$code}");

            return [
                'configured' => true,
                'online' => false,
                'status' => $status,
                'http_status' => $code,
                'masked_key' => $masked,
                'latency_ms' => $latencyMs,
                'message' => mb_substr($errMsg, 0, 220),
            ];
        } catch (Throwable $e) {
            return [
                'configured' => true,
                'online' => false,
                'status' => 'unreachable',
                'http_status' => null,
                'masked_key' => $masked,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'message' => 'تعذر الوصول إلى خادم Gemini: ' . mb_substr($e->getMessage(), 0, 160),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function checkWaha(): array
    {
        $probe = $this->waha->healthProbe();

        $companiesBySession = [];
        $companiesById = [];
        foreach (Company::select('id', 'name', 'whatsapp_session_name', 'whatsapp_number')->get() as $c) {
            $companiesById[$c->id] = $c;
            if (!empty($c->whatsapp_session_name)) {
                $companiesBySession[$c->whatsapp_session_name] = $c;
            }
        }

        $counts = [
            'total' => 0,
            'working' => 0,
            'failed' => 0,
            'stopped' => 0,
            'scan_qr' => 0,
            'other' => 0,
        ];

        $formattedSessions = [];

        foreach ($probe['sessions'] as $raw) {
            if (!is_array($raw)) {
                continue;
            }

            $name = (string) ($raw['name'] ?? '');
            $status = strtoupper((string) ($raw['status'] ?? 'UNKNOWN'));
            $counts['total']++;

            match ($status) {
                'WORKING' => $counts['working']++,
                'FAILED' => $counts['failed']++,
                'STOPPED' => $counts['stopped']++,
                'SCAN_QR_CODE' => $counts['scan_qr']++,
                default => $counts['other']++,
            };

            $meId = (string) data_get($raw, 'me.id', '');
            $phone = $meId !== '' ? preg_replace('/\D/', '', explode('@', $meId)[0]) : null;
            $pushName = data_get($raw, 'me.pushName');

            $matchedCompany = $companiesBySession[$name] ?? null;
            if (!$matchedCompany && preg_match('/^company_(\d+)$/', $name, $m) === 1) {
                $matchedCompany = $companiesById[(int) $m[1]] ?? null;
            }

            $formattedSessions[] = [
                'name' => $name,
                'status' => $status,
                'phone' => $phone ?: null,
                'push_name' => is_string($pushName) && $pushName !== '' ? $pushName : null,
                'company_id' => $matchedCompany?->id,
                'company_name' => $matchedCompany?->name,
            ];
        }

        // Sort WORKING first, then SCAN_QR_CODE, then FAILED/STOPPED
        usort($formattedSessions, function (array $a, array $b): int {
            $rank = fn (string $s) => match ($s) {
                'WORKING' => 0,
                'SCAN_QR_CODE' => 1,
                'STARTING' => 2,
                'FAILED' => 3,
                default => 4,
            };

            $diff = $rank($a['status']) <=> $rank($b['status']);

            return $diff !== 0 ? $diff : strcmp($a['name'], $b['name']);
        });

        return [
            'online' => (bool) $probe['online'],
            'latency_ms' => $probe['latency_ms'],
            'error' => $probe['error'],
            'counts' => $counts,
            'sessions' => $formattedSessions,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function checkN8n(): array
    {
        $url = rtrim((string) env('N8N_HEALTH_URL', 'http://smartora-n8n:5678/healthz'), '/');
        $started = microtime(true);

        try {
            $resp = Http::timeout(3)->get($url);
            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            return [
                'online' => $resp->successful(),
                'http_status' => $resp->status(),
                'latency_ms' => $latencyMs,
                'message' => $resp->successful() ? 'محرك الأتمتة n8n يعمل بشكل طبيعي' : "استجابة HTTP {$resp->status()}",
            ];
        } catch (Throwable $e) {
            return [
                'online' => false,
                'http_status' => null,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'message' => 'تعذر الاتصال بـ n8n: ' . mb_substr($e->getMessage(), 0, 140),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function checkSchedulerHeartbeat(): array
    {
        $path = storage_path('logs/scheduler.log');
        if (!is_file($path)) {
            return [
                'online' => false,
                'last_tick_at' => null,
                'last_tick_human' => null,
                'message' => 'ملف نبض المجدول (scheduler.log) غير موجود بعد',
            ];
        }

        $mtime = (int) (filemtime($path) ?: 0);
        $last = $mtime > 0 ? Carbon::createFromTimestamp($mtime) : null;
        $isFresh = $last !== null && $last->greaterThanOrEqualTo(Carbon::now()->subMinutes(5));

        return [
            'online' => $isFresh,
            'last_tick_at' => $last?->format('Y-m-d H:i:s'),
            'last_tick_human' => $last?->diffForHumans(),
            'message' => $isFresh ? 'المهام المجدولة تعمل بانتظام' : 'آخر نشاط للمجدول أقدم من 5 دقائق',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function checkStorageAndDisk(): array
    {
        $storagePath = storage_path();
        $totalDisk = @disk_total_space($storagePath) ?: 0;
        $freeDisk = @disk_free_space($storagePath) ?: 0;
        $usedDisk = max(0, $totalDisk - $freeDisk);
        $usedPercent = $totalDisk > 0 ? (int) round(($usedDisk / $totalDisk) * 100) : 0;

        $logFiles = $this->logService->listFiles();
        $logsTotalBytes = array_sum(array_map(fn (array $f) => (int) ($f['size_bytes'] ?? 0), $logFiles));

        return [
            'disk_total_bytes' => (int) $totalDisk,
            'disk_free_bytes' => (int) $freeDisk,
            'disk_used_bytes' => (int) $usedDisk,
            'disk_total_formatted' => $this->formatBytes((int) $totalDisk),
            'disk_free_formatted' => $this->formatBytes((int) $freeDisk),
            'disk_used_formatted' => $this->formatBytes((int) $usedDisk),
            'disk_used_percent' => $usedPercent,
            'logs_files_count' => count($logFiles),
            'logs_total_bytes' => $logsTotalBytes,
            'logs_total_formatted' => $this->formatBytes($logsTotalBytes),
        ];
    }

    protected function resolveGeminiKey(): string
    {
        $key = env('GEMINI_API_KEY');
        if (is_string($key) && trim($key) !== '') {
            return trim($key);
        }

        $envVal = getenv('GEMINI_API_KEY');

        return is_string($envVal) ? trim($envVal) : '';
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        if ($bytes < 1073741824) {
            return round($bytes / 1048576, 2) . ' MB';
        }

        return round($bytes / 1073741824, 2) . ' GB';
    }
}
