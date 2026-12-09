<?php

declare(strict_types=1);

use App\Dto\Api\ApiPoiResponse;
use App\Dto\Api\ApiTrackResponse;
use App\Services\Import\Source\DrupalRecordReader;
use App\Services\Import\Source\SardegnaSentieriDatabaseSource;

/**
 * Nomi e testi per lingua letti dalla copia Drupal (oc:9105): un nodo nato in inglese che ha la
 * traduzione italiana porta in `it` l'italiano, e i nomi arrivano senza spazi né tabulazioni ai
 * lati, in ogni lingua.
 */

/**
 * La sorgente con un solo nodo finto (nid 10), tutte le traduzioni pubblicate.
 *
 * @param  array<string, string>  $titles  lingua => titolo
 * @param  array<string, string>  $bodies  lingua => testo
 */
function namesSource(string $bundle, string $original, array $titles, array $bodies = []): SardegnaSentieriDatabaseSource
{
    $translations = [];
    foreach ($titles as $langcode => $title) {
        $translations[$langcode] = ['title' => $title, 'status' => 1, 'created' => 1760000000, 'changed' => 1760000000];
    }

    $body = [];
    foreach ($bodies as $langcode => $value) {
        $body[$langcode] = [['value' => $value, 'summary' => '']];
    }

    $record = [
        'entity_type' => 'node',
        'id' => 10,
        'bundle' => $bundle,
        'langcode' => $original,
        'translations' => $translations,
        'fields' => $body === [] ? [] : ['body' => $body],
        'aliases' => [],
    ];

    $reader = Mockery::mock(DrupalRecordReader::class);
    $reader->shouldReceive('node')->with(10)->andReturn($record);

    return new SardegnaSentieriDatabaseSource($reader);
}

/**
 * @param  array<string, string>  $titles
 * @param  array<string, string>  $bodies
 */
function namesPoi(string $original, array $titles, array $bodies = []): ApiPoiResponse
{
    return namesSource('poi', $original, $titles, $bodies)->getPoiDetail(10);
}

/**
 * @param  array<string, string>  $titles
 */
function namesTrack(string $original, array $titles): ApiTrackResponse
{
    return namesSource('sentiero', $original, $titles)->getTrackDetail(10);
}

/**
 * @return array<string, mixed>
 */
function namesEnte(string $title): array
{
    return namesSource('ente_istituzione_societa', 'it', ['it' => $title])->getNodeDetail(10);
}

it('un nodo nato in inglese con la traduzione italiana prende il nome italiano', function () {
    // POI 327 sulla copia di UAT: originale inglese, traduzione italiana pubblicata.
    $detail = namesPoi(original: 'en', titles: [
        'en' => 'Tonara town center, GAL BMG itinerary starting point',
        'it' => 'Centro abitato di Tonara, partenza itinerario GAL BMG',
    ], bodies: ['en' => '<p>English</p>', 'it' => '<p>Italiano</p>']);

    expect($detail->name)->toBe([
        'it' => 'Centro abitato di Tonara, partenza itinerario GAL BMG',
        'en' => 'Tonara town center, GAL BMG itinerary starting point',
    ])->and($detail->description)->toBe(['it' => '<p>Italiano</p>', 'en' => '<p>English</p>']);
});

it('toglie spazi e tabulazioni ai lati del nome in ogni lingua', function () {
    $detail = namesTrack(original: 'it', titles: [
        'it' => "\tCMSB - TAPPA 04 – DA BUGGERRU A PORTIXEDDU ",
        'en' => ' CMSB - STAGE 04 ',
    ]);

    expect($detail->name)->toBe([
        'it' => 'CMSB - TAPPA 04 – DA BUGGERRU A PORTIXEDDU',
        'en' => 'CMSB - STAGE 04',
    ]);
});

it('una lingua con il titolo fatto solo di spazi sparisce dal nome', function () {
    $detail = namesTrack(original: 'it', titles: ['it' => 'Sentiero', 'en' => " \t "]);

    expect($detail->name)->toBe(['it' => 'Sentiero']);
});

it('toglie lo spazio alla fine del nome di un ente', function () {
    // Ente 18 sul dev.
    $node = namesEnte('Complesso Forestale Parchi, Ente foreste della Sardegna, Servizio Territoriale di Sassari ');

    expect($node['title'][0]['value'])
        ->toBe('Complesso Forestale Parchi, Ente foreste della Sardegna, Servizio Territoriale di Sassari');
});
