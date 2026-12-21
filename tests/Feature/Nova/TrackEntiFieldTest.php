<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Models\Ente;
use App\Models\User;
use App\Nova\EcTrack as EcTrackResource;
use App\Services\ForestasRolesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Nova\Http\Requests\NovaRequest;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\Assignment;
use Wm\WmPackage\Models\EcPoi;
use Wm\WmPackage\Models\EcTrack as WmEcTrack;
use Wm\WmPackage\Services\RolesAndPermissionsService;

/**
 * Il campo «Enti» della detail view del sentiero (oc:9158).
 *
 * Fino a oc:8932 era in sola lettura con le altre relazioni importate; adesso lo sportello del
 * sentiero collega e scollega gli enti dei propri sentieri, scegliendo uno dei sei ruoli. Le
 * altre relazioni specchio — POI correlati, percorsi correlati, percorsi vicini — restano chiuse.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    RolesAndPermissionsService::seedDatabase();
    ForestasRolesService::seed();

    $this->app1 = App::factory()->createQuietly();

    // La factory è quella del package e restituisce il suo modello; la relazione `enti()` vive
    // su quello di forestas, che è il modello montato dalla Resource.
    $this->track = EcTrack::findOrFail(WmEcTrack::factory()->createQuietly([
        'app_id' => $this->app1->id,
        'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((9.7 40.5 0, 9.8 40.5 0))', 4326)"),
    ])->id);

    $this->ente = Ente::create([
        'sardegnasentieri_id' => 'track-enti-1',
        'name' => ['it' => 'CAI sezione di prova'],
        'properties' => [],
    ]);

    // Lo sportello del sentiero: il ruolo dice cosa può toccare, l'assegnazione dove.
    $this->technician = User::factory()->create();
    $this->technician->assignRole('EcEditor');
    $this->technician->assignedApps()->attach($this->app1->id, ['role' => Assignment::ROLE_EDITOR]);
    $this->technician = $this->technician->fresh();

    // Un utente con un ruolo che sui contenuti EC non lavora.
    $this->outsider = User::factory()->create();
    $this->outsider->assignRole('Contributor');
});

function trackRequestFor(User $user): NovaRequest
{
    $request = NovaRequest::create('/nova');
    $request->setUserResolver(fn () => $user);

    return $request;
}

it('il tecnico collega e scollega gli enti dei sentieri del suo ambito', function () {
    $request = trackRequestFor($this->technician);
    $resource = new EcTrackResource($this->track);

    expect($resource->authorizedToAttachAny($request, $this->ente))->toBeTrue();
    expect($resource->authorizedToAttach($request, $this->ente))->toBeTrue();
    expect($resource->authorizedToDetach($request, $this->ente, 'enti'))->toBeTrue();
});

it('chi non modifica il sentiero non ne tocca gli enti', function () {
    $request = trackRequestFor($this->outsider);
    $resource = new EcTrackResource($this->track);

    expect($resource->authorizedToUpdate($request))->toBeFalse();
    expect($resource->authorizedToAttachAny($request, $this->ente))->toBeFalse();
    expect($resource->authorizedToAttach($request, $this->ente))->toBeFalse();
    expect($resource->authorizedToDetach($request, $this->ente, 'enti'))->toBeFalse();
});

it('le altre relazioni specchio restano in sola lettura', function () {
    // Sono riscritte dall'import e dal calcolo della vicinanza a ogni giro: un collegamento fatto
    // a mano sparirebbe senza spiegazione (oc:8932).
    $request = trackRequestFor($this->technician);
    $resource = new EcTrackResource($this->track);

    expect($resource->authorizedToAttachAny($request, new EcPoi))->toBeFalse();
    expect($resource->authorizedToAttachAny($request, new WmEcTrack))->toBeFalse();
});

it('il ruolo si sceglie fra i sei, e la riga porta il suo id', function () {
    $this->track->enti()->attach($this->ente->id, ['ruolo' => 'gestore']);
    $this->track->enti()->attach($this->ente->id, ['ruolo' => Ente::KEEPER_ROLE]);

    expect(array_keys(Ente::TRACK_ROLES))->toBe([
        'gestore', 'manutentore', 'rilevatore', 'operatore', 'complesso_forestale', 'custode',
    ]);

    // Senza l'`id` nel pivot, «Detach» di un ruolo cancellerebbe anche l'altro: `MorphPivot`
    // cancella per ente e sentiero.
    $roles = $this->track->fresh()->enti->map(fn ($ente) => $ente->pivot->ruolo)->sort()->values();
    expect($roles->all())->toBe(['custode', 'gestore']);
    expect($this->track->fresh()->enti->every(fn ($ente) => $ente->pivot->id > 0))->toBeTrue();
});
