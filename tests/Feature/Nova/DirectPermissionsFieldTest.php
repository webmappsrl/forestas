<?php

declare(strict_types=1);

use App\Models\User;
use App\Nova\User as UserResource;
use App\Services\ForestasRolesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Nova\Http\Requests\NovaRequest;
use Wm\WmPackage\Services\RolesAndPermissionsService;

/**
 * I permessi si danno con i ruoli, non alla singola persona (oc:9158).
 *
 * Il campo «Permissions» della scheda utente scriveva permessi diretti, che sopravvivono al
 * ruolo e non si vedono da nessun'altra parte. Ora è di sola lettura e compare solo dove righe
 * dirette esistono già.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    RolesAndPermissionsService::seedDatabase();
    ForestasRolesService::seed();

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Administrator');
});

function permissionsField(User $target, User $viewer): ?object
{
    auth()->login($viewer);

    $request = NovaRequest::create('/nova');
    $request->setUserResolver(fn () => $viewer);

    return collect((new UserResource($target))->fields($request))
        ->first(fn ($field) => $field->name === 'Permissions');
}

it('non si mostra a chi non ha permessi diretti', function () {
    $technician = User::factory()->create();
    $technician->assignRole('EcEditor');

    $request = NovaRequest::create('/nova');
    $request->setUserResolver(fn () => $this->admin);

    expect($technician->getDirectPermissions())->toHaveCount(0)
        ->and($technician->can('manage-ec-tracks'))->toBeTrue()
        ->and($technician->can('manage-ec-pois'))->toBeTrue()
        ->and(permissionsField($technician, $this->admin)->authorizedToSee($request))->toBeFalse();
});

it('si mostra, in sola lettura, dove un permesso diretto esiste già', function () {
    $legacy = User::factory()->create();
    $legacy->assignRole('EcEditor');
    $legacy->givePermissionTo('access-trail-registry');

    $request = NovaRequest::create('/nova');
    $request->setUserResolver(fn () => $this->admin);

    $field = permissionsField($legacy->fresh(), $this->admin);

    expect($field->authorizedToSee($request))->toBeTrue()
        ->and($field->isReadonly($request))->toBeTrue();
});

it('non scrive più permessi diretti al salvataggio della scheda', function () {
    $technician = User::factory()->create();
    $technician->assignRole('EcEditor');

    $this->actingAs($this->admin)->putJson("/nova-api/users/{$technician->id}", [
        'name' => $technician->name,
        'email' => $technician->email,
        'permissions' => json_encode(['manage-entes' => true, 'delete_user' => true]),
    ]);

    expect($technician->fresh()->getDirectPermissions())->toHaveCount(0);
});
