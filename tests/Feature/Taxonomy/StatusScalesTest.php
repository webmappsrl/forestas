<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Wm\WmPackage\Models\TaxonomyTerm;

uses(RefreshDatabase::class);

/*
 * Le due scale del sentiero portano il valore-indicatore della delibera in due posti: nel
 * `sort_order`, che e' la fonte, e nell'identifier, che lo rispecchia. Questo test e' l'unica
 * cosa che impedisce ai due numeri di divergere: chi cambiasse solo uno dei due lo scopre qui e
 * non in produzione, dove un sentiero mostrerebbe un valore e ne manderebbe in API un altro.
 */
it('tiene insieme identifier e valore-indicatore', function (string $family, int $count) {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $terms = TaxonomyTerm::query()
        ->whereHas('parent', fn ($query) => $query->where('identifier', $family))
        ->get(['identifier', 'sort_order']);

    expect($terms)->toHaveCount($count);

    foreach ($terms as $term) {
        expect($term->identifier)->toBe($family.'-'.$term->sort_order);
    }

    expect($terms->pluck('sort_order')->sort()->values()->all())->toBe(range(0, $count - 1));
})->with([
    // §5.1.1 dell'Allegato I: sette valori, da 0 a 6.
    'accatastamento' => ['validation-status', 7],
    // §5.1.2: sei valori, da 0 a 5.
    'percorribilità' => ['walkability-status', 6],
]);
