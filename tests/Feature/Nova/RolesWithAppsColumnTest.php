<?php

declare(strict_types=1);

use App\Models\User;
use App\Nova\User as UserResource;
use App\Services\ForestasRolesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Nova\Http\Requests\NovaRequest;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Services\RolesAndPermissionsService;

/**
 * Le app assegnate nella lista degli utenti (oc:9158).
 *
 * Senza questa colonna, per sapere chi è assegnato e chi no si aprono gli utenti uno per uno:
 * la relazione c'è solo nella scheda, e un `MorphToMany` sull'index Nova non lo mostra.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    RolesAndPermissionsService::seedDatabase();
    ForestasRolesService::seed();

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Administrator');

    $this->app_ = App::factory()->createQuietly(['user_id' => $this->admin->id, 'name' => 'Sardegna Sentieri']);

    $this->technician = User::factory()->create();
    $this->technician->assignRole('EcEditor', $this->app_->id);
});

function rolesWithAppsField(User $user, ?User $viewer = null): ?object
{
    // `RoleBooleanGroup` legge `auth()->user()` mentre costruisce i campi: senza un utente
    // autenticato la Resource non si monta nemmeno.
    auth()->login($viewer ?? $user);

    $request = NovaRequest::create('/nova');
    $request->setUserResolver(fn () => $viewer ?? $user);

    return collect((new UserResource($user))->fields($request))
        ->first(fn ($field) => $field->name === 'Roles' && $field->showOnIndex && ! $field->showOnDetail);
}

it("mostra nella lista il ruolo con l'app per cui vale", function () {
    $field = rolesWithAppsField($this->technician);

    expect($field)->not->toBeNull();
    expect($field->resolve($this->technician) ?? $field->value)->toBe('EcEditor (Sardegna Sentieri)');
});

it('mostra senza app il ruolo che non è ristretto a una', function () {
    $field = rolesWithAppsField($this->admin);
    $field->resolve($this->admin);

    expect($field->value)->toBe('Administrator');
});

it('la colonna la vede solo chi gestisce gli altri utenti', function () {
    $request = NovaRequest::create('/nova');

    $request->setUserResolver(fn () => $this->admin);
    expect(rolesWithAppsField($this->technician, $this->admin)->authorizedToSee($request))->toBeTrue();

    $request->setUserResolver(fn () => $this->technician);
    expect(rolesWithAppsField($this->technician, $this->technician)->authorizedToSee($request))->toBeFalse();
});
