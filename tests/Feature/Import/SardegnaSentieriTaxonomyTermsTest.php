<?php

declare(strict_types=1);

use App\Dto\Api\ApiTrackResponse;
use App\Http\Clients\SardegnaSentieriClient;
use App\Models\EcTrack;
use App\Models\User;
use App\Services\Import\SardegnaSentieriImportService;
use App\Services\Import\SardegnaSentieriMediaSyncService;
use App\Services\Import\Source\DrupalRecordReader;
use App\Services\Import\Source\SardegnaSentieriDatabaseSource;
use App\Services\Import\Source\SardegnaSentieriSource;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\NullEngine;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyTerm;

/**
 * L'import scrive le relazioni dei termini leggendo la gerarchia di
 * `categorie_fruibilita_sentieri` (oc:8910). La fonte è finta: i tid sono
 * quelli veri della copia di Drupal.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    Storage::fake('wmfe');
    Storage::disk('wmfe')->put(config('app.name', 'forestas').'/json/icons.json', json_encode(['height' => 1024, 'icons' => []]));

    $user = User::firstOrCreate(
        ['email' => 'forestas@webmapp.it'],
        ['name' => 'Sardegna Sentieri', 'password' => bcrypt('secret')]
    );
    Role::firstOrCreate(['name' => 'Editor', 'guard_name' => 'web']);

    App::withoutEvents(fn () => App::query()->create([
        'id' => SardegnaSentieriImportService::IMPORT_APP_ID,
        'name' => 'Sardegna Sentieri',
        'sku' => 'it.webmapp.sardegnasentieri',
        'customer_name' => 'forestas',
        'user_id' => $user->id,
    ]));

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();
});

/**
 * Importa un sentiero con questi tid di `field_frubilita`.
 *
 * @param  list<int>  $tids
 * @param  array<int, int>  $parents  tid => tid del padre (0 per una radice); i tid non indicati hanno la radice vera
 */
function importWithUsability(array $tids, array $parents = [], int $nid = 75, ?SardegnaSentieriImportService $service = null, string $bundle = 'sentiero', array $tipologiaItinerari = [], array $tipologiaSentieri = []): EcTrack
{
    // La gerarchia vera della tassonomia.
    $hierarchy = [
        4066 => 4061, 4067 => 4061, 4068 => 4061, 4069 => 4061,
        4908 => 4064, 4909 => 4064, 4910 => 4064, 4911 => 4064, 4912 => 4064,
        4902 => 4065, 4903 => 4065, 4904 => 4065,
        4905 => 4062, 4906 => 4062, 4907 => 4062,
        4916 => 4060, 4917 => 4060, 4918 => 4060,
        4897 => 4890, 4900 => 4890, 4893 => 4890,
        4896 => 4894, 4892 => 4894, 4898 => 4894,
        4891 => 4895, 4901 => 4895, 4899 => 4895,
        4061 => 0, 4064 => 0, 4065 => 0, 4062 => 0, 4060 => 0, 4059 => 0, 4890 => 0, 4894 => 0, 4895 => 0,
    ];
    // Il padre dichiarato dal chiamante vince sulla gerarchia vera: serve ai casi inventati.
    $resolvedParents = [];
    foreach ($tids as $tid) {
        $resolvedParents[(string) $tid] = (string) ($parents[$tid] ?? $hierarchy[$tid] ?? 0);
    }

    $feature = ApiTrackResponse::fromJson([
        'type' => 'Feature',
        'geometry' => ['type' => 'LineString', 'coordinates' => [[9.19, 41.10, 100.0], [9.20, 41.11, 110.0]]],
        'properties' => [
            'id' => (string) $nid,
            'name' => ['it' => 'Sentiero Test'],
            'type' => $bundle,
            'updated_at' => '2026-10-01T10:00:00',
            'taxonomies' => [
                'tipologia_itinerari' => array_map('strval', $tipologiaItinerari),
                'tipologia_sentieri' => array_map('strval', array_keys($tipologiaSentieri)),
                'categorie_fruibilita_sentieri' => array_map('strval', $tids),
                'fruibilita_padri' => $resolvedParents,
            ],
        ],
    ]);

    $client = Mockery::mock(SardegnaSentieriClient::class.', '.SardegnaSentieriSource::class);
    $client->shouldReceive('getTrackDetail')->andReturn($feature);
    $client->shouldReceive('getTaxonomyWarnings')->andReturn([]);
    $client->shouldReceive('getTaxonomy')->andReturnUsing(fn (string $vocabulary) => $vocabulary === 'tipologia_sentieri'
        ? array_map(fn (string $identifier) => ['geohub_identifier' => $identifier, 'name' => $identifier], $tipologiaSentieri)
        : []);

    $media = Mockery::mock(SardegnaSentieriMediaSyncService::class);
    $media->shouldIgnoreMissing();

    $service ??= new SardegnaSentieriImportService($client, $client, $media);

    return $service->importTrack($nid);
}

function identifiersOf(EcTrack $track, string $taxonomy): array
{
    return $track->fresh()->terms($taxonomy)->pluck('identifier')->sort()->values()->all();
}

it('scrive la difficoltà nella tassonomia giusta', function () {
    // 4909 = MTB_MC_trail_Grado2
    $track = importWithUsability([4909]);

    expect($track->fresh()->term('mtb-difficulty')->identifier)->toBe('mtb-difficulty-MC')
        ->and($track->fresh()->term('mtb-difficulty')->getTranslation('name', 'it'))->toBe('MC')
        ->and($track->fresh()->taxonomyTerms)->toHaveCount(2);
});

it('porta una difficoltà per ogni modo di fruizione', function () {
    $track = importWithUsability([4067, 4909, 4903, 4906, 4917]);

    expect(identifiersOf($track, 'hiking-difficulty'))->toBe(['hiking-difficulty-E'])
        ->and(identifiersOf($track, 'mtb-difficulty'))->toBe(['mtb-difficulty-MC'])
        ->and(identifiersOf($track, 'horse-difficulty'))->toBe(['horse-difficulty-medium'])
        ->and(identifiersOf($track, 'nordic-walking-difficulty'))->toBe(['nordic-walking-difficulty-medium'])
        ->and(identifiersOf($track, 'soft-mobility-difficulty'))->toBe(['soft-mobility-difficulty-medium']);
});

it('collassa le tre scale di accessibilità in grado più categoria', function () {
    // «Accessibile dis. Sensoriali → AE» (nodo 3901)
    $track = importWithUsability([4892]);

    expect($track->fresh()->term('inclusivity-difficulty')->identifier)->toBe('inclusivity-difficulty-AE')
        ->and(identifiersOf($track, 'inclusivity-disabilities'))->toBe(['inclusivity-disabilities-sensory']);
});

it('mappa tutti e nove i tid di accessibilità sul grado e sulla categoria giusti', function () {
    $expected = [
        4897 => ['AT', 'physical'], 4900 => ['AE', 'physical'], 4893 => ['AEE', 'physical'],
        4896 => ['AT', 'sensory'], 4892 => ['AE', 'sensory'], 4898 => ['AEE', 'sensory'],
        4891 => ['AT', 'cognitive'], 4901 => ['AE', 'cognitive'], 4899 => ['AEE', 'cognitive'],
    ];

    $nid = 100;
    foreach ($expected as $tid => [$grade, $category]) {
        $track = importWithUsability([$tid], nid: $nid++);

        expect($track->fresh()->term('inclusivity-difficulty')->identifier)->toBe("inclusivity-difficulty-{$grade}", "tid {$tid}")
            ->and(identifiersOf($track, 'inclusivity-disabilities'))->toBe(["inclusivity-disabilities-{$category}"], "tid {$tid}");
    }
});

it('accoglie più categorie di disabilità con lo stesso grado senza segnalare niente', function () {
    // «motorie AE» e «cognitiva AE»: un solo grado, due categorie.
    $track = importWithUsability([4900, 4901]);

    expect($track->fresh()->term('inclusivity-difficulty')->identifier)->toBe('inclusivity-difficulty-AE')
        ->and(identifiersOf($track, 'inclusivity-disabilities'))->toBe(['inclusivity-disabilities-cognitive', 'inclusivity-disabilities-physical'])
        ->and($track->fresh()->properties['forestas'] ?? [])->not->toHaveKey(SardegnaSentieriImportService::CLASSIFICATION_ANOMALIES_KEY);
});

it('ignora una relazione verso una radice: nessun grado e nessuna attività in più', function () {
    // Le attività vengono da field_tipologia_sentiero (qui `hiking`): la radice non le tocca.
    // L'import collega le attività che esistono già. Le attività le crea solo l'import, dal
    // vocabolario Drupal `tipologia_sentieri`: il comando dei termini non ne crea
    // (`alignActivityNames()` salta la riga se manca), quindi qui `hiking` si prepara a mano.
    TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::create(['identifier' => 'hiking', 'name' => 'Escursionismo']));
    $withoutRows = importWithUsability([], nid: 75, tipologiaSentieri: [111 => 'hiking'])->fresh()->taxonomyActivities->pluck('identifier')->sort()->values()->all();

    // Le radici di tutti i modi di fruizione, sentiero didattico e mobilità dolce compresi.
    $track = importWithUsability([4064, 4061, 4065, 4062, 4060, 4059], nid: 75, tipologiaSentieri: [111 => 'hiking']);

    expect($withoutRows)->toBe(['hiking'])
        ->and(identifiersOf($track, 'mtb-difficulty'))->toBeEmpty()->and($track->fresh()->taxonomyTerms)->toHaveCount(1)
        ->and($track->fresh()->properties['forestas'] ?? [])->not->toHaveKey(SardegnaSentieriImportService::CLASSIFICATION_ANOMALIES_KEY)
        ->and($track->fresh()->taxonomyActivities->pluck('identifier')->sort()->values()->all())->toBe($withoutRows)
        ->and(TaxonomyActivity::whereIn('identifier', ['trekking', 'mtb', 'horse', 'nordic-walking', 'educational-trails', 'soft-mobility'])->count())->toBe(0);
});

it('lascia una radice accanto a un grade: scrive solo il grado', function () {
    $track = importWithUsability([4064, 4909]);

    expect(identifiersOf($track, 'mtb-difficulty'))->toBe(['mtb-difficulty-MC'])
        ->and($track->fresh()->taxonomyTerms)->toHaveCount(2);
});

it('non accumula doppioni a un reimport', function () {
    importWithUsability([4909, 4067], nid: 75);
    $track = importWithUsability([4909, 4067], nid: 75);

    expect($track->fresh()->terms('mtb-difficulty'))->toHaveCount(1)
        ->and($track->fresh()->taxonomyTerms)->toHaveCount(3)
        ->and(EcTrack::count())->toBe(1);
});

it('sostituisce le relazioni di una tassonomia quando in Drupal cambiano', function () {
    importWithUsability([4909, 4067], nid: 75);
    $track = importWithUsability([4910], nid: 75);

    expect(identifiersOf($track, 'mtb-difficulty'))->toBe(['mtb-difficulty-BC'])
        // Drupal non dice più niente di trekking: la sua tassonomia si svuota.
        ->and($track->fresh()->terms('hiking-difficulty'))->toBeEmpty();
});

it('non lascia nascere un doppione: lo rifiuta il database', function () {
    // Prima il doppione si poteva scrivere e lo ripuliva l'import. Ora lo vieta l'unique su
    // (taxonomy_term_id, termable_type, termable_id): la garanzia non dipende più dal codice.
    $track = importWithUsability([4909], nid: 75);
    $term = TaxonomyTerm::where('identifier', 'mtb-difficulty-MC')->first();

    expect(fn () => $track->taxonomyTerms()->attach($term->id))
        ->toThrow(UniqueConstraintViolationException::class);
    // Niente altre query dopo: in PostgreSQL la violazione aborta la transazione del test.
});

it('non tocca le relazioni delle tassonomie che non vengono da Drupal', function () {
    $track = importWithUsability([4909], nid: 75);
    $manual = TaxonomyTerm::where('identifier', 'educational-trails-difficulty-medium')->first();
    // Una tassonomia creata a mano da Nova, che l'import non conosce.
    $own = TaxonomyTerm::create(['identifier' => 'tematismi-miei', 'name' => ['it' => 'Tematismi miei']]);
    $theme = TaxonomyTerm::create(['identifier' => 'tema-uno', 'parent_id' => $own->id, 'name' => ['it' => 'Uno']]);
    $track->taxonomyTerms()->attach([$manual->id, $theme->id]);

    $track = importWithUsability([4910], nid: 75);

    expect(identifiersOf($track, 'educational-trails-difficulty'))->toBe(['educational-trails-difficulty-medium'])
        ->and(identifiersOf($track, 'tematismi-miei'))->toBe(['tema-uno'])
        ->and(identifiersOf($track, 'mtb-difficulty'))->toBe(['mtb-difficulty-BC']);
});

it('non cancella grado e categorie messi a mano se Drupal non porta accessibilità', function () {
    $track = importWithUsability([4909], nid: 75);
    $manuals = TaxonomyTerm::whereIn('identifier', ['inclusivity-difficulty-AEE', 'inclusivity-disabilities-physical', 'inclusivity-disabilities-cognitive'])->pluck('id')->all();
    $track->taxonomyTerms()->attach($manuals);

    // Reimport: Drupal parla solo di mountain bike.
    $track = importWithUsability([4910], nid: 75);

    expect($track->fresh()->term('inclusivity-difficulty')->identifier)->toBe('inclusivity-difficulty-AEE')
        ->and(identifiersOf($track, 'inclusivity-disabilities'))->toBe(['inclusivity-disabilities-cognitive', 'inclusivity-disabilities-physical'])
        // Le difficoltà invece seguono Drupal.
        ->and(identifiersOf($track, 'mtb-difficulty'))->toBe(['mtb-difficulty-BC']);

    // Nemmeno con field_frubilita vuoto.
    $track = importWithUsability([], nid: 75);

    expect($track->fresh()->term('inclusivity-difficulty')->identifier)->toBe('inclusivity-difficulty-AEE')
        ->and($track->fresh()->terms('mtb-difficulty'))->toBeEmpty();
});

it('sostituisce grado e categorie messi a mano se Drupal porta un tid di accessibilità', function () {
    $track = importWithUsability([4909], nid: 75);
    $manuals = TaxonomyTerm::whereIn('identifier', ['inclusivity-difficulty-AEE', 'inclusivity-disabilities-physical', 'inclusivity-disabilities-cognitive'])->pluck('id')->all();
    $track->taxonomyTerms()->attach($manuals);

    // «Accessibile dis. Sensoriali → AE»
    $track = importWithUsability([4909, 4892], nid: 75);

    expect($track->fresh()->terms('inclusivity-difficulty'))->toHaveCount(1)
        ->and($track->fresh()->term('inclusivity-difficulty')->identifier)->toBe('inclusivity-difficulty-AE')
        ->and(identifiersOf($track, 'inclusivity-disabilities'))->toBe(['inclusivity-disabilities-sensory']);
});

it('segnala come anomalia due gradi nella stessa tassonomia e non muore', function () {
    $channel = Mockery::spy();
    Log::shouldReceive('channel')->with('import')->andReturn($channel);

    // Due gradi nella stessa scala a scelta singola, uno dopo il collasso: AT motorie e AEE sensoriali.
    $track = importWithUsability([4897, 4898]);

    $anomalies = $track->fresh()->properties['forestas'][SardegnaSentieriImportService::CLASSIFICATION_ANOMALIES_KEY];

    expect($anomalies)->toHaveCount(1)
        ->and($anomalies[0])->toMatchArray([
            'type' => 'multiple_terms_single_choice',
            'taxonomy' => 'inclusivity-difficulty',
            'kept' => 'inclusivity-difficulty-AT',
            'discarded' => ['inclusivity-difficulty-AEE'],
        ])
        // Entra un grado solo, le due categorie restano.
        ->and($track->fresh()->terms('inclusivity-difficulty'))->toHaveCount(1)
        ->and($track->fresh()->term('inclusivity-difficulty')->identifier)->toBe('inclusivity-difficulty-AT')
        ->and(identifiersOf($track, 'inclusivity-disabilities'))->toBe(['inclusivity-disabilities-physical', 'inclusivity-disabilities-sensory']);

    $channel->shouldHaveReceived('warning')->once();
});

it('segnala due gradi nella stessa tassonomia di una difficoltà', function () {
    // Due gradi mountain bike su un sentiero: il caso dei due nodi Drupal.
    $track = importWithUsability([4909, 4911]);

    $anomalies = $track->fresh()->properties['forestas'][SardegnaSentieriImportService::CLASSIFICATION_ANOMALIES_KEY];

    expect($anomalies)->toHaveCount(1)
        ->and($anomalies[0]['taxonomy'])->toBe('mtb-difficulty')
        ->and(identifiersOf($track, 'mtb-difficulty'))->toBe(['mtb-difficulty-MC']);
});

it('toglie il segno di anomalia quando Drupal viene corretto', function () {
    importWithUsability([4909, 4911], nid: 75);
    $track = importWithUsability([4909], nid: 75);

    expect($track->fresh()->properties['forestas'] ?? [])->not->toHaveKey(SardegnaSentieriImportService::CLASSIFICATION_ANOMALIES_KEY);
});

it('segnala un tid che il modello non conosce e scrive il resto', function () {
    // 4999 è figlio di Trekking ma non ha un termine; 4777 è una radice nuova, e si ignora come le altre.
    $track = importWithUsability([4999, 4777, 4909], parents: [4999 => 4061, 4777 => 0]);

    $anomalies = $track->fresh()->properties['forestas'][SardegnaSentieriImportService::CLASSIFICATION_ANOMALIES_KEY];

    expect($anomalies)->toEqual([
        ['type' => 'unknown_term', 'tid' => '4999'],
    ])->and(identifiersOf($track, 'mtb-difficulty'))->toBe(['mtb-difficulty-MC']);
});

it('non scrive relazioni e non muore se le tassonomie non esistono', function () {
    TaxonomyTerm::query()->delete();

    $track = importWithUsability([4909]);

    expect($track->fresh()->taxonomyTerms)->toBeEmpty();
});

it('non fa partire il reindex per ogni riga di pivot', function () {
    config(['scout.queue' => false]);
    $engine = new class extends NullEngine
    {
        public array $updated = [];

        public function update($models)
        {
            foreach ($models as $model) {
                $this->updated[] = $model;
            }
        }
    };
    config(['scout.driver' => 'fake']);
    app()->singleton(EngineManager::class, fn ($app) => new EngineManager($app));
    app(EngineManager::class)->extend('fake', fn () => $engine);

    importWithUsability([4067, 4909, 4903, 4892]);

    expect($engine->updated)->toBeEmpty();
});

// ---------------------------------------------------------------------------
// La fonte: la gerarchia viene dal record completo, senza query nuove
// ---------------------------------------------------------------------------

function recordWithUsability(array $terms): array
{
    $items = [];
    foreach ($terms as $delta => [$tid, $parentItems, $langcode]) {
        $items[$delta] = [
            'target_id' => $tid,
            'entity' => [
                'entity_type' => 'taxonomy_term',
                'id' => $tid,
                'bundle' => 'categorie_fruibilita_sentieri',
                'langcode' => $langcode,
                'translations' => [],
                'fields' => $parentItems === null ? [] : ['parent' => $parentItems],
            ],
        ];
    }

    return [
        'entity_type' => 'node',
        'id' => 75,
        'bundle' => 'sentiero',
        'langcode' => 'it',
        'translations' => ['it' => ['title' => 'Sentiero', 'created' => 1760000000, 'changed' => 1760000000]],
        'fields' => ['field_frubilita' => ['it' => $items]],
        'aliases' => [],
    ];
}

it('legge dal record del nodo il padre di ogni termine di fruibilità', function () {
    $record = recordWithUsability([
        0 => [4909, ['it' => [0 => ['target_id' => '4064']]], 'it'],
        1 => [4064, ['it' => [0 => ['target_id' => '0']]], 'it'],
        2 => [4059, null, 'it'],                                         // nessuna riga parent: radice
        3 => [4892, ['und' => [0 => ['target_id' => '4894']]], 'it'],     // lingua diversa dalla originale
    ]);

    $reader = Mockery::mock(DrupalRecordReader::class);
    $reader->shouldReceive('node')->with(75)->andReturn($record);

    $detail = (new SardegnaSentieriDatabaseSource($reader))->getTrackDetail(75);

    expect($detail->taxonomies->categorie_fruibilita_sentieri)->toBe(['4909', '4064', '4059', '4892'])
        ->and($detail->taxonomies->fruibilita_padri)->toBe(['4909' => '4064', '4064' => '0', '4059' => '0', '4892' => '4894']);
});

it('non dà padre a un termine che la copia non ha più', function () {
    $record = recordWithUsability([0 => [4909, ['it' => [0 => ['target_id' => '4064']]], 'it']]);
    unset($record['fields']['field_frubilita']['it'][0]['entity']);
    $record['fields']['field_frubilita']['it'][0]['target_id'] = '4777';

    $reader = Mockery::mock(DrupalRecordReader::class);
    $reader->shouldReceive('node')->with(75)->andReturn($record);

    $detail = (new SardegnaSentieriDatabaseSource($reader))->getTrackDetail(75);

    expect($detail->taxonomies->fruibilita_padri)->toBe([]);
});

it('un sentiero prende route-type-trail', function () {
    $track = importWithUsability([]);

    expect(identifiersOf($track, 'route-type'))->toBe(['route-type-trail']);
});

it('un itinerario senza il termine 4728 prende route-type-itinerary', function () {
    $track = importWithUsability([], bundle: 'itinerario', tipologiaItinerari: [4729]);

    expect(identifiersOf($track, 'route-type'))->toBe(['route-type-itinerary']);
});

it('un itinerario con il termine 4728 prende route-type-walk e non route-type-itinerary', function () {
    $track = importWithUsability([], bundle: 'itinerario', tipologiaItinerari: [4729, 4728]);

    expect(identifiersOf($track, 'route-type'))->toBe(['route-type-walk']);
});

it('il reimport del tipo percorso non accumula doppioni e segue il cambio di tipo', function () {
    $track = importWithUsability([], bundle: 'itinerario');
    importWithUsability([], bundle: 'itinerario');
    expect(identifiersOf($track, 'route-type'))->toBe(['route-type-itinerary']);

    importWithUsability([], bundle: 'itinerario', tipologiaItinerari: [4728]);
    expect(identifiersOf($track, 'route-type'))->toBe(['route-type-walk'])
        ->and($track->fresh()->taxonomyTerms()->count())->toBe(1);
});

it('un itinerario con due tipologie le prende entrambe', function () {
    $track = importWithUsability([], bundle: 'itinerario', tipologiaItinerari: [4725, 4727]);

    expect(identifiersOf($track, 'itinerary-type'))->toBe(['itinerary-type-long-distance', 'itinerary-type-thematic']);
});

it('il 4728 non diventa mai una tipologia di itinerario', function () {
    $track = importWithUsability([], bundle: 'itinerario', tipologiaItinerari: [4728, 4725]);

    expect(identifiersOf($track, 'itinerary-type'))->toBe(['itinerary-type-long-distance'])
        ->and(identifiersOf($track, 'route-type'))->toBe(['route-type-walk']);

    $only = importWithUsability([], nid: 76, bundle: 'itinerario', tipologiaItinerari: [4728]);
    expect(identifiersOf($only, 'itinerary-type'))->toBe([]);
});

it('un sentiero non prende nessuna tipologia di itinerario', function () {
    $track = importWithUsability([], bundle: 'sentiero', tipologiaItinerari: [4725]);

    expect(identifiersOf($track, 'itinerary-type'))->toBe([]);
});

it('il reimport delle tipologie non accumula doppioni e segue le modifiche', function () {
    $track = importWithUsability([], bundle: 'itinerario', tipologiaItinerari: [4725, 4727]);
    importWithUsability([], bundle: 'itinerario', tipologiaItinerari: [4725, 4727]);
    expect(identifiersOf($track, 'itinerary-type'))->toHaveCount(2);

    importWithUsability([], bundle: 'itinerario', tipologiaItinerari: [4727]);
    expect(identifiersOf($track, 'itinerary-type'))->toBe(['itinerary-type-thematic']);
});
