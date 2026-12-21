<?php

declare(strict_types=1);

use App\Console\Commands\AssignHighRoutesCommand;
use App\Jobs\UniqueUpdateEcTrackAwsJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Wm\WmPackage\Jobs\BuildAppPoisGeojsonJob;
use Wm\WmPackage\Jobs\Pbf\DispatcherAppPbfsDebouncedJob;
use Wm\WmPackage\Jobs\TaxonomyWhere\RegenerateTaxonomyWhereOutputsJob;
use Wm\WmPackage\Jobs\Track\UpdateEcTrackAwsJob;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyTerm;
use Wm\WmPackage\Services\AppIconsService;

/*
 * `forestas:assign-high-routes` (oc:9182): «Alte vie» ai sentieri con quota massima DEM oltre i
 * 1000 m. Nessun test parla con il servizio DEM: dove serve, la risposta è finta.
 */

uses(RefreshDatabase::class);

/** I job della pubblicazione: quelli finti in `tests/TestCase.php` più le tile dell'app. */
function highRoutesFakeBus(): void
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

beforeEach(function () {
    // La pubblicazione accoda job verso AWS e riscrive le icone dell'app: nei test non parte.
    highRoutesFakeBus();
    Queue::fake();
    $this->mock(AppIconsService::class)->shouldReceive('writeIconsOnAws')->byDefault();

    $routeType = TaxonomyTerm::create([
        'identifier' => 'route-type',
        'name' => ['it' => 'Tipo percorso'],
        'single_choice' => true,
    ]);
    foreach (['route-type-trail' => 'Sentiero', 'route-type-itinerary' => 'Itinerario', 'route-type-walk' => 'Cammino'] as $identifier => $name) {
        TaxonomyTerm::create(['parent_id' => $routeType->id, 'identifier' => $identifier, 'name' => ['it' => $name]]);
    }
});

/**
 * Una traccia con la quota massima del DEM data e il tipo di percorso dato. `null` come quota:
 * traccia senza `dem_data`; `null` come tipo: traccia senza termine `route-type`.
 */
function highRoutesTrack(?float $eleMax, ?string $routeType = 'route-type-trail', array $properties = []): EcTrack
{
    if ($eleMax !== null) {
        $properties['dem_data'] = ['ele_max' => $eleMax];
    }
    // La factory sta nel package: `App\Models\EcTrack::factory()` la cercherebbe nello shard.
    $track = EcTrack::factory()->createQuietly(['osmid' => null, 'properties' => $properties]);
    if ($routeType !== null) {
        $track->taxonomyTerms()->attach(TaxonomyTerm::where('identifier', $routeType)->sole()->id);
    }

    return $track;
}

/** @return list<string> */
function highRoutesIdentifiers(EcTrack $track): array
{
    return $track->fresh()->taxonomyActivities()->pluck('identifier')->sort()->values()->all();
}

function hasHighRoutes(EcTrack $track): bool
{
    return in_array(AssignHighRoutesCommand::IDENTIFIER, highRoutesIdentifiers($track), true);
}

it('dà high-routes ai soli sentieri oltre i 1000 m', function () {
    $above = highRoutesTrack(1001);
    $highest = highRoutesTrack(1818);
    $atThreshold = highRoutesTrack(1000);
    // '998' > '1000' fra stringhe: la quota va confrontata come numero.
    $below = highRoutesTrack(998);
    $itinerary = highRoutesTrack(1500, 'route-type-itinerary');
    $walk = highRoutesTrack(1500, 'route-type-walk');
    $noRouteType = highRoutesTrack(1500, null);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    expect(hasHighRoutes($above))->toBeTrue()
        ->and(hasHighRoutes($highest))->toBeTrue()
        ->and(hasHighRoutes($atThreshold))->toBeFalse()
        ->and(hasHighRoutes($below))->toBeFalse()
        ->and(hasHighRoutes($itinerary))->toBeFalse()
        ->and(hasHighRoutes($walk))->toBeFalse()
        ->and(hasHighRoutes($noRouteType))->toBeFalse();
});

it("crea l'attività con nomi, icona e senza provenienza Drupal", function () {
    highRoutesTrack(1200);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    $activity = TaxonomyActivity::where('identifier', 'high-routes')->sole();
    expect($activity->getTranslation('name', 'it'))->toBe('Alte vie')
        ->and($activity->getTranslation('name', 'en'))->toBe('High routes')
        ->and($activity->getAttribute('icon'))->toBe('txn-mountain')
        ->and($activity->properties['source_id'] ?? null)->toBeNull()
        // Non diventa un'attività primaria.
        ->and(TaxonomyTerm::where('identifier', 'like', '%high-routes%')->exists())->toBeFalse();
});

it('non toglie né cambia le altre attività della traccia', function () {
    $hiking = TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::create(['identifier' => 'hiking', 'name' => 'Escursionismo']));
    $track = highRoutesTrack(1200);
    $track->taxonomyActivities()->attach($hiking->id);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    expect(highRoutesIdentifiers($track))->toBe(['high-routes', 'hiking']);
});

it('è idempotente e non toglie le assegnazioni a mano', function () {
    highRoutesTrack(1200);
    $manual = highRoutesTrack(500);
    $activity = TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::create(['identifier' => 'high-routes', 'name' => 'Alte vie']));
    $manual->taxonomyActivities()->attach($activity->id);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();
    $rows = DB::table('taxonomy_activityables')->orderBy('taxonomy_activityable_id')->get(['taxonomy_activity_id', 'taxonomy_activityable_id'])->all();

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    expect(DB::table('taxonomy_activityables')->orderBy('taxonomy_activityable_id')->get(['taxonomy_activity_id', 'taxonomy_activityable_id'])->all())
        ->toEqual($rows)
        ->and(hasHighRoutes($manual))->toBeTrue();
});

it('--dry-run non scrive e non chiama il DEM', function () {
    Http::fake();
    $track = highRoutesTrack(1200);
    highRoutesTrack(null);

    $this->artisan('forestas:assign-high-routes', ['--dry-run' => true, '--pause' => 0])
        ->expectsOutputToContain("Alte vie a: {$track->id} ")
        ->expectsOutputToContain('Sentieri senza DEM da calcolare: 1')
        ->assertSuccessful();

    Http::assertNothingSent();
    expect(TaxonomyActivity::where('identifier', 'high-routes')->exists())->toBeFalse()
        ->and(DB::table('taxonomy_activityables')->count())->toBe(0);
});

/** Una risposta del servizio DEM, sul modello di quella vera; senza quota se `$eleMax` è null. */
function highRoutesDemResponse(?float $eleMax): array
{
    $properties = [
        'distance' => 12.4, 'ascent' => 640, 'descent' => 610, 'ele_min' => 420,
        'duration_forward_hiking' => 240, 'duration_backward_hiking' => 230,
    ];
    if ($eleMax !== null) {
        $properties['ele_max'] = $eleMax;
    }

    return [
        'type' => 'Feature',
        'properties' => $properties,
        'geometry' => ['type' => 'MultiLineString', 'coordinates' => [[[9.1, 40.1, 420], [9.2, 40.2, 1200]]]],
    ];
}

it('calcola il DEM che manca e poi applica la regola', function () {
    Http::fake(['*' => Http::response(highRoutesDemResponse(1200))]);
    $track = highRoutesTrack(null, 'route-type-trail', ['forestas' => ['nid' => 1]]);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    $properties = $track->fresh()->properties;
    expect($properties['dem_data']['ele_max'])->toEqual(1200)
        ->and($properties['dem_data']['duration_forward'])->toEqual(240)
        // Le altre chiavi di `properties` restano come erano.
        ->and($properties['forestas'])->toBe(['nid' => 1])
        ->and(hasHighRoutes($track))->toBeTrue();
});

it("non ricalcola il DEM che c'è già", function () {
    Http::fake();
    highRoutesTrack(1200);
    highRoutesTrack(800);
    // Il DEM si calcola solo per i sentieri.
    highRoutesTrack(null, 'route-type-itinerary');

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    Http::assertNothingSent();
});

it('un DEM fallito non ferma gli altri', function () {
    Http::fakeSequence()
        ->push(['message' => 'errore'], 500)
        ->push(highRoutesDemResponse(1100));
    $failed = highRoutesTrack(null);
    $computed = highRoutesTrack(null);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])
        ->expectsOutputToContain("DEM non calcolato per la traccia {$failed->id}")
        ->assertFailed();

    expect(hasHighRoutes($computed))->toBeTrue()
        ->and(hasHighRoutes($failed))->toBeFalse()
        ->and($failed->fresh()->properties)->not->toHaveKey('dem_data');
});

it('una risposta senza ele_max conta come fallita', function () {
    Http::fake(['*' => Http::response(highRoutesDemResponse(null))]);
    $track = highRoutesTrack(null);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])
        ->expectsOutputToContain("DEM non calcolato per la traccia {$track->id}")
        ->assertFailed();

    expect(hasHighRoutes($track))->toBeFalse()
        ->and($track->fresh()->properties)->not->toHaveKey('dem_data');
});

it('pubblica solo le tracce che ricevono Alte vie', function () {
    $above = highRoutesTrack(1200);
    highRoutesTrack(800);
    $appId = (int) $above->app_id;
    $this->mock(AppIconsService::class)->shouldReceive('writeIconsOnAws')->once()->with($appId);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 1);
    Bus::assertDispatched(
        UniqueUpdateEcTrackAwsJob::class,
        fn (UniqueUpdateEcTrackAwsJob $job) => $job->uniqueId() === 'unique-update-ectrack-aws-'.$above->id
    );
    Bus::assertDispatchedTimes(DispatcherAppPbfsDebouncedJob::class, 1);
    Bus::assertDispatched(DispatcherAppPbfsDebouncedJob::class, fn (DispatcherAppPbfsDebouncedJob $job) => $job->appId === $appId);
    Bus::assertDispatchedTimes(UpdateAppConfigJob::class, 1);
    Bus::assertDispatched(UpdateAppConfigJob::class, fn (UpdateAppConfigJob $job) => $job->appId === $appId);
});

it('un secondo lancio non ripubblica nulla', function () {
    highRoutesTrack(1200);
    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    highRoutesFakeBus();
    $this->mock(AppIconsService::class)->shouldNotReceive('writeIconsOnAws');

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    Bus::assertNotDispatched(UniqueUpdateEcTrackAwsJob::class);
    Bus::assertNotDispatched(DispatcherAppPbfsDebouncedJob::class);
    Bus::assertNotDispatched(UpdateAppConfigJob::class);
});

it('pubblica anche le tracce a cui ha calcolato il DEM, senza darle Alte vie', function () {
    Http::fake(['*' => Http::response(highRoutesDemResponse(800))]);
    $track = highRoutesTrack(null);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    expect(hasHighRoutes($track))->toBeFalse();
    Bus::assertDispatched(
        UniqueUpdateEcTrackAwsJob::class,
        fn (UniqueUpdateEcTrackAwsJob $job) => $job->uniqueId() === 'unique-update-ectrack-aws-'.$track->id
    );
    Bus::assertDispatchedTimes(DispatcherAppPbfsDebouncedJob::class, 1);
});

it('aggiorna updated_at delle sole tracce toccate', function () {
    $yesterday = now()->subDay()->startOfSecond();
    $touched = highRoutesTrack(1200);
    $untouched = highRoutesTrack(800);
    DB::table('ec_tracks')->update(['updated_at' => $yesterday]);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    // Le app e gli export incrementali scelgono le tracce da riscaricare con `updated_at`.
    expect($touched->fresh()->updated_at->greaterThan($yesterday))->toBeTrue()
        ->and($untouched->fresh()->updated_at->equalTo($yesterday))->toBeTrue();
});

it('lascia fuori i sentieri spariti da Drupal', function () {
    $deleted = highRoutesTrack(1500, 'route-type-trail', ['forestas' => ['deleted_from_source' => true]]);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    expect(hasHighRoutes($deleted))->toBeFalse();
});

it('--republish ripubblica le tracce con Alte vie, senza DEM né assegnazioni', function () {
    Http::fake();
    $activity = TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::create(['identifier' => 'high-routes', 'name' => 'Alte vie']));
    $assigned = highRoutesTrack(1200);
    $manual = highRoutesTrack(500);
    $assigned->taxonomyActivities()->attach($activity->id);
    $manual->taxonomyActivities()->attach($activity->id);
    $notYet = highRoutesTrack(1300);
    highRoutesTrack(null);

    $this->artisan('forestas:assign-high-routes', ['--republish' => true, '--pause' => 0])->assertSuccessful();

    Http::assertNothingSent();
    expect(hasHighRoutes($notYet))->toBeFalse();
    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 2);
    Bus::assertDispatchedTimes(UpdateAppConfigJob::class, 1);
});

it('un errore di pubblicazione non ferma il resto e fa uscire con errore', function () {
    highRoutesTrack(1200);
    $this->mock(AppIconsService::class)->shouldReceive('writeIconsOnAws')->andThrow(new RuntimeException('S3 giù'));

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])
        ->expectsOutputToContain('Pubblicazione non riuscita')
        ->assertFailed();

    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 1);
    Bus::assertDispatchedTimes(DispatcherAppPbfsDebouncedJob::class, 1);
    Bus::assertDispatchedTimes(UpdateAppConfigJob::class, 1);
});

it("non crea l'attività se nessun sentiero la riceve", function () {
    highRoutesTrack(800);

    $this->artisan('forestas:assign-high-routes', ['--pause' => 0])->assertSuccessful();

    // Un'attività senza tracce sarebbe un'opzione vuota nel filtro di Nova.
    expect(TaxonomyActivity::where('identifier', 'high-routes')->exists())->toBeFalse();
});
