<?php

declare(strict_types=1);

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Services\InclusivityActivitiesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Jobs\Pbf\DispatcherAppPbfsDebouncedJob;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;

/*
 * Allineare una traccia alle due attività dell'inclusività e pubblicarla (oc:9216).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeInclusivityPublishing();
    createInclusivityTaxonomies();
    $this->service = app(InclusivityActivitiesService::class);
});

it('aggiunge e toglie solo le due attività', function () {
    $activities = createInclusivityActivities();
    $track = inclusivityTrack([33, 20, 16]);
    $track->taxonomyActivities()->attach($activities['hiking']->id, ['duration_forward' => 120, 'duration_backward' => 100]);
    $track->taxonomyActivities()->attach($activities['accessible-trails']->id);

    $changes = $this->service->align($track);

    expect($changes)->toBe(['added' => ['trails-for-everyone'], 'removed' => ['accessible-trails']])
        ->and(trackActivityIdentifiers($track))->toBe(['hiking', 'trails-for-everyone'])
        ->and(DB::table('taxonomy_activityables')->where('taxonomy_activity_id', $activities['hiking']->id)->value('duration_forward'))->toBe(120);
});

it('non cambia niente se la traccia è già allineata', function () {
    $activities = createInclusivityActivities();
    $track = inclusivityTrack([33, 20, 16], 'inclusivity-disabilities-physical');
    $track->taxonomyActivities()->attach([$activities['accessible-trails']->id, $activities['trails-for-everyone']->id]);
    $rows = DB::table('taxonomy_activityables')->orderBy('id')->get()->toArray();

    expect($this->service->align($track))->toBe(['added' => [], 'removed' => []])
        ->and(DB::table('taxonomy_activityables')->orderBy('id')->get()->toArray())->toEqual($rows);
});

it('changesFor dice cosa cambierebbe senza scrivere', function () {
    createInclusivityActivities();
    $track = inclusivityTrack([33, 20, 16]);

    expect($this->service->changesFor($track))->toBe(['added' => ['trails-for-everyone'], 'removed' => []])
        ->and(trackActivityIdentifiers($track))->toBe([]);
});

it("salta l'attività che non esiste ancora", function () {
    createInclusivityActivities(['accessible-trails']);
    $track = inclusivityTrack([33, 20, 16], 'inclusivity-difficulty-AE');

    expect($this->service->align($track))->toBe(['added' => ['accessible-trails'], 'removed' => []]);
});

it('pubblica le tracce: job AWS per traccia, tile e config.json una volta per app', function () {
    $first = inclusivityTrack();
    $second = inclusivityTrack(attributes: ['app_id' => $first->app_id]);
    DB::table('ec_tracks')->update(['updated_at' => '2026-01-01 00:00:00']);

    expect($this->service->publish([$first->id, $second->id]))->toBe([])
        ->and($first->fresh()->updated_at->year)->toBeGreaterThanOrEqual(2026)
        ->and($first->fresh()->updated_at->toDateString())->not->toBe('2026-01-01');

    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 2);
    Bus::assertDispatchedTimes(DispatcherAppPbfsDebouncedJob::class, 1);
    Bus::assertDispatchedTimes(UpdateAppConfigJob::class, 1);
});

it('un errore su una traccia non ferma le altre e torna al chiamante', function () {
    $first = inclusivityTrack();
    $second = inclusivityTrack(attributes: ['app_id' => $first->app_id]);
    config(['scout.driver' => 'inesistente']);

    $failures = $this->service->publish([$first->id, $second->id]);

    expect($failures)->toHaveCount(2)
        ->and($failures[0])->toContain("traccia {$first->id}");
    Bus::assertDispatched(UpdateAppConfigJob::class);
});

it('senza tracce non pubblica niente', function () {
    expect($this->service->publish([]))->toBe([]);

    Bus::assertNotDispatched(UniqueUpdateEcTrackAwsJob::class);
    Bus::assertNotDispatched(DispatcherAppPbfsDebouncedJob::class);
    Bus::assertNotDispatched(UpdateAppConfigJob::class);
});
