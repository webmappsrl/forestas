<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Import\SardegnaSentieriImportService;
use App\Services\Import\SardegnaSentieriMediaSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Services\StorageService;

/**
 * Il comando che recupera lo spazio gia' perso: toglie dal bucket le cartelle
 * dei media che a database non esistono piu' (oc:9093).
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Editor', 'guard_name' => 'web']);
    $user = User::firstOrCreate(['email' => 'forestas@webmapp.it'], ['name' => 'Sardegna Sentieri', 'password' => bcrypt('secret')]);
    $user->assignRole('Editor');
    App::withoutEvents(fn () => App::query()->create([
        'id' => SardegnaSentieriImportService::IMPORT_APP_ID, 'name' => 'Sardegna Sentieri',
        'sku' => 'it.webmapp.sardegnasentieri', 'customer_name' => 'forestas', 'user_id' => $user->id,
    ]));
    Storage::fake(config('wm-media-library.disk_name'));
    Queue::fake();
});

function mediaPrefix(): string
{
    return trim(StorageService::make()->getShardBasePath(SardegnaSentieriImportService::IMPORT_APP_ID), '/').'/media';
}

function aLiveMedia(): Media
{
    $track = EcTrack::factory()->createQuietly(['app_id' => SardegnaSentieriImportService::IMPORT_APP_ID]);

    return $track->addMediaFromString('x')->usingFileName('viva.jpg')->toMediaCollection('default');
}

function anOrphanDirectory(int $id): string
{
    $directory = mediaPrefix().'/'.$id;
    Storage::disk(config('wm-media-library.disk_name'))->put($directory.'/orfana.jpg', 'x');

    return $directory;
}

/**
 * Un media vero di cui resta solo la cartella: la riga sparisce con una
 * delete diretta, che e' il difetto da cui nasce tutto — i file restano.
 */
function anOrphanedMediaDirectory(): string
{
    $media = aLiveMedia();
    $directory = mediaPrefix().'/'.$media->id;
    DB::table('media')->where('id', $media->id)->delete();

    return $directory;
}

it('cancella solo le cartelle senza riga a database', function () {
    $orphan = anOrphanedMediaDirectory();
    $live = aLiveMedia();

    $this->artisan('sardegnasentieri:clean-orphan-media', ['--force' => true])
        ->assertExitCode(0);

    $disk = Storage::disk(config('wm-media-library.disk_name'));

    expect($disk->allFiles($orphan))->toBeEmpty()
        ->and($disk->allFiles(mediaPrefix().'/'.$live->id))->not->toBeEmpty();
});

it('non tocca le cartelle con un id piu alto di quelli a database', function () {
    // Un media creato da un import in corso, dopo la lettura degli id.
    $live = aLiveMedia();
    $recent = anOrphanDirectory($live->id + 10);

    $this->artisan('sardegnasentieri:clean-orphan-media', ['--force' => true])->assertExitCode(0);

    expect(Storage::disk(config('wm-media-library.disk_name'))->allFiles($recent))->not->toBeEmpty();
});

it('non cancella la cartella di un media staccato', function () {
    $live = aLiveMedia();
    $live->updateQuietly(['model_id' => SardegnaSentieriMediaSyncService::DETACHED_MODEL_ID]);

    $this->artisan('sardegnasentieri:clean-orphan-media', ['--force' => true])->assertExitCode(0);

    expect(Storage::disk(config('wm-media-library.disk_name'))->allFiles(mediaPrefix().'/'.$live->id))
        ->not->toBeEmpty();
});

it('con dry-run non cancella niente', function () {
    $orphan = anOrphanedMediaDirectory();
    aLiveMedia();

    $this->artisan('sardegnasentieri:clean-orphan-media', ['--dry-run' => true])->assertExitCode(0);

    expect(Storage::disk(config('wm-media-library.disk_name'))->allFiles($orphan))->not->toBeEmpty();
});

it('si ferma quando la tabella media e vuota', function () {
    $orphan = anOrphanDirectory(99);

    $this->artisan('sardegnasentieri:clean-orphan-media', ['--force' => true])->assertExitCode(1);

    expect(Storage::disk(config('wm-media-library.disk_name'))->allFiles($orphan))->not->toBeEmpty();
});

it('si ferma quando nessun media vivo ha la sua cartella sul bucket', function () {
    // Media a database, bucket di un altro ambiente: solo cartelle di id che
    // qui non esistono.
    $live = aLiveMedia();
    Storage::disk(config('wm-media-library.disk_name'))->deleteDirectory(mediaPrefix().'/'.$live->id);
    $foreign = anOrphanDirectory($live->id + 5);

    $this->artisan('sardegnasentieri:clean-orphan-media', ['--force' => true])->assertExitCode(1);

    expect(Storage::disk(config('wm-media-library.disk_name'))->allFiles($foreign))->not->toBeEmpty();
});
