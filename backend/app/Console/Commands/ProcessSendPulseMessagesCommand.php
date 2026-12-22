<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\AiChatService;
use App\Services\SendPulseInstagramService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessSendPulseMessagesCommand extends Command
{
    protected $signature = 'smartora:sendpulse-poll-messages {--once : Run a single polling pass and exit} {--company_id= : Restrict to a specific company ID}';

    protected $description = 'Poll SendPulse Instagram & Messenger DMs via FREE REST API and auto-reply with SmartOra AI (~10s latency, no paid Webhooks needed)';

    public function handle(SendPulseInstagramService $sendPulse, AiChatService $ai): int
    {
        $once = (bool) $this->option('once');
        $passes = $once ? 1 : 4;
        $totalReplied = 0;

        for ($pass = 1; $pass <= $passes; $pass++) {
            $query = Company::where('status', 'active');
            if ($cid = $this->option('company_id')) {
                $query->where('id', (int) $cid);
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
                        $totalReplied += $replied;
                        if ($replied > 0) {
                            $this->info("Company #{$company->id} ({$channel}): replied={$replied}");
                        }
                    } catch (Throwable $e) {
                        Log::warning("SendPulse poll command error for company {$company->id} ({$channel}): " . $e->getMessage());
                    }
                }
            }

            if ($pass < $passes) {
                sleep(12);
            }
        }

        $this->line("SendPulse DM polling cycle complete (replied={$totalReplied}).");

        return self::SUCCESS;
    }
}
