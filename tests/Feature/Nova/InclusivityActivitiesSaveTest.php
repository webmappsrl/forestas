<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Models\User;
use App\Nova\EcTrack as EcTrackResource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Tabs\TabsGroup;
use Wm\WmPackage\Jobs\Pbf\DispatcherAppPbfsDebouncedJob;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\TaxonomyTerm;
use Wm\WmPackage\Services\RolesAndPermissionsService;

use function Pest\Laravel\putJson;

/*
 * Al salvataggio in Nova le due attività dell'inclusività seguono i dati (oc:9216). Richieste
 * vere, come quelle del browser: Nova scrive le relazioni dopo il modello, ed è lì che si gioca.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['filesystems.disks.s3.region' => 'eu-west-1', 'filesystems.disks.wmfe.region' => 'eu-west-1']);
    Storage::fake('wmfe');
    Storage::fake('s3');
    fakeInclusivityPublishing();
    RolesAndPermissionsService::seedDatabase();
    createInclusivityTaxonomies();
    $this->activities = createInclusivityActivities();
    $this->novaApp = App::factory()->createQuietly(['map_bbox' => '[10.39637,43.71683,10.52729,43.84512]']);

    $this->editor = User::factory()->create();
    $this->editor->assignRole('Administrator');
    $this->actingAs($this->editor);
});

/**
 * Salva la traccia dal form. Il form manda sempre la selezione delle attività: senza un elenco
 * esplicito, quelle che la traccia ha già.
 *
 * @param  array<string, mixed>  $input
 * @param  list<string>|null  $selected
 */
function saveInclusivityTrack(EcTrack $track, array $input, ?array $selected = null): void
{
    $selected ??= trackActivityIdentifiers($track);
    $ids = array_map(fn (string $identifier) => test()->activities[$identifier]->id, $selected);

    putJson("/nova-api/ec-tracks/{$track->id}", [
        'name' => ['it' => 'Sentiero di prova'],
        'app' => test()->novaApp->id,
        'user' => test()->editor->id,
        'forestas_inclusivity_physical' => $track->forestas_inclusivity_physical,
        'forestas_inclusivity_aids' => $track->forestas_inclusivity_aids,
        'forestas_inclusivity_digital' => $track->forestas_inclusivity_digital,
        'legacy_taxonomy_activities' => implode(',', $ids),
        ...$input,
    ])->assertSuccessful();
}

function inclusivityNovaTrack(array $scores = [null, null, null], ?string $term = null): EcTrack
{
    return inclusivityTrack($scores, $term, ['app_id' => test()->novaApp->id]);
}

it('accende «Sentieri per tutti» cambiando solo i punteggi', function () {
    $track = inclusivityNovaTrack();

    saveInclusivityTrack($track, [
        'forestas_inclusivity_physical' => 33,
        'forestas_inclusivity_aids' => 20,
        'forestas_inclusivity_digital' => 16,
    ]);

    expect(trackActivityIdentifiers($track))->toBe(['trails-for-everyone']);
});

it('spegne «Sentieri per tutti» svuotando un punteggio', function () {
    $track = inclusivityNovaTrack([33, 20, 16]);
    $track->taxonomyActivities()->attach($this->activities['trails-for-everyone']->id);

    saveInclusivityTrack($track, ['forestas_inclusivity_digital' => null]);

    expect(trackActivityIdentifiers($track))->toBe([]);
});

it('toglie «Sentieri per tutti» scelta a mano senza la classe', function () {
    $track = inclusivityNovaTrack();

    saveInclusivityTrack($track, [], ['hiking', 'trails-for-everyone']);

    expect(trackActivityIdentifiers($track))->toBe(['hiking']);
});

it('rimette «Sentieri accessibili» deselezionata se i dati ci sono', function () {
    $track = inclusivityNovaTrack(term: 'inclusivity-disabilities-physical');
    $track->taxonomyActivities()->attach($this->activities['accessible-trails']->id);

    saveInclusivityTrack($track, [], ['hiking']);

    expect(trackActivityIdentifiers($track))->toBe(['accessible-trails', 'hiking']);
});

it('«Sentieri accessibili» segue disabilità e grado cambiati dal form', function (string $taxonomy, string $term) {
    // I campi delle tassonomie compaiono solo se la famiglia è accesa nell'app della traccia.
    TaxonomyTerm::where('identifier', $taxonomy)->sole()->apps()->attach($this->novaApp->id);
    $termId = TaxonomyTerm::where('identifier', $term)->sole()->id;
    $field = 'taxonomy_'.str_replace('-', '_', $taxonomy);
    $track = inclusivityNovaTrack();

    saveInclusivityTrack($track, [$field => (string) $termId]);
    expect($track->taxonomyTerms()->pluck('taxonomy_terms.id')->all())->toBe([$termId])
        ->and(trackActivityIdentifiers($track))->toBe(['accessible-trails']);

    saveInclusivityTrack($track, [$field => '']);
    expect($track->taxonomyTerms()->count())->toBe(0)
        ->and(trackActivityIdentifiers($track))->toBe([]);
})->with([
    'disabilità accolta' => ['inclusivity-disabilities', 'inclusivity-disabilities-physical'],
    'grado di difficoltà' => ['inclusivity-difficulty', 'inclusivity-difficulty-AE'],
]);

it('allinea anche una traccia appena creata', function () {
    $this->postJson('/nova-api/ec-tracks', [
        'name' => ['it' => 'Sentiero nuovo'],
        'geometry' => json_encode(['type' => 'MultiLineString', 'coordinates' => [[[9.1, 40.1, 0], [9.2, 40.2, 0]]]]),
        'app' => $this->novaApp->id,
        'user' => $this->editor->id,
        'forestas_inclusivity_physical' => 33,
        'forestas_inclusivity_aids' => 20,
        'forestas_inclusivity_digital' => 16,
        'legacy_taxonomy_activities' => (string) $this->activities['hiking']->id,
    ])->assertSuccessful();

    expect(trackActivityIdentifiers(EcTrack::latest('id')->firstOrFail()))->toBe(['hiking', 'trails-for-everyone']);
});

it("salva senza errori se l'attività nuova non esiste ancora", function () {
    $this->activities['trails-for-everyone']->deleteQuietly();
    $track = inclusivityNovaTrack();

    saveInclusivityTrack($track, [
        'forestas_inclusivity_physical' => 33,
        'forestas_inclusivity_aids' => 20,
        'forestas_inclusivity_digital' => 16,
    ]);

    expect(trackActivityIdentifiers($track))->toBe([])
        ->and($track->fresh()->forestas_inclusivity_physical)->toBe(33);
});

it('pubblica solo se cambia una delle due attività', function () {
    $track = inclusivityNovaTrack();

    saveInclusivityTrack($track, ['name' => ['it' => 'Altro nome']]);
    Bus::assertNotDispatched(DispatcherAppPbfsDebouncedJob::class);

    saveInclusivityTrack($track, [
        'forestas_inclusivity_physical' => 33,
        'forestas_inclusivity_aids' => 20,
        'forestas_inclusivity_digital' => 16,
    ]);
    Bus::assertDispatchedTimes(DispatcherAppPbfsDebouncedJob::class, 1);
});

it('pubblica anche se il redattore ha già scelto a mano le attività giuste', function (array $before, array $after, array $selected) {
    $track = inclusivityNovaTrack($before);
    if ($selected === []) {
        $track->taxonomyActivities()->attach($this->activities['trails-for-everyone']->id);
    }

    saveInclusivityTrack($track, [
        'forestas_inclusivity_physical' => $after[0],
        'forestas_inclusivity_aids' => $after[1],
        'forestas_inclusivity_digital' => $after[2],
    ], $selected);

    expect(trackActivityIdentifiers($track))->toBe($selected);
    Bus::assertDispatchedTimes(DispatcherAppPbfsDebouncedJob::class, 1);
})->with([
    'compila i punteggi e la seleziona' => [[null, null, null], [33, 20, 16], ['trails-for-everyone']],
    'svuota un punteggio e la deseleziona' => [[33, 20, 16], [33, 20, null], []],
]);

it('non pubblica se la scelta a mano viene annullata dalla regola', function () {
    $track = inclusivityNovaTrack();

    saveInclusivityTrack($track, [], ['trails-for-everyone']);

    expect(trackActivityIdentifiers($track))->toBe([]);
    Bus::assertNotDispatched(DispatcherAppPbfsDebouncedJob::class);
});

it('spiega sotto il campo che alcune attività si assegnano da sole', function (string $locale, string $expected) {
    app()->setLocale($locale);
    $help = null;
    foreach ((new EcTrackResource(inclusivityNovaTrack()))->fields(NovaRequest::create('/nova-api/ec-tracks', 'GET')) as $field) {
        if (! $field instanceof TabsGroup) {
            continue;
        }
        foreach ($field->tabs as $tab) {
            foreach ($tab->data as $item) {
                if ($item->attribute === 'legacy_taxonomy_activities' && $item->showOnUpdate) {
                    $help = $item->helpText;
                }
            }
        }
    }

    expect($help)->toBe($expected);
})->with([
    ['it', 'Le attività che si possono fare su questo percorso. Si vedono su sito, PDF, app e webapp. Alcune si assegnano da sole dai dati del tab Inclusività.'],
    ['en', 'The activities people can do on this route. Shown on website, PDF, app and webapp. Some are assigned from the data in the Inclusivity tab.'],
]);
