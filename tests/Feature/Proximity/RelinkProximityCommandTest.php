<?php

declare(strict_types=1);

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Services\ProximityLinksService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * I collegamenti dei contenuti creati in Nova prima del ricalcolo automatico (oc:9231).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->track = proximityTrack('9 40.5 0, 9.1 40.5 0');
    $this->neighbour = proximityTrack('9.05 40.4 0, 9.05 40.6 0');
    $this->poi = proximityPoi('9.02 40.499');
    // Già a posto: nessun vicino e nessun collegamento.
    $this->alone = proximityTrack('8 39 0, 8.1 39 0');
});

/** @return list<string> */
function republishedTracks(): array
{
    return Bus::dispatched(UniqueUpdateEcTrackAwsJob::class)->map(fn ($job) => $job->uniqueId())->sort()->values()->all();
}

it('collega POI e tracce creati senza eventi e ripubblica solo chi cambia', function () {
    $this->artisan('forestas:relink-proximity')->assertSuccessful();

    expect(array_map(fn ($pair) => array_slice($pair, 0, 2), poiTrackPairs()))->toBe([[$this->poi->id, $this->track->id]])
        ->and(relatedTrackPairs())->toHaveCount(2)
        ->and(republishedTracks())->toBe([
            "unique-update-ectrack-aws-{$this->track->id}", "unique-update-ectrack-aws-{$this->neighbour->id}",
        ]);

    Bus::fake();
    $this->artisan('forestas:relink-proximity')->assertSuccessful();
    expect(republishedTracks())->toBe([]);
});

it('salva una copia dei collegamenti prima di scrivere', function () {
    DB::table('ec_poi_ec_track')->insert(['ec_poi_id' => $this->poi->id, 'ec_track_id' => $this->alone->id, 'order' => 5]);

    $this->artisan('forestas:relink-proximity')->assertSuccessful();

    $files = Storage::disk('local')->files('proximity-links');
    $copy = json_decode(Storage::disk('local')->get($files[0]), true);
    expect($files)->toHaveCount(1)
        ->and($copy['ec_poi_ec_track'])->toHaveCount(1)
        ->and($copy['ec_poi_ec_track'][0])->toMatchArray(['ec_poi_id' => $this->poi->id, 'ec_track_id' => $this->alone->id, 'order' => 5])
        ->and($copy['ec_track_related_tracks'])->toBe([]);
});

it('si ferma se la copia non si può salvare', function () {
    Storage::shouldReceive('disk->put')->andReturnFalse();

    $this->artisan('forestas:relink-proximity')->assertFailed();

    expect(poiTrackPairs())->toBe([]);
});

it('con --dry-run elenca e non scrive', function () {
    $this->artisan('forestas:relink-proximity --dry-run')
        ->expectsOutputToContain((string) $this->track->id)
        ->assertSuccessful();

    expect(poiTrackPairs())->toBe([])
        ->and(Storage::disk('local')->files('proximity-links'))->toBe([])
        ->and(republishedTracks())->toBe([]);
});

it('con gli id passa solo quelli', function () {
    $this->artisan('forestas:relink-proximity', ['--track' => [$this->neighbour->id]])->assertSuccessful();

    expect(poiTrackPairs())->toBe([])->and(relatedTrackPairs())->toHaveCount(2);
});

it('un errore su un elemento non ferma gli altri', function () {
    $service = Mockery::mock(ProximityLinksService::class)->makePartial();
    $service->shouldReceive('relinkPoi')->andThrow(new RuntimeException('geometria rotta'));
    $this->app->instance(ProximityLinksService::class, $service);

    $this->artisan('forestas:relink-proximity')
        ->expectsOutputToContain("POI {$this->poi->id}: geometria rotta")
        ->assertFailed();

    expect(relatedTrackPairs())->toHaveCount(2);
});

it('con --republish ripubblica anche ciò che è già a posto, dopo un lancio interrotto', function () {
    $this->artisan('forestas:relink-proximity')->assertSuccessful();
    Bus::fake();
    // Con il Bus finto i job di prima non partono mai e terrebbero il lock di unicità.
    Cache::forgetDriver('redis');

    $this->artisan('forestas:relink-proximity --republish')->assertSuccessful();

    expect(republishedTracks())->toHaveCount(3);
});
