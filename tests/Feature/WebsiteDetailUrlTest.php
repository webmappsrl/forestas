<?php

declare(strict_types=1);

use App\Support\WebsiteDetailUrl;

/**
 * L'indirizzo della pagina di una traccia o di un POI sul sito WordPress (oc:9240): lo usano il QR
 * code delle schede PDF e la voce «Scheda completa» della app.
 */
it('costruisce l\'indirizzo della pagina sul sito', function (string $base) {
    config(['forestas.website_url' => $base]);

    expect(WebsiteDetailUrl::for('track', 326))->toBe('https://www.example.test/?wmwp_detail=track&wmwp_id=326')
        ->and(WebsiteDetailUrl::for('poi', 7))->toBe('https://www.example.test/?wmwp_detail=poi&wmwp_id=7');
})->with([
    'senza slash finale' => ['https://www.example.test'],
    'con lo slash finale' => ['https://www.example.test/'],
]);

it('non dà un indirizzo se il sito non è configurato o non è http(s)', function (?string $base) {
    config(['forestas.website_url' => $base]);

    expect(WebsiteDetailUrl::for('track', 326))->toBeNull();
})->with([
    'vuoto' => [null],
    'stringa vuota' => [''],
    'non http(s)' => ['javascript:alert(1)'],
    'con un percorso' => ['https://www.example.test/sentieri'],
]);

it('non dà un indirizzo senza id', function () {
    config(['forestas.website_url' => 'https://www.example.test']);

    expect(WebsiteDetailUrl::for('track', null))->toBeNull();
});
