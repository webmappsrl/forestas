<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\ProximityLinksService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ricalcola i collegamenti per vicinanza di un POI o di una traccia appena salvati (oc:9231).
 *
 * Porta l'id e non il modello: un elemento cancellato prima che il job parta non è un errore, il
 * calcolo non trova niente e finisce. Le tracce da ripubblicare vanno in un job a parte: se la
 * pubblicazione fallisse qui dentro, al nuovo tentativo quelle collegate prima non si troverebbero più.
 */
class RelinkProximityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /** @param  'poi'|'track'  $kind */
    public function __construct(public string $kind, public int $id) {}

    public static function forPoi(int $id): self
    {
        return new self('poi', $id);
    }

    public static function forTrack(int $id): self
    {
        return new self('track', $id);
    }

    public function handle(): void
    {
        $links = app(ProximityLinksService::class);
        $change = $this->kind === 'poi' ? $links->relinkPoi($this->id) : $links->relinkTrack($this->id);

        if ($change->trackIds !== []) {
            RepublishLinkedTracksJob::dispatch($change->trackIds);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Collegamenti per vicinanza non ricalcolati: si rifanno con forestas:relink-proximity', [
            'kind' => $this->kind,
            'id' => $this->id,
            'error' => $exception?->getMessage(),
        ]);
    }
}
