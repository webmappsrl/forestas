<?php

declare(strict_types=1);

use App\Models\EcPoi;
use App\Models\EcTrack;
use App\Models\Ente;
use App\Models\User;
use App\Services\Import\SardegnaSentieriImportService;
use App\Services\PhotoLibraryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\Media;
use Wm\WmPackage\Models\TaxonomyActivity;

/**
 * Le regole della pagina «Media» dei contenuti di Nova (oc:9234): quali foto entrano, qual è la copertina, dove c'è
 * la stessa foto e chi può toccare il contenuto.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->editor = photoLibraryEditor();
    $this->service = app(PhotoLibraryService::class);
    $this->track = proximityTrack('9.0 40.5 0, 9.1 40.5 0', ['app_id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
    $this->poi = proximityPoi('9.05 40.499', ['app_id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
    $this->layer = Layer::factory()->createQuietly(['app_id' => SardegnaSentieriImportService::IMPORT_APP_ID, 'properties' => []]);
    $this->ente = Ente::withoutEvents(fn () => Ente::create(['sardegnasentieri_id' => 'photo-library', 'name' => ['it' => 'Ente'], 'properties' => []]));

    $this->photoIds = fn (): array => $this->service->scopeToPhotos(Media::query())->orderBy('media.id')->pluck('media.id')->all();
});

it('elenca le foto di tracce, POI, enti e layer', function () {
    $photos = array_map(fn ($content) => addPhotoTo($content), [$this->track, $this->poi, $this->ente, $this->layer]);

    expect(($this->photoIds)())->toBe(array_map(fn (Media $photo) => $photo->id, $photos));
    foreach ($photos as $photo) {
        expect($this->service->isPhoto($photo->fresh()))->toBeTrue();
    }
});

it('lascia fuori documenti, loghi, icone e foto senza contenuto', function () {
    $document = $this->track->addMediaFromString('%PDF-1.4')->usingFileName('scheda.pdf')->toMediaCollection('attachments');
    $documentAmongPhotos = $this->track->addMediaFromString('%PDF-1.4')->usingFileName('scheda.pdf')->toMediaCollection('default');
    $logo = addPhotoTo($this->layer, collection: 'logo');
    $icon = addPhotoTo(App::query()->findOrFail(SardegnaSentieriImportService::IMPORT_APP_ID), collection: 'icon');
    $orphan = addPhotoTo($this->poi);
    DB::table('media')->where('id', $orphan->id)->update(['model_id' => 999999]);
    $activity = TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::create(['identifier' => 'photo-library', 'name' => ['it' => 'Attività']]));
    $ofActivity = addPhotoTo($activity);

    expect(($this->photoIds)())->toBe([]);
    foreach ([$document, $documentAmongPhotos, $logo, $icon, $orphan, $ofActivity] as $media) {
        expect($this->service->isPhoto(Media::query()->findOrFail($media->id)))->toBeFalse("{$media->file_name} di {$media->model_type}");
    }
});

it('la copertina è una sola anche a parità di posizione', function () {
    $cover = addPhotoTo($this->track, 'prima.png', order: 0);
    $second = addPhotoTo($this->track, 'seconda.png', order: 0);
    $coverOfPoi = addPhotoTo($this->poi, 'poi.png', order: 7);

    $covers = $this->service->scopeToPhotos(Media::query())->get()->mapWithKeys(fn (Media $photo) => [$photo->id => (bool) $photo->getAttribute('is_cover')]);

    expect($covers->sortKeys()->all())->toBe([$cover->id => true, $second->id => false, $coverOfPoi->id => true])
        // La stessa che app e sito prendono come prima.
        ->and($this->track->fresh()->getMedia()->first()->id)->toBe($cover->id);
});

it('trova la stessa foto sugli altri contenuti', function () {
    $photo = addPhotoTo($this->track, 'cala-luna.png');
    addPhotoTo($this->track, 'cala-luna.png');
    $copy = addPhotoTo($this->poi, 'cala-luna.png');
    addPhotoTo($this->ente, 'cala-luna.png', bytes: 'altra foto');
    addPhotoTo($this->layer, 'tiscali.png');

    expect($this->service->samePhotoElsewhere($photo->fresh())->pluck('id')->all())->toBe([$copy->id])
        ->and($this->service->contentHasPhoto($this->poi, $photo))->toBeTrue()
        ->and($this->service->contentHasPhoto($this->ente, $photo))->toBeFalse();
});

it('carica il contenuto dalla classe di forestas, quella con gli observer dello shard', function () {
    expect($this->service->contentOf(addPhotoTo($this->track)))->toBeInstanceOf(EcTrack::class)
        ->and($this->service->contentOf(addPhotoTo($this->poi)))->toBeInstanceOf(EcPoi::class)
        ->and($this->service->contentOf(addPhotoTo($this->ente)))->toBeInstanceOf(Ente::class)
        ->and($this->service->contentOf(addPhotoTo($this->layer)))->toBeInstanceOf(Layer::class);
});

it("l'Editor modifica solo i contenuti della sua app", function () {
    $otherApp = App::factory()->createQuietly(['id' => 9234]);
    $otherTrack = proximityTrack('9.0 40.5 0, 9.1 40.5 0', ['app_id' => $otherApp->id]);
    $admin = User::factory()->create();
    $admin->assignRole('Administrator');

    expect($this->service->canEditContent($this->editor, $this->track))->toBeTrue()
        ->and($this->service->canEditContent($this->editor, $this->layer))->toBeTrue()
        ->and($this->service->canEditContent($this->editor, $this->ente))->toBeTrue()
        ->and($this->service->canEditContent($this->editor, $otherTrack))->toBeFalse()
        ->and($this->service->canEditContent($admin, $this->track))->toBeTrue()
        ->and($this->service->canEditContent($admin, $otherTrack))->toBeTrue();
});

it('se una foto non si salva toglie anche i file di quelle già scritte', function () {
    $written = UploadedFile::fake()->image('uno.jpg');
    $missing = UploadedFile::fake()->image('due.jpg');
    unlink($missing->getPathname());

    expect(fn () => $this->service->addPhotos($this->editor, $this->track, [$written, $missing]))->toThrow(FileDoesNotExist::class)
        ->and(Media::query()->count())->toBe(0)
        ->and(Storage::disk((string) config('media-library.disk_name'))->allFiles())->toBe([]);
});
