<?php

namespace App\Jobs;

use App\Models\SocialPost;
use App\Services\BufferPublishingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PublishBufferPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function __construct(public int $socialPostId) {}

    public function handle(BufferPublishingService $buffer): void
    {
        $post = SocialPost::with('company')->find($this->socialPostId);
        if (!$post || !$post->company) {
            return;
        }

        if (in_array($post->status, [SocialPost::STATUS_PUBLISHED, SocialPost::STATUS_QUEUED, SocialPost::STATUS_SCHEDULED, SocialPost::STATUS_DRAFT], true)) {
            return;
        }

        $buffer->publishPost($post->company, $post);
    }
}
