<?php

namespace App\Jobs;

use App\Http\Controllers\Api\WebhookController;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessInboundWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of attempts before marking as failed.
     */
    public int $tries = 3;

    /**
     * Maximum seconds a single job attempt may run.
     */
    public int $timeout = 90;

    /**
     * Seconds to wait before retrying a failed attempt.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $channel,
        public array $payload,
        public ?string $company = null,
    ) {}

    public function handle(WebhookController $controller): void
    {
        $request = Request::create('/api/webhook/' . $this->channel, 'POST', $this->payload);
        $request->attributes->set('_from_queue', true);

        match ($this->channel) {
            'waha' => $controller->waha($request),
            'meta_whatsapp' => $controller->handleMetaWebhook($request, $this->company),
            'instagram' => $controller->handleInstagramWebhook($request, $this->company),
            'messenger' => $controller->handleMessengerWebhook($request, $this->company),
            default => Log::warning("ProcessInboundWebhookJob received unknown channel: {$this->channel}"),
        };
    }
}
