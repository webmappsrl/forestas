<?php

declare(strict_types=1);

namespace App\Support;

use App\Jobs\ReindexTracksJob;
use App\Jobs\UniqueBuildAppPoisGeojsonJob;
use App\Models\EcTrack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use Wm\WmPackage\Models\EcPoi;

/**
 * Porta nella ricerca una modifica agli enti (oc:9228): reindex dei percorsi e riscrittura di
 * `pois.geojson`, dove i POI hanno i gestori dei percorsi a cui sono associati.
 *
 * Accoda soltanto, e dopo il commit: i job rileggono dal database. Un errore finisce nel log, perché
 * il salvataggio in Nova non deve fallire se la coda non risponde.
 */
final class EnteSearchPublisher
{
    /** Un ente può gestire centinaia di percorsi: a gruppi, un errore ne ferma pochi. */
    private const TRACKS_PER_JOB = 50;

    /**
     * @param  list<int>  $trackIds
     * @param  list<int>  $poiIds
     */
    public static function publish(array $trackIds, array $poiIds = []): void
    {
        if ($trackIds === [] && $poiIds === []) {
            return;
        }

        DB::afterCommit(function () use ($trackIds, $poiIds): void {
            try {
                foreach (array_chunk($trackIds, self::TRACKS_PER_JOB) as $chunk) {
                    ReindexTracksJob::dispatch($chunk);
                }
                foreach (self::appIds($trackIds, $poiIds) as $appId) {
                    UniqueBuildAppPoisGeojsonJob::dispatch($appId);
                }
            } catch (Throwable $e) {
                Log::error('Un ente è cambiato, ma la ricerca di percorsi e POI non è stata aggiornata', [
                    'track_ids' => $trackIds,
                    'poi_ids' => $poiIds,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * Le app dei cui `pois.geojson` fanno parte i POI toccati.
     *
     * @param  list<int>  $trackIds
     * @param  list<int>  $poiIds
     * @return list<int>
     */
    private static function appIds(array $trackIds, array $poiIds): array
    {
        return EcTrack::query()->whereIn('id', $trackIds)->distinct()->pluck('app_id')
            ->merge(EcPoi::query()->whereIn('id', $poiIds)->distinct()->pluck('app_id'))
            ->filter()
            ->map(fn (mixed $appId): int => (int) $appId)
            ->unique()
            ->values()
            ->all();
    }
}
