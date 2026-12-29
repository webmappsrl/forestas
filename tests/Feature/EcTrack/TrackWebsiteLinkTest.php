<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Services\Import\SardegnaSentieriImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Jobs\Track\UpdateEcTrackAwsJob;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Services\StorageService;

/**
 * «Scheda completa» fra i «Link utili» della app (oc:9240): la voce di `related_url` che porta alla
 * pagina della traccia sul sito, calcolata quando il job scrive i file e mai salvata nel DB.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'filesystems.disks.s3.region' => 'eu-west-1',
        'filesystems.disks.wmfe.region' => 'eu-west-1',
        'cache.stores.redis.driver' => 'array',
        'database.redis.client' => 'predis',
        'wm-package.wmfe_track_versions' => 'legacy,v1',
        'forestas.website_url' => 'https://www.example.test',
    ]);
    Storage::fake('wmfe');
    Storage::fake('s3');

    App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
});

function websiteLinkTrack(mixed $relatedUrl = null): EcTrack
{
    $created = Wm\WmPackage\Models\EcTrack::factory()->createQuietly([
        'app_id' => SardegnaSentieriImportService::IMPORT_APP_ID,
        'osmid' => null,
        'properties' => $relatedUrl === null ? ['ref' => 'SS-1'] : ['ref' => 'SS-1', 'related_url' => $relatedUrl],
    ]);

    return EcTrack::findOrFail($created->id);
}

function websiteLinkUrl(EcTrack $track): string
{
    return "https://www.example.test/?wmwp_detail=track&wmwp_id={$track->id}";
}

/**
 * `related_url` com'è nel file scritto dal job, per versione.
 */
function publishedRelatedUrl(EcTrack $track, string $versionPrefix): ?array
{
    (new UpdateEcTrackAwsJob($track))->handle(new StorageService);

    $path = '/'.config('wm-package.shard_name')."/tracks/{$versionPrefix}{$track->id}.json";
    $contents = Storage::disk('wmfe')->get($path);
    expect($contents)->not->toBeNull("Manca il file $path");

    return json_decode((string) $contents, true)['properties']['related_url'] ?? null;
}

dataset('versioni del file', ['senza versione' => [''], 'v1' => ['v1/']]);

it('mette Scheda completa nel file', function (string $versionPrefix) {
    $track = websiteLinkTrack();

    expect(publishedRelatedUrl($track, $versionPrefix))->toBe(['Scheda completa' => websiteLinkUrl($track)]);
})->with('versioni del file');

it('la mette in cima e lascia gli altri link com\'erano', function (string $versionPrefix) {
    $track = websiteLinkTrack(['A' => 'https://a.it', 'B' => 'https://b.it']);

    expect(publishedRelatedUrl($track, $versionPrefix))->toBe([
        'Scheda completa' => websiteLinkUrl($track),
        'A' => 'https://a.it',
        'B' => 'https://b.it',
    ]);
})->with('versioni del file');

it('esce una volta sola, con l\'indirizzo calcolato, se la traccia ha già quella voce', function () {
    $track = websiteLinkTrack(['A' => 'https://a.it', 'Scheda completa' => 'https://vecchio.it']);

    expect(publishedRelatedUrl($track, 'v1/'))->toBe([
        'Scheda completa' => websiteLinkUrl($track),
        'A' => 'https://a.it',
    ]);
});

it('tiene gli indirizzi senza etichetta, con l\'indirizzo come testo', function (mixed $relatedUrl) {
    $track = websiteLinkTrack($relatedUrl);

    expect(publishedRelatedUrl($track, 'v1/'))->toBe([
        'Scheda completa' => websiteLinkUrl($track),
        'https://a.it' => 'https://a.it',
    ]);
})->with([
    'lista' => [['https://a.it']],
    'lista con un testo vuoto' => [['', 'https://a.it', ' ']],
    'stringa' => ['https://a.it'],
]);

it('non rinumera un\'etichetta di sole cifre', function () {
    $track = websiteLinkTrack(['2024' => 'https://a.it']);

    expect(publishedRelatedUrl($track, 'v1/'))->toBe([
        'Scheda completa' => websiteLinkUrl($track),
        2024 => 'https://a.it',
    ]);
});

it('senza sito configurato lascia related_url com\'era', function (?array $relatedUrl) {
    config(['forestas.website_url' => null]);

    expect(publishedRelatedUrl(websiteLinkTrack($relatedUrl), 'v1/'))->toBe($relatedUrl);
})->with([
    'con un link' => [['A' => 'https://a.it']],
    'senza link' => [null],
]);

it('non scrive la voce nel DB', function () {
    $track = websiteLinkTrack(['A' => 'https://a.it']);

    publishedRelatedUrl($track, 'v1/');

    expect($track->fresh()->properties['related_url'])->toBe(['A' => 'https://a.it']);
});
