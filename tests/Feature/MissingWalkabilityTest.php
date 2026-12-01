<?php

declare(strict_types=1);

use App\Services\TrailRegistry\InconsistencyTypes\MissingWalkability;
use App\Services\TrailRegistry\WalkabilityInconsistencyService;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Models\TaxonomyTerm;
use Wm\WmPackage\TrailRegistry\Enums\TrailStatusEventSource;
use Wm\WmPackage\TrailRegistry\Models\TrailRegistryAnomaly;
use Wm\WmPackage\TrailRegistry\Nova\Cards\TrailRegistryInconsistenciesCard;
use Wm\WmPackage\TrailRegistry\Services\WalkabilityService;

/**
 * L'incongruenza dei sentieri validati di cui non si conosce la percorribilità
 * (oc:8989). Lo stato «non verificato» è il valore **1** della scala, non lo 0, che dopo la
 * correzione di Forestas significa «Non percorribile» (oc:9077).
 */
function trackWithValidation(string $validationIdentifier): EcTrack
{
    $track = EcTrack::factory()->createQuietly(['osmid' => null]);
    $term = TaxonomyTerm::query()->where('identifier', $validationIdentifier)->sole();
    $track->taxonomyTerms()->attach($term->id);

    return $track->fresh();
}

function inconsistenciesOf(EcTrack $track): int
{
    return TrailRegistryAnomaly::query()
        ->where('ec_track_id', $track->id)
        ->where('source', TrailRegistryInconsistenciesCard::SOURCE)
        ->where('type', MissingWalkability::TYPE)
        ->count();
}

beforeEach(function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
    $this->service = app(WalkabilityInconsistencyService::class);
});

it('segnala un sentiero validato senza percorribilità nota', function () {
    $track = trackWithValidation('validation-status-5');
    app(WalkabilityService::class)->set($track, 'walkability-status-1', null, null, TrailStatusEventSource::Migration);

    $this->service->recalculate();

    expect(inconsistenciesOf($track->fresh()))->toBe(1);
});

it('segnala anche un sentiero certificato', function () {
    $track = trackWithValidation('validation-status-6');
    app(WalkabilityService::class)->set($track, 'walkability-status-1', null, null, TrailStatusEventSource::Migration);

    $this->service->recalculate();

    expect(inconsistenciesOf($track->fresh()))->toBe(1);
});

it('non segnala un sentiero ancora in revisione', function () {
    $track = trackWithValidation('validation-status-2');
    app(WalkabilityService::class)->set($track, 'walkability-status-1', null, null, TrailStatusEventSource::Migration);

    $this->service->recalculate();

    expect(inconsistenciesOf($track->fresh()))->toBe(0);
});

it('non segnala un sentiero validato di cui si conosce la percorribilità', function () {
    $track = trackWithValidation('validation-status-5');
    app(WalkabilityService::class)->set($track, 'walkability-status-4', null, null, TrailStatusEventSource::Manual);

    $this->service->recalculate();

    expect(inconsistenciesOf($track->fresh()))->toBe(0);
});

it('toglie la segnalazione appena qualcuno inserisce la percorribilità', function () {
    $track = trackWithValidation('validation-status-5');
    app(WalkabilityService::class)->set($track, 'walkability-status-1', null, null, TrailStatusEventSource::Migration);
    $this->service->recalculate();

    app(WalkabilityService::class)->set($track->fresh(), 'walkability-status-4', 'percorso ieri', null, TrailStatusEventSource::Manual);
    $this->service->recalculate();

    expect(inconsistenciesOf($track->fresh()))->toBe(0);
});

it('non duplica la segnalazione a ogni ricalcolo', function () {
    $track = trackWithValidation('validation-status-5');
    app(WalkabilityService::class)->set($track, 'walkability-status-1', null, null, TrailStatusEventSource::Migration);

    $this->service->recalculate();
    $this->service->recalculate();

    expect(inconsistenciesOf($track->fresh()))->toBe(1);
});

it('non segnala un sentiero validato dichiarato non percorribile', function () {
    // Lo 0 è un'informazione, non un vuoto: nessuna anomalia (oc:9077).
    $track = trackWithValidation('validation-status-5');
    app(WalkabilityService::class)->set($track, 'walkability-status-0', null, null, TrailStatusEventSource::Migration);

    $this->service->recalculate();

    expect(inconsistenciesOf($track->fresh()))->toBe(0);
});

it('non esplode su un sentiero senza alcun termine', function () {
    EcTrack::factory()->createQuietly(['osmid' => null]);

    expect(fn () => $this->service->recalculate())->not->toThrow(Exception::class);
});

it('non segnala un sentiero fermo a un accatastamento basso', function (string $validation) {
    // Sotto il 5 la pratica non presuppone che qualcuno abbia percorso il sentiero: la
    // percorribilità sconosciuta non è un'incoerenza.
    $track = trackWithValidation($validation);
    app(WalkabilityService::class)->set($track, 'walkability-status-1', null, null, TrailStatusEventSource::Migration);

    $this->service->recalculate();

    expect(inconsistenciesOf($track->fresh()))->toBe(0);
})->with(['validation-status-0', 'validation-status-1', 'validation-status-3', 'validation-status-4']);
