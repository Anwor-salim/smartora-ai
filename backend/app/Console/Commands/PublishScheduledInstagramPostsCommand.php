<?php

namespace App\Console\Commands;

use App\Services\InstagramPublishingService;
use Illuminate\Console\Command;

class PublishScheduledInstagramPostsCommand extends Command
{
    protected $signature = 'smartora:publish-instagram-posts';
    protected $description = 'Publish scheduled Instagram posts and stories via official Meta Graph API';

    public function handle(InstagramPublishingService $publisher): int
    {
        $stats = $publisher->processDueScheduledPosts();
        $this->info("Instagram scheduled posts processed={$stats['processed']} published={$stats['published']} failed={$stats['failed']}");

        return self::SUCCESS;
    }
}
