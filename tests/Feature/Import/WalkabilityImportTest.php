<?php

declare(strict_types=1);

use App\Services\Import\SardegnaSentieriImportService;
use Wm\WmPackage\Models\TaxonomyTerm;

/**
 * Lo scorporo dei due assi all'import (oc:8989, rivisto in oc:9074).
 *
 * In Drupal lo stato è uno solo, con sette valori che mescolano la pratica catastale e lo stato
 * del terreno. Tutti e sette danno un accatastamento; i tre che parlano del terreno danno in più
 * una percorribilità. Prima di oc:9074 quei tre forzavano l'accatastamento a «Non verificato»:
 * sono invece sentieri già a catasto, e la delibera li mette al valore 6.
 */
it('dà un accatastamento a tutti e sette i tid', function () {
    $map = SardegnaSentieriImportService::VALIDATION_STATUS_TERMS;

    expect(array_keys($map))->toEqualCanonicalizing([4871, 4869, 4868, 4188, 4189, 4870, 4187])
        ->and($map['4871'])->toBe('validation-status-0')
        ->and($map['4869'])->toBe('validation-status-2');
});

it('porta a sei i quattro tid dei sentieri già a catasto', function (string $tid) {
    expect(SardegnaSentieriImportService::VALIDATION_STATUS_TERMS[$tid])->toBe('validation-status-6');
})->with(['4188', '4189', '4870', '4868', '4187']);

it('mappa i tre tid di terreno sugli stati di percorribilità', function () {
    $map = SardegnaSentieriImportService::WALKABILITY_STATUS_TERMS;

    expect($map)->toBe([
        '4870' => 'walkability-status-1',
        '4868' => 'walkability-status-3',
        '4187' => 'walkability-status-4',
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
