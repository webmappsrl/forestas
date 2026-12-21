<?php

declare(strict_types=1);

use App\Models\Ente;
use App\Models\User;
use App\Nova\Ente as EnteResource;
use App\Policies\EntePolicy;
use App\Services\ForestasRolesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Nova\Http\Requests\NovaRequest;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\Assignment;
use Wm\WmPackage\Services\RolesAndPermissionsService;

/**
 * L'Ente come ambito di assegnazione, e la sua policy (oc:9158).
 *
 * Prima di questo lavoro l'`Ente` non aveva policy, e Nova autorizza quando la policy manca:
 * ogni utente poteva modificare e cancellare qualunque ente, compreso il client `Sus`.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    RolesAndPermissionsService::seedDatabase();

    // Il seed del package crea i ruoli, `EcEditor` compreso; `manage-entes` è di forestas e lo
    // aggiunge questo. In test serve chiamarlo qui e non basta la migration: con il database
    // vuoto le migration girano prima che i ruoli esistano, e l'aggancio permesso→ruolo non
    // avverrebbe. `seed()` svuota anche la cache di spatie.
    ForestasRolesService::seed();

    // I tre ruoli del catasto. `EcEditor` viene dal package ed è nudo: tutto quello che può
    // fare glielo dà l'assegnazione. Il permesso sugli enti ce l'hanno i primi due.
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Administrator');

    $this->forestas = User::factory()->create();
    $this->forestas->assignRole('Editor');

    $this->tecnico = User::factory()->create();
    $this->tecnico->assignRole('EcEditor');

    // L'Ente non ha factory: si crea come negli altri test del dominio.
    $this->suo = enteDiProva('suo');
    $this->altro = enteDiProva('altro');
});

function enteDiProva(string $chiave): Ente
{
    return Ente::create([
        'sardegnasentieri_id' => "assignment-test-{$chiave}-".uniqid(),
        'name' => ['it' => "Ente {$chiave}"],
        'properties' => [],
    ]);
}

function novaRequestFor(User $user): NovaRequest
{
    $request = NovaRequest::create('/nova');
    $request->setUserResolver(fn () => $user);

    return $request;
}

it('senza assegnazione il tecnico non vede nessun ente', function () {
    $request = novaRequestFor($this->tecnico);

    expect((new EnteResource($this->suo))->authorizedToView($request))->toBeFalse();
    expect(EnteResource::indexQuery($request, Ente::query())->count())->toBe(0);
});

it('assegnato a un ente, il tecnico lo apre e lo salva', function () {
    $this->suo->assignedUsers()->attach($this->tecnico->id, ['role' => Assignment::ROLE_EDITOR]);
    $request = novaRequestFor($this->tecnico->fresh());

    expect((new EnteResource($this->suo))->authorizedToView($request))->toBeTrue();
    expect((new EnteResource($this->suo))->authorizedToUpdate($request))->toBeTrue();
});

it("l'assegnazione vale per quell'ente e non per gli altri", function () {
    $this->suo->assignedUsers()->attach($this->tecnico->id, ['role' => Assignment::ROLE_EDITOR]);
    $request = novaRequestFor($this->tecnico->fresh());

    expect((new EnteResource($this->altro))->authorizedToView($request))->toBeFalse();
    expect((new EnteResource($this->altro))->authorizedToUpdate($request))->toBeFalse();
});

it('nella lista il tecnico trova i soli enti a cui è assegnato', function () {
    $this->suo->assignedUsers()->attach($this->tecnico->id, ['role' => Assignment::ROLE_EDITOR]);
    $request = novaRequestFor($this->tecnico->fresh());

    expect(EnteResource::indexQuery($request, Ente::query())->pluck('id')->all())
        ->toBe([$this->suo->id]);
});

it("l'assegnato non cancella l'ente", function () {
    $this->suo->assignedUsers()->attach($this->tecnico->id, ['role' => Assignment::ROLE_EDITOR]);
    $request = novaRequestFor($this->tecnico->fresh());

    expect((new EnteResource($this->suo))->authorizedToDelete($request))->toBeFalse();
});

it('chi ha il permesso vede, modifica e cancella tutti gli enti', function () {
    foreach (['admin', 'forestas'] as $chi) {
        $request = novaRequestFor($this->$chi);

        expect($this->$chi->can(EntePolicy::PERMISSION))->toBeTrue("{$chi} non ha il permesso");
        expect((new EnteResource($this->altro))->authorizedToUpdate($request))->toBeTrue();
        expect((new EnteResource($this->altro))->authorizedToDelete($request))->toBeTrue();
        expect(EnteResource::indexQuery($request, Ente::query())->count())->toBe(2);
    }
});

it('assegnare un utente a un ente richiede il permesso sugli enti', function () {
    $assegnabile = new User;

    // Forestas gestisce gli enti, quindi ci assegna anche le persone.
    expect((new EnteResource($this->suo))->authorizedToAttachAny(novaRequestFor($this->forestas), $assegnabile))
        ->toBeTrue();

    // Il tecnico no, nemmeno sul proprio ente.
    $this->suo->assignedUsers()->attach($this->tecnico->id, ['role' => Assignment::ROLE_EDITOR]);

    expect((new EnteResource($this->suo))->authorizedToAttachAny(novaRequestFor($this->tecnico->fresh()), $assegnabile))
        ->toBeFalse();
});

it('un ruolo non previsto non entra in assignables', function () {
    expect(fn () => $this->suo->assignedUsers()->attach($this->tecnico->id, ['role' => 'custode']))
        ->toThrow(InvalidArgumentException::class);
});

it("cancellato l'ente, le sue assegnazioni se ne vanno", function () {
    $this->suo->assignedUsers()->attach($this->tecnico->id, ['role' => Assignment::ROLE_EDITOR]);

    $this->suo->delete();

    $this->assertDatabaseCount('assignables', 0);
});

it("l'ente si scrive in assignables con il tipo del modello", function () {
    $this->suo->assignedUsers()->attach($this->tecnico->id, ['role' => Assignment::ROLE_EDITOR]);

    $this->assertDatabaseHas('assignables', [
        'assignable_type' => 'App\Models\Ente',
        'assignable_id' => $this->suo->id,
        'user_id' => $this->tecnico->id,
        'role' => Assignment::ROLE_EDITOR,
    ]);
});

it('il client SUS resta fuori dagli enti', function () {
    // Il ruolo `Sus` non lo crea né una migration né il seeder: in produzione è stato inserito
    // a mano insieme al client, quindi nel database di test non c'è e va creato qui.
    Role::findOrCreate('Sus', 'web');

    $sus = User::factory()->create();
    $sus->assignRole('Sus');
    $request = novaRequestFor($sus);

    expect((new EnteResource($this->suo))->authorizedToView($request))->toBeFalse();
    expect((new EnteResource($this->suo))->authorizedToUpdate($request))->toBeFalse();
    expect((new EnteResource($this->suo))->authorizedToDelete($request))->toBeFalse();
});
