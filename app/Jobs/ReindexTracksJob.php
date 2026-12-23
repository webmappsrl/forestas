<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\EcTrack;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Reindicizza un gruppo di percorsi (oc:9228).
 *
 * Non usa `ReindexEcTrackSearchableJob` del package perché quello è `ShouldBeUnique` fino alla fine:
 * una modifica arrivata mentre il job gira verrebbe scartata, e la ricerca resterebbe al nome vecchio.
 * Questo non è unico: due job sullo stesso percorso fanno solo un reindex in più.
 */
class ReindexTracksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /** @param  list<int>  $trackIds */
    public function __construct(public array $trackIds)
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        EcTrack::query()->whereIn('id', $this->trackIds)->get()->searchable();
    }
}
