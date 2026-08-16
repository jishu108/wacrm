<?php

namespace App\Jobs;

use App\Models\Broadcast;
use App\Services\WhatsApp\BroadcastService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Stancl\Tenancy\Database\TenantScope;

class BroadcastResumeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /**
     * @param  array<int, string>  $statuses
     */
    public function __construct(
        public readonly string $broadcastId,
        public readonly array $statuses,
    ) {}

    public function handle(BroadcastService $service): void
    {
        $broadcast = Broadcast::query()->withoutGlobalScope(TenantScope::class)->find($this->broadcastId);

        if ($broadcast === null) {
            return;
        }

        $service->resume($broadcast, $this->statuses);
    }
}
