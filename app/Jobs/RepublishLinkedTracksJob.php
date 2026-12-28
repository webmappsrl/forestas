<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\TrackPublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Ripubblica le tracce di cui sono cambiati i POI o i sentieri correlati (oc:9231). */
class RepublishLinkedTracksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /** @param  list<int>  $trackIds */
    public function __construct(public array $trackIds) {}

    public function handle(): void
    {
        $failures = TrackPublisher::republishLinks($this->trackIds);

        if ($failures !== []) {
            throw new RuntimeException(implode('; ', $failures));
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Collegamenti cambiati, ma le tracce non sono state ripubblicate', [
            'track_ids' => $this->trackIds,
            'error' => $exception?->getMessage(),
        ]);
    }
}
