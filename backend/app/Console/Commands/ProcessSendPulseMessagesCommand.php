<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\AiChatService;
use App\Services\SendPulseInstagramService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessSendPulseMessagesCommand extends Command
{
    protected $signature = 'smartora:sendpulse-poll-messages
        {--once : Run a single polling pass and exit}
        {--daemon : Run continuously until --max-time is reached (for container background worker)}
        {--duration=57 : Total seconds to keep polling in non-daemon scheduled mode}
        {--interval=2 : Seconds between polling passes (minimum 1)}
        {--max-time=1800 : Maximum runtime in seconds when running in --daemon mode}
        {--company_id= : Restrict to a specific company ID}';

    protected $description = 'Poll SendPulse Instagram & Messenger DMs via FREE REST API and auto-reply with SmartOra AI (~2-4s latency, no paid Webhooks needed)';

    private const LOCK_KEY = 'sendpulse_dm_poller_owner';
    private const LOCK_TTL_SECONDS = 20;

    public function handle(SendPulseInstagramService $sendPulse, AiChatService $ai): int
    {
        $once = (bool) $this->option('once');
        $daemon = (bool) $this->option('daemon');
        $companyIdFilter = $this->option('company_id') ? (int) $this->option('company_id') : null;
        $interval = max(1, (int) $this->option('interval'));
        $duration = max(5, (int) $this->option('duration'));
        $maxTime = max(60, (int) $this->option('max-time'));

        $useLock = !$once && $companyIdFilter === null;
        $instanceId = bin2hex(random_bytes(8));

        if ($useLock && !Cache::add(self::LOCK_KEY, $instanceId, self::LOCK_TTL_SECONDS)) {
            $this->line('Another SendPulse DM poller instance is already active; exiting.');

            return self::SUCCESS;
        }

        $startedAt = microtime(true);
        $deadline = $once
            ? $startedAt
            : $startedAt + ($daemon ? $maxTime : $duration);

        $totalReplied = 0;
        $passes = 0;

        try {
            do {
                $passStart = microtime(true);
                $passes++;

                if ($useLock) {
                    Cache::put(self::LOCK_KEY, $instanceId, self::LOCK_TTL_SECONDS);
                }

                $passReplied = $this->runSinglePass($sendPulse, $ai, $companyIdFilter);
                $totalReplied += $passReplied;

                if ($once) {
                    break;
                }

                $now = microtime(true);
                if ($now >= $deadline) {
                    break;
                }

                // When a customer just received a reply, check back faster (1s) for snappy back-and-forth chat
                $targetInterval = $passReplied > 0 ? min($interval, 1) : $interval;
                $elapsed = $now - $passStart;
                $sleepSeconds = min($targetInterval - $elapsed, $deadline - $now);

                if ($sleepSeconds > 0.05) {
                    usleep((int) round($sleepSeconds * 1_000_000));
                }
            } while (microtime(true) < $deadline);
        } finally {
            if ($useLock && Cache::get(self::LOCK_KEY) === $instanceId) {
                Cache::forget(self::LOCK_KEY);
            }
        }

        $this->line("SendPulse DM polling cycle complete (passes={$passes}, replied={$totalReplied}).");

        return self::SUCCESS;
    }

    protected function runSinglePass(
        SendPulseInstagramService $sendPulse,
        AiChatService $ai,
        ?int $companyIdFilter = null
    ): int {
        $passReplied = 0;

        $query = Company::where('status', 'active');
        if ($companyIdFilter !== null) {
            $query->where('id', $companyIdFilter);
        }

        foreach ($query->get() as $company) {
            foreach (['instagram', 'messenger'] as $channel) {
                $key = $sendPulse->settingsKeyForChannel($channel);
                $cfg = is_array($company->settings[$key] ?? null) ? $company->settings[$key] : [];
                if (empty($cfg['enabled']) || empty($cfg['bot_id']) || !($cfg['auto_reply_dm'] ?? true)) {
                    continue;
                }

                try {
                    $res = $sendPulse->pollAndAutoReply($company, $ai, $channel);
                    $replied = (int) ($res['replied'] ?? 0);
                    $passReplied += $replied;
                    if ($replied > 0) {
                        $this->info('[' . now()->format('H:i:s') . "] Company #{$company->id} ({$channel}): replied={$replied}");
                    }
                } catch (Throwable $e) {
                    Log::warning("SendPulse poll command error for company {$company->id} ({$channel}): " . $e->getMessage());
                }
            }
        }

        return $passReplied;
    }
}
