<?php

declare(strict_types=1);

use App\Jobs\RelinkProximityJob;
use App\Models\EcPoi;
use App\Models\User;
use App\Support\WarningPoi;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Jobs\BuildAppPoisGeojsonJob;
use Wm\WmPackage\Models\TaxonomyPoiType;

/*
 * I quattro avvisi che la redazione aveva su GeoHub tornano come POI (oc:9231).
 */

beforeEach(function () {
    resetIconSetMemory();
    putIconSet();
    Bus::fake();
    Http::fake();
    proximityApp();
    $this->author = User::factory()->create();
    // Il ponte c'è già, e resta com'è: il suo avviso è un POI a parte.
    $this->bridge = proximityPoi('9.2613 39.78', [
        'name' => ['it' => 'Ponte tibetano sul rio Nuluttu'], 'user_id' => $this->author->id,
    ]);
});

/** @return array<int, string> geohub_id ⇒ nome */
function restoredWarnings(): array
{
    return EcPoi::query()->whereNotNull('properties->geohub_id')->orderBy('id')->get()
        ->mapWithKeys(fn (EcPoi $poi) => [(int) $poi->properties['geohub_id'] => $poi->getTranslation('name', 'it')])->all();
}

function warningType(): TaxonomyPoiType
{
    return TaxonomyPoiType::where('identifier', WarningPoi::IDENTIFIER)->sole();
}

it('crea il type, i quattro avvisi e l\'icona, senza chiamare nessuno', function () {
    $bridge = $this->bridge->fresh()->toArray();

    $this->artisan('forestas:restore-geohub-warnings')->assertSuccessful();

    expect(restoredWarnings())->toBe([
        105639 => 'Frana', 106276 => 'Frana', 105640 => 'Vegetazione invadente', 106278 => 'Ponte Tibetano NON praticabile',
    ])
        ->and(warningType()->getTranslations('name'))->toEqual(['en' => 'Warnings', 'it' => 'Avvertenze'])
        ->and(warningType()->getAttribute('icon'))->toBe('txn-warning')
        ->and($this->bridge->fresh()->toArray())->toBe($bridge)
        ->and($this->bridge->taxonomyPoiTypes()->count())->toBe(0)
        ->and(Storage::disk('wmfe')->get(iconSetPath()))->toContain('txn-warning');

    foreach (EcPoi::query()->whereNotNull('properties->geohub_id')->get() as $poi) {
        expect($poi->taxonomyPoiTypes()->pluck('identifier')->all())->toBe(['warnings'])
            ->and($poi->properties)->not->toHaveKey('out_source_feature_id')
            ->and($poi->properties['description']['it'])->not->toBeEmpty()
            ->and($poi->user_id)->toBe($this->author->id)
            ->and((bool) $poi->global)->toBeTrue();
        Bus::assertDispatched(RelinkProximityJob::class, fn ($job) => $job->kind === 'poi' && $job->id === $poi->id);
    }
    $first = DB::selectOne("SELECT ST_X(geometry::geometry) x, ST_Y(geometry::geometry) y FROM ec_pois WHERE properties->>'geohub_id' = '105639'");
    expect([(float) $first->x, (float) $first->y])->toBe([8.379731923, 39.374565946]);
    Bus::assertDispatched(BuildAppPoisGeojsonJob::class);
    Http::assertNothingSent();
});

it('rilanciato non cambia nulla, nemmeno se un avviso è stato cancellato o modificato', function () {
    $this->artisan('forestas:restore-geohub-warnings')->assertSuccessful();
    EcPoi::query()->where('properties->geohub_id', 105639)->sole()->delete();
    $edited = EcPoi::query()->where('properties->geohub_id', 105640)->sole();
    EcPoi::withoutEvents(fn () => $edited->update(['name' => ['it' => 'Sentiero ripulito']]));

    $this->artisan('forestas:restore-geohub-warnings')->assertSuccessful();

    expect(restoredWarnings())->toBe([
        106276 => 'Frana', 105640 => 'Sentiero ripulito', 106278 => 'Ponte Tibetano NON praticabile',
    ])->and(TaxonomyPoiType::count())->toBe(1);
});

it('riusa il type creato a mano dalla redazione', function (string $identifier) {
    $manual = TaxonomyPoiType::withoutEvents(fn () => TaxonomyPoiType::create([
        'identifier' => $identifier, 'name' => ['it' => 'Avvertenze'], 'properties' => ['nota' => 'x'],
    ]));

    $this->artisan('forestas:restore-geohub-warnings')->assertSuccessful();

    expect(TaxonomyPoiType::count())->toBe(1)
        ->and(warningType()->id)->toBe($manual->id)
        ->and(warningType()->getAttribute('icon'))->toBe('txn-warning')
        ->and(warningType()->properties['nota'])->toBe('x')
        ->and(restoredWarnings())->toHaveCount(4);
})->with(['warnings', 'avvertenze']);

it('se l\'icona non si può scrivere si ferma prima di toccare il database', function () {
    Storage::disk('wmfe')->delete(iconSetPath());

    $this->artisan('forestas:restore-geohub-warnings')->assertFailed();

    expect(restoredWarnings())->toBe([])->and(TaxonomyPoiType::count())->toBe(0);
});

it('con --dry-run elenca e non scrive', function () {
    $icons = Storage::disk('wmfe')->get(iconSetPath());

    $this->artisan('forestas:restore-geohub-warnings --dry-run')
        ->expectsOutputToContain('Vegetazione invadente')
        ->assertSuccessful();

    expect(restoredWarnings())->toBe([])
        ->and(TaxonomyPoiType::count())->toBe(0)
        ->and(Storage::disk('wmfe')->get(iconSetPath()))->toBe($icons);
    Bus::assertNothingDispatched();
});

it('rilanciato completa un lancio interrotto dopo aver creato gli avvisi', function () {
    $this->artisan('forestas:restore-geohub-warnings')->assertSuccessful();
    Bus::fake();

    $this->artisan('forestas:restore-geohub-warnings')->assertSuccessful();

    Bus::assertDispatchedTimes(RelinkProximityJob::class, 4);
});
