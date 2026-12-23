<?php

declare(strict_types=1);

use App\Support\InclusivityHomeCards;

/*
 * Le due card della HOME dell'app: la vecchia prende il nome nuovo, accanto nasce l'altra (oc:9216).
 */

/**
 * @param  list<array<string, mixed>>  $items
 * @return array<string, mixed>
 */
function homeWithActivityCards(array $items): array
{
    return ['HOME' => [
        ['box_type' => 'title', 'title' => ['it' => 'Aree catastali']],
        ['box_type' => 'horizontal_scroll', 'item_type' => 'activities', 'title' => ['it' => 'Attività'], 'items' => $items],
        ['box_type' => 'horizontal_scroll', 'item_type' => 'poi_types', 'items' => [['title' => 'Sentieri per tutti', 'res' => 'accessible-trails']]],
    ]];
}

const ACCESSIBLE_CARD = ['title' => ['it' => 'Sentieri per tutti', 'en' => 'Accessible trails'], 'res' => 'accessible-trails', 'image_url' => 'https://example.org/card.png'];
const RENAMED_CARD = ['title' => ['it' => 'Sentieri accessibili', 'en' => 'Accessible trails'], 'res' => 'accessible-trails', 'image_url' => 'https://example.org/card.png'];
const FOR_EVERYONE_CARD = ['title' => ['it' => 'Sentieri per tutti', 'en' => 'Trails for everyone'], 'res' => 'trails-for-everyone', 'image_url' => ''];
const LOGO_URL = 'https://example.org/media/7/sentieri-per-tutti-card.png';
const OTHER_CARD = ['title' => ['it' => 'Mountain bike', 'en' => 'Mountain bike'], 'res' => 'mtb', 'image_url' => ''];

it('rinomina la card vecchia e aggiunge accanto quella nuova', function () {
    expect(InclusivityHomeCards::apply(homeWithActivityCards([ACCESSIBLE_CARD, OTHER_CARD])))
        ->toBe(homeWithActivityCards([RENAMED_CARD, FOR_EVERYONE_CARD, OTHER_CARD]));
});

it('riconosce il titolo vecchio anche scritto come stringa', function () {
    expect(InclusivityHomeCards::apply(homeWithActivityCards([[...ACCESSIBLE_CARD, 'title' => 'Sentieri per tutti']])))
        ->toBe(homeWithActivityCards([RENAMED_CARD, FOR_EVERYONE_CARD]));
});

it('applicata due volte dà lo stesso risultato', function () {
    $once = InclusivityHomeCards::apply(homeWithActivityCards([ACCESSIBLE_CARD, OTHER_CARD]));

    expect(InclusivityHomeCards::apply($once))->toBe($once);
});

it('non tocca un titolo già cambiato dalla redazione', function () {
    $edited = [...ACCESSIBLE_CARD, 'title' => ['it' => 'Per tutti noi', 'en' => 'For us all']];

    expect(InclusivityHomeCards::apply(homeWithActivityCards([$edited])))
        ->toBe(homeWithActivityCards([$edited, FOR_EVERYONE_CARD]));
});

it('non sposta e non raddoppia la card nuova messa altrove', function () {
    expect(InclusivityHomeCards::apply(homeWithActivityCards([FOR_EVERYONE_CARD, OTHER_CARD, RENAMED_CARD])))
        ->toBe(homeWithActivityCards([FOR_EVERYONE_CARD, OTHER_CARD, RENAMED_CARD]));
});

it('non raddoppia la card nuova spostata in un altro carosello di attività', function () {
    $home = homeWithActivityCards([RENAMED_CARD]);
    $home['HOME'][] = ['box_type' => 'horizontal_scroll', 'item_type' => 'activities', 'items' => [FOR_EVERYONE_CARD]];

    expect(InclusivityHomeCards::apply($home))->toBe($home);
});

it("rinomina l'italiano e tiene l'inglese scelto dalla redazione", function () {
    $edited = [...ACCESSIBLE_CARD, 'title' => ['it' => 'Sentieri per tutti', 'en' => 'Trails for all of us', 'de' => 'Wege']];

    expect(InclusivityHomeCards::apply(homeWithActivityCards([$edited]))['HOME'][1]['items'][0]['title'])
        ->toBe(['it' => 'Sentieri accessibili', 'en' => 'Trails for all of us', 'de' => 'Wege']);
});

it('non aggiunge la card se manca quella di accessible-trails', function () {
    expect(InclusivityHomeCards::apply(homeWithActivityCards([OTHER_CARD])))->toBe(homeWithActivityCards([OTHER_CARD]));
});

it('lascia identica una home senza box delle attività', function (array $home) {
    expect(InclusivityHomeCards::apply($home))->toBe($home);
})->with([
    'solo titoli' => [['HOME' => [['box_type' => 'title', 'title' => 'Aree']]]],
    'vuota' => [['HOME' => []]],
    'senza HOME' => [[]],
    'box senza items' => [['HOME' => [['box_type' => 'horizontal_scroll', 'item_type' => 'activities']]]],
]);

it('sposta il logo «per tutti» sulla card nuova e lascia all\'altra la foto della sua attività', function () {
    expect(InclusivityHomeCards::apply(homeWithActivityCards([[...ACCESSIBLE_CARD, 'image_url' => LOGO_URL]]), ['accessible-trails']))
        ->toBe(homeWithActivityCards([[...RENAMED_CARD, 'image_url' => ''], [...FOR_EVERYONE_CARD, 'image_url' => LOGO_URL]]));
});

it('sposta il logo anche se la card nuova c\'era già senza immagine, in un altro carosello', function () {
    $home = homeWithActivityCards([[...RENAMED_CARD, 'image_url' => LOGO_URL]]);
    $home['HOME'][] = ['box_type' => 'horizontal_scroll', 'item_type' => 'activities', 'items' => [FOR_EVERYONE_CARD]];

    $result = InclusivityHomeCards::apply($home, ['accessible-trails']);

    expect($result['HOME'][1]['items'][0]['image_url'])->toBe('')
        ->and($result['HOME'][3]['items'][0]['image_url'])->toBe(LOGO_URL)
        ->and(InclusivityHomeCards::apply($result, ['accessible-trails']))->toBe($result);
});

it('tiene il logo su tutte e due se «Sentieri accessibili» non ha una foto sua', function () {
    expect(InclusivityHomeCards::apply(homeWithActivityCards([[...ACCESSIBLE_CARD, 'image_url' => LOGO_URL]])))
        ->toBe(homeWithActivityCards([[...RENAMED_CARD, 'image_url' => LOGO_URL], [...FOR_EVERYONE_CARD, 'image_url' => LOGO_URL]]));
});

it('non tocca le immagini scelte dalla redazione', function (array $newCard, array $withImage) {
    $home = homeWithActivityCards([[...RENAMED_CARD, 'image_url' => LOGO_URL], $newCard]);

    expect(InclusivityHomeCards::apply($home, $withImage))->toBe($home);
})->with([
    'sulla card' => [[...FOR_EVERYONE_CARD, 'image_url' => 'https://example.org/scelta.jpg'], ['accessible-trails']],
    "sull'attività" => [FOR_EVERYONE_CARD, ['accessible-trails', 'trails-for-everyone']],
]);
