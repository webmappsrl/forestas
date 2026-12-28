<?php

declare(strict_types=1);

use App\Jobs\Import\CalculateNearbyTracksChunkJob;
use App\Jobs\Import\CalculatePoiTracksChunkJob;
use App\Services\ProximityLinksService;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\App;

/*
 * I collegamenti per vicinanza di un solo elemento (oc:9231): stesse regole e stessi raggi
 * dell'import, senza toccare le righe degli altri. Un centesimo di grado di latitudine è circa 1,1 km.
 */

const BASE_LINE = '9 40.5 0, 9.1 40.5 0';
const FAR_LINE = '9 40.6 0, 9.1 40.6 0';

it('links a poi only to tracks of the same app within the radius', function () {
    $near = proximityTrack(BASE_LINE);
    proximityTrack(FAR_LINE);
    proximityTrack(BASE_LINE, ['app_id' => App::factory()->createQuietly(['id' => 2])->id]);
    $poi = proximityPoi('9.05 40.499');

    $change = app(ProximityLinksService::class)->relinkPoi($poi->id);

    $pairs = poiTrackPairs();
    expect($pairs)->toHaveCount(1)
        ->and(array_slice($pairs[0], 0, 2))->toBe([$poi->id, $near->id])
        ->and($pairs[0][2])->toBeGreaterThan(100)->toBeLessThan(120)
        ->and($change->trackIds)->toBe([$near->id])
        ->and($change->changed)->toBeTrue();
});

it('moving a poi replaces its links and reports old and new tracks', function () {
    $first = proximityTrack(BASE_LINE);
    $second = proximityTrack(FAR_LINE);
    $poi = proximityPoi('9.05 40.499');
    app(ProximityLinksService::class)->relinkPoi($poi->id);

    DB::update("UPDATE ec_pois SET geometry = ST_GeomFromText('POINT Z(9.05 40.599 0)', 4326) WHERE id = ?", [$poi->id]);
    $change = app(ProximityLinksService::class)->relinkPoi($poi->id);

    expect(array_column(poiTrackPairs(), 1))->toBe([$second->id])
        ->and($change->trackIds)->toBe([$first->id, $second->id])
        ->and($change->changed)->toBeTrue()
        ->and(app(ProximityLinksService::class)->relinkPoi($poi->id)->changed)->toBeFalse();
});

it('links a track to pois and to nearby tracks in both directions', function () {
    $neighbour = proximityTrack('9.05 40.4 0, 9.05 40.6 0');
    $poi = proximityPoi('9.02 40.499');
    $track = proximityTrack(BASE_LINE);

    $change = app(ProximityLinksService::class)->relinkTrack($track->id);

    expect(array_map(fn ($pair) => array_slice($pair, 0, 2), poiTrackPairs()))->toBe([[$poi->id, $track->id]])
        ->and(relatedTrackPairs())->toBe([[$neighbour->id, $track->id], [$track->id, $neighbour->id]])
        ->and($change->trackIds)->toBe([$neighbour->id, $track->id])
        ->and($change->changed)->toBeTrue();
});

it('does not touch links between other elements', function () {
    $a = proximityTrack(FAR_LINE);
    $b = proximityTrack(BASE_LINE);
    $otherPoi = proximityPoi('9.05 40.599');
    // Righe che il calcolo non scriverebbe: se restano, nessuno le ha toccate.
    DB::table('ec_poi_ec_track')->insert(['ec_poi_id' => $otherPoi->id, 'ec_track_id' => $a->id, 'order' => 7]);
    $c = proximityTrack('8 39 0, 8.1 39 0');
    DB::table('ec_track_related_tracks')->insert(['ec_track_id' => $a->id, 'related_track_id' => $c->id]);
    $poi = proximityPoi('9.05 40.499');

    app(ProximityLinksService::class)->relinkPoi($poi->id);
    app(ProximityLinksService::class)->relinkTrack($b->id);

    expect(poiTrackPairs())->toContain([$otherPoi->id, $a->id, 7])->toHaveCount(2)
        ->and(relatedTrackPairs())->toBe([[$a->id, $c->id]]);
});

it('gives the same rows as the import job', function () {
    $tracks = [
        proximityTrack(BASE_LINE)->id,
        proximityTrack('9.05 40.4 0, 9.05 40.6 0')->id,
        proximityTrack('9.05 40.505 0, 9.06 40.505 0')->id,
    ];
    $pois = [proximityPoi('9.05 40.499')->id, proximityPoi('9.051 40.507')->id, proximityPoi('9.5 40.9')->id];
    (new CalculatePoiTracksChunkJob($pois))->handle();
    (new CalculateNearbyTracksChunkJob($tracks))->handle();
    $expected = [poiTrackPairs(), relatedTrackPairs()];
    expect($expected[0])->not->toBeEmpty()->and($expected[1])->not->toBeEmpty();

    DB::table('ec_poi_ec_track')->delete();
    DB::table('ec_track_related_tracks')->delete();
    foreach ($pois as $id) {
        app(ProximityLinksService::class)->relinkPoi($id);
    }
    $fromPois = poiTrackPairs();
    foreach ($tracks as $id) {
        app(ProximityLinksService::class)->relinkTrack($id);
    }

    expect($fromPois)->toBe($expected[0])
        ->and([poiTrackPairs(), relatedTrackPairs()])->toBe($expected);
});

it('write false reports the change without writing', function () {
    $track = proximityTrack(BASE_LINE);
    $poi = proximityPoi('9.05 40.499');

    $ofPoi = app(ProximityLinksService::class)->relinkPoi($poi->id, write: false);
    $ofTrack = app(ProximityLinksService::class)->relinkTrack($track->id, write: false);

    expect($ofPoi->changed)->toBeTrue()
        ->and($ofPoi->trackIds)->toBe([$track->id])
        ->and($ofTrack->changed)->toBeTrue()
        ->and(poiTrackPairs())->toBe([]);
});

it('poi far from every track has no links', function () {
    proximityTrack(BASE_LINE);
    $poi = proximityPoi('8 39');

    $change = app(ProximityLinksService::class)->relinkPoi($poi->id);

    expect(poiTrackPairs())->toBe([])
        ->and($change->trackIds)->toBe([])
        ->and($change->changed)->toBeFalse();
});

it('dice che è cambiato anche quando cambia solo la distanza, che decide l\'ordine', function () {
    $track = proximityTrack('9 40.5 0, 9.1 40.5 0');
    $poi = proximityPoi('9.05 40.499');
    $service = app(ProximityLinksService::class);
    $service->relinkPoi($poi->id);
    expect($service->relinkPoi($poi->id)->changed)->toBeFalse()
        ->and($service->relinkTrack($track->id)->changed)->toBeFalse();

    DB::table('ec_pois')->where('id', $poi->id)->update(['geometry' => DB::raw("ST_GeogFromText('SRID=4326;POINT Z(9.05 40.497 0)')")]);

    expect($service->relinkTrack($track->id, write: false)->changed)->toBeTrue()
        ->and($service->relinkPoi($poi->id)->changed)->toBeTrue();
});

/*
 * Con punti ripetuti nella linea ST_DWithin su geography (PostGIS 3.5.3) risponde vero anche a più di un
 * chilometro. È il caso delle tracce 279 e 662, ridotto ai punti che bastano a riprodurlo.
 */
it('does not link tracks beyond the radius when a line has repeated points', function () {
    $track = proximityTrack('8.71763 39.44513 0, 8.71763 39.44513 0');
    proximityTrack('8.73604 39.4468 0, 8.68059 39.39264 0, 8.68059 39.39264 0');

    $change = app(ProximityLinksService::class)->relinkTrack($track->id);

    expect(relatedTrackPairs())->toBe([])
        ->and($change->trackIds)->toBe([$track->id]);
});
