<?php

declare(strict_types=1);

use App\Dto\Api\ApiPoiResponse;
use App\Dto\Api\ApiTrackResponse;
use App\Dto\Import\SardegnaSentieriImageManifest;
use App\Http\Clients\SardegnaSentieriClient;
use App\Jobs\Import\ImportSardegnaSentieriPoiJob;
use App\Jobs\Import\ImportSardegnaSentieriPoiMediaJob;
use App\Jobs\Import\ImportSardegnaSentieriTrackJob;
use App\Jobs\Import\ImportSardegnaSentieriTrackMediaJob;
use App\Models\User;
use App\Services\Import\SardegnaSentieriImportService;
use App\Services\Import\SardegnaSentieriMediaSyncService;
use App\Services\Import\Source\SardegnaSentieriSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Jobs\Layer\SyncAutoLayerAfterTrackTaxonomyChangeJob;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcPoi;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyPoiType;

uses(RefreshDatabase::class);

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function sardegnaSentieriApp(): App
{
    $user = sardegnaSentieriUser();
    $id = SardegnaSentieriImportService::IMPORT_APP_ID;
    $existing = App::query()->find($id);
    if ($existing !== null) {
        return $existing;
    }

    return App::withoutEvents(fn () => App::query()->create([
        'id' => $id,
        'name' => 'Sardegna Sentieri',
        'sku' => 'it.webmapp.sardegnasentieri',
        'customer_name' => 'forestas',
        'user_id' => $user->id,
    ]));
}

function sardegnaSentieriUser(): User
{
    Role::firstOrCreate(['name' => 'Editor', 'guard_name' => 'web']);
    $user = User::firstOrCreate(
        ['email' => 'forestas@webmapp.it'],
        ['name' => 'Sardegna Sentieri', 'password' => bcrypt('secret')]
    );
    if (! $user->hasRole('Editor')) {
        $user->assignRole('Editor');
    }

    return $user;
}

function makeService(array $clientMethods = []): SardegnaSentieriImportService
{
    $client = mockSardegnaSentieriSource();
    foreach ($clientMethods as $method => $return) {
        $client->shouldReceive($method)->andReturn($return);
    }
    // Vocabolari letti da importAll() che i singoli test non dichiarano.
    foreach (['getTaxonomy', 'getTaxonomyWarnings'] as $method) {
        if (! array_key_exists($method, $clientMethods)) {
            $client->shouldReceive($method)->andReturn([]);
        }
    }

    return makeServiceWith($client);
}

function makeServiceWith(SardegnaSentieriClient&SardegnaSentieriSource $client): SardegnaSentieriImportService
{
    $mediaSync = Mockery::mock(SardegnaSentieriMediaSyncService::class);
    $mediaSync->shouldIgnoreMissing();

    return new SardegnaSentieriImportService($client, $client, $mediaSync);
}

function minimalPoiFeature(int $id, array $overrides = []): ApiPoiResponse
{
    $base = [
        'type' => 'Feature',
        'geometry' => ['type' => 'Point', 'coordinates' => [9.1903, 41.1087]],
        'properties' => [
            'id' => (string) $id,
            'name' => ['it' => 'Punto di Interesse', 'en' => 'Point of Interest'],
            'description' => ['it' => 'Descrizione', 'en' => 'Description'],
            'addr_locality' => 'Nuoro',
            'codice' => 'POI-001',
            'updated_at' => '2024-01-15T10:00:00',
            'collegamenti' => [],
            'come_arrivare' => null,
            'url' => null,
            'taxonomies' => ['tipologia_poi' => [], 'zona_geografica' => []],
        ],
    ];

    if (isset($overrides['properties'])) {
        $base['properties'] = array_merge($base['properties'], $overrides['properties']);
        unset($overrides['properties']);
    }

    $feature = array_merge($base, $overrides);

    return ApiPoiResponse::fromJson($feature);
}

function minimalTrackFeature(int $id, array $overrides = []): ApiTrackResponse
{
    $base = [
        'type' => 'Feature',
        'geometry' => null,
        'properties' => [
            'id' => (string) $id,
            'name' => ['it' => 'Sentiero Test', 'en' => 'Test Track'],
            'description' => ['it' => 'Desc', 'en' => 'Desc'],
            'excerpt' => null,
            'lunghezza' => '5000',
            'dislivello_totale' => '300',
            'durata' => '3600',
            'type' => 'sentiero',
            'allegati' => [],
            'video' => [],
            'gpx' => [],
            'url' => null,
            'updated_at' => '2024-01-15T10:00:00',
            'partenza' => null,
            'arrivo' => null,
            'taxonomies' => [
                'categorie_fruibilita_sentieri' => [],
                'tipologia_sentieri' => [],
                'stato_di_validazione' => [],
                'zona_geografica' => [],
            ],
        ],
    ];

    if (isset($overrides['properties'])) {
        $base['properties'] = array_merge($base['properties'], $overrides['properties']);
        unset($overrides['properties']);
    }

    $feature = array_merge($base, $overrides);

    return ApiTrackResponse::fromJson($feature);
}

function gpxWithNamespace(array $coords = [[9.19, 41.10, 100.0], [9.20, 41.11, 110.0]]): string
{
    $trkpts = implode('', array_map(
        fn ($c) => "<trkpt lat=\"{$c[1]}\" lon=\"{$c[0]}\"><ele>{$c[2]}</ele></trkpt>",
        $coords
    ));

    return <<<GPX
<?xml version="1.0" encoding="UTF-8"?>
<gpx xmlns="http://www.topografix.com/GPX/1/1" version="1.1">
  <trk><trkseg>{$trkpts}</trkseg></trk>
</gpx>
GPX;
}

function gpxWithoutNamespace(array $coords = [[9.19, 41.10, 100.0], [9.20, 41.11, 110.0]]): string
{
    $trkpts = implode('', array_map(
        fn ($c) => "<trkpt lat=\"{$c[1]}\" lon=\"{$c[0]}\"><ele>{$c[2]}</ele></trkpt>",
        $coords
    ));

    return <<<GPX
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1">
  <trk><trkseg>{$trkpts}</trkseg></trk>
</gpx>
GPX;
}

// ---------------------------------------------------------------------------
// Setup
// ---------------------------------------------------------------------------

beforeEach(function () {
    Bus::fake();
    Storage::fake('wmfe');
    Storage::disk('wmfe')->put(config('app.name', 'forestas').'/json/icons.json', json_encode(['height' => 1024, 'icons' => []]));
    sardegnaSentieriApp(); // ensures App + User exist
});

// ---------------------------------------------------------------------------
// importPoi — creazione e aggiornamento
// ---------------------------------------------------------------------------

it('crea un nuovo EcPoi dalla API', function () {
    $service = makeService(['getPoiDetail' => minimalPoiFeature(42)]);

    $poi = $service->importPoi(42);

    expect(EcPoi::count())->toBe(1)
        ->and($poi->properties['out_source_feature_id'])->toBe('42')
        ->and($poi->properties['forestas']['codice'])->toBe('POI-001');
});

it('aggiorna un EcPoi esistente senza duplicati', function () {
    $service = makeService(['getPoiDetail' => minimalPoiFeature(42)]);
    $service->importPoi(42);

    // Seconda esecuzione — stesso ID
    $feature = minimalPoiFeature(42, ['properties' => ['codice' => 'POI-002']]);
    $service2 = makeService(['getPoiDetail' => $feature]);
    $service2->importPoi(42);

    expect(EcPoi::count())->toBe(1)
        ->and(EcPoi::first()->properties['forestas']['codice'])->toBe('POI-002');
});

it('salva la geometry come POINT WKT', function () {
    $service = makeService(['getPoiDetail' => minimalPoiFeature(42)]);
    $poi = $service->importPoi(42);

    // La geometry viene salvata e poi rielaborata da setGeometryAttribute;
    // verifichiamo che la colonna non sia null
    expect($poi->getRawOriginal('geometry'))->not->toBeNull();
});

it('lancia eccezione se la geometry è mancante', function () {
    $feature = ApiPoiResponse::fromJson([
        'type' => 'Feature',
        'geometry' => null,
        'properties' => [
            'id' => '42',
            'name' => ['it' => 'Test'],
            'taxonomies' => [],
        ],
    ]);

    $service = makeService(['getPoiDetail' => $feature]);

    expect(fn () => $service->importPoi(42))
        ->toThrow(RuntimeException::class, 'Invalid geometry');
});

// ---------------------------------------------------------------------------
// importPoi — sync tassonomie (P1: sync su array vuoto)
// ---------------------------------------------------------------------------

it('sincronizza le TaxonomyPoiType quando presenti', function () {
    $taxonomy = TaxonomyPoiType::withoutEvents(fn () => TaxonomyPoiType::create(['identifier' => 'rifugio', 'name' => 'Rifugio']));

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getPoiDetail')->andReturn(
        minimalPoiFeature(42, ['properties' => ['taxonomies' => ['tipologia_poi' => ['999'], 'zona_geografica' => []]]])
    );
    $client->shouldReceive('getTaxonomy')->with('tipologia_poi')->andReturn([
        '999' => ['geohub_identifier' => 'rifugio', 'name' => 'Rifugio'],
    ]);

    $service = makeServiceWith($client);
    $poi = $service->importPoi(42);

    expect($poi->taxonomyPoiTypes()->count())->toBe(1)
        ->and($poi->taxonomyPoiTypes()->pluck('identifier')->all())->toBe(['rifugio']);
});

it('rimuove le TaxonomyPoiType quando la API restituisce lista vuota (fix P1)', function () {
    $taxonomy = TaxonomyPoiType::withoutEvents(fn () => TaxonomyPoiType::create(['identifier' => 'rifugio', 'name' => 'Rifugio']));

    // Prima importazione con tassonomia
    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getPoiDetail')->andReturn(
        minimalPoiFeature(42, ['properties' => ['taxonomies' => ['tipologia_poi' => ['999'], 'zona_geografica' => []]]])
    );
    $client->shouldReceive('getTaxonomy')->with('tipologia_poi')->andReturn([
        '999' => ['geohub_identifier' => 'rifugio', 'name' => 'Rifugio'],
    ]);
    (makeServiceWith($client))->importPoi(42);

    $poi = EcPoi::first();
    expect($poi->taxonomyPoiTypes()->count())->toBe(1);

    // Seconda importazione senza tassonomie → deve rimuoverle
    $service2 = makeService(['getPoiDetail' => minimalPoiFeature(42)]);
    $service2->importPoi(42);

    expect($poi->fresh()->taxonomyPoiTypes()->count())->toBe(0);
});

// ---------------------------------------------------------------------------
// importTrack — creazione e aggiornamento
// ---------------------------------------------------------------------------

it('crea un nuovo EcTrack dalla API con GPX', function () {
    $feature = minimalTrackFeature(75, ['properties' => ['gpx' => ['http://example.com/track.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());

    $track = (makeServiceWith($client))->importTrack(75);

    expect(EcTrack::count())->toBe(1)
        ->and($track->properties['sardegnasentieri_id'])->toBe('75')
        ->and($track->properties)->not->toHaveKey('manual_data');
});

it('collega lo stato di validazione al termine della famiglia', function () {
    sardegnaSentieriApp();
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $feature = minimalTrackFeature(75, [
        'properties' => [
            'gpx' => ['http://example.com/track.gpx'],
            'taxonomies' => ['stato_di_validazione' => ['4188']],
        ],
    ]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());

    $track = (makeServiceWith($client))->importTrack(75);

    expect($track->fresh()->term('validation-status')?->identifier)->toBe('validation-status-4');
});

it('aggiorna un EcTrack esistente senza duplicati', function () {
    $gpxFeature = minimalTrackFeature(75, ['properties' => ['gpx' => ['http://example.com/track.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($gpxFeature);
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());

    (makeServiceWith($client))->importTrack(75);

    // Seconda esecuzione — stesso ID, nuova lunghezza, nessun GPX (track già esiste)
    $feature2 = minimalTrackFeature(75, ['properties' => ['lunghezza' => '9999']]);
    $client2 = mockSardegnaSentieriSource();
    $client2->shouldReceive('getTrackDetail')->andReturn($feature2);

    (makeServiceWith($client2))->importTrack(75);

    expect(EcTrack::count())->toBe(1)
        ->and(EcTrack::first()->properties)->not->toHaveKey('manual_data');
});

it('conserva il manual_data inserito da un operatore quando reimporta il sentiero (oc:8641)', function () {
    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')
        ->andReturn(minimalTrackFeature(75, ['properties' => ['gpx' => ['http://example.com/track.gpx']]]));
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());

    (makeServiceWith($client))->importTrack(75);

    $operatorManual = ['distance' => '7.2', 'ascent' => '410', 'descent' => '380', 'duration_forward' => '150'];
    $track = EcTrack::first();
    $track->properties = array_merge($track->properties, ['manual_data' => $operatorManual]);
    $track->saveQuietly();

    $client2 = mockSardegnaSentieriSource();
    $client2->shouldReceive('getTrackDetail')
        ->andReturn(minimalTrackFeature(75, ['properties' => ['lunghezza' => '9999', 'durata' => '60']]));

    (makeServiceWith($client2))->importTrack(75);

    // toEqual: jsonb riordina le chiavi, conta che i valori restino gli stessi.
    expect(EcTrack::first()->properties['manual_data'])->toEqual($operatorManual);
});

it('scrive il roadbook come blocco dei Blocchi Dettaglio e non più in forestas (oc:8959)', function () {
    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn(minimalTrackFeature(75, ['properties' => [
        'gpx' => ['http://example.com/track.gpx'],
        'roadbook' => ['it' => ['<p>Uno</p>', '<p>Due</p>'], 'en' => ['<p>Uno</p>', '<p>Due</p>', '<p>One</p>']],
        'roadbook_stages' => ['it' => ['<p>Uno</p>', '<p>Due</p>'], 'en' => ['<p>One</p>']],
    ]]));
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());

    (makeServiceWith($client))->importTrack(75);

    $properties = EcTrack::first()->properties;
    expect($properties['forestas'])->not->toHaveKey('roadbook')
        ->and($properties['config_detail'])->toHaveCount(1)
        ->and($properties['config_detail'][0]['items'])->toEqual([
            ['title' => ['it' => 'Tappa 1', 'en' => 'Stage 1'], 'content' => ['it' => '<p>Uno</p>', 'en' => '<p>One</p>']],
            ['title' => ['it' => 'Tappa 2'], 'content' => ['it' => '<p>Due</p>']],
        ]);
});

it('al reimport riscrive il blocco del roadbook e tiene quelli aggiunti in Nova (oc:8959)', function () {
    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn(minimalTrackFeature(75, ['properties' => [
        'gpx' => ['http://example.com/track.gpx'],
        'roadbook_stages' => ['it' => ['<p>Vecchio</p>']],
    ]]));
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());
    (makeServiceWith($client))->importTrack(75);

    // Un blocco aggiunto a mano in Nova, dopo quello del roadbook.
    $track = EcTrack::first();
    $manual = ['box_type' => 'info', 'items' => [['title' => ['it' => 'Orari'], 'content' => ['it' => '<p>Sempre</p>']]]];
    DB::table('ec_tracks')->where('id', $track->id)->update([
        'properties' => DB::raw("jsonb_set(properties::jsonb, '{config_detail}', (properties::jsonb->'config_detail') || '".json_encode([$manual])."'::jsonb)::json"),
    ]);

    $client2 = mockSardegnaSentieriSource();
    $client2->shouldReceive('getTrackDetail')->andReturn(minimalTrackFeature(75, ['properties' => [
        'roadbook_stages' => ['it' => ['<p>Nuovo</p>', '<p>Nuovo due</p>']],
    ]]));
    (makeServiceWith($client2))->importTrack(75);

    $config = EcTrack::first()->properties['config_detail'];
    expect($config)->toHaveCount(2)
        ->and($config[0]['items'])->toHaveCount(2)
        ->and($config[0]['items'][0]['content'])->toEqual(['it' => '<p>Nuovo</p>'])
        ->and($config[1])->toEqual($manual);
});

// ---------------------------------------------------------------------------
// GPX parsing — namespace (fix P2)
// ---------------------------------------------------------------------------

it('parsa correttamente GPX con xmlns namespace (fix P2)', function () {
    $feature = minimalTrackFeature(75, ['properties' => ['gpx' => ['http://example.com/track.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithNamespace());

    $track = (makeServiceWith($client))->importTrack(75);

    expect($track->getRawOriginal('geometry'))->not->toBeNull();
});

it('parsa correttamente GPX senza namespace', function () {
    $feature = minimalTrackFeature(75, ['properties' => ['gpx' => ['http://example.com/track.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());

    $track = (makeServiceWith($client))->importTrack(75);

    expect($track->getRawOriginal('geometry'))->not->toBeNull();
});

it('lancia eccezione per nuovo track se tutti i GPX falliscono', function () {
    $feature = minimalTrackFeature(75, ['properties' => ['gpx' => ['http://example.com/bad.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andThrow(new RuntimeException('timeout'));

    expect(fn () => (makeServiceWith($client))->importTrack(75))
        ->toThrow(RuntimeException::class, 'No usable geometry for new track 75');
});

it('aggiorna un track esistente anche se il GPX fallisce', function () {
    // Crea il track con geometry valida
    $gpxFeature = minimalTrackFeature(75, ['properties' => ['gpx' => ['http://example.com/track.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($gpxFeature);
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());

    (makeServiceWith($client))->importTrack(75);

    // Aggiornamento — GPX fallisce ma il track esiste già con geometry
    $feature2 = minimalTrackFeature(75, ['properties' => ['gpx' => ['http://example.com/bad.gpx']]]);
    $client2 = mockSardegnaSentieriSource();
    $client2->shouldReceive('getTrackDetail')->andReturn($feature2);
    $client2->shouldReceive('getGpxContent')->andThrow(new RuntimeException('timeout'));

    $track = (makeServiceWith($client2))->importTrack(75);

    expect(EcTrack::count())->toBe(1)
        ->and($track->properties['sardegnasentieri_id'])->toBe('75');
});

// ---------------------------------------------------------------------------
// importTrack — sync relazioni vuote (fix P1)
// ---------------------------------------------------------------------------

it('rimuove le TaxonomyActivity quando la API restituisce lista vuota (fix P1)', function () {
    // Con la provenienza che `importAll()` scrive: l'import toglie solo le attività Drupal (oc:9182).
    drupalActivity('escursionismo', '111');

    // Prima importazione con attività e GPX
    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn(
        minimalTrackFeature(75, ['properties' => [
            'gpx' => ['http://example.com/track.gpx'],
            'taxonomies' => [
                'categorie_fruibilita_sentieri' => ['111'],
                'tipologia_sentieri' => ['111'],
            ],
        ]])
    );
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());
    $client->shouldReceive('getTaxonomy')->with('categorie_fruibilita_sentieri')->andReturn([
        '111' => ['geohub_identifier' => 'escursionismo', 'name' => 'Escursionismo'],
    ]);
    $client->shouldReceive('getTaxonomy')->with('tipologia_sentieri')->andReturn([
        '111' => ['geohub_identifier' => 'escursionismo', 'name' => 'Escursionismo'],
    ]);

    (makeServiceWith($client))->importTrack(75);

    $track = EcTrack::first();
    expect($track->taxonomyActivities()->count())->toBe(1);

    // Seconda importazione senza attività (track esiste già con geometry) → deve rimuoverle
    $client2 = mockSardegnaSentieriSource();
    $client2->shouldReceive('getTrackDetail')->andReturn(minimalTrackFeature(75));
    (makeServiceWith($client2))->importTrack(75);

    // Il tipo del tracciato non genera più attività (oc:9086): quella importata dalle
    // tassonomie deve sparire e non resta niente.
    $identifiers = $track->fresh()->taxonomyActivities()->pluck('identifier')->all();
    expect($identifiers)->toBe([]);
});

/**
 * Un'attività che viene da Drupal porta in `properties` la provenienza, che `importAll()` scrive
 * prima delle tracce. Il test la crea già così.
 */
function drupalActivity(string $identifier, string $sourceId): TaxonomyActivity
{
    return TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::create([
        'identifier' => $identifier,
        'name' => ucfirst($identifier),
        'properties' => ['source_id' => $sourceId, 'vocabulary' => 'tipologia_sentieri'],
    ]));
}

/** Un'attività nata nello shard, come `high-routes`: nessuna provenienza Drupal. */
function shardActivity(string $identifier): TaxonomyActivity
{
    return TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::create([
        'identifier' => $identifier,
        'name' => ucfirst($identifier),
    ]));
}

function importTrackWithActivities(int $id, array $tipologiaSentieri): void
{
    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn(
        minimalTrackFeature($id, ['properties' => [
            'gpx' => ['http://example.com/track.gpx'],
            'taxonomies' => ['tipologia_sentieri' => $tipologiaSentieri],
        ]])
    );
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());
    $client->shouldReceive('getTaxonomy')->with('tipologia_sentieri')->andReturn([
        '111' => ['geohub_identifier' => 'escursionismo', 'name' => 'Escursionismo'],
    ]);
    $client->shouldReceive('getTaxonomy')->andReturn([]);

    (makeServiceWith($client))->importTrack($id);
}

it('conserva le attività senza provenienza Drupal, come high-routes (oc:9182)', function () {
    drupalActivity('escursionismo', '111');
    $highRoutes = shardActivity('high-routes');

    importTrackWithActivities(75, ['111']);
    $track = EcTrack::first();
    $track->taxonomyActivities()->attach($highRoutes->id);

    importTrackWithActivities(75, ['111']);

    expect($track->fresh()->taxonomyActivities()->pluck('identifier')->sort()->values()->all())
        ->toBe(['escursionismo', 'high-routes']);
});

it('toglie ancora le attività Drupal che Drupal non manda più (oc:9182)', function () {
    drupalActivity('escursionismo', '111');
    $highRoutes = shardActivity('high-routes');

    importTrackWithActivities(75, ['111']);
    $track = EcTrack::first();
    $track->taxonomyActivities()->attach($highRoutes->id);

    importTrackWithActivities(75, []);

    expect($track->fresh()->taxonomyActivities()->pluck('identifier')->all())
        ->toBe(['high-routes']);
});

it('non crea attività dal tipo del tracciato né dal termine dei cammini (oc:9086)', function () {
    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn(
        minimalTrackFeature(75, ['properties' => [
            'gpx' => ['http://example.com/track.gpx'],
            'type' => 'itinerario',
            'taxonomies' => ['tipologia_itinerari' => ['4728', '4731']],
        ]])
    );
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());
    $client->shouldReceive('getTaxonomy')->andReturn([]);

    (makeServiceWith($client))->importTrack(75);

    expect(TaxonomyActivity::query()->whereIn('identifier', ['trail', 'itinerary', 'walk'])->count())
        ->toBe(0)
        ->and(EcTrack::first()->taxonomyActivities()->count())->toBe(0);
});

it('un cammino tiene il termine route-type-walk e non quello di itinerario (oc:9086)', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn(
        minimalTrackFeature(75, ['properties' => [
            'gpx' => ['http://example.com/track.gpx'],
            'type' => 'itinerario',
            'taxonomies' => ['tipologia_itinerari' => ['4728']],
        ]])
    );
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());
    $client->shouldReceive('getTaxonomy')->andReturn([]);

    (makeServiceWith($client))->importTrack(75);

    $identifiers = EcTrack::first()->taxonomyTerms()->pluck('identifier')->all();
    expect($identifiers)->toContain('route-type-walk');
    expect($identifiers)->not->toContain('route-type-itinerary');
});

it('non accoda job dei layer quando l import scrive le attività (oc:8827)', function () {
    $activity = TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::create([
        'identifier' => 'hiking',
        'name' => 'Escursionismo',
    ]));
    $layer = Layer::factory()->createQuietly(['name' => ['it' => 'Escursionismo', 'en' => 'Hiking'], 'properties' => []]);
    $layer->taxonomyActivities()->attach($activity->id);

    Bus::fake();

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn(minimalTrackFeature(75, ['properties' => [
        'gpx' => ['http://example.com/track.gpx'],
        'taxonomies' => ['tipologia_sentieri' => ['111']],
    ]]));
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());
    $client->shouldReceive('getTaxonomy')->with('tipologia_sentieri')->andReturn([
        '111' => ['geohub_identifier' => 'hiking', 'name' => 'Escursionismo'],
    ]);
    $client->shouldReceive('getTaxonomy')->andReturn([]);
    (makeServiceWith($client))->importTrack(75);

    expect(EcTrack::first()->taxonomyActivities()->pluck('identifier')->all())
        ->toBe(['hiking']);
    Bus::assertNotDispatched(SyncAutoLayerAfterTrackTaxonomyChangeJob::class);
});

// ---------------------------------------------------------------------------
// importTrackTaxonomies — il nome delle sette attività dichiarate (oc:9086)
// ---------------------------------------------------------------------------

it("non riscrive il nome di un'attività dichiarata (oc:9086)", function () {
    // hiking ha già il nome deciso da Forestas; l'import porta quello di Drupal e non deve vincere
    TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::create([
        'identifier' => 'hiking',
        'name' => ['it' => 'Escursionismo', 'en' => 'Hiking'],
    ]));

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTaxonomy')->andReturnUsing(fn (string $vocabulary) => $vocabulary === 'tipologia_sentieri'
        ? ['20' => ['geohub_identifier' => 'hiking', 'name' => ['it' => 'Alte vie', 'en' => 'High routes']]]
        : []);
    $client->shouldReceive('getTaxonomyWarnings')->andReturn([]);
    (makeServiceWith($client))->importAll();

    $hiking = TaxonomyActivity::where('identifier', 'hiking')->firstOrFail();
    expect($hiking->getTranslation('name', 'it', false))->toBe('Escursionismo')
        ->and($hiking->getTranslation('name', 'en', false))->toBe('Hiking')
        ->and($hiking->properties['source_id'])->toBe('20');
});

it('una riga dichiarata nuova nasce con i nomi di Forestas e non con quelli di Drupal (oc:9086)', function () {
    // database vuoto: nessuna riga hiking preesistente; Drupal manda nomi diversi dai nostri
    expect(TaxonomyActivity::where('identifier', 'hiking')->exists())->toBeFalse();

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTaxonomy')->andReturnUsing(fn (string $vocabulary) => $vocabulary === 'tipologia_sentieri'
        ? ['20' => ['geohub_identifier' => 'hiking', 'name' => ['it' => 'Alte vie', 'en' => 'High routes']]]
        : []);
    $client->shouldReceive('getTaxonomyWarnings')->andReturn([]);
    (makeServiceWith($client))->importAll();

    $hiking = TaxonomyActivity::where('identifier', 'hiking')->firstOrFail();
    expect($hiking->getTranslation('name', 'it', false))->toBe('Escursionismo')
        ->and($hiking->getTranslation('name', 'en', false))->toBe('Hiking');
});

it("scrive il nome di un'attività non dichiarata, in tutte le lingue (oc:9086)", function () {
    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTaxonomy')->andReturnUsing(fn (string $vocabulary) => $vocabulary === 'tipologia_sentieri'
        ? ['30' => ['geohub_identifier' => 'speleologia', 'name' => ['it' => 'Speleologia', 'en' => 'Caving']]]
        : []);
    $client->shouldReceive('getTaxonomyWarnings')->andReturn([]);
    (makeServiceWith($client))->importAll();

    $new = TaxonomyActivity::where('identifier', 'speleologia')->firstOrFail();
    expect($new->getTranslation('name', 'it', false))->toBe('Speleologia')
        ->and($new->getTranslation('name', 'en', false))->toBe('Caving');
});

// ---------------------------------------------------------------------------
// Mark removed (fix P5) — via Command
// ---------------------------------------------------------------------------

it('il Command non marca come rimossi i POI presenti nella API', function () {
    $app = sardegnaSentieriApp();

    EcPoi::factory()->create([
        'app_id' => $app->id,
        'properties' => ['out_source_feature_id' => '42', 'forestas' => ['updated_at' => '2024-01-15T10:00:00']],
    ]);

    // Lega il mock al container per il Command
    $this->instance(SardegnaSentieriSource::class, tap(
        mockSardegnaSentieriSource(),
        function ($mock) {
            $mock->shouldReceive('isAvailable')->andReturn(true);
            $mock->shouldReceive('getPoiList')->andReturn(['42' => '2024-01-15T10:00:00']);
            $mock->shouldReceive('getEnteList')->andReturn([]);
            $mock->shouldReceive('getTaxonomy')->andReturn([]);
            $mock->shouldReceive('getTaxonomyWarnings')->andReturn([]);
        }
    ));

    $this->artisan('sardegnasentieri:import', ['--only' => 'pois'])
        ->assertExitCode(0);

    $poi = EcPoi::first();
    expect($poi->properties['forestas']['deleted_from_source'] ?? false)->toBeFalse();
});

it("il Command marca come deleted_from_source i POI non più nell'API (fix P5)", function () {
    $app = sardegnaSentieriApp();

    // POI nel DB con ID 99, non presente nell'API (lista vuota)
    EcPoi::factory()->create([
        'app_id' => $app->id,
        'properties' => ['out_source_feature_id' => '99', 'forestas' => ['updated_at' => '2024-01-01']],
    ]);

    $this->instance(SardegnaSentieriSource::class, tap(
        mockSardegnaSentieriSource(),
        function ($mock) {
            $mock->shouldReceive('isAvailable')->andReturn(true);
            $mock->shouldReceive('getPoiList')->andReturn([]); // API vuota
            $mock->shouldReceive('getEnteList')->andReturn([]);
            $mock->shouldReceive('getTaxonomy')->andReturn([]);
            $mock->shouldReceive('getTaxonomyWarnings')->andReturn([]);
        }
    ));

    $this->artisan('sardegnasentieri:import', ['--only' => 'pois'])
        ->assertExitCode(0);

    $poi = EcPoi::first();
    expect($poi->properties['forestas']['deleted_from_source'])->toBeTrue();
});

it("il Command marca come deleted_from_source i Track non più nell'API (fix P5)", function () {
    $app = sardegnaSentieriApp();

    EcTrack::factory()->create([
        'app_id' => $app->id,
        'properties' => [
            'sardegnasentieri_id' => '75',
            'forestas' => ['updated_at' => '2024-01-01'],
        ],
    ]);

    $this->instance(SardegnaSentieriSource::class, tap(
        mockSardegnaSentieriSource(),
        function ($mock) {
            $mock->shouldReceive('isAvailable')->andReturn(true);
            $mock->shouldReceive('getTrackList')->andReturn([]); // API vuota
            $mock->shouldReceive('getEnteList')->andReturn([]);
            $mock->shouldReceive('getTaxonomy')->andReturn([]);
            $mock->shouldReceive('getTaxonomyWarnings')->andReturn([]);
        }
    ));

    $this->artisan('sardegnasentieri:import', ['--only' => 'tracks'])
        ->assertExitCode(0);

    $track = EcTrack::first();
    expect($track->properties['forestas']['deleted_from_source'])->toBeTrue();
});

// ---------------------------------------------------------------------------
// Import immagini — manifest e dispatch job media
// ---------------------------------------------------------------------------

it('costruisce il manifest POI con principale poi galleria senza duplicare URL', function () {
    $response = minimalPoiFeature(1, ['properties' => [
        'immagine_principale' => [
            'url' => 'https://example.com/main.jpg',
            'autore' => 'Mario',
            'credits' => 'FORESTAS',
        ],
        'galleria' => [
            ['url' => 'https://example.com/main.jpg', 'autore' => '', 'credits' => ''],
            ['url' => 'https://example.com/other.jpg', 'autore' => 'x', 'credits' => 'y'],
        ],
    ]]);

    $manifest = SardegnaSentieriImageManifest::fromApiPoiResponse($response);

    expect($manifest)->toHaveCount(2)
        ->and($manifest[0]['url'])->toBe('https://example.com/main.jpg')
        ->and($manifest[0]['autore'])->toBe('Mario')
        ->and($manifest[1]['url'])->toBe('https://example.com/other.jpg')
        ->and($manifest[1]['order'])->toBe(1);
});

it('ImportSardegnaSentieriPoiJob accoda ImportSardegnaSentieriPoiMediaJob con manifest', function () {
    Bus::fake();

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getPoiDetail')->with(55)->once()->andReturn(
        minimalPoiFeature(55, ['properties' => [
            'immagine_principale' => [
                'url' => 'https://example.com/p.jpg',
                'autore' => 'a',
                'credits' => 'c',
            ],
        ]])
    );

    $service = makeServiceWith($client);
    (new ImportSardegnaSentieriPoiJob(55))->handle($client, $service);

    Bus::assertDispatched(ImportSardegnaSentieriPoiMediaJob::class, function (ImportSardegnaSentieriPoiMediaJob $job): bool {
        return $job->queue === 'aws'
            && count($job->items) === 1
            && $job->items[0]['url'] === 'https://example.com/p.jpg'
            && $job->items[0]['order'] === 0
            && $job->ecPoiId > 0;
    });
});

it('ImportSardegnaSentieriTrackJob accoda ImportSardegnaSentieriTrackMediaJob con manifest', function () {
    Bus::fake();

    $feature = minimalTrackFeature(88, ['properties' => [
        'gpx' => ['https://x/gpx'],
        'immagine_principale' => [
            'url' => 'https://example.com/t.jpg',
            'autore' => '',
            'credits' => '',
        ],
    ]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->with(88)->once()->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andReturn(gpxWithoutNamespace());

    $service = makeServiceWith($client);
    (new ImportSardegnaSentieriTrackJob(88))->handle($client, $service);

    Bus::assertDispatched(ImportSardegnaSentieriTrackMediaJob::class, function (ImportSardegnaSentieriTrackMediaJob $job): bool {
        return $job->queue === 'aws'
            && count($job->items) === 1
            && $job->items[0]['url'] === 'https://example.com/t.jpg'
            && $job->ecTrackId > 0;
    });
});

// ---------------------------------------------------------------------------
// GPX parsing — itinerari pubblicati come <rte> invece che come <trk>
//
// Le fixture in tests/Fixtures/Gpx sono file reali scaricati da
// sardegnasentieri.it: i due <rte> sono digitalizzati in QGIS e non hanno
// namespace ne' <ele>, il <trk> e' un GPX 1.1 con namespace Topografix.
// ---------------------------------------------------------------------------

function realGpxFixture(string $name): string
{
    return file_get_contents(base_path("tests/Fixtures/Gpx/{$name}.gpx"));
}

it('importa un track il cui GPX reale usa <rte>/<rtept>', function () {
    $feature = minimalTrackFeature(2841, ['properties' => ['gpx' => ['http://example.com/2841.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andReturn(realGpxFixture('route-rte-2841'));

    $track = makeServiceWith($client)->importTrack(2841);

    expect($track->getRawOriginal('geometry'))->not->toBeNull();
});

it('estrae dal GPX <rte> tutti i punti dell itinerario', function () {
    $feature = minimalTrackFeature(2836, ['properties' => ['gpx' => ['http://example.com/2836.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andReturn(realGpxFixture('route-rte-2836'));

    $track = makeServiceWith($client)->importTrack(2836);

    $numPoints = DB::selectOne(
        'select ST_NumPoints(ST_GeometryN(geometry::geometry, 1)) as n from ec_tracks where id = ?',
        [$track->id]
    )->n;

    // Il file contiene 23 <rtept>: nessuno deve andare perso.
    expect((int) $numPoints)->toBe(23);
});

it('continua a importare un GPX reale in forma <trk>/<trkseg>', function () {
    $feature = minimalTrackFeature(1731, ['properties' => ['gpx' => ['http://example.com/1731.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andReturn(realGpxFixture('track-trk-1731'));

    $track = makeServiceWith($client)->importTrack(1731);

    expect($track->getRawOriginal('geometry'))->not->toBeNull();
});

it('scarta un GPX con un solo punto invece di creare una linea degenere', function () {
    $feature = minimalTrackFeature(99, ['properties' => ['gpx' => ['http://example.com/one.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andReturn(
        '<?xml version="1.0"?><gpx version="1.0"><rte><rtept lat="40.6" lon="9.1"></rtept></rte></gpx>'
    );

    expect(fn () => makeServiceWith($client)->importTrack(99))
        ->toThrow(RuntimeException::class, 'no <trk> or <rte> with at least two points');
});

// ---------------------------------------------------------------------------
// Diagnostica dell'errore: il motivo del fallimento deve essere nel messaggio
// ---------------------------------------------------------------------------

it('distingue nel messaggio un download fallito da un GPX senza geometria', function () {
    $feature = minimalTrackFeature(75, ['properties' => ['gpx' => ['http://example.com/bad.gpx']]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getGpxContent')->andThrow(new RuntimeException('timeout'));

    expect(fn () => makeServiceWith($client)->importTrack(75))
        ->toThrow(RuntimeException::class, 'download failed (timeout)');
});

it('segnala nel messaggio quando la sorgente non pubblica alcun GPX', function () {
    $feature = minimalTrackFeature(76, ['properties' => ['gpx' => []]]);

    $client = mockSardegnaSentieriSource();
    $client->shouldReceive('getTrackDetail')->andReturn($feature);

    expect(fn () => makeServiceWith($client)->importTrack(76))
        ->toThrow(RuntimeException::class, 'the source published no GPX url');
});
