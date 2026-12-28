<?php

declare(strict_types=1);

use App\Models\EcPoi;
use App\Models\EcTrack;
use App\Services\ForestasGeoJsonService;
use App\Services\ProximityLinksService;
use App\Support\WarningPoi;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Http\Resources\EcTrackResource;
use Wm\WmPackage\Models\EcPoi as PackageEcPoi;
use Wm\WmPackage\Models\TaxonomyPoiType;
use Wm\WmPackage\Services\GeoJsonService;
use Wm\WmPackage\Services\StorageService;

/*
 * Un POI di tipo «Avvertenze» esce rosso e con il triangolo su ogni mappa (oc:9231).
 */

beforeEach(function () {
    config(['filesystems.disks.s3.region' => 'eu-west-1', 'filesystems.disks.wmfe.region' => 'eu-west-1']);
    Storage::fake('s3');
    Storage::fake('public');

    // Il type normale nasce prima: senza la regola vincerebbe lui, perché ha l'id più basso.
    $this->bridge = poiType('bridge', 'txn-bridge');
    $this->warnings = poiType(WarningPoi::IDENTIFIER, WarningPoi::ICON);
    $this->track = proximityTrack('9 40.5 0, 9.1 40.5 0');
    $this->warning = proximityPoi('9.05 40.499', ['name' => ['it' => 'Ponte chiuso'], 'properties' => ['show_image_on_map' => true]]);
    $this->normal = proximityPoi('9.06 40.499', ['name' => ['it' => 'Ponte'], 'properties' => ['show_image_on_map' => true]]);
    $this->warning->taxonomyPoiTypes()->attach([$this->bridge->id, $this->warnings->id]);
    $this->normal->taxonomyPoiTypes()->attach([$this->bridge->id]);
    foreach ([$this->warning, $this->normal] as $poi) {
        $poi->addMediaFromString(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='))
            ->usingFileName('foto.png')->toMediaCollection('default', 'public');
        app(ProximityLinksService::class)->relinkPoi($poi->id);
    }
});

function poiType(string $identifier, string $icon): TaxonomyPoiType
{
    return TaxonomyPoiType::withoutEvents(fn () => TaxonomyPoiType::create([
        'identifier' => $identifier, 'name' => ['it' => $identifier], 'icon' => $icon,
    ]));
}

/** Le properties di un POI in `pois.geojson`, come lo legge chi scarica il file. */
function generalMapPoi(EcPoi $poi): array
{
    proximityApp()->BuildPoisGeojson();
    $file = json_decode((string) app(StorageService::class)->getPoisGeojson(proximityApp()->id), true);

    return collect($file['features'])->firstWhere('properties.id', $poi->id)['properties'];
}

/** Le properties di un POI fra i `related_pois` del file della traccia. */
function trackMapPoi(EcPoi $poi): array
{
    $file = json_decode(json_encode(EcTrackResource::make(EcTrack::find(test()->track->id))->resolve()), true);

    return collect($file['properties']['related_pois'])->firstWhere('properties.id', $poi->id)['properties'];
}

/** Le properties di un POI nella mappa della traccia in Nova. */
function novaMapPoi(EcPoi $poi): array
{
    return collect(EcTrack::find(test()->track->id)->getFeatureCollectionMap()['features'])
        ->firstWhere('properties.id', $poi->id)['properties'];
}

it('sulla mappa generale e su quella della traccia è rosso e il suo type vince sugli altri', function (Closure $read) {
    $properties = $read($this->warning);

    expect($properties['color'])->toBe('#ff0000')
        ->and($properties['taxonomy']['poi_type']['identifier'])->toBe('warnings')
        ->and($properties['taxonomy']['poi_type']['icon_name'])->toBe('txn-warning')
        ->and($properties['taxonomy']['poi_types'])->toHaveCount(2)
        ->and($read($this->normal))->not->toHaveKey('color')
        ->and($read($this->normal)['taxonomy']['poi_type']['identifier'])->toBe('bridge');
})->with([
    'pois.geojson' => [fn (EcPoi $poi) => generalMapPoi($poi)],
    'file della traccia' => [fn (EcPoi $poi) => trackMapPoi($poi)],
]);

it('sulla mappa della traccia la foto non copre il triangolo, ma resta nella scheda', function () {
    $warning = trackMapPoi($this->warning);

    expect($warning['feature_image']['show_image_on_map'])->toBeFalse()
        ->and($warning['feature_image']['id'])->not->toBeNull()
        ->and($warning['image_gallery'])->toHaveCount(1)
        ->and(trackMapPoi($this->normal)['feature_image']['show_image_on_map'])->toBeTrue();
});

it('nella mappa di Nova ha il triangolo rosso', function () {
    expect(novaMapPoi($this->warning))->toMatchArray(['pointIcon' => 'txn-warning', 'pointIconColor' => '#ff0000', 'pointFillColor' => '#ff0000'])
        ->and(novaMapPoi($this->normal))->toMatchArray(['pointIcon' => 'txn-bridge', 'pointIconColor' => 'darkorange']);
});

it('nella mappa di Nova prende i colori scritti nel type «Avvertenze», se ci sono', function () {
    $this->warnings->update(['properties' => ['color' => '#9900cc', 'borderColor' => '#000000']]);

    expect(novaMapPoi($this->warning))
        ->toMatchArray(['pointIcon' => 'txn-warning', 'pointIconColor' => '#9900cc', 'pointFillColor' => '#9900cc', 'pointStrokeColor' => '#000000']);
});

it('nella mappa di Nova resta rosso anche se lo shard cambia il colore predefinito', function () {
    config(['wm-package.poi_map_color' => '#118833']);

    expect(novaMapPoi($this->warning)['pointFillColor'])->toBe('#ff0000')
        ->and(novaMapPoi($this->normal)['pointFillColor'])->toBe('#118833');
});

it('nella mappa di Nova sta sopra gli altri punti', function () {
    expect(novaMapPoi($this->warning))->toMatchArray(['pointZIndex' => 1])
        ->and(novaMapPoi($this->normal))->not->toHaveKey('pointZIndex');
});

it('tolto il type torna un POI normale', function () {
    $this->warning->taxonomyPoiTypes()->detach($this->warnings->id);

    expect(generalMapPoi($this->warning))->not->toHaveKey('color')
        ->and(trackMapPoi($this->warning)['feature_image']['show_image_on_map'])->toBeTrue()
        ->and(novaMapPoi($this->warning)['pointIcon'])->toBe('txn-bridge');
});

it('non cambia di una virgola un POI normale né una traccia', function () {
    $package = new GeoJsonService;
    $poi = PackageEcPoi::find($this->normal->id);

    expect(app(GeoJsonService::class))->toBeInstanceOf(ForestasGeoJsonService::class)
        ->and(json_encode($poi->getGeojson()))->toBe(json_encode($package->getModelAsGeojson($poi)))
        ->and(json_encode($this->track->getGeojson()))->toBe(json_encode($package->getModelAsGeojson($this->track)));
});

it('i POI della traccia restano nell\'ordine della distanza', function () {
    expect($this->track->fresh()->ecPois->pluck('id')->all())->toBe([$this->warning->id, $this->normal->id])
        ->and($this->track->fresh()->ecPois->first()->pivot->order)->toBeGreaterThan(100);
});
