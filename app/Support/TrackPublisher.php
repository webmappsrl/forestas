<?php

declare(strict_types=1);

namespace App\Support;

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\EcTrack;
use App\Services\InclusivityActivitiesService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Porta a ricerca, dettaglio e mappa le tracce di cui sono cambiati titolo o `ref` (oc:9160).
 *
 * La pubblicazione è quella di oc:9216, senza il `config.json`, che non porta né titoli né `ref`. In
 * più si riscrive il file delle tracce che hanno quelle cambiate fra i sentieri correlati, perché le
 * card ne copiano titolo e codice. Le schede dei POI si calcolano a ogni richiesta. Il sito mostra
 * tutto dal primo rinnovo della sua copia delle tracce.
 */
final class TrackPublisher
{
    /**
     * @param  list<int>  $trackIds
     * @return list<string> gli errori; vuoto se è andato tutto bene
     */
    public static function publish(array $trackIds): array
    {
        $failures = app(InclusivityActivitiesService::class)->publish($trackIds, withConfig: false);

        $viewerIds = DB::table('ec_track_related_tracks')
            ->whereIn('related_track_id', $trackIds)
            ->whereNotIn('ec_track_id', $trackIds)
            ->distinct()
            ->pluck('ec_track_id');

        foreach (EcTrack::query()->whereIn('id', $viewerIds)->lazyById(100) as $viewer) {
            try {
                UniqueUpdateEcTrackAwsJob::dispatch($viewer);
            } catch (Throwable $e) {
                $failures[] = "traccia {$viewer->id}, che ne mostra una modificata: {$e->getMessage()}";
            }
        }

        return $failures;
    }
}
