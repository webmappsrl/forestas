<?php

declare(strict_types=1);

namespace App\Observers;

use App\Jobs\RelinkProximityJob;
use Illuminate\Database\Eloquent\Model;
use Wm\WmPackage\Models\EcPoi;

/**
 * Ricalcola i collegamenti per vicinanza quando un POI o una traccia nasce, si sposta o cambia app
 * (oc:9231). Il job parte dopo il commit: prima, il calcolo leggerebbe la posizione vecchia.
 *
 * Non vede chi scrive senza eventi: il Catasto (`TrailRegistryCodeObserver`) e l'upload Excel
 * (`UploadPoiFileWithLinks`) accodano il job da sé.
 */
class ProximityObserver
{
    public function created(Model $model): void
    {
        $this->relink($model);
    }

    public function updated(Model $model): void
    {
        if ($model->wasChanged(['geometry', 'app_id'])) {
            $this->relink($model);
        }
    }

    private function relink(Model $model): void
    {
        $id = (int) $model->getKey();
        $job = $model instanceof EcPoi ? RelinkProximityJob::forPoi($id) : RelinkProximityJob::forTrack($id);

        dispatch($job)->afterCommit();
    }
}
