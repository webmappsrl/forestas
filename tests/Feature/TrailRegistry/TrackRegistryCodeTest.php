<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Support\TrackRegistryCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\EcTrack as PackageEcTrack;
use Wm\WmPackage\TrailRegistry\Enums\TrailCodeStatus;

/*
 * Il codice del registro del Catasto visto dalla traccia (oc:9160): la forma breve nel `ref`, quella
 * completa in «Codice catastale» e nella ricerca.
 */

uses(RefreshDatabase::class);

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
