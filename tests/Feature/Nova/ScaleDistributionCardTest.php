<?php

declare(strict_types=1);

use Wm\WmPackage\Models\EcTrack;
use App\Nova\Cards\ScaleDistributionCard;
use Wm\WmPackage\Models\TaxonomyTerm;

/**
 * Le card della dashboard scrivono il valore-indicatore davanti all'etichetta (oc:9077): sulla
 * scala dell'accatastamento e su quella della percorribilità il numero è il nome con cui Forestas
 * chiama lo stato, e senza di esso le due colonne non si leggono l'una accanto all'altra.
 */
beforeEach(function () {
    // Le etichette si leggono nella lingua corrente, e la percorribilità ha anche l'inglese: la
    // card si guarda in italiano, come Nova in esercizio.
    app()->setLocale('it');
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
});

function scaleSlices(string $family): array
{
    $payload = (new ScaleDistributionCard($family, 'Titolo'))->jsonSerialize();

    return collect($payload['slices'])->pluck('label', 'identifier')->all();
}

it('mette il valore davanti a ogni stato di accatastamento', function () {
    $labels = scaleSlices('validation-status');

    expect($labels['validation-status-0'])->toBe('0 · Non ancora catalogato')
        ->and($labels['validation-status-3'])->toBe('3 · Accreditamento parziale (verifiche documentali parziali)')
        ->and($labels['validation-status-6'])->toBe('6 · Tracciato completo e gestito');
});

it('mette il valore davanti a ogni stato di percorribilità', function () {
    $labels = scaleSlices('walkability-status');

    expect($labels['walkability-status-0'])->toBe('0 · Non percorribile')
        ->and($labels['walkability-status-1'])->toBe('1 · Non verificato (percorribilità sconosciuta o non attestabile)')
        ->and($labels['walkability-status-5'])->toBe('5 · Tracciato controllato');
});

it('lascia intatta l\'etichetta di un termine che non finisce con un numero', function () {
    $family = TaxonomyTerm::query()->where('identifier', 'validation-status')->whereNull('parent_id')->sole();
    TaxonomyTerm::create([
        'parent_id' => $family->id,
        'identifier' => 'validation-status-pre-registration',
        'name' => ['it' => 'In pre-accatastamento'],
        'sort_order' => 99,
    ]);

    expect(scaleSlices('validation-status')['validation-status-pre-registration'])->toBe('In pre-accatastamento');
});

it('conta i sentieri per stato come la card del package', function () {
    $track = EcTrack::factory()->createQuietly(['osmid' => null]);
    $term = TaxonomyTerm::query()->where('identifier', 'validation-status-2')->sole();
    $track->taxonomyTerms()->attach($term->id);

    $payload = (new ScaleDistributionCard('validation-status', 'Titolo'))->jsonSerialize();
    $slice = collect($payload['slices'])->firstWhere('identifier', 'validation-status-2');

    expect($slice['count'])->toBe(1);
});
