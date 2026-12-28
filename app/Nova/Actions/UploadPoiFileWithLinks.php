<?php

declare(strict_types=1);

namespace App\Nova\Actions;

use App\Jobs\RelinkProximityJob;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Nova;
use Wm\WmPackage\Nova\Actions\UploadPoiFile;

/**
 * L'upload Excel dei POI del package, che poi ne ricalcola i collegamenti con le tracce (oc:9231).
 *
 * L'import salva senza eventi del modello, quindi `ProximityObserver` non lo vede. I POI toccati si
 * riconoscono da `updated_at`: uno salvato da altri negli stessi secondi si ricalcola in più, senza danni.
 */
class UploadPoiFileWithLinks extends UploadPoiFile
{
    public function name()
    {
        return Nova::humanize(UploadPoiFile::class);
    }

    public function handle(ActionFields $fields, Collection $models)
    {
        $startedAt = now()->startOfSecond();
        $response = parent::handle($fields, $models);

        foreach (DB::table('ec_pois')->where('updated_at', '>=', $startedAt)->pluck('id') as $poiId) {
            dispatch(RelinkProximityJob::forPoi((int) $poiId))->afterCommit();
        }

        return $response;
    }
}
