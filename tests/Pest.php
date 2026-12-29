<?php

use App\Console\Commands\ConfigureTaxonomyTermsCommand;
use App\Http\Clients\SardegnaSentieriClient;
use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\EcPoi;
use App\Models\EcTrack;
use App\Models\Ente;
use App\Models\User;
use App\Services\ForestasRolesService;
use App\Services\Import\SardegnaSentieriImportService;
use App\Services\Import\Source\SardegnaSentieriSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;
use Wm\WmPackage\Jobs\BuildAppPoisGeojsonJob;
use Wm\WmPackage\Jobs\Pbf\DispatcherAppPbfsDebouncedJob;
use Wm\WmPackage\Jobs\TaxonomyWhere\RegenerateTaxonomyWhereOutputsJob;
use Wm\WmPackage\Jobs\Track\UpdateEcTrackAwsJob;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack as PackageEcTrack;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\Media;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyTerm;
use Wm\WmPackage\Services\IconSvgService;
use Wm\WmPackage\Services\RolesAndPermissionsService;
use Wm\WmPackage\Services\StorageService;
use Wm\WmPackage\TrailRegistry\Enums\TrailCodeStatus;
use Wm\WmPackage\TrailRegistry\Models\TrailRegistryCode;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Un solo mock per la fonte dei dati e per il client dei file di Sardegna
 * Sentieri: i test dell'import mockano letture e download GPX sullo stesso
 * oggetto, e il service lo riceve in entrambi i ruoli (oc:8900).
 */
function mockSardegnaSentieriSource(): SardegnaSentieriClient&SardegnaSentieriSource&MockInterface
{
    return Mockery::mock(
        SardegnaSentieriClient::class.', '.SardegnaSentieriSource::class
    );
}

/**
 * Sostituisce la copia del DB Drupal con una fonte finta che risponde con gli
 * elenchi dati: per i test del comando, che guardano cosa accoda e non cosa
 * legge (oc:8900).
 *
 * @param  array<int|string, string>  $tracks  nid ⇒ changed
 * @param  array<int|string, string>  $pois  nid ⇒ changed
 * @param  array<int|string, string>  $enti  nid ⇒ changed
 */
function fakeSardegnaSentieriSource(array $tracks = [], array $pois = [], bool $available = true, array $enti = []): void
{
    $source = Mockery::mock(SardegnaSentieriSource::class);
    $source->shouldReceive('isAvailable')->andReturn($available);
    $source->shouldReceive('getTrackList')->andReturn($tracks);
    $source->shouldReceive('getPoiList')->andReturn($pois);
    $source->shouldReceive('getEnteList')->andReturn($enti);
    $source->shouldReceive('getTaxonomy', 'getTaxonomyWarnings')->andReturn([]);

    app()->instance(SardegnaSentieriSource::class, $source);
}

/** Le tassonomie da cui dipende «Sentieri accessibili», più una che non c'entra (oc:9216). */
function createInclusivityTaxonomies(): void
{
    foreach ([
        'inclusivity-disabilities' => 'inclusivity-disabilities-physical',
        'inclusivity-difficulty' => 'inclusivity-difficulty-AE',
        'hiking-difficulty' => 'hiking-difficulty-E',
    ] as $taxonomy => $term) {
        $parent = TaxonomyTerm::create(['identifier' => $taxonomy, 'name' => ['it' => $taxonomy]]);
        TaxonomyTerm::create(['parent_id' => $parent->id, 'identifier' => $term, 'name' => ['it' => $term]]);
    }
}

/**
 * Una traccia con i tre punteggi di inclusività (fisica, ausili, digitale) e, se dato, un termine
 * di `createInclusivityTaxonomies()` (oc:9216).
 *
 * @param  array{0: ?int, 1: ?int, 2: ?int}  $scores
 * @param  array<string, mixed>  $attributes
 */
function inclusivityTrack(array $scores = [null, null, null], ?string $term = null, array $attributes = []): EcTrack
{
    // La factory crea il modello del package: qui serve quello dello shard.
    $created = PackageEcTrack::factory()->createQuietly(['osmid' => null, 'properties' => [], ...$attributes]);
    $track = EcTrack::findOrFail($created->id);
    $track->forceFill([
        'forestas_inclusivity_physical' => $scores[0],
        'forestas_inclusivity_aids' => $scores[1],
        'forestas_inclusivity_digital' => $scores[2],
    ])->saveQuietly();

    if ($term !== null) {
        $track->taxonomyTerms()->attach(TaxonomyTerm::where('identifier', $term)->sole()->id);
    }

    return $track;
}

/** I job della pubblicazione di una traccia: quelli finti in `tests/TestCase.php` più le tile (oc:9216). */
function fakeInclusivityPublishing(): void
{
    Bus::fake([
        UpdateEcTrackAwsJob::class,
        UniqueUpdateEcTrackAwsJob::class,
        UpdateAppConfigJob::class,
        BuildAppPoisGeojsonJob::class,
        RegenerateTaxonomyWhereOutputsJob::class,
        DispatcherAppPbfsDebouncedJob::class,
    ]);
}

/**
 * Le attività di `taxonomy_activities`, senza gli observer che scrivono le icone (oc:9216).
 *
 * @param  list<string>  $identifiers
 * @return array<string, TaxonomyActivity>
 */
function createInclusivityActivities(array $identifiers = ['hiking', 'accessible-trails', 'trails-for-everyone']): array
{
    $activities = [];
    foreach ($identifiers as $identifier) {
        $activities[$identifier] = TaxonomyActivity::withoutEvents(
            fn () => TaxonomyActivity::create(['identifier' => $identifier, 'name' => ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES[$identifier]])
        );
    }

    return $activities;
}

/** @return list<string> */
function trackActivityIdentifiers(PackageEcTrack $track): array
{
    return $track->taxonomyActivities()->pluck('identifier')->sort()->values()->all();
}

/** Dove sta il set IcoMoon dello shard, lo stesso file di `/icons-upload` (oc:9216). */
function iconSetPath(): string
{
    return app(StorageService::class)->getShardBasePath().'json/icons.json';
}

/** Un set con la sola `txn-hiking`, in uno dei due formati di IcoMoon (oc:9216). */
function putIconSet(string $format = 'icon-set'): void
{
    $set = $format === 'icon-set'
        ? ['icons' => [['paths' => ['M0 0z'], 'attrs' => [new stdClass], 'grid' => 0]], 'height' => 1024, 'selection' => [['order' => 1780, 'name' => 'txn-hiking', 'prevSize' => 32, 'codes' => [60367, 60418]]]]
        : ['IcoMoonType' => 'selection', 'height' => 1024, 'icons' => [['icon' => ['paths' => ['M0 0z'], 'attrs' => [new stdClass], 'grid' => 0], 'attrs' => [new stdClass], 'properties' => ['order' => 1780, 'id' => 0, 'name' => 'txn-hiking', 'prevSize' => 32, 'code' => 59657], 'setIdx' => 0, 'setId' => 2, 'iconIdx' => 0]]];
    Storage::disk('wmfe')->put(iconSetPath(), json_encode($set));
}

/** Il package tiene il set in una proprietà statica e in cache: fra un test e l'altro va dimenticato. */
function resetIconSetMemory(): void
{
    $class = new ReflectionClass(IconSvgService::class);
    $class->setStaticPropertyValue('pathsByName', null);
    $class->setStaticPropertyValue('height', null);
    Cache::forget('file_icons_icons.json');
}

/**
 * Una riga del registro del Catasto per la traccia, dal codice completo «Z-SS-G-602E» (oc:9160).
 * Senza eventi: il `ref` della traccia resta quello che il test ha scritto.
 *
 * @param  array<string, mixed>  $overrides
 */
function trailRegistryCode(int $trackId, string $fullCode, array $overrides = []): TrailRegistryCode
{
    [$region, $province, $area, $digits] = explode('-', $fullCode);

    return TrailRegistryCode::withoutEvents(fn () => TrailRegistryCode::create([
        'region' => $region,
        'province' => $province,
        'area' => $area,
        'sector' => $digits[0],
        'number' => (int) substr($digits, 1, 2),
        'variant' => $digits[3] ?? '0',
        'status' => TrailCodeStatus::Assigned,
        'ec_track_id' => $trackId,
        ...$overrides,
    ]));
}

/** Un settore del Catasto, con il codice senza trattini «ZSSG6» e il suo poligono (oc:9160). */
function trailRegistrySector(string $fullCode, string $polygonWkt): int
{
    return DB::selectOne(
        'INSERT INTO taxonomy_wheres (name, properties, geometry, created_at, updated_at)
         VALUES (?, ?::jsonb, ST_GeomFromText(?, 4326)::geography, now(), now()) RETURNING id',
        [json_encode(['it' => $fullCode]), json_encode(['full_code' => $fullCode, 'source' => 'osm2cai']), $polygonWkt]
    )->id;
}

/** L'app dei contenuti di prova dei collegamenti per vicinanza (oc:9231). */
function proximityApp(): App
{
    return App::query()->find(SardegnaSentieriImportService::IMPORT_APP_ID)
        ?? App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
}

/**
 * Una traccia senza eventi (oc:9231).
 *
 * @param  string  $line  i vertici in WKT: `9 40.5 0, 9.1 40.5 0`
 * @param  array<string, mixed>  $attributes
 */
function proximityTrack(string $line, array $attributes = []): EcTrack
{
    return EcTrack::withoutEvents(fn () => EcTrack::query()->create([
        'name' => ['it' => 'Traccia'],
        'app_id' => proximityApp()->id,
        'properties' => [],
        'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z(({$line}))', 4326)"),
        ...$attributes,
    ]))->fresh();
}

/**
 * Un POI senza eventi (oc:9231).
 *
 * @param  string  $point  longitudine e latitudine: `9.05 40.499`
 * @param  array<string, mixed>  $attributes
 */
function proximityPoi(string $point, array $attributes = []): EcPoi
{
    return EcPoi::withoutEvents(fn () => EcPoi::query()->create([
        'name' => ['it' => 'POI'],
        'app_id' => proximityApp()->id,
        'properties' => [],
        'geometry' => DB::raw("ST_GeomFromText('POINT Z({$point} 0)', 4326)"),
        ...$attributes,
    ]))->fresh();
}

/** @return list<array{int, int, int}> POI, traccia e distanza di ogni collegamento (oc:9231) */
function poiTrackPairs(): array
{
    return DB::table('ec_poi_ec_track')->orderBy('ec_poi_id')->orderBy('ec_track_id')->get()
        ->map(fn ($row) => [(int) $row->ec_poi_id, (int) $row->ec_track_id, (int) $row->order])->all();
}

/** @return list<array{int, int}> (oc:9231) */
function relatedTrackPairs(): array
{
    return DB::table('ec_track_related_tracks')->orderBy('ec_track_id')->orderBy('related_track_id')->get()
        ->map(fn ($row) => [(int) $row->ec_track_id, (int) $row->related_track_id])->all();
}

/**
 * Storage finto, coda finta e ruoli per i test della pagina «Media» dei contenuti di Nova (oc:9234). Restituisce
 * l'Editor owner dell'app creata, come Forestas in produzione.
 */
function photoLibraryEditor(): User
{
    config(['filesystems.disks.s3.region' => 'eu-west-1', 'filesystems.disks.wmfe.region' => 'eu-west-1']);
    Storage::fake('wmfe');
    Storage::fake('s3');
    config(['cache.stores.redis.driver' => 'array', 'database.redis.client' => 'predis']);
    Queue::fake();

    RolesAndPermissionsService::seedDatabase();
    ForestasRolesService::seed();

    $editor = User::factory()->create();
    $editor->assignRole('Editor');
    App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID, 'user_id' => $editor->id]);

    return $editor;
}

/**
 * Una foto vera su un contenuto (oc:9234). Con $bytes la dimensione cambia: nome e dimensione uguali
 * sono ciò che rende due foto «la stessa».
 *
 * @param  array<string, mixed>  $properties
 */
function addPhotoTo(EcTrack|EcPoi|Ente|Layer|App|TaxonomyActivity $content, string $fileName = 'foto.png', array $properties = [], ?int $order = null, string $bytes = '', string $collection = 'default'): Media
{
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

    /** @var Media $media */
    $media = $content->addMediaFromString($png.$bytes)
        ->usingFileName($fileName)
        ->usingName(pathinfo($fileName, PATHINFO_FILENAME))
        ->withCustomProperties($properties)
        ->setOrder($order)
        ->toMediaCollection($collection);

    return $media;
}
