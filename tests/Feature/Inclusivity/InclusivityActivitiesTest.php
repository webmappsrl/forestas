<?php

declare(strict_types=1);

use App\Support\InclusivityActivities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Wm\WmPackage\Models\TaxonomyTerm;

/*
 * Quali delle due attività dell'inclusività spettano a una traccia (oc:9216).
 */

uses(RefreshDatabase::class);

beforeEach(fn () => createInclusivityTaxonomies());

it('dà «Sentieri per tutti» solo con tutti e tre i punteggi', function (array $scores, bool $expected) {
    $track = inclusivityTrack($scores);

    expect(InclusivityActivities::expectedFor($track)[InclusivityActivities::FOR_EVERYONE])->toBe($expected);
})->with([
    'tre punteggi' => [[33, 20, 16], true],
    'manca il digitale' => [[33, 20, null], false],
    'nessun punteggio' => [[null, null, null], false],
    // Una classe qualsiasi basta, anche la più bassa.
    'classe A6' => [[11, 1, 0], true],
]);

it('dà «Sentieri accessibili» con una disabilità accolta o con un grado', function (?string $term, bool $expected) {
    $track = inclusivityTrack(term: $term);

    expect(InclusivityActivities::expectedFor($track)[InclusivityActivities::ACCESSIBLE])->toBe($expected);
})->with([
    'disabilità accolta' => ['inclusivity-disabilities-physical', true],
    'grado di accessibilità' => ['inclusivity-difficulty-AE', true],
    "termine di un'altra tassonomia" => ['hiking-difficulty-E', false],
    'nessun termine' => [null, false],
]);

it('legge i termini dal database e non dalla relazione già caricata', function () {
    $track = inclusivityTrack();
    $track->load('taxonomyTerms');
    $track->taxonomyTerms()->attach(TaxonomyTerm::where('identifier', 'inclusivity-difficulty-AE')->sole()->id);

    expect(InclusivityActivities::expectedFor($track)[InclusivityActivities::ACCESSIBLE])->toBeTrue();
});
