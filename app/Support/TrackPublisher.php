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

    /**
     * Ripubblica le tracce di cui sono cambiati i POI o i sentieri correlati (oc:9231): il file del
     * dettaglio e la ricerca. Le tile non si rigenerano, perché non portano i collegamenti.
     * `updated_at` si scrive a mano come in `InclusivityActivitiesService::publish()`: app ed export
     * lo usano per scegliere cosa riscaricare, e il PDF per sapere se è da rigenerare.
     *
     * @param  list<int>  $trackIds
     * @return list<string> gli errori; vuoto se è andato tutto bene
     */
    public static function republishLinks(array $trackIds): array
    {
        if ($trackIds === []) {
            return [];
        }

        DB::table('ec_tracks')->whereIn('id', $trackIds)->update(['updated_at' => now()]);
        $failures = [];

        foreach (EcTrack::query()->whereIn('id', $trackIds)->lazyById(100) as $track) {
            try {
                UniqueUpdateEcTrackAwsJob::dispatch($track);
                $track->searchable();
            } catch (Throwable $e) {
                $failures[] = "traccia {$track->id}: {$e->getMessage()}";
            }
        }

        return $failures;
    }
}
