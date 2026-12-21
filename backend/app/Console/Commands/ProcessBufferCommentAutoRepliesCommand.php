<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\AiChatService;
use App\Services\BufferPublishingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessBufferCommentAutoRepliesCommand extends Command
{
    protected $signature = 'smartora:buffer-auto-reply-comments {--company_id= : Run only for a specific company ID}';

    protected $description = 'Poll unreplied Buffer social comments and auto-reply via SmartOra AiChatService';

    public function handle(BufferPublishingService $buffer, AiChatService $ai): int
    {
        $query = Company::where('status', 'active');
        if ($cid = $this->option('company_id')) {
            $query->where('id', (int) $cid);
        }

        $companies = $query->get();
        $totalReplied = 0;

        foreach ($companies as $company) {
            $cfg = is_array($company->settings['buffer'] ?? null) ? $company->settings['buffer'] : [];
            if (empty($cfg['api_key_encrypted']) || empty($cfg['auto_reply_comments'])) {
                continue;
            }

            try {
                $res = $buffer->processAutoReplyComments($company, $ai);
                $totalReplied += (int) ($res['replied'] ?? 0);

                if (($res['replied'] ?? 0) > 0 || ($res['failed'] ?? 0) > 0) {
                    $this->info("Company #{$company->id} ({$company->name}): replied={$res['replied']}, skipped={$res['skipped']}, failed={$res['failed']}");
                }
            } catch (Throwable $e) {
                Log::warning("Buffer auto-reply command error for company {$company->id}: " . $e->getMessage());
            }
        }

        $this->line("Buffer comment auto-reply cycle complete (total replied: {$totalReplied}).");

        return self::SUCCESS;
    }
}
