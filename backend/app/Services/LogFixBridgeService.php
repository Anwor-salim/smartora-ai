<?php

namespace App\Services;

use App\Models\LogFixTicket;
use Illuminate\Support\Facades\Http;
use Throwable;

class LogFixBridgeService
{
    public function bridgeUrl(): string
    {
        return rtrim((string) config('services.fixer_bridge.url', ''), '/');
    }

    public function secret(): string
    {
        return (string) config('services.fixer_bridge.secret', '');
    }

    public function callbackUrl(LogFixTicket $ticket): string
    {
        $base = rtrim((string) config('services.fixer_bridge.callback_base_url', config('app.url', '')), '/');

        return "{$base}/api/internal/fixer/tickets/{$ticket->id}/callback";
    }

    public function isConfigured(): bool
    {
        return $this->bridgeUrl() !== '' && $this->secret() !== '';
    }

    public function signPayload(string $rawBody): string
    {
        return 'sha256=' . hash_hmac('sha256', $rawBody, $this->secret());
    }

    public function verifySignature(string $rawBody, ?string $signature): bool
    {
        $secret = $this->secret();
        if ($secret === '' || !is_string($signature) || $signature === '') {
            return false;
        }

        $expected = $this->signPayload($rawBody);

        return hash_equals($expected, trim($signature));
    }

    /**
     * Check live connectivity to the host Fixer Bridge worker.
     *
     * @return array<string, mixed>
     */
    public function health(): array
    {
        if (!$this->isConfigured()) {
            return [
                'configured' => false,
                'online' => false,
                'message' => 'لم يتم تهيئة رابط أو مفتاح خدمة الوكيل البرمجي (FIXER_BRIDGE_URL / FIXER_BRIDGE_SECRET)',
            ];
        }

        try {
            $resp = Http::timeout(3)
                ->acceptJson()
                ->get($this->bridgeUrl() . '/health');

            if ($resp->successful()) {
                $body = $resp->json();

                return [
                    'configured' => true,
                    'online' => true,
                    'agent' => $body['agent'] ?? 'gemini',
                    'model' => $body['model'] ?? null,
                    'busy' => (bool) ($body['busy'] ?? false),
                    'message' => 'خدمة الوكيل البرمجي متصلة وجاهزة',
                ];
            }

            return [
                'configured' => true,
                'online' => false,
                'message' => 'استجابة غير متوقعة من خدمة الوكيل (HTTP ' . $resp->status() . ')',
            ];
        } catch (Throwable $e) {
            return [
                'configured' => true,
                'online' => false,
                'message' => 'تعذر الاتصال بخدمة الوكيل البرمجي على السيرفر',
            ];
        }
    }

    /**
     * Step 1: Dispatch read-only code analysis for a log ticket.
     *
     * @return array{ok: bool, message: string}
     */
    public function dispatchAnalyze(LogFixTicket $ticket): array
    {
        return $this->postSigned('/analyze', [
            'ticket_id' => $ticket->id,
            'log_file' => $ticket->log_file,
            'log_level' => $ticket->log_level,
            'log_timestamp' => $ticket->log_timestamp,
            'log_message' => $ticket->log_message,
            'log_context' => $ticket->log_context,
            'callback_url' => $this->callbackUrl($ticket),
        ]);
    }

    /**
     * Step 2: Dispatch approved code fix execution for a ticket.
     *
     * @return array{ok: bool, message: string}
     */
    public function dispatchFix(LogFixTicket $ticket): array
    {
        return $this->postSigned('/fix', [
            'ticket_id' => $ticket->id,
            'log_file' => $ticket->log_file,
            'log_level' => $ticket->log_level,
            'log_timestamp' => $ticket->log_timestamp,
            'log_message' => $ticket->log_message,
            'log_context' => $ticket->log_context,
            'analysis_summary' => $ticket->analysis_summary,
            'root_cause' => $ticket->root_cause,
            'proposed_plan' => $ticket->proposed_plan,
            'affected_files' => $ticket->affected_files ?? [],
            'admin_note' => $ticket->admin_note,
            'fix_mode' => $ticket->fix_mode ?: 'pr',
            'callback_url' => $this->callbackUrl($ticket),
        ]);
    }

    /**
     * Step 3: Dispatch PR merge for an approved open Pull Request.
     *
     * @return array{ok: bool, message: string}
     */
    public function dispatchMergePr(LogFixTicket $ticket): array
    {
        return $this->postSigned('/merge-pr', [
            'ticket_id' => $ticket->id,
            'pr_number' => $ticket->pr_number,
            'git_branch' => $ticket->git_branch,
            'callback_url' => $this->callbackUrl($ticket),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, message: string}
     */
    protected function postSigned(string $path, array $payload): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'message' => 'خدمة الوكيل البرمجي غير مهيّأة في إعدادات الخادم (FIXER_BRIDGE_URL / FIXER_BRIDGE_SECRET).',
            ];
        }

        $raw = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($raw === false) {
            return [
                'ok' => false,
                'message' => 'تعذر ترميز بيانات الطلب.',
            ];
        }

        try {
            $resp = Http::timeout(10)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'X-Fixer-Signature' => $this->signPayload($raw),
                ])
                ->withBody($raw, 'application/json')
                ->post($this->bridgeUrl() . $path);

            if ($resp->successful()) {
                return [
                    'ok' => true,
                    'message' => (string) ($resp->json('message') ?? 'تم إرسال الطلب إلى الوكيل البرمجي بنجاح'),
                ];
            }

            return [
                'ok' => false,
                'message' => (string) ($resp->json('message') ?? ('رفضت خدمة الوكيل الطلب (HTTP ' . $resp->status() . ')')),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => 'تعذر الاتصال بخدمة الوكيل البرمجي: ' . $e->getMessage(),
            ];
        }
    }
}
