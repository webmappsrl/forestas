<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Support\TrackRegistryCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack as PackageEcTrack;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\TrailRegistry\Enums\TrailCodeStatus;

/*
 * Il codice del registro del Catasto visto dalla traccia (oc:9160): la forma breve nel `ref`, quella
 * completa in «Codice catastale» e nella ricerca.
 */

uses(RefreshDatabase::class);

/**
 * Un'App con «Track Search In» come va impostato al rilascio, senza descrizione ed excerpt (oc:9253).
 * Imposta anche l'italiano come lingua di ripiego, per tutto il test.
 */
function registryCodeSearchApp(): App
{
    // Altrimenti il package considera vuoto un nome scritto solo in italiano e non lo mette in `searchable`.
    app()->setFallbackLocale('it');

    return App::factory()->createQuietly([
        'track_searchables' => json_encode(['name', 'ref', 'taxonomyWheres', 'taxonomyActivities']),
    ]);
}

function registryCodeTrack(array $properties = [], array $columns = []): EcTrack
{
    // La factory crea il modello del package: qui serve quello dello shard.
    $created = PackageEcTrack::factory()->createQuietly(['osmid' => null, 'properties' => $properties, ...$columns]);

    return EcTrack::findOrFail($created->id);
}

it('scrive il codice in forma breve e completa, e rilegge la completa', function (string $full, string $short, int $number, string $variant) {
    $code = trailRegistryCode(registryCodeTrack()->id, $full);

    expect(TrackRegistryCode::short($code))->toBe($short)
        ->and(TrackRegistryCode::full($code))->toBe($full)
        ->and(TrackRegistryCode::columns($full))->toBe([
            'region' => 'Z', 'province' => 'SS', 'area' => 'G', 'sector' => '6', 'number' => $number, 'variant' => $variant,
        ]);
})->with([
    'con la variante' => ['Z-SS-G-602E', 'G-602E', 2, 'E'],
    'senza variante' => ['Z-SS-G-615', 'G-615', 15, '0'],
]);

it('trova solo il codice che la traccia ha adesso', function () {
    $track = registryCodeTrack();
    trailRegistryCode($track->id, 'Z-SS-G-601', ['status' => TrailCodeStatus::Released]);

    expect(TrackRegistryCode::activeFor($track->id))->toBeNull();

    $current = trailRegistryCode($track->id, 'Z-SS-G-602E');

    expect(TrackRegistryCode::activeFor($track->id)?->id)->toBe($current->id);
});

it('scrive il ref dal registro senza toccare le altre properties', function () {
    $track = registryCodeTrack(['ref' => '602E', 'from' => ['it' => 'Bono']]);
    trailRegistryCode($track->id, 'Z-SS-G-602E');

    expect(TrackRegistryCode::syncRef($track->id))->toBeTrue()
        ->and($track->fresh()->properties)->toEqual(['ref' => 'G-602E', 'from' => ['it' => 'Bono']])
        // Già a posto: la seconda volta non c'è niente da cambiare.
        ->and(TrackRegistryCode::syncRef($track->id))->toBeFalse();
});

it('scrive il ref anche su una traccia con le properties vuote, salvate come array', function () {
    $track = registryCodeTrack();
    DB::table('ec_tracks')->where('id', $track->id)->update(['properties' => '[]']);
    trailRegistryCode($track->id, 'Z-SS-G-602E');

    expect(TrackRegistryCode::syncRef($track->id))->toBeTrue()
        ->and($track->fresh()->properties)->toBe(['ref' => 'G-602E']);
});

it('toglie il ref quando il codice è liberato', function () {
    $track = registryCodeTrack(['ref' => 'G-602E', 'from' => ['it' => 'Bono']]);
    trailRegistryCode($track->id, 'Z-SS-G-602E', ['status' => TrailCodeStatus::Released]);

    expect(TrackRegistryCode::syncRef($track->id))->toBeTrue()
        ->and($track->fresh()->properties)->toBe(['from' => ['it' => 'Bono']])
        ->and(TrackRegistryCode::syncRef($track->id))->toBeFalse();
});

it('mostra in «Codice catastale» il codice del registro e non quello di Drupal', function () {
    $track = registryCodeTrack([], ['forestas_registry_code' => 'Z-NU-G-602E']);

    expect((array) $track->getDetailGeojson()['properties']['forestas'])->not->toHaveKey('registry_code');

    trailRegistryCode($track->id, 'Z-SS-G-602E');

    expect(((array) $track->getDetailGeojson()['properties']['forestas'])['registry_code'])->toBe('Z-SS-G-602E');
});

it('mette il codice completo nell\'indice di ricerca, anche in minuscolo', function () {
    $track = registryCodeTrack(['ref' => 'G-602E']);

    expect($track->toSearchableArray()['registry_code'])->toBeNull();

    trailRegistryCode($track->id, 'Z-SS-G-602E');
    $document = $track->toSearchableArray();

    expect($document['registry_code'])->toBe(['Z-SS-G-602E', 'z-ss-g-602e'])
        ->and($document['searchable'])->toContain('Z-SS-G-602E')
        ->and($document['ref'])->toBe('G-602E');
});

it('scrive le varianti con cui si cerca un codice', function (?string $ref, array $expected) {
    expect(TrackRegistryCode::searchVariants($ref))->toBe($expected);
})->with([
    'con la lettera finale' => ['G-100A', ['G100A', 'G100', '100A', '100']],
    'senza lettera finale' => ['G-100', ['G100', '100']],
    'in minuscolo' => ['g-100a', ['G100A', 'G100', '100A', '100']],
    'nullo' => [null, []],
    'vuoto' => ['', []],
    'di un\'altra forma' => ['TEST', []],
    'codice completo' => ['Z-SS-G-602E', []],
]);

it('aggiunge le varianti del codice al testo cercabile e lascia il resto', function () {
    $track = registryCodeTrack(['ref' => 'G-602E'], ['app_id' => registryCodeSearchApp()->id]);
    trailRegistryCode($track->id, 'Z-SS-G-602E');
    $document = $track->toSearchableArray();
    $words = explode(' ', $document['searchable']);

    expect($words)->toContain('G-602E', 'Z-SS-G-602E', 'G602E', 'G602', '602E', '602')
        ->and($document['ref'])->toBe('G-602E');
});

it('indicizza senza varianti un percorso senza ref', function (array $properties) {
    $track = registryCodeTrack($properties, ['app_id' => registryCodeSearchApp()->id, 'name' => ['it' => 'Monte Rasu']]);
    $document = $track->toSearchableArray();

    expect($document['ref'])->toBe('')
        ->and($document['searchable'])->toBe('{it:Monte Rasu}');
})->with([
    'ref assente' => [[]],
    'ref vuoto' => [['ref' => '']],
]);

it('con i campi del rilascio toglie la descrizione e tiene nome, codice, luoghi e attività', function () {
    $track = registryCodeTrack([
        'ref' => 'G-602E',
        'description' => ['it' => 'Tra i ginepri'],
        'excerpt' => ['it' => 'Vista sul mare'],
        'taxonomy_where' => ['R40733' => ['name' => ['it' => 'Berchidda'], 'source' => 'osmfeatures', 'admin_level' => 8]],
    ], ['app_id' => registryCodeSearchApp()->id, 'name' => ['it' => 'Monte Rasu']]);
    $activity = TaxonomyActivity::create(['identifier' => 'hiking', 'name' => ['it' => 'Escursionismo']]);
    $track->taxonomyActivities()->attach($activity->id);

    $searchable = $track->fresh()->toSearchableArray()['searchable'];

    expect($searchable)->toContain('Monte Rasu', 'G-602E', 'G602', 'Berchidda', 'Escursionismo')
        ->and($searchable)->not->toContain('ginepri')
        ->and($searchable)->not->toContain('mare');
});
