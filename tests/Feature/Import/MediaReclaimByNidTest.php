<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Import\SardegnaSentieriMediaSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\Downloaders\Downloader;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack;

uses(RefreshDatabase::class);

/**
 * Il sync cerca i media dal nid e non dall'id del contenuto, cosi' il reset
 * notturno non costringe piu' a riscaricare tutte le foto (oc:9093).
 */
class ReclaimFileDownloader implements Downloader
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
function reclaimItems(string ...$urls): array
{
    return array_values(array_map(
        fn (string $url, int $index) => ['url' => $url, 'autore' => '', 'credits' => '', 'order' => $index],
        $urls,
        array_keys($urls),
    ));
}

function trackWithNid(?string $nid): EcTrack
{
    return EcTrack::factory()->createQuietly([
        'app_id' => 1,
        'properties' => $nid === null ? [] : ['sardegnasentieri_id' => $nid],
    ]);
}

function importedMediaOn(EcTrack $track, string $url, ?string $nid): Media
{
    $props = ['sardegnasentieri_import' => true, 'sardegnasentieri_source_url' => $url];
    if ($nid !== null) {
        $props['sardegnasentieri_nid'] = $nid;
    }

    return $track->addMediaFromString('x')
        ->usingFileName(basename(parse_url($url, PHP_URL_PATH) ?: 'foto.jpg'))
        ->withCustomProperties($props)
        ->toMediaCollection('default');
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
    config(['media-library.media_downloader' => ReclaimFileDownloader::class]);
    Queue::fake();
});

it('riprende le foto staccate che portano il suo nid', function () {
    $url = 'https://example.test/a.jpg';
    $old = trackWithNid('4321');
    $media = importedMediaOn($old, $url, '4321');
    // Il reset: il contenuto sparisce e il media resta staccato.
    $media->updateQuietly(['model_id' => SardegnaSentieriMediaSyncService::DETACHED_MODEL_ID]);

    $reborn = trackWithNid('4321');
    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($reborn, reclaimItems($url));

    $reclaimed = $reborn->fresh()->getMedia('default');

    expect($reclaimed)->toHaveCount(1)
        // Stessa riga, quindi nessun download.
        ->and($reclaimed[0]->id)->toBe($media->id);
});

it('riprende le foto attaccate a un altro contenuto che portano il suo nid', function () {
    $url = 'https://example.test/a.jpg';
    $other = trackWithNid('9999');
    $media = importedMediaOn($other, $url, '4321');

    $mine = trackWithNid('4321');
    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($mine, reclaimItems($url));

    expect($mine->fresh()->getMedia('default')->pluck('id')->all())->toBe([$media->id])
        ->and($other->fresh()->getMedia('default'))->toHaveCount(0);
});

it('non tocca le foto che portano il nid di un altro contenuto', function () {
    $mine = trackWithNid('1111');
    // Media del contenuto 2222 finito qui per via di un id riciclato.
    $foreign = importedMediaOn($mine, 'https://example.test/altrui.jpg', '2222');

    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($mine, []);

    expect($foreign->fresh())->not->toBeNull();
});

it('toglie le foto che il manifest non ha piu, fra quelle del proprio nid', function () {
    $track = trackWithNid('4321');
    $kept = importedMediaOn($track, 'https://example.test/a.jpg', '4321');
    $dropped = importedMediaOn($track, 'https://example.test/b.jpg', '4321');

    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages(
        $track->fresh(),
        reclaimItems('https://example.test/a.jpg'),
    );

    expect($track->fresh()->getMedia('default')->pluck('id')->all())->toBe([$kept->id])
        ->and($dropped->fresh())->toBeNull();
});

it('senza nid si comporta come prima', function () {
    $track = trackWithNid(null);
    $dropped = importedMediaOn($track, 'https://example.test/vecchia.jpg', null);

    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($track->fresh(), []);

    expect($dropped->fresh())->toBeNull();
});
