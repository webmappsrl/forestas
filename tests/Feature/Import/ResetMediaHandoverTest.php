<?php

declare(strict_types=1);

use App\Console\Commands\ImportSardegnaSentieriCommand;
use App\Models\Ente;
use App\Models\User;
use App\Services\Import\SardegnaSentieriImportService;
use App\Services\Import\SardegnaSentieriMediaSyncService;
use App\Services\Import\Source\SardegnaSentieriSource;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\TrailRegistry\Models\TrailApplication;

/**
 * Prima del troncamento il reset consegna i media: cancella quelli dei
 * contenuti che la fonte non ha piu', stacca gli altri (oc:9093).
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

/**
 * Invoca la sola consegna dei media, senza il troncamento che le sta dietro.
 */
function handOverMedia(): bool
{
    $command = app(ImportSardegnaSentieriCommand::class);
    $command->setLaravel(app());
    $command->setOutput(new OutputStyle(new ArrayInput([]), new NullOutput));

    $method = new ReflectionMethod(ImportSardegnaSentieriCommand::class, 'handOverImportedMedia');

    return $method->invoke($command, app(SardegnaSentieriSource::class), 'test');
}

function mediaWithNid(?string $nid, string $file = 'foto.jpg'): Media
{
    $track = EcTrack::factory()->createQuietly(['app_id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
    $props = [
        'sardegnasentieri_import' => true,
        'sardegnasentieri_source_url' => "https://example.test/{$file}",
    ];
    if ($nid !== null) {
        $props['sardegnasentieri_nid'] = $nid;
    }

    $media = $track->addMediaFromString('x')
        ->usingFileName($file)
        ->withCustomProperties($props)
        ->toMediaCollection('default');

    // La factory istanzia il modello del package, l'import quello dello
    // shard: in produzione il morph e' sempre `App\Models\EcTrack`, ed e'
    // su quello che il reset filtra.
    $media->updateQuietly(['model_type' => \App\Models\EcTrack::class]);

    return $media->fresh();
}

it('cancella i media il cui nid la fonte non ha piu', function () {
    fakeSardegnaSentieriSource(tracks: ['4321' => '2026-12-14 10:00:00']);

    // Cinque media buoni e uno solo da cancellare: sotto la soglia del 20%,
    // oltre la quale la guardia fermerebbe tutto.
    $kept = mediaWithNid('4321', 'a.jpg');
    collect(range(1, 4))->each(fn (int $i) => mediaWithNid('4321', "altra{$i}.jpg"));
    $gone = mediaWithNid('7777', 'b.jpg');

    expect(handOverMedia())->toBeTrue()
        ->and($gone->fresh())->toBeNull()
        ->and($kept->fresh())->not->toBeNull();
});

it('cancella anche i media staccati il cui nid la fonte non ha piu', function () {
    fakeSardegnaSentieriSource(tracks: ['4321' => '2026-12-14 10:00:00']);

    collect(range(1, 5))->each(fn (int $i) => mediaWithNid('4321', "ok{$i}.jpg"));
    $gone = mediaWithNid('7777', 'b.jpg');
    $gone->updateQuietly(['model_id' => SardegnaSentieriMediaSyncService::DETACHED_MODEL_ID]);

    expect(handOverMedia())->toBeTrue()
        ->and($gone->fresh())->toBeNull();
});

it('stacca i media che restano', function () {
    fakeSardegnaSentieriSource(tracks: ['4321' => '2026-12-14 10:00:00']);

    $media = mediaWithNid('4321');
    // La relazione morph e' tipizzata Model: l'annotazione dice a PHPStan che
    // qui e' una traccia, quindi che ha i media. App\Models\EcTrack estende
    // quella del package, percio' vale per entrambe.
    /** @var EcTrack $track */
    $track = $media->model;

    expect(handOverMedia())->toBeTrue()
        ->and($media->fresh()->model_id)->toBe(SardegnaSentieriMediaSyncService::DETACHED_MODEL_ID)
        ->and($track->refresh()->getMedia('default'))->toHaveCount(0);
});

it('non tocca i media senza nid', function () {
    fakeSardegnaSentieriSource(tracks: ['4321' => '2026-12-14 10:00:00']);

    $withNid = mediaWithNid('4321', 'a.jpg');
    $withoutNid = mediaWithNid(null, 'b.jpg');
    $ownerId = $withoutNid->model_id;

    expect(handOverMedia())->toBeTrue()
        ->and($withoutNid->fresh())->not->toBeNull()
        ->and($withoutNid->fresh()->model_id)->toBe($ownerId)
        ->and($withNid->fresh()->model_id)->toBe(SardegnaSentieriMediaSyncService::DETACHED_MODEL_ID);
});

it('non fa niente quando nessun media porta ancora il nid', function () {
    // Fonte muta, ma nessun media con il nid: non c'e' niente da proteggere e
    // il reset prosegue. E' il primo giro dopo il rilascio.
    fakeSardegnaSentieriSource();

    $media = mediaWithNid(null);
    $ownerId = $media->model_id;

    expect(handOverMedia())->toBeTrue()
        ->and($media->fresh()->model_id)->toBe($ownerId);
});

it('si ferma senza cancellare se la fonte non elenca nulla', function () {
    fakeSardegnaSentieriSource();

    $media = mediaWithNid('4321');
    $ownerId = $media->model_id;

    expect(handOverMedia())->toBeFalse()
        ->and($media->fresh())->not->toBeNull()
        ->and($media->fresh()->model_id)->toBe($ownerId);
});

it('si ferma se dovrebbe cancellare piu di un quinto dei media importati', function () {
    fakeSardegnaSentieriSource(tracks: ['4321' => '2026-12-14 10:00:00']);

    $survivors = collect(range(1, 4))->map(fn (int $i) => mediaWithNid('4321', "ok{$i}.jpg"));
    $doomed = mediaWithNid('7777', 'via.jpg');

    // Uno su cinque e' il 20%: la soglia e' superata solo oltre, quindi ne
    // serve un secondo perche' la guardia scatti.
    $second = mediaWithNid('8888', 'via2.jpg');

    expect(handOverMedia())->toBeFalse()
        ->and($doomed->fresh())->not->toBeNull()
        ->and($second->fresh())->not->toBeNull()
        ->and($survivors->first()->fresh()->model_id)->not->toBe(SardegnaSentieriMediaSyncService::DETACHED_MODEL_ID);
});

/**
 * Invoca la sola cancellazione degli allegati delle istanze, senza il
 * troncamento che le sta dietro.
 */
function deleteApplicationMedia(): int
{
    $command = app(ImportSardegnaSentieriCommand::class);
    $command->setLaravel(app());
    $command->setOutput(new OutputStyle(new ArrayInput([]), new NullOutput));

    $method = new ReflectionMethod(ImportSardegnaSentieriCommand::class, 'deleteTrailApplicationMedia');

    return $method->invoke($command, 'test');
}

it('cancella gli allegati delle istanze, che il troncamento lascerebbe senza padrone', function () {
    $track = EcTrack::factory()->createQuietly(['app_id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
    $attachment = $track->addMediaFromString('x')->usingFileName('istanza.pdf')->toMediaCollection('default');
    $attachment->updateQuietly([
        'model_type' => TrailApplication::class,
        'model_id' => 7,
    ]);
    $path = $attachment->fresh()->getPathRelativeToRoot();
    $disk = Storage::disk(config('wm-media-library.disk_name'));
    expect($disk->exists($path))->toBeTrue();

    expect(deleteApplicationMedia())->toBe(1)
        ->and(Media::query()->find($attachment->id))->toBeNull()
        ->and($disk->exists($path))->toBeFalse();
});

it('non tocca i media degli altri modelli', function () {
    $own = mediaWithNid('4321', 'sentiero.jpg');

    expect(deleteApplicationMedia())->toBe(0)
        ->and($own->fresh())->not->toBeNull();
});

it('non stacca i loghi degli enti, che il troncamento non tocca', function () {
    fakeSardegnaSentieriSource(tracks: ['4321' => '2026-12-14 10:00:00']);

    collect(range(1, 5))->each(fn (int $i) => mediaWithNid('4321', "traccia{$i}.jpg"));
    $logo = mediaWithNid('4321', 'logo.png');
    $logo->updateQuietly(['model_type' => Ente::class, 'model_id' => 3]);

    expect(handOverMedia())->toBeTrue()
        ->and((int) $logo->fresh()->model_id)->toBe(3);
});

it('cancella i media senza nid il cui contenuto non esiste piu', function () {
    fakeSardegnaSentieriSource(tracks: ['4321' => '2026-12-14 10:00:00']);

    collect(range(1, 5))->each(fn (int $i) => mediaWithNid('4321', "buona{$i}.jpg"));
    $orphan = mediaWithNid(null, 'residuo.jpg');
    $orphan->updateQuietly(['model_id' => 999999]);

    expect(handOverMedia())->toBeTrue()
        ->and(Media::query()->find($orphan->id))->toBeNull();
});

it('non cancella i media senza nid ancora attaccati al loro contenuto', function () {
    fakeSardegnaSentieriSource(tracks: ['4321' => '2026-12-14 10:00:00']);

    collect(range(1, 5))->each(fn (int $i) => mediaWithNid('4321', "buona{$i}.jpg"));
    $senzaNid = mediaWithNid(null, 'vecchia.jpg');

    expect(handOverMedia())->toBeTrue()
        ->and($senzaNid->fresh())->not->toBeNull()
        ->and((int) $senzaNid->fresh()->model_id)->not->toBe(0);
});
