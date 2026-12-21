<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\ForestasRolesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\Assignment;
use Wm\WmPackage\Models\FeatureCollection;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Services\RolesAndPermissionsService;

/**
 * Layer e Feature Collection: struttura dell'app, non contenuto (oc:9158).
 *
 * Li tocca chi possiede l'app — l'`Administrator` e l'owner, cioè Forestas. Lo sportello del
 * sentiero lavora su tracce e POI delle app a cui è assegnato, e lì si ferma.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    RolesAndPermissionsService::seedDatabase();
    ForestasRolesService::seed();

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Administrator');

    $this->forestas = User::factory()->create();
    $this->forestas->assignRole('Editor');

    $this->technician = User::factory()->create();
    $this->technician->assignRole('EcEditor');

    $this->sardegna = App::factory()->createQuietly(['user_id' => $this->forestas->id]);
    $this->technician->assignedApps()->attach($this->sardegna->id, ['role' => Assignment::ROLE_EDITOR]);

    $this->layer = Layer::factory()->createQuietly(['app_id' => $this->sardegna->id]);
});

it("chi ha il permesso e possiede l'app governa i suoi layer", function () {
    foreach (['admin', 'forestas'] as $who) {
        expect(Gate::forUser($this->$who)->allows('viewAny', Layer::class))->toBeTrue("{$who} non vede i layer")
            ->and(Gate::forUser($this->$who)->allows('update', $this->layer))->toBeTrue("{$who} non modifica il layer");
    }
});

it('il tecnico non vede e non tocca i layer, nemmeno della sua app', function () {
    expect($this->technician->canEditApp($this->sardegna->id, 'manage-ec-tracks'))->toBeTrue()
        ->and(Gate::forUser($this->technician)->allows('viewAny', Layer::class))->toBeFalse()
        ->and(Gate::forUser($this->technician)->allows('view', $this->layer))->toBeFalse()
        ->and(Gate::forUser($this->technician)->allows('update', $this->layer))->toBeFalse()
        ->and(Gate::forUser($this->technician)->allows('create', Layer::class))->toBeFalse()
        ->and(Gate::forUser($this->technician)->allows('delete', $this->layer))->toBeFalse();
});

it('le feature collection hanno un permesso proprio', function () {
    expect(Gate::forUser($this->admin)->allows('viewAny', FeatureCollection::class))->toBeTrue()
        ->and(Gate::forUser($this->forestas)->allows('viewAny', FeatureCollection::class))->toBeTrue()
        ->and(Gate::forUser($this->technician)->allows('viewAny', FeatureCollection::class))->toBeFalse();

    // Il permesso è per modello: togliere al ruolo quello dei layer non chiude le feature
    // collection. Si toglie al ruolo e non all'utente, perché è di lì che arriva: i permessi
    // diretti su questo shard non si usano.
    Role::findByName('Editor')->revokePermissionTo('manage-layers');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $reloaded = $this->forestas->fresh();

    expect(Gate::forUser($reloaded)->allows('viewAny', Layer::class))->toBeFalse()
        ->and(Gate::forUser($reloaded)->allows('viewAny', FeatureCollection::class))->toBeTrue();
});

it("l'Editor di un'altra app non tocca i layer di questa", function () {
    // Il permesso dice cosa, l'app dice dove: senza l'AND, un `Editor` governerebbe i layer di
    // ogni cliente dello stesso shard.
    $altroEditor = User::factory()->create();
    $altroEditor->assignRole('Editor');
    App::factory()->createQuietly(['user_id' => $altroEditor->id]);

    expect($altroEditor->can('manage-layers'))->toBeTrue()
        ->and(Gate::forUser($altroEditor)->allows('update', $this->layer))->toBeFalse()
        ->and(Gate::forUser($altroEditor)->allows('view', $this->layer))->toBeFalse();
});

it('senza il permesso non si governa la struttura, nemmeno della propria app', function () {
    $this->forestas->roles()->detach();
    $this->forestas->assignRole('EcEditor');

    expect($this->forestas->fresh()->ownsApp($this->sardegna->id))->toBeTrue()
        ->and(Gate::forUser($this->forestas->fresh())->allows('update', $this->layer))->toBeFalse();
});

it("un'ability non prevista è negata", function () {
    expect(Gate::forUser($this->admin)->allows('frobnicate', $this->layer))->toBeFalse();
});

it('le tassonomie valgono per tutto lo shard, e le governa chi non lavora su una sola app', function () {
    // Nessun `app_id` qui: un'attività classifica i contenuti di ogni app, quindi il permesso
    // non si accompagna a un ambito.
    expect(Gate::forUser($this->admin)->allows('viewAny', TaxonomyActivity::class))->toBeTrue()
        ->and(Gate::forUser($this->forestas)->allows('viewAny', TaxonomyActivity::class))->toBeTrue()
        ->and(Gate::forUser($this->technician)->allows('viewAny', TaxonomyActivity::class))->toBeFalse()
        ->and(Gate::forUser($this->technician)->allows('create', TaxonomyActivity::class))->toBeFalse()
        // Scrivere una tassonomia resta dell'Administrator, come prima di questo ticket.
        ->and(Gate::forUser($this->forestas)->allows('create', TaxonomyActivity::class))->toBeFalse()
        ->and(Gate::forUser($this->admin)->allows('create', TaxonomyActivity::class))->toBeTrue();
});
