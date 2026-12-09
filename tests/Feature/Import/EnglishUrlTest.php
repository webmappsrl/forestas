<?php

declare(strict_types=1);

use App\Dto\Api\ApiPoiResponse;
use App\Dto\Api\ApiTrackResponse;
use App\Dto\Import\ForestasPoiData;
use App\Dto\Import\ForestasTrackData;
use App\Services\Import\Source\DrupalRecordReader;
use App\Services\Import\Source\SardegnaSentieriDatabaseSource;

/**
 * L'indirizzo completo della pagina inglese di Drupal, `url_en`, accanto a `url` (oc:9105): serve
 * al sito per portare i vecchi link inglesi alla pagina nuova. C'è solo se il nodo ha un alias
 * inglese pubblicato e la traduzione inglese pubblicata.
 */

/**
 * Un POI (nid 10) nato in italiano, con le traduzioni e gli alias dati.
 *
 * @param  array<string, int>  $translations  lingua => status della traduzione
 * @param  list<array{id: int, alias: string, langcode: string, status: int}>  $aliases
 */
function englishUrlSource(array $translations, array $aliases, string $bundle = 'poi'): SardegnaSentieriDatabaseSource
{
    $titles = ['it' => 'Centro abitato di Tonara', 'en' => 'Tonara town center'];
    $records = [];
    foreach ($translations as $langcode => $status) {
        $records[$langcode] = ['title' => $titles[$langcode], 'status' => $status, 'created' => 1760000000, 'changed' => 1760000000];
    }

    $record = [
        'entity_type' => 'node',
        'id' => 10,
        'bundle' => $bundle,
        'langcode' => 'it',
        'translations' => $records,
        'fields' => [],
        'aliases' => $aliases,
    ];

    $reader = Mockery::mock(DrupalRecordReader::class);
    $reader->shouldReceive('node')->with(10)->andReturn($record);

    return new SardegnaSentieriDatabaseSource($reader);
}

/**
 * @param  array<string, int>  $translations
 * @param  list<array{id: int, alias: string, langcode: string, status: int}>  $aliases
 */
function englishUrlPoi(array $translations, array $aliases): ApiPoiResponse
{
    return englishUrlSource($translations, $aliases)->getPoiDetail(10);
}

it('pubblica l\'indirizzo inglese completo accanto a quello italiano', function () {
    $detail = englishUrlPoi(['it' => 1, 'en' => 1], [
        ['id' => 1, 'alias' => '/poi/centro-abitato-di-tonara', 'langcode' => 'it', 'status' => 1],
        ['id' => 2, 'alias' => '/poi/tonara-town-center', 'langcode' => 'en', 'status' => 1],
    ]);

    expect($detail->url)->toBe('https://www.sardegnasentieri.it/poi/centro-abitato-di-tonara')
        ->and($detail->url_en)->toBe('https://www.sardegnasentieri.it/en/poi/tonara-town-center');
});

it('pubblica l\'indirizzo inglese anche dei percorsi', function () {
    $detail = englishUrlSource(['it' => 1, 'en' => 1], [
        ['id' => 2, 'alias' => '/sentieri/monte-corrasi', 'langcode' => 'en', 'status' => 1],
    ], 'sentiero')->getTrackDetail(10);

    expect($detail->url_en)->toBe('https://www.sardegnasentieri.it/en/sentieri/monte-corrasi');
});

it('codifica l\'alias inglese come quello italiano', function () {
    $detail = englishUrlPoi(['it' => 1, 'en' => 1], [
        ['id' => 2, 'alias' => '/poi/san-nicolò', 'langcode' => 'en', 'status' => 1],
    ]);

    expect($detail->url_en)->toBe('https://www.sardegnasentieri.it/en/poi/san-nicol%C3%B2');
});

it('senza alias inglese pubblicato non c\'è url_en', function () {
    $detail = englishUrlPoi(['it' => 1, 'en' => 1], [
        ['id' => 1, 'alias' => '/poi/centro-abitato-di-tonara', 'langcode' => 'it', 'status' => 1],
        ['id' => 2, 'alias' => '/poi/tonara-town-center', 'langcode' => 'en', 'status' => 0],
    ]);

    expect($detail->url_en)->toBeNull();
});

it('con la traduzione inglese in bozza non c\'è url_en anche se l\'alias è pubblicato', function () {
    $detail = englishUrlPoi(['it' => 1, 'en' => 0], [
        ['id' => 2, 'alias' => '/poi/tonara-town-center', 'langcode' => 'en', 'status' => 1],
    ]);

    expect($detail->url_en)->toBeNull();
});

it('fra più alias inglesi vince il più recente', function () {
    $detail = englishUrlPoi(['it' => 1, 'en' => 1], [
        ['id' => 5, 'alias' => '/poi/tonara-town-centre', 'langcode' => 'en', 'status' => 1],
        ['id' => 2, 'alias' => '/poi/tonara-town-center', 'langcode' => 'en', 'status' => 1],
    ]);

    expect($detail->url_en)->toBe('https://www.sardegnasentieri.it/en/poi/tonara-town-centre');
});

it('salva url_en in properties.forestas di POI e percorsi', function () {
    $aliases = [['id' => 2, 'alias' => '/poi/tonara-town-center', 'langcode' => 'en', 'status' => 1]];
    $expected = 'https://www.sardegnasentieri.it/en/poi/tonara-town-center';

    $poi = ForestasPoiData::fromApiResponse(englishUrlPoi(['it' => 1, 'en' => 1], $aliases), 10)->toArray();
    $track = ForestasTrackData::fromApiResponse(10, englishUrlSource(['it' => 1, 'en' => 1], $aliases, 'sentiero')->getTrackDetail(10))->toArray();

    expect($poi['url_en'])->toBe($expected)
        ->and($track['url_en'])->toBe($expected);
});

// `pois.geojson` porta il `forestas` salvato così com'è: senza alias inglese la chiave non c'è,
// come vuole R2. L'import riscrive `forestas` per intero, quindi un alias sparito non resta.
it('senza alias inglese non salva la chiave url_en', function () {
    $poi = ForestasPoiData::fromApiResponse(englishUrlPoi(['it' => 1], []), 10)->toArray();
    $track = ForestasTrackData::fromApiResponse(10, englishUrlSource(['it' => 1], [], 'sentiero')->getTrackDetail(10))->toArray();

    expect($poi)->not->toHaveKey('url_en')
        ->and($track)->not->toHaveKey('url_en');
});

// I due DTO leggono url_en nello stesso modo: una stringa vuota è un alias che non c'è.
it('un url_en vuoto non diventa una chiave vuota né nei POI né nei percorsi', function () {
    $feature = ['type' => 'Feature', 'properties' => ['id' => '10', 'name' => ['it' => 'Prova'], 'url_en' => ''], 'geometry' => null];

    expect(ApiPoiResponse::fromJson($feature)->url_en)->toBeNull()
        ->and(ApiTrackResponse::fromJson($feature)->url_en)->toBeNull();
});
