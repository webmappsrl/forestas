<?php

declare(strict_types=1);

use App\Services\Import\SardegnaSentieriImportService;
use Wm\WmPackage\Models\TaxonomyTerm;

/**
 * Lo scorporo dei due assi all'import (oc:8989, rivisto in oc:9074 e in oc:9077).
 *
 * In Drupal lo stato è uno solo, con sette valori che mescolano la pratica catastale e lo stato
 * del terreno. Nella mappatura corretta da Forestas il 30 novembre 2026 ciascuno dei sette dà
 * **entrambe** le classificazioni, e solo «Certificato» arriva al valore 6 dell'accatastamento:
 * il criterio dichiarato è di non attribuire d'ufficio i valori più alti della scala nuova.
 */
it('dà un accatastamento a tutti e sette i tid', function () {
    $map = SardegnaSentieriImportService::VALIDATION_STATUS_TERMS;

    expect($map)->toBe([
        '4871' => 'validation-status-0',
        '4870' => 'validation-status-0',
        '4869' => 'validation-status-2',
        '4868' => 'validation-status-2',
        '4187' => 'validation-status-3',
        '4188' => 'validation-status-4',
        '4189' => 'validation-status-6',
    ]);
});

it('porta al valore sei il solo tid «Certificato»', function () {
    $sei = array_keys(SardegnaSentieriImportService::VALIDATION_STATUS_TERMS, 'validation-status-6', true);

    expect($sei)->toBe([4189]);
});

it('dà una percorribilità a tutti e sette i tid', function () {
    $map = SardegnaSentieriImportService::WALKABILITY_STATUS_TERMS;

    expect($map)->toBe([
        '4871' => 'walkability-status-1',
        '4870' => 'walkability-status-0',
        '4869' => 'walkability-status-2',
        '4868' => 'walkability-status-2',
        '4187' => 'walkability-status-4',
        '4188' => 'walkability-status-4',
        '4189' => 'walkability-status-5',
    ]);
});

it('dà a validation-status i sette stati della delibera dopo la configurazione', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');

    $family = TaxonomyTerm::query()->where('identifier', 'validation-status')->whereNull('parent_id')->sole();

    expect($family->children()->pluck('identifier')->all())->toEqualCanonicalizing([
        'validation-status-0',
        'validation-status-1',
        'validation-status-2',
        'validation-status-3',
        'validation-status-4',
        'validation-status-5',
        'validation-status-6',
    ]);
});

it('i termini di arrivo dell\'import esistono tutti dopo la configurazione', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');

    $identifiers = TaxonomyTerm::query()->whereNotNull('parent_id')->pluck('identifier');
    $expected = array_merge(
        array_values(SardegnaSentieriImportService::VALIDATION_STATUS_TERMS),
        array_values(SardegnaSentieriImportService::WALKABILITY_STATUS_TERMS),
    );

    foreach (array_unique($expected) as $identifier) {
        expect($identifiers)->toContain($identifier);
    }
});
