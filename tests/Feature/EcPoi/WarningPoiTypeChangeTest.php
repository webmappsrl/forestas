<?php

declare(strict_types=1);

use App\Jobs\RepublishLinkedTracksJob;
use App\Services\ProximityLinksService;
use App\Support\WarningPoi;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\TaxonomyPoiType;

/*
 * Un POI già collegato che diventa un avviso, o smette di esserlo, cambia anche nel file delle sue
 * tracce (oc:9231). In Nova il type si può attaccare senza salvare il POI.
 */

beforeEach(function () {
    Bus::fake();
    [$this->warnings, $this->bridge] = TaxonomyPoiType::withoutEvents(fn () => [
        TaxonomyPoiType::create(['identifier' => WarningPoi::IDENTIFIER, 'name' => ['it' => 'Avvertenze']]),
        TaxonomyPoiType::create(['identifier' => 'bridge', 'name' => ['it' => 'Ponte']]),
    ]);
    $this->track = proximityTrack('9 40.5 0, 9.1 40.5 0');
    $this->poi = proximityPoi('9.05 40.499');
    app(ProximityLinksService::class)->relinkPoi($this->poi->id);
});

function assertTrackRepublishedTimes(int $times): void
{
    Bus::assertDispatchedTimes(RepublishLinkedTracksJob::class, $times);
    Bus::assertDispatched(RepublishLinkedTracksJob::class, fn ($job) => $job->trackIds === [test()->track->id] && $job->afterCommit === true);
}

it('ripubblica le tracce quando il type si aggiunge e quando si toglie', function () {
    $this->poi->taxonomyPoiTypes()->attach($this->warnings->id);
    assertTrackRepublishedTimes(1);

    $this->poi->taxonomyPoiTypes()->detach($this->warnings->id);
    assertTrackRepublishedTimes(2);
});

it('non ripubblica nulla per un altro type o per un POI senza tracce', function () {
    $this->poi->taxonomyPoiTypes()->attach($this->bridge->id);
    DB::table('ec_poi_ec_track')->delete();
    $this->poi->taxonomyPoiTypes()->attach($this->warnings->id);

    Bus::assertNotDispatched(RepublishLinkedTracksJob::class);
});
