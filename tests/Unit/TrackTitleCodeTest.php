<?php

declare(strict_types=1);

use App\Support\TrackTitleCode;

/*
 * Il codice del Catasto in fondo al titolo di una traccia (oc:9160). I casi vengono dai titoli di
 * produzione.
 */

it('toglie il codice in fondo se è quello del registro', function (string $title, string $number, string $expected) {
    expect(TrackTitleCode::strip($title, $number))->toBe($expected);
})->with([
    'fra parentesi' => ['Sos Nibberos - Monte Rasu (G 602E)', '602E', 'Sos Nibberos - Monte Rasu'],
    'con la variante staccata, e gli spazi doppi restano' => ['Pedras Rujas  - Sa Pala (G 602 C)', '602C', 'Pedras Rujas  - Sa Pala'],
    'in inglese, con Trail' => ['Monte Novo (Trail E 303)', '303', 'Monte Novo'],
    'solo il numero, fra parentesi' => ['Monte Novo (207)', '207', 'Monte Novo'],
    'codice completo' => ['Monte Novo (Z-CA-D-207)', '207', 'Monte Novo'],
    'senza parentesi, con la lettera dell\'area' => ['Frontigheddu G-611B', '611B', 'Frontigheddu'],
    'con un trattino prima' => ['Monte Novo - (D-207)', '207', 'Monte Novo'],
    'dopo un altro codice, che resta' => ['Su Cantaru - b. 111-111A - Luittu - b. 111-111A (G 111A)', '111A', 'Su Cantaru - b. 111-111A - Luittu - b. 111-111A'],
]);

it('non tocca un titolo quando il codice non è sicuro', function (string $title, string $number, bool $endsWithCode) {
    expect(TrackTitleCode::strip($title, $number))->toBeNull()
        ->and(TrackTitleCode::endsWithCode($title))->toBe($endsWithCode);
})->with([
    'variante diversa' => ['Nolau T-513', '513C', true],
    'numero diverso' => ['Riu Cannisoni (D-101)', '100', true],
    'nessun codice nel registro' => ['Riu Cannisoni (D-101)', '', true],
    'resterebbe vuoto' => ['Z-CA-D-122', '122', true],
    'bivio, senza lettera dell\'area' => ['Su Cantaru - b. 111-111A', '111A', false],
    'strada statale' => ['Genna Duio - Statale 389', '389', false],
    'parentesi spaiata' => ['Monte Novo (D-207', '207', false],
    'nessun codice' => ['Sos Nibberos - Monte Rasu', '602E', false],
    'vuoto' => ['', '602E', false],
]);
