<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Models\Ente;
use App\Services\EnteSearchTextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcPoi;
use Wm\WmPackage\Models\EcTrack as WmEcTrack;
use Wm\WmPackage\Services\StorageService;

/*
 * Gli enti in `pois.geojson` (oc:9228). Il file si genera sempre da `App::BuildPoisGeojson()`, il
 * metodo del package: se il package cambiasse il modo di salvarlo, questi test devono fallire.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->app1 = App::factory()->createQuietly();
    $this->poi = EcPoi::factory()->createQuietly([
        'app_id' => $this->app1->id,
        'global' => true,
        // Come nei dati di Forestas: con un osmid il package lo scriverebbe in searchable fuori dai gruppi.
        'osmid' => null,
        'name' => ['it' => 'Nuraghe Serbissi'],
        'properties' => ['forestas' => ['sardegnasentieri_id' => 12]],
    ]);

    // Il POI è associato a un percorso gestito da «Comune di Esterzili».
    $created = WmEcTrack::factory()->createQuietly(['osmid' => null, 'app_id' => $this->app1->id, 'properties' => []]);
    DB::table('ec_poi_ec_track')->insert(['ec_poi_id' => $this->poi->id, 'ec_track_id' => $created->id]);
    $ente = Ente::createQuietly(['sardegnasentieri_id' => 'pois-geojson-1', 'name' => ['it' => 'Comune di Esterzili'], 'properties' => []]);
    DB::table('enteables')->insert([
        'ente_id' => $ente->id, 'enteable_id' => $created->id, 'enteable_type' => EcTrack::class, 'ruolo' => 'gestore',
    ]);
});

/** Il file come lo legge chi lo scarica. */
function storedPoisGeojson(): string
{
    return (string) app(StorageService::class)->getPoisGeojson(test()->app1->id);
}

/** Il file scritto dal package, senza la sottoclasse di forestas. */
function packagePoisGeojson(): string
{
    $contents = json_encode(['type' => 'FeatureCollection', 'features' => test()->app1->fresh()->getAllPoisGeojson()]);
    expect($contents)->toContain('Nuraghe Serbissi');

    return $contents;
}

function withoutSearchable(string $contents): string
{
    return (string) preg_replace('/"searchable":"(?:[^"\\\\]|\\\\.)*"/', '"searchable":""', $contents);
}

it('aggiunge gli enti al searchable dei POI nel file salvato', function () {
    $this->app1->fresh()->BuildPoisGeojson();

    $searchable = json_decode(storedPoisGeojson(), true)['features'][0]['properties']['searchable'];
    expect($searchable)->toContain('Nuraghe Serbissi')
        ->toEndWith(' {it:Comune di Esterzili}');
});

it('scrive lo stesso file sul disco remoto e su quello locale', function () {
    $this->app1->fresh()->BuildPoisGeojson();

    $path = app(StorageService::class)->getShardBasePath($this->app1->id).'pois.geojson';
    expect(Storage::disk('pois')->get($path))->toBe(Storage::disk('wmfe')->get($path))
        ->toContain('Comune di Esterzili');
});

it('cambia solo searchable', function () {
    $this->app1->fresh()->BuildPoisGeojson();

    expect(storedPoisGeojson())->not->toBe(packagePoisGeojson())
        ->and(withoutSearchable(storedPoisGeojson()))->toBe(withoutSearchable(packagePoisGeojson()));
});

it('regge un searchable vuoto o assente e conserva gli oggetti vuoti', function (string $properties, string $expected) {
    app(StorageService::class)->storePois(
        $this->app1->id,
        '{"type":"FeatureCollection","features":[{"properties":{"id":'.$this->poi->id.','.$properties.'"extra":{},"list":[]}}]}'
    );

    expect(storedPoisGeojson())->toContain($expected)->toContain('"extra":{}')->toContain('"list":[]');
})->with([
    'con searchable vuoto' => ['"searchable":"",', '"searchable":"{it:Comune di Esterzili}"'],
    'senza searchable' => ['', '"searchable":"{it:Comune di Esterzili}"'],
]);

it('scrive il file senza enti se il loro calcolo fallisce', function () {
    $log = Log::spy();
    $this->mock(EnteSearchTextService::class)->shouldReceive('forPois')->andThrow(new RuntimeException('database giù'));

    $this->app1->fresh()->BuildPoisGeojson();

    expect(storedPoisGeojson())->toBe(packagePoisGeojson());
    $log->shouldHaveReceived('error')->once();
});

it('scrive com\'è un contenuto che non è JSON', function () {
    $log = Log::spy();

    app(StorageService::class)->storePois($this->app1->id, 'non è JSON');

    expect(storedPoisGeojson())->toBe('non è JSON');
    $log->shouldHaveReceived('error')->once();
});
