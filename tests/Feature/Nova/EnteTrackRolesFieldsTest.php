<?php

declare(strict_types=1);

use App\Jobs\ReindexTracksJob;
use App\Models\EcTrack;
use App\Models\Ente;
use App\Models\User;
use App\Services\ForestasRolesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Nova\Jobs\DetachResources;
use PHPUnit\Framework\TestCase;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack as WmEcTrack;
use Wm\WmPackage\Services\RolesAndPermissionsService;

/**
 * I campi per ruolo della detail view dell'ente, con le stesse richieste che fa Nova dal browser
 * (oc:8566): «Attach» scrive il ruolo del campo, «Detach» toglie solo quel ruolo, e il custode
 * compare fra gli enti del sentiero.
 */
uses(RefreshDatabase::class);

/**
 * I campi per ruolo e il valore che scrivono in `enteables.ruolo`. Sono gli stessi del test del
 * modello (EnteTrackRolesTest): la costante di quel file non c'è quando si lancia questo da solo.
 */
const NOVA_ROLES_RELATIONS = [
    'ecTracksGestore' => 'gestore',
    'ecTracksManutentore' => 'manutentore',
    'ecTracksRilevatore' => 'rilevatore',
    'ecTracksOperatore' => 'operatore',
    'ecTracksComplessoForestale' => 'complesso_forestale',
    'ecTracksKeeper' => 'custode',
];

beforeEach(function () {
    // «Detach» di Nova è un job (DetachResources) lanciato con dispatchSync: va lasciato passare.
    Bus::fake()->except(DetachResources::class);
    RolesAndPermissionsService::seedDatabase();

    // Il seed del package non conosce i permessi di forestas: senza questo nemmeno
    // l'Administrator avrebbe `manage-entes`, e la EntePolicy gli negherebbe l'ente (oc:9158).
    ForestasRolesService::seed();
    App::factory()->createQuietly();
});

function novaRolesAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole('Administrator');

    return $user;
}

function novaRolesTrack(): WmEcTrack
{
    return WmEcTrack::factory()->createQuietly([
        'properties' => ['ref' => 'TEST'],
        'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((9.7 40.5 0, 9.8 40.5 0))', 4326)"),
    ]);
}

function novaRolesEnte(): Ente
{
    static $next = 0;
    $next++;

    return Ente::create(['sardegnasentieri_id' => "nova-roles-{$next}", 'name' => ['it' => "Ente {$next}"], 'properties' => []]);
}

/** Una riga di `enteables` scritta come la scrive l'import. */
function novaRolesLink(Ente $ente, WmEcTrack $track, string $role): void
{
    DB::table('enteables')->insert([
        'ente_id' => $ente->id,
        'enteable_id' => $track->id,
        'enteable_type' => EcTrack::class,
        'ruolo' => $role,
    ]);
}

/** @return list<string> */
function novaRolesOf(Ente $ente): array
{
    return DB::table('enteables')->where('ente_id', $ente->id)->orderBy('ruolo')->pluck('ruolo')->all();
}

/** «Attach» dal campo della detail view dell'ente, come lo manda il form di Nova. */
function novaRolesAttach(TestCase $case, User $user, Ente $ente, WmEcTrack $track, string $relation): TestResponse
{
    return $case->actingAs($user)->postJson("/nova-api/entes/{$ente->id}/attach-morphed/ec-tracks", [
        'ec-tracks' => $track->id,
        'ec-tracks_trashed' => 'false',
        'viaRelationship' => $relation,
    ]);
}

/** La lista del campo nella detail view dell'ente. */
function novaRolesList(TestCase $case, User $user, Ente $ente, string $relation): TestResponse
{
    return $case->actingAs($user)
        ->getJson("/nova-api/ec-tracks?viaResource=entes&viaResourceId={$ente->id}&viaRelationship={$relation}&relationshipType=morphToMany")
        ->assertOk();
}

it('collega da Nova con il ruolo del campo', function (string $relation, string $role) {
    $user = novaRolesAdmin();
    $ente = novaRolesEnte();
    $track = novaRolesTrack();

    novaRolesAttach($this, $user, $ente, $track, $relation)->assertOk();

    expect(novaRolesOf($ente))->toBe([$role])
        ->and(novaRolesList($this, $user, $ente, $relation)->json('resources.*.id.value'))->toBe([$track->id]);
})->with(array_map(null, array_keys(NOVA_ROLES_RELATIONS), NOVA_ROLES_RELATIONS));

it('propone i sentieri nella select di «Attach»', function (string $relation) {
    // Nova chiede a ogni traccia della select se si può collegare all'ente: il blocco dei
    // collegamenti di oc:8932 le scartava tutte, e la select restava vuota.
    $ente = novaRolesEnte();
    $track = novaRolesTrack();

    $ids = $this->actingAs(novaRolesAdmin())
        ->getJson("/nova-api/entes/{$ente->id}/attachable/ec-tracks?".http_build_query([
            'search' => '',
            'first' => 'false',
            'withTrashed' => 'false',
            'component' => 'morph-to-many-field',
            'viaRelationship' => $relation,
        ]))
        ->assertOk()
        ->json('resources.*.value');

    expect($ids)->toBe([$track->id]);
})->with(array_keys(NOVA_ROLES_RELATIONS));

it('cerca i sentieri nella select di «Attach» invece di caricarli tutti', function (string $relation) {
    // Per ogni sentiero della select Nova costruisce tutti i campi della Resource EcTrack: in
    // locale 170 sentieri impiegano 22 secondi, e su dev e UAT sono più di 770.
    $searchable = $this->actingAs(novaRolesAdmin())
        ->getJson("/nova-api/entes/field/{$relation}?relatable=true")
        ->assertOk()
        ->json('searchable');

    expect($searchable)->toBeTrue();
})->with(array_keys(NOVA_ROLES_RELATIONS));

it('collega un ente dal campo «Enti» del sentiero, con il ruolo scelto', function () {
    // Fino a oc:9158 il lato della traccia era in sola lettura (oc:8932): gli enti venivano da
    // Drupal e l'import riscriveva `enteables`. Ora lo sportello del sentiero collega gli enti
    // dei propri sentieri, e il ruolo è obbligatorio perché la colonna è `NOT NULL`.
    $ente = novaRolesEnte();
    $track = novaRolesTrack();

    $this->actingAs(novaRolesAdmin())->postJson("/nova-api/ec-tracks/{$track->id}/attach-morphed/entes", [
        'entes' => $ente->id,
        'entes_trashed' => 'false',
        'viaRelationship' => 'enti',
        'ruolo' => 'custode',
    ])->assertOk();

    expect(novaRolesOf($ente))->toBe(['custode']);
});

it('rifiuta un ente senza ruolo dal campo «Enti» del sentiero', function () {
    $ente = novaRolesEnte();
    $track = novaRolesTrack();

    $this->actingAs(novaRolesAdmin())->postJson("/nova-api/ec-tracks/{$track->id}/attach-morphed/entes", [
        'entes' => $ente->id,
        'entes_trashed' => 'false',
        'viaRelationship' => 'enti',
    ])->assertUnprocessable()->assertJsonValidationErrors('ruolo');

    expect(novaRolesOf($ente))->toBe([]);
});

it('collega come custode un sentiero che l ente già gestisce', function () {
    $ente = novaRolesEnte();
    $track = novaRolesTrack();
    novaRolesLink($ente, $track, 'gestore');

    novaRolesAttach($this, novaRolesAdmin(), $ente, $track, 'ecTracksKeeper')->assertOk();

    expect(novaRolesOf($ente))->toBe(['custode', 'gestore']);
});

it('rifiuta lo stesso sentiero due volte nello stesso campo', function () {
    $user = novaRolesAdmin();
    $ente = novaRolesEnte();
    $track = novaRolesTrack();

    novaRolesAttach($this, $user, $ente, $track, 'ecTracksKeeper')->assertOk();
    novaRolesAttach($this, $user, $ente, $track, 'ecTracksKeeper')->assertUnprocessable();

    expect(novaRolesOf($ente))->toBe(['custode']);
});

it('stacca da Nova solo il ruolo del campo', function (string $relation, string $role, string $otherRole) {
    $user = novaRolesAdmin();
    $ente = novaRolesEnte();
    $track = novaRolesTrack();
    novaRolesLink($ente, $track, $role);
    novaRolesLink($ente, $track, $otherRole);

    // Il frontend manda in `pivots[]` il pivotValue dell'ID: senza l'id del pivot è null.
    $pivotId = novaRolesList($this, $user, $ente, $relation)->json('resources.0.id.pivotValue');
    expect($pivotId)->not->toBeNull();

    $this->actingAs($user)->deleteJson('/nova-api/ec-tracks/detach?'.http_build_query([
        'viaResource' => 'entes',
        'viaResourceId' => $ente->id,
        'viaRelationship' => $relation,
        'resources' => [$track->id],
        'pivots' => [$pivotId],
    ]))->assertOk();

    expect(novaRolesOf($ente))->toBe([$otherRole]);
})->with([
    'gestore, resta il complesso forestale' => ['ecTracksGestore', 'gestore', 'complesso_forestale'],
    'custode, resta il manutentore' => ['ecTracksKeeper', 'custode', 'manutentore'],
]);

it('aggiorna la ricerca quando da Nova si collega o si stacca un gestore, e non per gli altri ruoli', function () {
    // Dalle rotte vere di Nova (oc:9228): gli altri test della ricerca rifanno a mano ciò che fa Nova.
    $user = novaRolesAdmin();
    $ente = novaRolesEnte();
    $track = novaRolesTrack();

    novaRolesAttach($this, $user, $ente, $track, 'ecTracksManutentore')->assertOk();
    Bus::assertNotDispatched(ReindexTracksJob::class);

    novaRolesAttach($this, $user, $ente, $track, 'ecTracksGestore')->assertOk();
    Bus::assertDispatchedTimes(ReindexTracksJob::class, 1);

    $pivotId = novaRolesList($this, $user, $ente, 'ecTracksGestore')->json('resources.0.id.pivotValue');
    $this->actingAs($user)->deleteJson('/nova-api/ec-tracks/detach?'.http_build_query([
        'viaResource' => 'entes',
        'viaResourceId' => $ente->id,
        'viaRelationship' => 'ecTracksGestore',
        'resources' => [$track->id],
        'pivots' => [$pivotId],
    ]))->assertOk();
    Bus::assertDispatchedTimes(ReindexTracksJob::class, 2);
    Bus::assertDispatched(ReindexTracksJob::class, fn (ReindexTracksJob $job): bool => $job->trackIds === [$track->id]);
});

it('stacca solo il ruolo del campo anche con tutti i sentieri selezionati', function () {
    $user = novaRolesAdmin();
    $ente = novaRolesEnte();
    $track = novaRolesTrack();
    novaRolesLink($ente, $track, 'custode');
    novaRolesLink($ente, $track, 'manutentore');

    $this->actingAs($user)->deleteJson('/nova-api/ec-tracks/detach?'.http_build_query([
        'viaResource' => 'entes',
        'viaResourceId' => $ente->id,
        'viaRelationship' => 'ecTracksKeeper',
        'resources' => 'all',
    ]))->assertOk();

    expect(novaRolesOf($ente))->toBe(['manutentore']);
});

it('mostra il custode fra gli enti del sentiero', function () {
    $ente = novaRolesEnte();
    $track = novaRolesTrack();
    novaRolesLink($ente, $track, 'custode');

    $fields = $this->actingAs(novaRolesAdmin())
        ->getJson("/nova-api/entes?viaResource=ec-tracks&viaResourceId={$track->id}&viaRelationship=enti&relationshipType=morphToMany")
        ->assertOk()
        ->json('resources.0.fields');

    expect(collect($fields)->firstWhere('attribute', 'ruolo')['value'] ?? null)->toBe('custode');
});
