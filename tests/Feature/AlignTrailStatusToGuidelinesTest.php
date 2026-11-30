<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Models\TaxonomyTerm;
use Wm\WmPackage\TrailRegistry\Enums\TrailStatusEventSource;
use Wm\WmPackage\TrailRegistry\Services\WalkabilityService;

uses(RefreshDatabase::class);

/*
 * Il riallineamento dei sentieri già importati alle scale della delibera (oc:9074). Serve dove il
 * database non viene rifatto: su dev e UAT lo stesso risultato arriva dall'import con --reset.
 */

beforeEach(function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
});

function alignableTrack(?string $validation, ?string $walkability): EcTrack
{
    $track = EcTrack::factory()->createQuietly([
        'osmid' => null,
        'properties' => ['ref' => 'TEST'],
        'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((9.1 40.5 0, 9.2 40.5 0))', 4326)"),
    ]);

    if ($validation !== null) {
        $track->taxonomyTerms()->attach(TaxonomyTerm::where('identifier', $validation)->value('id'));
        $track->unsetRelation('taxonomyTerms');
    }

    if ($walkability !== null) {
        app(WalkabilityService::class)->set($track, $walkability, null, null, TrailStatusEventSource::Migration);
    }

    return $track->fresh();
}

function validationIdentifierOf(EcTrack $track): ?string
{
    return $track->fresh()->term('validation-status')?->identifier;
}

function walkabilityIdentifierOf(EcTrack $track): ?string
{
    return app(WalkabilityService::class)->current($track->fresh())?->identifier;
}

it('porta a 6 i sentieri che hanno una percorribilità dichiarata', function (string $walkability) {
    $track = alignableTrack('validation-status-0', $walkability);

    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();

    expect(validationIdentifierOf($track))->toBe('validation-status-6')
        ->and(walkabilityIdentifierOf($track))->toBe($walkability);
})->with(['walkability-status-1', 'walkability-status-3', 'walkability-status-4']);

it('porta i sentieri di pre-accatastamento a 6 con percorribilità 3', function () {
    // Il termine ritirato è ancora in tabella su un database non ancora allineato.
    $term = TaxonomyTerm::create([
        'parent_id' => TaxonomyTerm::where('identifier', 'validation-status')->value('id'),
        'identifier' => 'validation-status-pre-registration',
        'name' => ['it' => 'In pre-accatastamento o manutenzione'],
        'sort_order' => 3,
    ]);
    $track = alignableTrack($term->identifier, null);

    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();

    expect(validationIdentifierOf($track))->toBe('validation-status-6')
        ->and(walkabilityIdentifierOf($track))->toBe('walkability-status-3');
});

it('non tocca chi parla solo della pratica', function (string $validation) {
    $track = alignableTrack($validation, null);

    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();

    expect(validationIdentifierOf($track))->toBe($validation)
        ->and(walkabilityIdentifierOf($track))->toBeNull();
})->with(['validation-status-0', 'validation-status-2', 'validation-status-5']);

it('non promuove chi ha la percorribilità sconosciuta', function () {
    $track = alignableTrack('validation-status-0', 'walkability-status-0');

    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();

    expect(validationIdentifierOf($track))->toBe('validation-status-0');
});

it('è rilanciabile e non scrive due volte la stessa storia', function () {
    $track = alignableTrack('validation-status-0', 'walkability-status-4');

    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();
    $events = DB::table('trail_status_events')->where('ec_track_id', $track->id)->count();

    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();

    expect(validationIdentifierOf($track))->toBe('validation-status-6')
        ->and(DB::table('trail_status_events')->where('ec_track_id', $track->id)->count())->toBe($events);
});

it('con --dry-run non scrive niente', function () {
    $track = alignableTrack('validation-status-0', 'walkability-status-4');

    $this->artisan('sardegnasentieri:align-trail-status --dry-run')->assertSuccessful();

    expect(validationIdentifierOf($track))->toBe('validation-status-0');
});

it('registra lo spostamento come migrazione', function () {
    $track = alignableTrack('validation-status-0', 'walkability-status-4');

    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();

    $event = DB::table('trail_status_events')->where('ec_track_id', $track->id)->orderByDesc('id')->first();

    expect($event->source)->toBe(TrailStatusEventSource::Migration->value);
});

it('non promuove un sentiero la cui pratica è già stata dichiarata', function () {
    // La percorribilità non viene solo da Drupal: un operatore la inserisce dal tab Stato di
    // Nova, e l'anomalia «percorribilità mancante» serve proprio a chiedergliela. Promuovere a 6
    // per quel solo fatto sovrascriverebbe una pratica dichiarata, senza comando inverso.
    $track = alignableTrack('validation-status-2', 'walkability-status-1');

    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();

    expect(validationIdentifierOf($track))->toBe('validation-status-2');
});

it('non sovrascrive una percorribilità già presente su un sentiero di pre-accatastamento', function () {
    TaxonomyTerm::create([
        'parent_id' => TaxonomyTerm::where('identifier', 'validation-status')->value('id'),
        'identifier' => 'validation-status-pre-registration',
        'name' => ['it' => 'In pre-accatastamento o manutenzione'],
        'sort_order' => 3,
    ]);
    $track = alignableTrack('validation-status-pre-registration', 'walkability-status-1');

    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();

    expect(validationIdentifierOf($track))->toBe('validation-status-6')
        ->and(walkabilityIdentifierOf($track))->toBe('walkability-status-1');
});
