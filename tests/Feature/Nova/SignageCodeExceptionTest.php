<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Models\User;
use App\Support\SignageCodeExceptions;
use App\Support\TrackRegistryCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack as PackageEcTrack;
use Wm\WmPackage\Services\RolesAndPermissionsService;

use function Pest\Laravel\getJson;
use function Pest\Laravel\putJson;

/*
 * Le 8 tracce con i cartelli sbagliati e il `ref` in sola lettura, in Nova (oc:9160). Il messaggio
 * dell'eccezione è solo per chi lavora in Nova: non deve uscire dalle API né dalla ricerca.
 */

uses(RefreshDatabase::class);

const SIGNAGE_MESSAGE = 'Eccezione: il codice Z-SU-D-132 è quello scritto sui cartelli, ma il sentiero si trova nel settore Z-SU-D-3. Resta così finché non viene rifatta la segnaletica.';

beforeEach(function () {
    config(['filesystems.disks.s3.region' => 'eu-west-1', 'filesystems.disks.wmfe.region' => 'eu-west-1', 'app.locale' => 'it']);
    app()->setLocale('it');
    // Aprire la detail view di una traccia senza DEM accoda la catena che lo calcola.
    Bus::fake();
    Storage::fake('wmfe');
    Storage::fake('s3');
    RolesAndPermissionsService::seedDatabase();
    $this->novaApp = App::factory()->createQuietly(['map_bbox' => '[10.39637,43.71683,10.52729,43.84512]']);
    $this->editor = User::factory()->create();
    $this->editor->assignRole('Administrator');
    $this->actingAs($this->editor);
});

function signageTrack(int $nid, string $fullCode): EcTrack
{
    $created = PackageEcTrack::factory()->createQuietly([
        'app_id' => test()->novaApp->id,
        'osmid' => null,
        'properties' => ['sardegnasentieri_id' => (string) $nid, 'ref' => 'D-132', 'from' => ['it' => 'Gutturu Abis']],
    ]);
    trailRegistryCode($created->id, $fullCode);

    return EcTrack::findOrFail($created->id);
}

/** Il primo campo della detail view, come lo riceve il browser. */
function firstDetailField(string $resource, int $id): string
{
    return html_entity_decode((string) getJson("/nova-api/{$resource}/{$id}")->assertOk()->json('resource.fields.0.value'), ENT_QUOTES);
}

it('spiega l\'eccezione in testa alla detail view della traccia e del codice', function () {
    $track = signageTrack(2246, 'Z-SU-D-132');

    expect(firstDetailField('ec-tracks', $track->id))->toContain(SIGNAGE_MESSAGE)
        ->and(firstDetailField('trail-registry-codes', TrackRegistryCode::activeFor($track->id)->id))->toContain(SIGNAGE_MESSAGE);
});

it('non mostra il messaggio sulle altre tracce', function () {
    // Stesso codice dell'eccezione, ma la traccia non è una delle 8.
    $track = signageTrack(9999, 'Z-SU-D-132');

    expect(firstDetailField('ec-tracks', $track->id))->not->toContain('Eccezione')
        ->and(firstDetailField('trail-registry-codes', TrackRegistryCode::activeFor($track->id)->id))->not->toContain('Eccezione');
});

it('toglie il messaggio quando la traccia cambia codice', function () {
    $track = signageTrack(2246, 'Z-SU-D-319');

    expect(SignageCodeExceptions::messageFor($track->id))->toBeNull()
        ->and(SignageCodeExceptions::messageFor(null))->toBeNull();
});

it('non fa uscire il messaggio dal dettaglio pubblico né dalla ricerca', function () {
    $track = signageTrack(2246, 'Z-SU-D-132');

    $output = (string) json_encode([$track->getDetailGeojson(), $track->toSearchableArray()], JSON_UNESCAPED_UNICODE);

    expect($output)->toContain('Z-SU-D-132')
        ->and($output)->not->toContain('Eccezione')
        ->and($output)->not->toContain('segnaletica');
});

it('elenca le 8 eccezioni con codici scritti nella forma completa', function () {
    expect(SignageCodeExceptions::CODES)->toHaveCount(8);
    foreach (SignageCodeExceptions::CODES as [$code, $sector]) {
        expect($code)->toMatch('/^Z-[A-Z]{2}-[A-Z]-\d{3}[A-Z]?$/')
            ->and($sector)->toMatch('/^Z-[A-Z]{2}-[A-Z]-\d$/')
            // È un'eccezione proprio perché il settore del codice non è quello in cui si trova.
            ->and(str_starts_with($code, $sector))->toBeFalse();
    }
});

it('tiene il ref in sola lettura e non lo cambia salvando un altro campo', function () {
    $track = signageTrack(9999, 'Z-SU-D-132');

    $fields = collect(getJson("/nova-api/ec-tracks/{$track->id}/update-fields?editing=true&editMode=update")->assertOk()->json('fields'));
    expect($fields->firstWhere('attribute', 'properties->ref')['readonly'])->toBeTrue()
        // Gli altri campi del pannello restano modificabili.
        ->and($fields->firstWhere('attribute', 'properties->from')['readonly'] ?? false)->toBeFalse();

    putJson("/nova-api/ec-tracks/{$track->id}", [
        'translations_name_it' => 'Da Gutturu Abis a Scoveri',
        'app' => $this->novaApp->id,
        'user' => $this->editor->id,
        'properties->ref' => 'scritto a mano',
    ])->assertSuccessful();

    expect($track->fresh()->getTranslation('name', 'it'))->toBe('Da Gutturu Abis a Scoveri')
        ->and($track->fresh()->properties['ref'])->toBe('D-132');
});

it('trova la traccia cercando il codice, che non è più nel titolo', function (string $search) {
    $track = signageTrack(9999, 'Z-SU-D-132');
    signageTrack(9998, 'Z-SS-G-602E')->forceFill(['properties' => ['ref' => 'G-602E']])->saveQuietly();

    $found = getJson('/nova-api/ec-tracks?'.http_build_query(['search' => $search]))->assertOk()->json('resources');

    expect(collect($found)->pluck('id.value')->all())->toBe([$track->id]);
})->with(['numero' => '132', 'area e numero' => 'D-132', 'con lo spazio, come nei titoli di prima' => 'D 132', 'minuscolo' => 'd-132']);
