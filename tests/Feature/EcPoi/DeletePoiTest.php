<?php

declare(strict_types=1);

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\EcPoi;
use App\Models\User;
use App\Services\ProximityLinksService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\TaxonomyPoiType;
use Wm\WmPackage\Services\RolesAndPermissionsService;

use function Pest\Laravel\deleteJson;

/*
 * In Forestas un POI si cancella anche se è collegato a delle tracce, perché i collegamenti li
 * calcola il sistema (oc:9231). Da Nova se ne cancella uno alla volta.
 */

beforeEach(function () {
    RolesAndPermissionsService::seedDatabase();
    $user = User::factory()->create();
    $user->assignRole('Administrator');
    $this->actingAs($user);

    $this->first = proximityTrack('9 40.5 0, 9.1 40.5 0');
    $this->second = proximityTrack('9 40.501 0, 9.1 40.501 0');
    $this->poi = proximityPoi('9.05 40.499');
    $this->other = proximityPoi('9.06 40.499');
    foreach ([$this->poi, $this->other] as $poi) {
        app(ProximityLinksService::class)->relinkPoi($poi->id);
    }
});

it('cancella da Nova un POI collegato e ripubblica le sue tracce', function () {
    DB::table('ec_tracks')->update(['updated_at' => '2020-01-01 00:00:00']);

    deleteJson('/nova-api/ec-pois?resources[]='.$this->poi->id)->assertSuccessful();

    expect(EcPoi::find($this->poi->id))->toBeNull()
        ->and(array_unique(array_column(poiTrackPairs(), 0)))->toBe([$this->other->id])
        ->and(array_column(poiTrackPairs(), 1))->toBe([$this->first->id, $this->second->id]);
    foreach ([$this->first, $this->second] as $track) {
        expect($track->fresh()->updated_at->isToday())->toBeTrue();
        Bus::assertDispatched(UniqueUpdateEcTrackAwsJob::class, fn ($job) => $job->uniqueId() === "unique-update-ectrack-aws-{$track->id}");
    }
});

it('toglie anche il poi type, che dopo si può cancellare', function () {
    $type = TaxonomyPoiType::query()->create(['name' => ['it' => 'Avvertenze'], 'identifier' => 'warnings']);
    $this->poi->taxonomyPoiTypes()->attach($type->id);
    $this->other->taxonomyPoiTypes()->attach($type->id);

    $this->poi->delete();

    expect(DB::table('taxonomy_poi_typeables')->pluck('taxonomy_poi_typeable_id')->all())->toBe([$this->other->id]);

    $this->other->delete();

    expect($type->delete())->toBeTrue();
});

it('se la cancellazione non riesce i collegamenti restano', function (Closure $listener, bool $throws) {
    $before = poiTrackPairs();
    EcPoi::deleting($listener);

    $result = null;
    try {
        $result = $this->poi->delete();
        expect($throws)->toBeFalse();
    } catch (RuntimeException) {
        expect($throws)->toBeTrue();
    }

    expect($result)->not->toBeTrue()
        ->and(EcPoi::find($this->poi->id))->not->toBeNull()
        ->and(poiTrackPairs())->toBe($before);
    Bus::assertNotDispatched(UniqueUpdateEcTrackAwsJob::class);
})->with([
    'eccezione' => [fn () => throw new RuntimeException('no'), true],
    'annullata da un listener' => [fn () => false, false],
]);

it('rifiuta la cancellazione di più POI insieme, senza cancellarne nessuno', function (Closure $query) {
    deleteJson('/nova-api/ec-pois?'.$query($this->poi->id, $this->other->id))
        ->assertStatus(500)
        ->assertJsonFragment(['message' => __('Points of interest are deleted one at a time: select only one.')]);

    expect(EcPoi::count())->toBe(2)->and(poiTrackPairs())->toHaveCount(4);
})->with([
    'due selezionati' => [fn (int $a, int $b) => "resources[]={$a}&resources[]={$b}"],
    'seleziona tutti' => [fn () => 'resources=all'],
]);

it('dice in italiano che si cancella un POI alla volta', function () {
    expect(__('Points of interest are deleted one at a time: select only one.', [], 'it'))
        ->toBe('I POI si cancellano uno alla volta: selezionane uno solo.');
});
