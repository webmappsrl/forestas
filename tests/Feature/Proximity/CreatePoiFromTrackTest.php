<?php

declare(strict_types=1);

use App\Models\EcPoi;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Wm\WmPackage\Services\RolesAndPermissionsService;

use function Pest\Laravel\postJson;

/*
 * Il POI creato dalla mappa di una traccia (oc:9231). Il package lo collegherebbe a quella traccia;
 * in Forestas decide solo la vicinanza.
 */

beforeEach(function () {
    Http::fake(['*' => Http::response(['ele' => 100])]);
    RolesAndPermissionsService::seedDatabase();
    $user = User::factory()->create();
    $user->assignRole('Administrator');
    $this->actingAs($user);
    $this->track = proximityTrack('9 40.5 0, 9.1 40.5 0');
    $this->neighbour = proximityTrack('9 40.501 0, 9.1 40.501 0');
});

function createPoiFromTrackMap(float $lon, float $lat): EcPoi
{
    $track = test()->track;
    $query = http_build_query([
        'editing' => 'true', 'editMode' => 'create', 'viaResource' => 'ec-tracks', 'viaResourceId' => $track->id,
    ]);
    postJson("/nova-api/ec-pois?{$query}", [
        'name' => ['it' => 'Frana'],
        'translations_name_it' => 'Frana',
        'app' => $track->app_id,
        'user' => auth()->id(),
        'global' => true,
        'geometry' => json_encode(['type' => 'Point', 'coordinates' => [$lon, $lat]]),
    ])->assertCreated();

    return EcPoi::query()->latest('id')->firstOrFail();
}

it('si collega una volta sola a ogni traccia entro il chilometro', function () {
    $poi = createPoiFromTrackMap(9.05, 40.499);

    expect(array_map(fn ($pair) => array_slice($pair, 0, 2), poiTrackPairs()))
        ->toBe([[$poi->id, $this->track->id], [$poi->id, $this->neighbour->id]]);
});

it('messo a più di un chilometro non resta collegato alla traccia di partenza', function () {
    createPoiFromTrackMap(9.05, 40.45);

    expect(poiTrackPairs())->toBe([]);
});
