<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\AutomationService;
use Illuminate\Console\Command;

class SendAutomatedRemindersCommand extends Command
{
    protected $signature = 'smartora:send-reminders {--company= : Optional specific company ID}';

    protected $description = 'Send due 24h/2h appointment reminders and abandoned booking/order follow-ups';

    public function handle(AutomationService $automationService): int
    {
        $companyId = $this->option('company');
        $target = $companyId ? Company::find((int) $companyId) : null;

        $counts = $automationService->processDueReminders($target);

        $this->info(sprintf(
            'Reminders processed: 24h=%d, 2h=%d, abandoned=%d',
            $counts['reminders_24h'],
            $counts['reminders_2h'],
            $counts['abandoned_followups']
        ));

        return self::SUCCESS;
    }
}
