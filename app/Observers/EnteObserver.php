<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\EcTrack;
use App\Models\Ente;
use App\Support\EnteSearchPublisher;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\EcPoi;

/**
 * Aggiorna la ricerca di percorsi e POI quando un ente cambia nome o si cancella (oc:9228).
 *
 * `deleted` e non `deleting`: fuori da una transazione i job partirebbero prima della cancellazione. I
 * collegamenti si leggono anche dopo, perché `enteables` non ha una foreign key che li tolga.
 */
class EnteObserver
{
    public function updated(Ente $ente): void
    {
        if ($ente->wasChanged('name')) {
            $this->refresh($ente);
        }
    }

    public function deleted(Ente $ente): void
    {
        $this->refresh($ente);
    }

    private function refresh(Ente $ente): void
    {
        $links = DB::table('enteables')->where('ente_id', $ente->id)->get(['enteable_type', 'enteable_id', 'ruolo']);

        EnteSearchPublisher::publish(
            $this->contentIds($links->where('enteable_type', EcTrack::class)->where('ruolo', Ente::MANAGER_ROLE)->pluck('enteable_id')->all()),
            $this->contentIds($links->where('enteable_type', EcPoi::class)->pluck('enteable_id')->all()),
        );
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function contentIds(array $ids): array
    {
        return array_values(array_unique(array_map(intval(...), $ids)));
    }
}
