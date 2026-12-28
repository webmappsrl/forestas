<?php

declare(strict_types=1);

namespace App\Observers;

use App\Jobs\RepublishLinkedTracksJob;
use App\Support\WarningPoi;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\TaxonomyPoiType;
use Wm\WmPackage\Models\TaxonomyPoiTypeable;

/**
 * Un POI che diventa un avviso, o smette di esserlo, cambia nel file delle tracce a cui è collegato
 * (oc:9231). Nova può attaccare il type senza salvare il POI, e nel form lo scrive dopo averlo salvato:
 * in tutti e due i casi l'observer del POI non basta. `pois.geojson` lo riscrive già il package.
 */
class WarningPoiTypeObserver
{
    public function created(TaxonomyPoiTypeable $link): void
    {
        $this->republishTracks($link);
    }

    public function deleted(TaxonomyPoiTypeable $link): void
    {
        $this->republishTracks($link);
    }

    private function republishTracks(TaxonomyPoiTypeable $link): void
    {
        $isWarning = str_ends_with((string) $link->getAttribute('taxonomy_poi_typeable_type'), '\\EcPoi')
            && TaxonomyPoiType::query()->whereKey($link->getAttribute('taxonomy_poi_type_id'))
                ->where('identifier', WarningPoi::IDENTIFIER)->exists();
        if (! $isWarning) {
            return;
        }

        $trackIds = DB::table('ec_poi_ec_track')->where('ec_poi_id', $link->getAttribute('taxonomy_poi_typeable_id'))
            ->orderBy('ec_track_id')->pluck('ec_track_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($trackIds !== []) {
            RepublishLinkedTracksJob::dispatch($trackIds)->afterCommit();
        }
    }
}
