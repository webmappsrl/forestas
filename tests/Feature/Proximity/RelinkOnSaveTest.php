<?php

declare(strict_types=1);

use App\Jobs\RelinkProximityJob;
use App\Jobs\RepublishLinkedTracksJob;
use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\EcPoi;
use App\Models\EcTrack;
use App\Support\TrackPublisher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Laravel\Scout\EngineManager;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcPoi as PackageEcPoi;
use Wm\WmPackage\Services\Print\PrintService;
use Wm\WmPackage\Services\StorageService;

/*
 * Salvando un POI o una traccia i collegamenti per vicinanza si ricalcolano (oc:9231).
 */

const SAVE_LINE = '9 40.5 0, 9.1 40.5 0';
const SAVE_FAR_LINE = '9 40.6 0, 9.1 40.6 0';

// Il salvataggio di un POI chiede anche quota e aree geografiche a servizi esterni.
beforeEach(fn () => Http::fake(['*' => Http::response(['ele' => 100])]));

/** @return array<string, mixed> */
function savedPoiAttributes(string $point = '9.05 40.499'): array
{
    return [
        'name' => ['it' => 'Frana'],
        'app_id' => proximityApp()->id,
        'properties' => [],
        'geometry' => DB::raw("ST_GeomFromText('POINT Z({$point} 0)', 4326)"),
    ];
}

/** @return list<array{string, int}> */
function relinkJobs(): array
{
    return Bus::dispatched(RelinkProximityJob::class)->map(fn ($job) => [$job->kind, $job->id])->values()->all();
}

it('collega un POI appena creato e ripubblica le sue tracce', function (string $model) {
    $track = proximityTrack(SAVE_LINE);
    DB::table('ec_tracks')->update(['updated_at' => '2020-01-01 00:00:00']);

    $poi = $model::create(savedPoiAttributes());

    expect(array_column(poiTrackPairs(), 1))->toBe([$track->id])
        ->and(poiTrackPairs()[0][0])->toBe($poi->id)
        ->and($track->fresh()->updated_at->isToday())->toBeTrue();
    Bus::assertDispatched(UniqueUpdateEcTrackAwsJob::class, fn ($job) => $job->uniqueId() === "unique-update-ectrack-aws-{$track->id}");
})->with(['modello di forestas' => [EcPoi::class], 'modello del package' => [PackageEcPoi::class]]);

it('collega una traccia appena creata a POI e tracce vicine, e la pubblica anche senza vicini', function () {
    $poi = proximityPoi('9.05 40.499');
    $neighbour = proximityTrack('9.05 40.4 0, 9.05 40.6 0');
    $attributes = ['name' => ['it' => 'Nuova'], 'app_id' => proximityApp()->id, 'properties' => []];

    $track = EcTrack::create([...$attributes, 'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((".SAVE_LINE."))', 4326)")]);
    $alone = EcTrack::create([...$attributes, 'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((8 39 0, 8.1 39 0))', 4326)")]);

    expect(poiTrackPairs()[0])->toContain($poi->id, $track->id)
        ->and(relatedTrackPairs())->toBe([[$neighbour->id, $track->id], [$track->id, $neighbour->id]]);
    foreach ([$neighbour, $track, $alone] as $published) {
        Bus::assertDispatched(UniqueUpdateEcTrackAwsJob::class, fn ($job) => $job->uniqueId() === "unique-update-ectrack-aws-{$published->id}");
    }
});

it('spostando un POI ripubblica le tracce di prima e quelle di adesso', function () {
    $before = proximityTrack(SAVE_LINE);
    $after = proximityTrack(SAVE_FAR_LINE);
    $poi = EcPoi::create(savedPoiAttributes());
    DB::table('ec_tracks')->update(['updated_at' => '2020-01-01 00:00:00']);

    $poi->fresh()->update(['geometry' => DB::raw("ST_GeomFromText('POINT Z(9.05 40.599 0)', 4326)")]);

    expect(array_column(poiTrackPairs(), 1))->toBe([$after->id])
        ->and($before->fresh()->updated_at->isToday())->toBeTrue()
        ->and($after->fresh()->updated_at->isToday())->toBeTrue();
});

it('accoda il ricalcolo solo se cambia la posizione o l\'app', function () {
    $poi = proximityPoi('9.05 40.499');
    $track = proximityTrack(SAVE_LINE);
    Bus::fake();

    $poi->update(['name' => ['it' => 'Altro nome']]);
    $track->update(['name' => ['it' => 'Altro nome']]);
    expect(relinkJobs())->toBe([]);

    $track->update(['geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((".SAVE_FAR_LINE."))', 4326)")]);
    $poi->fresh()->update(['app_id' => App::factory()->createQuietly(['id' => 2])->id]);
    expect(relinkJobs())->toBe([['track', $track->id], ['poi', $poi->id]]);
});

it('non ricalcola se il salvataggio viene annullato, e altrimenti aspetta il commit', function () {
    // `Bus::fake()` registra un job anche prima del commit: qui serve la coda vera, `sync` nei test.
    $relinks = 0;
    Queue::before(function ($event) use (&$relinks) {
        $relinks += $event->job->resolveName() === RelinkProximityJob::class ? 1 : 0;
    });

    try {
        DB::transaction(function () {
            EcPoi::create(savedPoiAttributes());
            throw new RuntimeException('annullato');
        });
    } catch (RuntimeException) {
    }
    expect($relinks)->toBe(0);

    DB::transaction(function () use (&$relinks) {
        EcPoi::create(savedPoiAttributes());
        expect($relinks)->toBe(0);
    });
    expect($relinks)->toBe(1);
});

it('non dà errore se l\'elemento non c\'è più quando parte il job', function () {
    RelinkProximityJob::forPoi(999999)->handle();
    RelinkProximityJob::forTrack(999999)->handle();

    expect(poiTrackPairs())->toBe([])->and(relatedTrackPairs())->toBe([]);
});

it('ripubblicare aggiorna updated_at, che rende il PDF da rigenerare, e ignora le tracce sparite', function () {
    $track = proximityTrack(SAVE_LINE);
    DB::table('ec_tracks')->update(['updated_at' => '2020-01-01 00:00:00']);

    expect(TrackPublisher::republishLinks([$track->id, 999999]))->toBe([])
        ->and(TrackPublisher::republishLinks([]))->toBe([])
        ->and($track->fresh()->updated_at->isToday())->toBeTrue();
    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 1);
});

it('dopo la ripubblicazione il PDF già stampato non vale più', function () {
    $track = proximityTrack(SAVE_LINE);
    DB::table('ec_tracks')->update(['updated_at' => '2020-01-01 00:00:00']);
    $this->partialMock(StorageService::class)->shouldReceive('getFileLastModified')->andReturn(Carbon::parse('2021-01-01')->getTimestamp());
    expect(app(PrintService::class)->isFresh($track->fresh(), 'it'))->toBeTrue();

    TrackPublisher::republishLinks([$track->id]);

    expect(app(PrintService::class)->isFresh($track->fresh(), 'it'))->toBeFalse();
});

it('se una traccia non si ripubblica il job fallisce, e si ritenta', function () {
    $track = proximityTrack(SAVE_LINE);
    config(['scout.queue' => false]);
    $this->mock(EngineManager::class)->shouldReceive('engine')->andThrow(new RuntimeException('la ricerca non risponde'));

    expect(fn () => (new RepublishLinkedTracksJob([$track->id]))->handle())->toThrow(RuntimeException::class, 'la ricerca non risponde');
    foreach ([new RepublishLinkedTracksJob([1]), RelinkProximityJob::forPoi(1)] as $job) {
        expect($job->tries)->toBe(3)->and($job->backoff)->toBe([30, 120]);
    }
});

it('se fallisce scrive nel log quale elemento', function () {
    Log::shouldReceive('error')->once()->withArgs(fn ($message, $context) => $context['kind'] === 'poi' && $context['id'] === 12);
    Log::shouldReceive('error')->once()->withArgs(fn ($message, $context) => $context['track_ids'] === [3, 4]);

    RelinkProximityJob::forPoi(12)->failed(new RuntimeException('no'));
    (new RepublishLinkedTracksJob([3, 4]))->failed(new RuntimeException('no'));
});
