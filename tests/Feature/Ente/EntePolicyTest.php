<?php

declare(strict_types=1);

use App\Models\Ente;
use App\Models\User;
use App\Nova\Ente as EnteResource;
use App\Policies\EntePolicy;
use App\Services\ForestasRolesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Http\Requests\NovaRequest;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Services\RolesAndPermissionsService;

/**
 * La policy dell'anagrafica degli enti (oc:9158).
 *
 * Prima di questo lavoro l'`Ente` non aveva policy, e Nova autorizza quando la policy manca:
 * ogni utente poteva modificare e cancellare qualunque ente, compreso il client `Sus`.
 *
 * L'anagrafica è di chi ha `manage-entes` — `Administrator` ed `Editor`, noi e Forestas. Gli
 * altri la leggono e basta: un utente a un ente non si collega, l'unico collegamento è quello
 * fra sentiero ed ente.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    RolesAndPermissionsService::seedDatabase();

    // Il seed del package crea i ruoli, `EcEditor` compreso; `manage-entes` è di forestas e lo
    // aggiunge questo. In test serve chiamarlo qui e non basta la migration: con il database
    // vuoto le migration girano prima che i ruoli esistano, e l'aggancio permesso→ruolo non
    // avverrebbe. `seed()` svuota anche la cache di spatie.
    ForestasRolesService::seed();

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Administrator');

    $this->forestas = User::factory()->create();
    $this->forestas->assignRole('Editor');

    // Lo sportello del sentiero: sugli enti non ha nessun potere, lavora sui sentieri.
    $this->technician = User::factory()->create();
    $this->technician->assignRole('EcEditor');

    // L'Ente non ha factory: si crea come negli altri test del dominio.
    $this->ente = testEnte('primo');
    $this->otherEnte = testEnte('secondo');
});

function testEnte(string $key): Ente
{
    return Ente::create([
        'sardegnasentieri_id' => "ente-policy-{$key}-".uniqid(),
        'name' => ['it' => "Ente {$key}"],
        'properties' => [],
    ]);
}

function novaRequestFor(User $user): NovaRequest
{
    $request = NovaRequest::create('/nova');
    $request->setUserResolver(fn () => $user);

    return $request;
}

it('chi ha il permesso vede, modifica e cancella tutti gli enti', function () {
    foreach (['admin', 'forestas'] as $who) {
        $request = novaRequestFor($this->$who);

        expect($this->$who->can(EntePolicy::PERMISSION))->toBeTrue("{$who} non ha il permesso");
        expect((new EnteResource($this->otherEnte))->authorizedToUpdate($request))->toBeTrue();
        expect((new EnteResource($this->otherEnte))->authorizedToDelete($request))->toBeTrue();
        expect(EnteResource::indexQuery($request, Ente::query())->count())->toBe(2);
    }
});

it("il tecnico legge l'anagrafica ma non la scrive", function () {
    // La lettura è aperta a chi entra in Nova: chi collega un ente a un sentiero deve sapere chi
    // è quell'ente, e i contatti di un ente pubblico non sono un dato riservato.
    $request = novaRequestFor($this->technician);
    $resource = new EnteResource($this->ente);

    expect($resource->authorizedToView($request))->toBeTrue();
    expect(EnteResource::indexQuery($request, Ente::query())->count())->toBe(2);

    expect($resource->authorizedToUpdate($request))->toBeFalse();
    expect($resource->authorizedToCreate($request))->toBeFalse();
    expect($resource->authorizedToDelete($request))->toBeFalse();
});

it("il tecnico non collega né scollega i sentieri dalla scheda dell'ente", function () {
    // Dalla scheda del sentiero invece può: lì conta l'app su cui lavora, e la regola sta in
    // `App\Policies\EcTrackPolicy` (vedi tests/Feature/Nova/TrackEntiFieldTest.php).
    $request = novaRequestFor($this->technician);
    $resource = new EnteResource($this->ente);
    $track = new EcTrack;

    expect($resource->authorizedToAttach($request, $track))->toBeFalse();
    expect($resource->authorizedToDetach($request, $track, 'ecTracksGestore'))->toBeFalse();
});

it('chi ha il permesso collega e scollega i sentieri di un ente', function () {
    $track = new EcTrack;

    foreach (['admin', 'forestas'] as $who) {
        $request = novaRequestFor($this->$who);
        $resource = new EnteResource($this->otherEnte);

        expect($resource->authorizedToAttach($request, $track))->toBeTrue("{$who} non collega");
        expect($resource->authorizedToDetach($request, $track, 'ecTracksGestore'))->toBeTrue();
    }
});

it('una facoltà che la policy non prevede è negata', function () {
    // Il contrario del default: `EntePolicy::__call()` nega tutto ciò che la policy non nomina,
    // invece di lasciar passare l'ability come fanno Nova e Gate quando il metodo manca.
    expect(Gate::forUser($this->admin)->check('frobnicate', $this->ente))->toBeFalse();
});

it('il client SUS non tocca gli enti', function () {
    // Il ruolo `Sus` non lo crea né una migration né il seeder: in produzione è stato inserito
    // a mano insieme al client, quindi nel database di test non c'è e va creato qui. In Nova non
    // entra — lo blocca il gate — e sull'anagrafica non può comunque scrivere.
    Role::findOrCreate('Sus', 'web');

    $sus = User::factory()->create();
    $sus->assignRole('Sus');
    $request = novaRequestFor($sus);

    expect((new EnteResource($this->ente))->authorizedToUpdate($request))->toBeFalse();
    expect((new EnteResource($this->ente))->authorizedToDelete($request))->toBeFalse();
});
