<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\InstagramPublishingService;
use Illuminate\Console\Command;

class SyncInstagramInsightsCommand extends Command
{
    protected $signature = 'smartora:sync-instagram-insights {--company=}';
    protected $description = 'Sync Instagram posts, active stories, likes, comments, and insights metrics for connected stores';

    public function handle(InstagramPublishingService $publisher): int
    {
        $companyOpt = $this->option('company');
        $companies = Company::where('instagram_status', 'connected')
            ->whereNotNull('instagram_account_id')
            ->whereNotNull('instagram_access_token')
            ->when($companyOpt, fn ($q) => $q->where('id', (int) $companyOpt))
            ->get();

        $totalSynced = 0;
        foreach ($companies as $company) {
            if (!$company->isSubscriptionActive() || !$company->hasChannel('instagram')) {
                continue;
            }
            $res = $publisher->syncAllMediaAndMetrics($company);
            $totalSynced += (int) ($res['synced'] ?? 0);
        }

        $this->info("Instagram insights sync complete: synced={$totalSynced}");
        return self::SUCCESS;
    }
}
