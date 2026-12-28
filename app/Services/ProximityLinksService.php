<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\ProximityChange;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * I collegamenti per vicinanza di un solo elemento (oc:9231): le tracce di un POI, e i POI e le
 * tracce vicine di una traccia.
 *
 * Regole e raggi sono quelli dell'import (`CalculatePoiTracksChunkJob`, `CalculateNearbyTracksChunkJob`),
 * che li calcola per tutti in una volta sola: qui si riscrivono solo le righe dell'elemento salvato.
 *
 * I ricalcoli si mettono in fila con un lock di Postgres, perché `ec_poi_ec_track` non ha un vincolo
 * di unicità: un POI e una traccia vicini, salvati insieme, scriverebbero due volte la stessa coppia.
 * La geometria si legge dopo aver preso il lock, così chi ha aspettato vede l'ultima posizione.
 * L'import non prende questo lock: il suo codice non si modifica (oc:9182).
 *
 * Il raggio si controlla due volte. ST_DWithin usa l'indice ma, se la linea ha punti ripetuti, può
 * rispondere vero anche a più di un chilometro (PostGIS 3.5.3): decide ST_Distance. L'import ha solo il
 * primo controllo, quindi qualche traccia «vicina» scritta da lui qui viene tolta.
 *
 * Si scrive senza eventi, come l'import: l'observer del pivot aggiungerebbe i POI ai layer delle tracce.
 */
class ProximityLinksService
{
    private const LOCK_KEY = 9231;

    /** @param  bool  $write  falso per sapere cosa cambierebbe senza scrivere */
    public function relinkPoi(int $poiId, bool $write = true): ProximityChange
    {
        return $this->locked($write, function () use ($poiId, $write): ProximityChange {
            $before = $this->distances(DB::table('ec_poi_ec_track')->where('ec_poi_id', $poiId)->pluck('order', 'ec_track_id')->all());
            $rows = $this->poiTrackRows('p.id', $poiId);

            if ($write) {
                $this->replace('ec_poi_id', $poiId, $rows);
            }
            $after = $this->distances(array_column($rows, 'order', 'ec_track_id'));

            return new ProximityChange($this->ids([...array_keys($before), ...array_keys($after)]), $before !== $after);
        });
    }

    /** @param  bool  $write  falso per sapere cosa cambierebbe senza scrivere */
    public function relinkTrack(int $trackId, bool $write = true): ProximityChange
    {
        return $this->locked($write, function () use ($trackId, $write): ProximityChange {
            $poisBefore = $this->distances(DB::table('ec_poi_ec_track')->where('ec_track_id', $trackId)->pluck('order', 'ec_poi_id')->all());
            $rows = $this->poiTrackRows('t.id', $trackId);
            $poisAfter = $this->distances(array_column($rows, 'order', 'ec_poi_id'));

            $tracksBefore = $this->relatedTrackIds($trackId);
            $tracksAfter = $this->nearbyTrackIds($trackId);

            if ($write) {
                $this->replace('ec_track_id', $trackId, $rows);
                $this->replaceRelatedTracks($trackId, $tracksAfter);
            }

            return new ProximityChange(
                $this->ids([$trackId, ...$tracksBefore, ...$tracksAfter]),
                $poisBefore !== $poisAfter || $tracksBefore !== $tracksAfter
            );
        });
    }

    /**
     * @param  Closure(): ProximityChange  $work
     */
    private function locked(bool $write, Closure $work): ProximityChange
    {
        if (! $write) {
            return $work();
        }

        return DB::transaction(function () use ($work): ProximityChange {
            DB::select('SELECT pg_advisory_xact_lock(?)', [self::LOCK_KEY]);

            return $work();
        });
    }

    /**
     * Le righe di `ec_poi_ec_track` di un POI (`p.id`) o di una traccia (`t.id`). Distanze in metri.
     *
     * @param  'p.id'|'t.id'  $column
     * @return list<array{ec_poi_id: int, ec_track_id: int, order: int}>
     */
    private function poiTrackRows(string $column, int $id): array
    {
        $radius = (float) config('sardegnasentieri.poi_tracks_radius_meters', 1000);

        $rows = DB::select(
            <<<SQL
            SELECT p.id AS ec_poi_id, t.id AS ec_track_id,
                   ST_Distance(t.geometry::geography, p.geometry::geography) AS distance
            FROM ec_pois p
            JOIN ec_tracks t
              ON t.app_id = p.app_id
             AND ST_DWithin(t.geometry::geography, p.geometry::geography, ?)
             AND ST_Distance(t.geometry::geography, p.geometry::geography) <= ?
            WHERE {$column} = ?
            SQL,
            [$radius, $radius, $id]
        );

        return array_values(array_map(fn ($row) => [
            'ec_poi_id' => (int) $row->ec_poi_id,
            'ec_track_id' => (int) $row->ec_track_id,
            'order' => (int) round((float) $row->distance),
        ], $rows));
    }

    /**
     * @param  'ec_poi_id'|'ec_track_id'  $column
     * @param  list<array{ec_poi_id: int, ec_track_id: int, order: int}>  $rows
     */
    private function replace(string $column, int $id, array $rows): void
    {
        DB::table('ec_poi_ec_track')->where($column, $id)->delete();
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('ec_poi_ec_track')->insert($chunk);
        }
    }

    /** @return list<int> */
    private function relatedTrackIds(int $trackId): array
    {
        return $this->ids([
            ...DB::table('ec_track_related_tracks')->where('ec_track_id', $trackId)->pluck('related_track_id')->all(),
            ...DB::table('ec_track_related_tracks')->where('related_track_id', $trackId)->pluck('ec_track_id')->all(),
        ]);
    }

    /** @return list<int> */
    private function nearbyTrackIds(int $trackId): array
    {
        $radius = (float) config('sardegnasentieri.nearby_tracks_radius_meters', 50);

        return $this->ids(array_column(DB::select(
            <<<'SQL'
            SELECT b.id
            FROM ec_tracks a
            JOIN ec_tracks b
              ON b.id <> a.id
             AND b.app_id = a.app_id
             AND ST_DWithin(b.geometry::geography, a.geometry::geography, ?)
             AND ST_Distance(b.geometry::geography, a.geometry::geography) <= ?
            WHERE a.id = ?
            SQL,
            [$radius, $radius, $trackId]
        ), 'id'));
    }

    /**
     * La vicinanza è simmetrica: ogni coppia si scrive nei due versi, come nell'import.
     *
     * @param  list<int>  $nearbyIds
     */
    private function replaceRelatedTracks(int $trackId, array $nearbyIds): void
    {
        DB::table('ec_track_related_tracks')
            ->where('ec_track_id', $trackId)
            ->orWhere('related_track_id', $trackId)
            ->delete();

        $rows = [];
        foreach ($nearbyIds as $nearbyId) {
            $rows[] = ['ec_track_id' => $trackId, 'related_track_id' => $nearbyId];
            $rows[] = ['ec_track_id' => $nearbyId, 'related_track_id' => $trackId];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('ec_track_related_tracks')->insertOrIgnore($chunk);
        }
    }

    /**
     * Id ⇒ distanza, in ordine di id. La distanza conta nel confronto: decide l'ordine dei POI nel file
     * della traccia, che va riscritto anche se i collegamenti restano gli stessi.
     *
     * @param  array<int, mixed>  $distances
     * @return array<int, int>
     */
    private function distances(array $distances): array
    {
        $distances = array_map('intval', $distances);
        ksort($distances);

        return $distances;
    }

    /**
     * Interi, senza ripetizioni e in ordine: così due insiemi si confrontano con `===`.
     *
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function ids(array $ids): array
    {
        $ids = array_unique(array_map('intval', $ids));
        sort($ids);

        return $ids;
    }
}
