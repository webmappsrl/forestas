<?php

declare(strict_types=1);

use App\Services\Import\TaxonomyImageImporter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyTerm;

beforeEach(function () {
    config(['cache.stores.redis.driver' => 'array']);
    Storage::fake('wmfe');
    Bus::fake();
    // MediaObserver assegna al media di un model senza app_id la prima App esistente, e gli dà
    // una geometria di ripiego: entrambe le colonne sono NOT NULL.
    App::factory()->createQuietly();
});

function importerTerm(string $identifier, ?int $drupalTid): TaxonomyTerm
{
    return TaxonomyTerm::create([
        'identifier' => $identifier,
        'name' => ['it' => 'Prova'],
        'properties' => $drupalTid === null ? [] : ['source' => ['drupal_tid' => $drupalTid]],
    ]);
}

/** Una riga di `SardegnaSentieriSource::getTaxonomy()`. */
function importerRow(?string $geohub, string $name, ?string $imageUrl): array
{
    return array_filter([
        'geohub_identifier' => $geohub,
        'name' => ['it' => $name],
        'image_url' => $imageUrl,
    ], fn ($v) => $v !== null);
}

/** Un media già caricato da un giro precedente, riconoscibile dal suo url di provenienza. */
function importerExistingMedia(object $model, string $sourceUrl): void
{
    $media = $model->addMedia(UploadedFile::fake()->image('presa.jpg', 400, 200))
        ->toMediaCollection(TaxonomyImageImporter::COLLECTION);

    $media->forceFill(['custom_properties' => [
        TaxonomyImageImporter::SOURCE_URL_PROPERTY => $sourceUrl,
    ]])->saveQuietly();
}

it('pairs each drupal image with the term that declares its tid', function () {
    $term = importerTerm('itinerary-type-probe-'.uniqid(), 999001);

    $pending = (new TaxonomyImageImporter)->pending([
        '999001' => importerRow(null, 'Prova', 'https://example.test/foto.jpg'),
    ]);

    expect($pending)->toHaveCount(1)
        ->and($pending[0]['term']->id)->toBe($term->id)
        ->and($pending[0]['url'])->toBe('https://example.test/foto.jpg');
});

it('skips a tid that no term declares, and a row without image', function () {
    importerTerm('itinerary-type-probe-'.uniqid(), 999010);

    $pending = (new TaxonomyImageImporter)->pending([
        '999003' => importerRow(null, 'Nessun termine', 'https://example.test/x.jpg'),
        '999010' => importerRow(null, 'Senza immagine', null),
    ]);

    expect($pending)->toBe([]);
});

it('skips a term that already has the image of that url', function () {
    $term = importerTerm('itinerary-type-probe-'.uniqid(), 999004);
    $url = 'https://example.test/gia-presa.jpg';
    importerExistingMedia($term, $url);

    expect((new TaxonomyImageImporter)->pending(['999004' => importerRow(null, 'Prova', $url)]))->toBe([]);
});

it('does not skip a term whose image comes from another url', function () {
    $term = importerTerm('itinerary-type-probe-'.uniqid(), 999005);
    importerExistingMedia($term, 'https://example.test/altra.jpg');

    $pending = (new TaxonomyImageImporter)->pending([
        '999005' => importerRow(null, 'Prova', 'https://example.test/nuova.jpg'),
    ]);

    expect($pending)->toHaveCount(1);
});

it('gives an activity the image of the drupal term whose name matches its identifier', function () {
    TaxonomyActivity::create(['identifier' => 'hiking', 'name' => ['it' => 'Escursionismo']]);

    $pending = (new TaxonomyImageImporter)->pendingActivities([
        '4825' => importerRow('hiking', 'Alte vie', 'https://example.test/alte-vie.png'),
        '4833' => importerRow('hiking', 'Hiking', 'https://example.test/hiking.png'),
    ]);

    expect($pending)->toHaveCount(1)
        ->and($pending[0]['url'])->toBe('https://example.test/hiking.png');
});

it('falls back to the first term by tid when no name matches the identifier', function () {
    TaxonomyActivity::create(['identifier' => 'horse', 'name' => ['it' => 'Equitazione']]);

    $pending = (new TaxonomyImageImporter)->pendingActivities([
        '4899' => importerRow('horse', 'A cavallo', 'https://example.test/cavallo.png'),
        '4830' => importerRow('horse', 'Turismo equestre', 'https://example.test/equestre.png'),
    ]);

    expect($pending)->toHaveCount(1)
        ->and($pending[0]['url'])->toBe('https://example.test/equestre.png');
});

it('ignores a drupal term without geohub identifier, and one with no activity of ours', function () {
    $pending = (new TaxonomyImageImporter)->pendingActivities([
        '4001' => importerRow(null, 'Senza geohub', 'https://example.test/a.png'),
        '4002' => importerRow('inesistente', 'Nessuna attività', 'https://example.test/b.png'),
    ]);

    expect($pending)->toBe([]);
});

it('skips an activity that already has the image of that url', function () {
    $activity = TaxonomyActivity::create(['identifier' => 'mtb', 'name' => ['it' => 'Mountain bike']]);
    $url = 'https://example.test/mtb.png';
    importerExistingMedia($activity, $url);

    expect((new TaxonomyImageImporter)->pendingActivities([
        '4828' => importerRow('mtb', 'Mountain Bike', $url),
    ]))->toBe([]);
});

it('imports on an activity too, not only on a term', function () {
    $type = (string) (new ReflectionMethod(TaxonomyImageImporter::class, 'import'))->getParameters()[0]->getType();

    expect($type)->toContain('TaxonomyActivity')
        ->and($type)->toContain('TaxonomyTerm');
});
