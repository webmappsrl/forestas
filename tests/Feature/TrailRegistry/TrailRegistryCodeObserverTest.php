<?php

declare(strict_types=1);

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\EcTrack;
use App\Services\Import\SardegnaSentieriImportService;
use App\Support\TrackRegistryCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use Wm\WmPackage\Jobs\Pbf\DispatcherAppPbfsDebouncedJob;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack as PackageEcTrack;
use Wm\WmPackage\TrailRegistry\Enums\TrailCodeStatus;
use Wm\WmPackage\TrailRegistry\Models\TrailApplication;
use Wm\WmPackage\TrailRegistry\Models\TrailRegistryCode;
use Wm\WmPackage\TrailRegistry\TrailRegistryService;

/*
 * Il `ref` della traccia segue il registro del Catasto (oc:9160): quando una traccia riceve, cambia
 * o perde un codice il `ref` cambia, e la traccia si ripubblica.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    config(['wm-package.shard_name' => 'forestas']);
    App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
    trailRegistrySector('ZSSG6', 'POLYGON((0 0, 0 10, 10 10, 10 0, 0 0))');
});

function observedTrack(array $properties = []): PackageEcTrack
{
    return PackageEcTrack::factory()->createQuietly([
        'app_id' => SardegnaSentieriImportService::IMPORT_APP_ID,
        'osmid' => null,
        'properties' => $properties,
    ]);
}

/** Un'istanza con una traccia nel settore ZSSG6 e il suo codice riservato, il primo libero: ZSSG600. */
function applicationWithReservedCode(): TrailApplication
{
    $application = TrailApplication::factory()->create(['name' => 'Domanda del monte']);
    DB::statement(
        'UPDATE trail_applications SET geometry = ST_GeomFromText(?, 4326) WHERE id = ?',
        ['MULTILINESTRING Z ((1 1 0, 2 2 0))', $application->id]
    );
    app(TrailRegistryService::class)->reserve($application->refresh());

    return $application->refresh();
}

function refOf(int $trackId): ?string
{
    return EcTrack::findOrFail($trackId)->properties['ref'] ?? null;
}

it('aggiorna il ref e ripubblica la traccia quando riceve un codice', function () {
    $track = observedTrack(['ref' => '999']);

    app(TrailRegistryService::class)->confirm(applicationWithReservedCode()->activeCode, $track);

    expect(refOf($track->id))->toBe('G-600');
    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 1);
    Bus::assertDispatched(UniqueUpdateEcTrackAwsJob::class, fn ($job) => $job->uniqueId() === (new UniqueUpdateEcTrackAwsJob(EcTrack::find($track->id)))->uniqueId());
    Bus::assertDispatchedTimes(DispatcherAppPbfsDebouncedJob::class, 1);
});

it('lascia il ref giusto sulla traccia nata da un\'istanza approvata', function () {
    $track = app(TrailRegistryService::class)->approve(applicationWithReservedCode());

    expect(refOf($track->id))->toBe('G-600');
    Bus::assertDispatched(UniqueUpdateEcTrackAwsJob::class);
});

it('sposta il ref quando un codice passa a un\'altra traccia', function () {
    $before = observedTrack(['ref' => 'G-602E']);
    $after = observedTrack();
    $code = trailRegistryCode($before->id, 'Z-SS-G-602E');

    $code->update(['ec_track_id' => $after->id]);

    expect(refOf($before->id))->toBeNull()
        ->and(refOf($after->id))->toBe('G-602E');
    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 2);
});

it('toglie il ref quando il codice è liberato o cancellato', function (Closure $lose) {
    $track = observedTrack(['ref' => 'G-602E']);

    $lose(trailRegistryCode($track->id, 'Z-SS-G-602E'));

    expect(refOf($track->id))->toBeNull();
    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 1);
})->with([
    'liberato' => [fn (TrailRegistryCode $code) => app(TrailRegistryService::class)->release($code, 'prova')],
    'cancellato' => [fn (TrailRegistryCode $code) => $code->delete()],
]);

it('riscrive anche il file delle tracce che mostrano quella modificata fra i correlati', function () {
    $track = observedTrack();
    $viewer = observedTrack();
    $unrelated = observedTrack();
    DB::table('ec_track_related_tracks')->insert(['ec_track_id' => $viewer->id, 'related_track_id' => $track->id]);

    TrailRegistryCode::create(trailRegistryCode($unrelated->id, 'Z-SS-G-602E', ['status' => TrailCodeStatus::Released])
        ->only(['region', 'province', 'area', 'sector', 'number', 'variant']) + ['status' => TrailCodeStatus::Assigned, 'ec_track_id' => $track->id]);

    $uniqueIds = Bus::dispatched(UniqueUpdateEcTrackAwsJob::class)->map(fn ($job) => $job->uniqueId())->sort()->values()->all();
    $expected = collect([$track->id, $viewer->id])
        ->map(fn ($id) => (new UniqueUpdateEcTrackAwsJob(EcTrack::find($id)))->uniqueId())->sort()->values()->all();
    expect($uniqueIds)->toBe($expected);
});

it('ripubblica anche se cambia il codice ma non il ref', function (Closure $change) {
    $track = observedTrack(['ref' => 'G-602E']);

    $change($track->id);

    // Il «Codice catastale» e la ricerca usano il codice completo.
    expect(refOf($track->id))->toBe('G-602E');
    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 1);
})->with([
    'cambia la provincia' => [fn (int $trackId) => trailRegistryCode($trackId, 'Z-SS-G-602E')->update(['province' => 'NU'])],
    'riceve il codice con il ref già scritto' => [fn (int $trackId) => TrailRegistryCode::create([
        ...TrackRegistryCode::columns('Z-SS-G-602E'),
        'status' => TrailCodeStatus::Assigned,
        'ec_track_id' => $trackId,
    ])],
]);

it('non ripubblica se il codice non cambia', function () {
    $track = observedTrack(['ref' => 'G-602E']);
    $code = trailRegistryCode($track->id, 'Z-SS-G-602E');

    $code->update(['taxonomy_where_id' => null, 'origin' => 'nome']);

    expect(refOf($track->id))->toBe('G-602E');
    Bus::assertNotDispatched(UniqueUpdateEcTrackAwsJob::class);
});

it('non ferma l\'assegnazione se la pubblicazione fallisce', function () {
    $engine = Mockery::mock(Engine::class);
    $engine->shouldReceive('update')->andThrow(new RuntimeException('Elasticsearch non risponde'));
    // Senza singleton EngineManager è un'istanza nuova a ogni risoluzione.
    app()->singleton(EngineManager::class, fn ($app) => new EngineManager($app));
    app(EngineManager::class)->extend('failing', fn () => $engine);
    config(['scout.driver' => 'failing']);
    $log = Log::spy();
    $track = observedTrack();

    $code = app(TrailRegistryService::class)->confirm(applicationWithReservedCode()->activeCode, $track);

    expect($code->status)->toBe(TrailCodeStatus::Assigned)
        ->and(refOf($track->id))->toBe('G-600');
    $log->shouldHaveReceived('error')->withArgs(
        fn (string $message, array $context = []) => str_contains(json_encode($context), 'Elasticsearch non risponde')
    )->once();
});
