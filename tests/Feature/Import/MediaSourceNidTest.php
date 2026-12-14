<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Models\Ente;
use App\Models\User;
use App\Services\Import\SardegnaSentieriMediaSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\Downloaders\Downloader;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcPoi;

uses(RefreshDatabase::class);

/**
 * Il nid del contenuto Drupal nei `custom_properties` del media: senza di esso
 * il reset notturno, che ricicla gli id delle tracce, lascia ogni foto sul
 * contenuto sbagliato (oc:9093).
 */
class SourceNidFileDownloader implements Downloader
{
    public function getTempFile(string $url): string
    {
        $file = tempnam(sys_get_temp_dir(), 'media-library');
        file_put_contents($file, 'x');

        return $file;
    }
}

/**
 * @return list<array{url: string, autore: string, credits: string, order: int}>
 */
function nidItems(string $url = 'https://example.test/foto.jpg'): array
{
    return [['url' => $url, 'autore' => '', 'credits' => '', 'order' => 0]];
}

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Editor', 'guard_name' => 'web']);
    $user = User::firstOrCreate(['email' => 'forestas@webmapp.it'], ['name' => 'Sardegna Sentieri', 'password' => bcrypt('secret')]);
    $user->assignRole('Editor');
    App::withoutEvents(fn () => App::query()->create([
        'id' => 1, 'name' => 'Sardegna Sentieri',
        'sku' => 'it.webmapp.sardegnasentieri', 'customer_name' => 'forestas', 'user_id' => $user->id,
    ]));
    Storage::fake(config('wm-media-library.disk_name'));
    config(['media-library.media_downloader' => SourceNidFileDownloader::class]);
    Queue::fake();
});

it('scrive il nid della traccia nei custom properties del media', function () {
    /** @var EcTrack $track */
    $track = EcTrack::factory()->createQuietly([
        'app_id' => 1,
        'properties' => ['sardegnasentieri_id' => '4321'],
    ]);

    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($track, nidItems());

    expect($track->refresh()->getMedia('default')[0]->custom_properties['sardegnasentieri_nid'])
        ->toBe('4321');
});

it('legge il nid del poi da out_source_feature_id', function () {
    // La factory dei POI sta nel package: in forestas non ce n'e' una propria.
    /** @var EcPoi $poi */
    $poi = EcPoi::factory()->createQuietly([
        'app_id' => 1,
        'properties' => ['out_source_feature_id' => '9876'],
    ]);

    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($poi, nidItems());

    expect($poi->refresh()->getMedia('default')[0]->custom_properties['sardegnasentieri_nid'])
        ->toBe('9876');
});

it('legge il nid dell ente dalla sua colonna', function () {
    /** @var Ente $ente */
    $ente = Ente::create(['sardegnasentieri_id' => '77', 'name' => ['it' => 'Ente'], 'properties' => []]);

    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($ente, nidItems());

    expect($ente->refresh()->getMedia('default')[0]->custom_properties['sardegnasentieri_nid'])
        ->toBe('77');
});

it('non scrive la chiave quando il contenuto non ha un nid', function () {
    /** @var EcTrack $track */
    $track = EcTrack::factory()->createQuietly(['app_id' => 1, 'properties' => []]);

    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($track, nidItems());

    expect($track->refresh()->getMedia('default')[0]->custom_properties)
        ->not->toHaveKey('sardegnasentieri_nid');
});

it('riempie il nid su un media gia presente senza riscaricarlo', function () {
    /** @var EcTrack $track */
    $track = EcTrack::factory()->createQuietly([
        'app_id' => 1,
        'properties' => ['sardegnasentieri_id' => '4321'],
    ]);
    $url = 'https://example.test/foto.jpg';

    // Il media come lo lasciavano gli import precedenti: con l'URL di origine,
    // senza il nid.
    $existing = $track->addMediaFromString('x')
        ->usingFileName('foto.jpg')
        ->withCustomProperties([
            'sardegnasentieri_import' => true,
            'sardegnasentieri_source_url' => $url,
        ])
        ->toMediaCollection('default');

    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($track->refresh(), nidItems($url));

    $media = $track->refresh()->getMedia('default');

    expect($media)->toHaveCount(1)
        ->and($media[0]->id)->toBe($existing->id)
        ->and($media[0]->custom_properties['sardegnasentieri_nid'])->toBe('4321');
});
