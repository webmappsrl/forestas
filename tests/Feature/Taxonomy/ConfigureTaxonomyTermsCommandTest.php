<?php

use App\Console\Commands\ConfigureTaxonomyTermsCommand;
use App\Services\Import\SardegnaSentieriImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyTerm;

uses(RefreshDatabase::class);

it('crea le dodici tassonomie e i loro termini', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect(TaxonomyTerm::taxonomies()->whereNotIn('identifier', ['primary-activity'])->count())->toBe(13)
        // Le avvertenze: la tassonomia nasce qui, i termini li porta l'import (oc:8910).
        ->and(TaxonomyTerm::where('identifier', 'warnings')->first()->children)->toHaveCount(0)
        // Stato di validazione (oc:8932): sette termini, uno solo per percorso.
        ->and(TaxonomyTerm::where('identifier', 'validation-status')->first()->single_choice)->toBeTrue()
        ->and(TaxonomyTerm::where('identifier', 'validation-status')->first()->children->pluck('identifier')->all())->toBe([
            'validation-status-0', 'validation-status-1', 'validation-status-2',
            'validation-status-3', 'validation-status-4', 'validation-status-5',
            'validation-status-6',
        ])
        ->and(TaxonomyTerm::where('identifier', 'validation-status-3')->first()->getTranslation('name', 'it'))->toBe('3 — Accreditamento parziale (verifiche documentali parziali)')
        ->and(TaxonomyTerm::where('identifier', 'warnings')->first()->icon)->toBe('txn-alert')
        ->and(TaxonomyTerm::where('identifier', 'inclusivity-difficulty')->first()->single_choice)->toBeTrue()
        ->and(TaxonomyTerm::where('identifier', 'inclusivity-disabilities')->first()->single_choice)->toBeFalse()
        ->and(TaxonomyTerm::where('identifier', 'mtb-difficulty')->first()->children)->toHaveCount(5)
        ->and(TaxonomyTerm::where('identifier', 'mtb-difficulty-MC')->first()->getTranslation('name', 'it'))->toBe('MC');
});

// Nomi e icone concordati con Forestas (oc:9105): il comando li riscrive a ogni import.
it('dà ai tre termini delle disabilità le icone txn-disability', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();
    TaxonomyTerm::where('identifier', 'inclusivity-disabilities-physical')->update(['icon' => 'txn-mobility-disability']);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect(TaxonomyTerm::whereIn('identifier', [
        'inclusivity-disabilities-physical',
        'inclusivity-disabilities-sensory',
        'inclusivity-disabilities-cognitive',
    ])->orderBy('identifier')->pluck('icon', 'identifier')->all())->toBe([
        'inclusivity-disabilities-cognitive' => 'txn-disability-cognitive',
        'inclusivity-disabilities-physical' => 'txn-disability-motor',
        'inclusivity-disabilities-sensory' => 'txn-disability-sensory',
    ]);
});

it("dà alle due attività di Forestas i nomi concordati, con l'inglese di prima", function () {
    $accessible = TaxonomyActivity::create(['identifier' => 'accessible-trails', 'name' => ['it' => 'Percorsi accessibili', 'en' => 'Accessible trails']]);
    $educational = TaxonomyActivity::create(['identifier' => 'educational-trails', 'name' => ['it' => 'Sentiero didattico', 'en' => 'Educational trail']]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect($accessible->fresh()->getTranslations('name'))->toBe(['it' => 'Sentieri accessibili', 'en' => 'Accessible trails'])
        ->and($educational->fresh()->getTranslations('name'))->toBe(['it' => 'Sentieri didattici', 'en' => 'Educational trail']);
});

it('è rilanciabile e non duplica niente, id compresi', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
    $ids = TaxonomyTerm::orderBy('identifier')->pluck('id', 'identifier')->all();

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect(TaxonomyTerm::count())->toBe(count($ids))
        ->and(TaxonomyTerm::orderBy('identifier')->pluck('id', 'identifier')->all())->toBe($ids);
});

it('riallinea il nome di una riga di sistema e non tocca una tassonomia creata a mano', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
    TaxonomyTerm::where('identifier', 'hiking-difficulty')->update(['name' => ['it' => 'Rinominata']]);
    $custom = TaxonomyTerm::create(['identifier' => 'custom-taxonomy', 'name' => ['it' => 'Mia']]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms');

    expect(TaxonomyTerm::where('identifier', 'hiking-difficulty')->first()->getTranslation('name', 'it'))->toBe('Difficoltà escursionistica')
        ->and(TaxonomyTerm::find($custom->id)->getTranslation('name', 'it'))->toBe('Mia');
});

it('con --fresh riparte da vuoto', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
    $custom = TaxonomyTerm::create(['identifier' => 'custom-taxonomy', 'name' => ['it' => 'Mia']]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms --fresh')->assertSuccessful();

    expect(TaxonomyTerm::find($custom->id))->toBeNull()
        ->and(TaxonomyTerm::taxonomies()->whereNotIn('identifier', ['primary-activity'])->count())->toBe(13);
});

it('con --dry-run non scrive niente', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms --dry-run')->assertSuccessful();
    expect(TaxonomyTerm::where('identifier', 'not like', 'primary-activity%')->count())->toBe(0);
});

it('riallinea l\'icona delle tassonomie già create senza duplicare', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
    TaxonomyTerm::where('identifier', 'hiking-difficulty')->update(['icon' => null]);
    $count = TaxonomyTerm::count();

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect(TaxonomyTerm::count())->toBe($count)
        ->and(TaxonomyTerm::where('identifier', 'hiking-difficulty')->first()->icon)->toBe('txn-trekking')
        ->and(TaxonomyTerm::where('identifier', 'route-type')->first()->icon)->toBeNull()
        ->and(TaxonomyTerm::where('identifier', 'hiking-difficulty-T')->first()->icon)->toBeNull();
});

it('porta il tipo percorso a scelta singola con i tre termini in ordine, aggiornando la tassonomia esistente', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
    TaxonomyTerm::where('identifier', 'route-type')->update(['single_choice' => false]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $taxonomy = TaxonomyTerm::where('identifier', 'route-type')->first();
    expect(TaxonomyTerm::where('identifier', 'route-type')->count())->toBe(1)
        ->and($taxonomy->single_choice)->toBeTrue()
        ->and($taxonomy->children()->orderBy('sort_order')->pluck('identifier')->all())
        ->toBe(['route-type-trail', 'route-type-itinerary', 'route-type-walk']);
});

it('rinomina una chiave cambiata invece di creare un doppione', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
    // Si riporta indietro la chiave, come su un database allineato prima della rinomina.
    TaxonomyTerm::where('identifier', 'educational-trails-difficulty')->update(['identifier' => 'educational-trail-difficulty']);
    $before = TaxonomyTerm::where('identifier', 'educational-trail-difficulty')->first();

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect(TaxonomyTerm::where('identifier', 'educational-trail-difficulty')->count())->toBe(0)
        // Stessa riga, non una nuova: le relazioni dei suoi termini restano dove sono.
        ->and(TaxonomyTerm::where('identifier', 'educational-trails-difficulty')->value('id'))->toBe($before->id)
        ->and(TaxonomyTerm::taxonomies()->whereNotIn('identifier', ['primary-activity'])->count())->toBe(13);
});

it('rinomina ogni termine che portava la chiave di Drupal, tenendosi le relazioni', function () {
    // Il database di un ambiente gia' in esercizio: i termini hanno ancora la chiave di Drupal e
    // le loro relazioni con i sentieri. Dopo il comando devono essere le stesse righe, con il
    // nome nostro: una chiave dimenticata nella mappa farebbe nascere un termine vuoto accanto
    // al vecchio, e le relazioni resterebbero sul vecchio.
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $legacy = [
        'hiking-difficulty-EE' => 'sardegnasentieri:tid:4068',
        'mtb-difficulty-BC' => 'sardegnasentieri:tid:4910',
        'horse-difficulty-easy' => 'sardegnasentieri:tid:4902',
        'nordic-walking-difficulty-hard' => 'sardegnasentieri:tid:4907',
        'soft-mobility-difficulty-medium' => 'sardegnasentieri:tid:4917',
        'inclusivity-difficulty-AEE' => 'inclusivity-difficulty-aee',
        'itinerary-type-long-distance' => 'sardegnasentieri:tid:4725',
        'itinerary-type-spiritual' => 'sardegnasentieri:tid:4729',
    ];

    $ids = [];
    foreach ($legacy as $current => $old) {
        $term = TaxonomyTerm::where('identifier', $current)->firstOrFail();
        $ids[$current] = $term->id;
        $term->forceFill(['identifier' => $old])->saveQuietly();
    }

    $track = EcTrack::factory()->createQuietly([
        'properties' => ['ref' => 'TEST'],
        'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((9.1 40.5 0, 9.2 40.5 0))', 4326)"),
    ]);
    $track->taxonomyTerms()->attach(array_values($ids));

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    foreach ($legacy as $current => $old) {
        expect(TaxonomyTerm::where('identifier', $old)->count())->toBe(0, "{$old} e' rimasto")
            ->and(TaxonomyTerm::where('identifier', $current)->value('id'))->toBe($ids[$current], "{$current} e' una riga nuova");
    }

    expect($track->fresh()->taxonomyTerms()->pluck('taxonomy_terms.id')->sort()->values()->all())
        ->toBe(collect($ids)->sort()->values()->all());
});

it('dà alle attività il nome italiano, anche a quelle che ne hanno già uno', function () {
    $horse = TaxonomyActivity::create(['identifier' => 'horse', 'name' => ['it' => 'horse']]);
    $custom = TaxonomyActivity::create(['identifier' => 'mtb', 'name' => ['it' => 'La mia bici']]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect($horse->fresh()->getTranslation('name', 'it', false))->toBe('Equitazione')
        ->and($custom->fresh()->getTranslation('name', 'it', false))->toBe('Mountain bike');
});

it('accende le tassonomie sulle sole EC Track, non sui POI (oc:8910)', function () {
    // L'accensione per app dice dove una tassonomia esiste, l'ambito a cosa si applica: senza,
    // le select dell'inclusività comparirebbero anche sulla scheda di un POI.
    $app = App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertExitCode(0);

    $scopes = $app->fresh()->taxonomies()->get()
        ->mapWithKeys(fn ($t) => [$t->identifier => json_decode((string) $t->pivot->models, true)]);

    expect($scopes)->toHaveCount(13)
        ->and($scopes->unique()->values()->all())->toBe([['EcTrack']]);
});

it('non riscrive l\'ambito scelto dalla scheda dell\'app (oc:8910)', function () {
    $app = App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');

    // Qualcuno decide dalla scheda che le avvertenze valgono anche sugli EC Poi.
    $warnings = TaxonomyTerm::where('identifier', 'warnings')->value('id');
    $app->syncTaxonomiesForModel('EcPoi', [$warnings]);

    // Un allineamento successivo accende solo ciò che manca: la scelta resta.
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');

    $models = $app->fresh()->taxonomies()->get()
        ->firstWhere('identifier', 'warnings')->pivot->models;

    expect($models)->toBeNull();
});

it('dichiara i sette stati di accatastamento della delibera', function () {
    // §5.1.1 dell'Allegato I: il sort_order e' il valore-indicatore, e l'identifier lo rispecchia.
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $terms = TaxonomyTerm::query()
        ->whereHas('parent', fn ($query) => $query->where('identifier', 'validation-status'))
        ->orderBy('sort_order')
        ->pluck('sort_order', 'identifier');

    expect($terms->all())->toBe([
        'validation-status-0' => 0,
        'validation-status-1' => 1,
        'validation-status-2' => 2,
        'validation-status-3' => 3,
        'validation-status-4' => 4,
        'validation-status-5' => 5,
        'validation-status-6' => 6,
    ]);
});

it('porta gli identifier vecchi dell\'accatastamento sui nuovi senza staccare i sentieri', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    // Un database di un ambiente gia' in esercizio: le chiavi sono quelle di prima.
    $legacy = [
        'validation-status-0' => 'validation-status-unverified',
        'validation-status-2' => 'validation-status-under-review',
        'validation-status-5' => 'validation-status-validated',
        'validation-status-6' => 'validation-status-certified',
    ];

    $ids = [];
    foreach ($legacy as $current => $old) {
        $term = TaxonomyTerm::where('identifier', $current)->firstOrFail();
        $ids[$current] = $term->id;
        $term->forceFill(['identifier' => $old])->saveQuietly();
    }

    $track = EcTrack::factory()->createQuietly([
        'properties' => ['ref' => 'TEST'],
        'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((9.1 40.5 0, 9.2 40.5 0))', 4326)"),
    ]);
    $track->taxonomyTerms()->attach($ids['validation-status-5']);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    foreach ($legacy as $current => $old) {
        expect(TaxonomyTerm::where('identifier', $old)->count())->toBe(0, "{$old} e' rimasto")
            ->and(TaxonomyTerm::where('identifier', $current)->value('id'))->toBe($ids[$current], "{$current} e' una riga nuova");
    }

    expect($track->fresh()->taxonomyTerms()->pluck('taxonomy_terms.id')->all())->toBe([$ids['validation-status-5']]);
});

it('toglie il termine di pre-accatastamento, che la delibera non ha', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();
    TaxonomyTerm::create([
        'parent_id' => TaxonomyTerm::where('identifier', 'validation-status')->value('id'),
        'identifier' => 'validation-status-pre-registration',
        'name' => ['it' => 'In pre-accatastamento o manutenzione'],
    ]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect(TaxonomyTerm::where('identifier', 'validation-status-pre-registration')->exists())->toBeFalse();
});

it('e\' rilanciabile sugli stati senza avvisare di chiavi da unire', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')
        ->doesntExpectOutputToContain('vanno unite a mano')
        ->assertSuccessful();

    expect(TaxonomyTerm::where('identifier', 'like', 'validation-status-%')->count())->toBe(7);
});

it('dichiara i sei stati di percorribilità della delibera', function () {
    // §5.1.2 dell'Allegato I. La scala generica a quattro valori resta nel package, per gli
    // altri shard: qui vale quella della Regione Sardegna.
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $terms = TaxonomyTerm::query()
        ->whereHas('parent', fn ($query) => $query->where('identifier', 'walkability-status'))
        ->orderBy('sort_order')
        ->pluck('sort_order', 'identifier');

    expect($terms->all())->toBe([
        'walkability-status-0' => 0,
        'walkability-status-1' => 1,
        'walkability-status-2' => 2,
        'walkability-status-3' => 3,
        'walkability-status-4' => 4,
        'walkability-status-5' => 5,
    ])->and(TaxonomyTerm::where('identifier', 'walkability-status')->first()->single_choice)->toBeTrue();
});

it('scrive le descrizioni della percorribilità in italiano e in inglese', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $term = TaxonomyTerm::where('identifier', 'walkability-status-4')->first();

    // Il valore-indicatore sta nell'etichetta in tutte e due le lingue (oc:9083).
    expect($term->getTranslation('name', 'it', false))->toBe('4 — Tracciato percorribile')
        ->and($term->getTranslation('name', 'en', false))->toBe('4 — Walkable trail');
});

it('porta i quattro termini del package sui valori della delibera', function () {
    // Il database di uno shard gia' in esercizio: i termini sono quelli che installava il
    // package, con il sort_order pari alla posizione e non al valore-indicatore.
    TaxonomyTerm::where('identifier', 'like', 'walkability-status%')->delete();
    $family = TaxonomyTerm::create(['identifier' => 'walkability-status', 'name' => ['it' => 'Percorribilità']]);
    $legacy = [
        'walkability-status-1' => ['walkability-status-unknown', 0],
        'walkability-status-0' => ['walkability-status-not-walkable', 1],
        'walkability-status-3' => ['walkability-status-partially-walkable', 2],
        'walkability-status-4' => ['walkability-status-walkable', 3],
    ];
    $ids = [];
    foreach ($legacy as $current => [$old, $order]) {
        $ids[$current] = TaxonomyTerm::create([
            'parent_id' => $family->id,
            'identifier' => $old,
            'name' => ['it' => $old],
            'sort_order' => $order,
        ])->id;
    }

    $track = EcTrack::factory()->createQuietly([
        'properties' => ['ref' => 'TEST'],
        'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((9.1 40.5 0, 9.2 40.5 0))', 4326)"),
    ]);
    $track->taxonomyTerms()->attach($ids['walkability-status-4']);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    foreach ($legacy as $current => [$old, $order]) {
        expect(TaxonomyTerm::where('identifier', $old)->count())->toBe(0, "{$old} e' rimasto")
            ->and(TaxonomyTerm::where('identifier', $current)->value('id'))->toBe($ids[$current], "{$current} e' una riga nuova");
    }

    expect(TaxonomyTerm::where('identifier', 'walkability-status-4')->value('sort_order'))->toBe(4)
        ->and($track->fresh()->taxonomyTerms()->pluck('taxonomy_terms.id')->all())->toBe([$ids['walkability-status-4']]);
});

/**
 * Le icone delle attività non vengono da Drupal — là non sono collegate ai termini — ma dalla
 * mappa concordata `ACTIVITY_ICONS`, accanto ai nomi (oc:9080).
 *
 * Il comando non crea le attività, le cerca soltanto: nei test vanno create prima.
 */
it("assegna alle attività l'icona concordata", function () {
    $hiking = TaxonomyActivity::create(['identifier' => 'hiking', 'name' => ['it' => 'Escursionismo']]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect($hiking->fresh()->getAttribute('icon'))->toBe('txn-hiking')
        ->and($hiking->fresh()->getAttribute('icon'))->toBe(ConfigureTaxonomyTermsCommand::ACTIVITY_ICONS['hiking']);
});

it("non sovrascrive un'icona scelta a mano, a differenza del nome", function () {
    $mtb = TaxonomyActivity::create([
        'identifier' => 'mtb',
        'name' => ['it' => 'Mountain bike'],
        'icon' => 'txn-road-bike',
    ]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect($mtb->fresh()->getAttribute('icon'))->toBe('txn-road-bike');
});

it('in dry-run non scrive nessuna icona', function () {
    $horse = TaxonomyActivity::create(['identifier' => 'horse', 'name' => ['it' => 'Equitazione']]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms', ['--dry-run' => true])->assertSuccessful();

    expect($horse->fresh()->getAttribute('icon'))->toBeNull();
});

it("lascia stare un'attività che non è nella mappa", function () {
    $other = TaxonomyActivity::create(['identifier' => 'canyoning', 'name' => ['it' => 'Canyoning']]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect($other->fresh()->getAttribute('icon'))->toBeNull();
});

it("un'attività accessible-trails senza icona prende txn-disability-motor", function () {
    $accessible = TaxonomyActivity::create(['identifier' => 'accessible-trails', 'name' => ['it' => 'Sentieri per tutti']]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect($accessible->fresh()->getAttribute('icon'))->toBe('txn-disability-motor');
});
