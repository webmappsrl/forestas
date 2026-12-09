<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Import\SardegnaSentieriImportService;
use App\Services\Import\TaxonomyWhereLayersImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\Downloaders\Downloader;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\TaxonomyWhere;
use Wm\WmPackage\Services\Models\LayerService;

/**
 * Le aree prendono da Geohub la foto originale, non la miniatura 400×200 che `32.json` indica
 * (oc:9105): l'indirizzo dell'originale lo dà `api/ec/media/<id>`, e la foto del layer
 * collegato si sostituisce quando cambia.
 */
uses(RefreshDatabase::class);

const AREA_RESIZED_IMAGE = 'https://ecmedia.s3.eu-central-1.amazonaws.com/EcMedia/Resize/400x200/21091_400x200.jpg';
const AREA_ORIGINAL_IMAGE = 'https://ecmedia.s3.eu-central-1.amazonaws.com/EcMedia/21091.jpg';

/** Downloader di Spatie senza rete: un file di 1 KB al posto della foto. */
class AreaImageDownloader implements Downloader
{
    public function getTempFile(string $url): string
    {
        $file = tempnam(sys_get_temp_dir(), 'area-image');
        file_put_contents($file, str_repeat('x', 1024));

        return $file;
    }
}

beforeEach(function () {
    // Le conversioni dei media sono accodate: con la coda finta non girano sul file finto.
    Bus::fake();
    Storage::fake(config('wm-media-library.disk_name'));
    config(['media-library.media_downloader' => AreaImageDownloader::class]);
});

/**
 * Geohub finto: le aree geografiche date (layer_id => feature_image di `32.json`) e la risposta
 * di `api/ec/media/*`.
 *
 * @param  array<int, string|null>  $areas
 */
function fakeAreaImageGeohub(array $areas, mixed $mediaResponse = ['properties' => ['url' => AREA_ORIGINAL_IMAGE]]): void
{
    $features = [];
    $layers = [];
    foreach ($areas as $layerId => $featureImage) {
        $features[] = ['type' => 'Feature', 'properties' => ['layer_id' => $layerId], 'geometry' => [
            'type' => 'MultiPolygon',
            'coordinates' => [[[[9.0, 40.0], [9.1, 40.0], [9.1, 40.1], [9.0, 40.1], [9.0, 40.0]]]],
        ]];
        $layers[] = ['id' => $layerId, 'title' => ['it' => "Area {$layerId}"], 'feature_image' => $featureImage];
    }

    Http::fake([
        'geohub.webmapp.it/api/ec/media/*' => is_int($mediaResponse) ? Http::response('', $mediaResponse) : Http::response($mediaResponse),
        'geohub.webmapp.it/*/AreeGeograficheConLayers.geojson' => Http::response(['type' => 'FeatureCollection', 'features' => $features]),
        'wmfe.s3.eu-central-1.amazonaws.com/*' => Http::response(['MAP' => ['layers' => $layers]]),
    ]);
}

function importGeographicAreaImages(): void
{
    app(TaxonomyWhereLayersImportService::class)
        ->import(null, TaxonomyWhereLayersImportService::GEOGRAPHIC_AREAS_SOURCE_KEY);
}

/** Un'area geografica già importata con la foto data, e il suo layer nato con quella foto. */
function areaWithLayer(string $featureImage): Layer
{
    $user = User::factory()->create();
    $app = App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID, 'user_id' => $user->id]);
    $where = TaxonomyWhere::create([
        'name' => ['it' => 'Area 217', 'en' => 'Area 217'],
        'properties' => [
            'source' => TaxonomyWhereLayersImportService::GEOGRAPHIC_AREAS_SOURCE_KEY,
            'external_layer_id' => '217',
            'layer_id' => '217',
            'feature_image' => $featureImage,
        ],
    ]);

    return LayerService::make()->createLayerFromTaxonomyWhere($where, $app, withPivotEvents: false);
}

it("salva sull'area l'indirizzo della foto originale di Geohub", function () {
    fakeAreaImageGeohub([217 => AREA_RESIZED_IMAGE]);

    importGeographicAreaImages();

    expect(TaxonomyWhere::first()->properties['feature_image'])->toBe(AREA_ORIGINAL_IMAGE);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://geohub.webmapp.it/api/ec/media/21091');
});

it("sostituisce la foto del layer quando l'originale è diverso", function () {
    $layer = areaWithLayer(AREA_RESIZED_IMAGE);
    expect($layer->getFirstMedia('default')->getCustomProperty('source_feature_image_url'))->toBe(AREA_RESIZED_IMAGE);
    fakeAreaImageGeohub([217 => AREA_RESIZED_IMAGE]);

    importGeographicAreaImages();

    $media = $layer->fresh()->getMedia('default');
    expect($media)->toHaveCount(1)
        ->and($media->first()->getCustomProperty('source_feature_image_url'))->toBe(AREA_ORIGINAL_IMAGE)
        ->and($media->first()->name)->toBe('feature_image_'.TaxonomyWhere::first()->id);
});

it("non riscarica la foto se il layer ha già l'originale", function () {
    $layer = areaWithLayer(AREA_ORIGINAL_IMAGE);
    $before = $layer->getFirstMedia('default')->id;
    fakeAreaImageGeohub([217 => AREA_RESIZED_IMAGE]);

    importGeographicAreaImages();

    $media = $layer->fresh()->getMedia('default');
    expect($media)->toHaveCount(1)
        ->and($media->first()->id)->toBe($before);
});

it('se Geohub non risponde resta la foto di oggi', function () {
    $layer = areaWithLayer(AREA_RESIZED_IMAGE);
    $before = $layer->getFirstMedia('default')->id;
    fakeAreaImageGeohub([217 => AREA_RESIZED_IMAGE], 500);

    importGeographicAreaImages();

    expect(TaxonomyWhere::first()->properties['feature_image'])->toBe(AREA_RESIZED_IMAGE)
        ->and($layer->fresh()->getMedia('default')->pluck('id')->all())->toBe([$before]);
});

it('un indirizzo della foto senza id di Geohub non fa chiamate', function () {
    $random = 'https://ecmedia.s3.eu-central-1.amazonaws.com/EcMedia/Resize/400x200/PmLKyUVxQwErTy_400x200.jpg';
    fakeAreaImageGeohub([217 => $random]);

    importGeographicAreaImages();

    expect(TaxonomyWhere::first()->properties['feature_image'])->toBe($random);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/api/ec/media/'));
});

it('chiede a Geohub una volta sola la stessa foto in un giro', function () {
    fakeAreaImageGeohub([217 => AREA_RESIZED_IMAGE, 222 => AREA_RESIZED_IMAGE]);

    importGeographicAreaImages();

    Http::assertSentCount(3);
});

// Le foto caricate a mano in Nova sui layer non si toccano (review di oc:9105): sui layer catastali
// 1–3 del DB locale la foto mostrata è quella scelta da un operatore, davanti alla 400×200 dell'area.
it('non tocca un layer con davanti una foto caricata a mano', function () {
    $layer = areaWithLayer(AREA_RESIZED_IMAGE);
    $areaMedia = $layer->getFirstMedia('default');
    $manual = $layer->addMediaFromUrl('https://example.org/cagliari-hd.jpg')->toMediaCollection('default');
    config('media-library.media_model')::setNewOrder([$manual->id, $areaMedia->id]);
    fakeAreaImageGeohub([217 => AREA_RESIZED_IMAGE]);

    importGeographicAreaImages();

    expect($layer->fresh()->getMedia('default')->pluck('id')->all())->toBe([$manual->id, $areaMedia->id]);
});

it('sostituisce solo la foto dell\'area e lascia al suo posto quelle caricate a mano', function () {
    $layer = areaWithLayer(AREA_RESIZED_IMAGE);
    $manual = $layer->addMediaFromUrl('https://example.org/cagliari-hd.jpg')->toMediaCollection('default');
    fakeAreaImageGeohub([217 => AREA_RESIZED_IMAGE]);

    importGeographicAreaImages();

    $media = $layer->fresh()->getMedia('default');
    expect($media)->toHaveCount(2)
        ->and($media->first()->getCustomProperty('source_feature_image_url'))->toBe(AREA_ORIGINAL_IMAGE)
        ->and($media->last()->id)->toBe($manual->id);
});
