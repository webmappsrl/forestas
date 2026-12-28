<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\WarningPoi;
use Illuminate\Database\Eloquent\Model;
use Wm\WmPackage\Models\EcPoi;
use Wm\WmPackage\Services\GeoJsonService;

/**
 * Il GeoJSON del package, con gli avvisi in rosso (oc:9231).
 *
 * Ogni POI esce da qui: `pois.geojson`, i `related_pois` nel file della traccia, le mappe di Nova.
 * Il package chiama `GeoJsonService::make()`, che passa dal container, e `AppServiceProvider`
 * registra questa classe.
 */
class ForestasGeoJsonService extends GeoJsonService
{
    public function getModelAsGeojson(Model $model)
    {
        $feature = parent::getModelAsGeojson($model);

        if ($model instanceof EcPoi && is_array($feature['properties'] ?? null)) {
            $feature['properties'] = WarningPoi::decorate($feature['properties']);
        }

        return $feature;
    }
}
