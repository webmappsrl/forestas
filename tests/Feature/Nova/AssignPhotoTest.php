<?php

declare(strict_types=1);

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\Media;

/**
 * «Assegna a…» dalla pagina «Media» dei contenuti di Nova (oc:9234): copia la foto su un altro contenuto.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(photoLibraryEditor());
    $this->track = proximityTrack('9.0 40.5 0, 9.1 40.5 0');
    $this->poi = proximityPoi('9.05 40.499');

    $this->assign = fn (Media $photo, $content, string $type) => $this->postJson(
        '/nova-api/ec-media/action?action=assign-photo',
        ['resources' => [$photo->id], 'content_type' => $type, 'content_id' => $type.':'.$content->id],
    );
});

it('copia la foto con didascalia, autore e crediti, senza le chiavi dell\'import', function () {
    $properties = [
        'caption' => ['it' => 'La spiaggia', 'en' => 'The beach'],
        'author' => 'Autore della foto',
        'credits' => 'Archivio',
        'sardegnasentieri_import' => true,
        'sardegnasentieri_nid' => 123,
    ];
    $photo = addPhotoTo($this->track, 'cala-luna.png', $properties);

    ($this->assign)($photo, $this->poi, 'App\Models\EcPoi')->assertOk()->assertJsonPath('message', 'Photo assigned.');

    $copy = $this->poi->fresh()->getMedia()->sole();
    expect($copy->id)->not->toBe($photo->id)
        ->and($copy->file_name)->toBe('cala-luna.png')
        ->and($copy->name)->toBe('cala-luna')
        ->and(collect($copy->custom_properties)->only(array_keys($properties))->all())->toEqual([
            'caption' => ['it' => 'La spiaggia', 'en' => 'The beach'],
            'author' => 'Autore della foto',
            'credits' => 'Archivio',
        ])
        ->and($copy->getPathRelativeToRoot())->not->toBe($photo->getPathRelativeToRoot())
        ->and(Storage::disk($copy->disk)->exists($copy->getPathRelativeToRoot()))->toBeTrue()
        ->and($photo->fresh()->model_id)->toBe($this->track->id)
        ->and($photo->fresh()->getCustomProperty('sardegnasentieri_nid'))->toBe(123);
});

it('la copia va in fondo e la copertina del contenuto resta', function () {
    $cover = addPhotoTo($this->track, 'copertina-traccia.png', order: 0);
    addPhotoTo($this->poi, 'copertina-poi.png', order: 5);

    ($this->assign)($cover, $this->poi, 'App\Models\EcPoi')->assertOk();

    expect($this->poi->fresh()->getMedia()->pluck('file_name')->all())->toBe(['copertina-poi.png', 'copertina-traccia.png']);
});

it('non crea un doppione', function () {
    $photo = addPhotoTo($this->track, 'cala-luna.png');

    ($this->assign)($photo, $this->poi, 'App\Models\EcPoi')->assertOk();
    ($this->assign)($photo, $this->poi, 'App\Models\EcPoi')->assertJsonPath('danger', 'This content already has the same photo.');
    // Il contenuto della foto stessa.
    ($this->assign)($photo, $this->track, 'App\Models\EcTrack')->assertJsonPath('danger', 'This content already has the same photo.');

    expect(Media::query()->count())->toBe(2);
});

it("l'Editor non assegna a un'altra app", function () {
    $otherApp = App::factory()->createQuietly(['id' => 9234]);
    $otherTrack = proximityTrack('9.0 40.5 0, 9.1 40.5 0', ['app_id' => $otherApp->id]);
    $photo = addPhotoTo($this->track);

    ($this->assign)($photo, $otherTrack, 'App\Models\EcTrack')->assertJsonPath('danger', 'You cannot change the photos of this content.');

    expect(Media::query()->count())->toBe(1);
});

it('un media fuori elenco non si assegna', function () {
    $document = $this->track->addMediaFromString('%PDF-1.4')->usingFileName('scheda.pdf')->toMediaCollection('attachments');

    ($this->assign)($document, $this->poi, 'App\Models\EcPoi');

    expect(Media::query()->count())->toBe(1);
});

it('pubblica il contenuto di arrivo', function () {
    $photo = addPhotoTo($this->poi, 'cala-luna.png');
    addPhotoTo($this->track, 'copertina.png');
    Cache::forgetDriver('redis');
    Bus::fake([UniqueUpdateEcTrackAwsJob::class]);

    ($this->assign)($photo, $this->track, 'App\Models\EcTrack')->assertOk();

    Bus::assertDispatched(UniqueUpdateEcTrackAwsJob::class);
});

it('non assegna una foto senza file', function () {
    $photo = addPhotoTo($this->track);
    Storage::disk($photo->disk)->delete($photo->getPathRelativeToRoot());

    ($this->assign)($photo, $this->poi, 'App\Models\EcPoi')->assertJsonPath('danger', 'The file of this photo cannot be read: it was not assigned.');

    expect(Media::query()->count())->toBe(1);
});

it('dice che la foto è troppo grande per essere copiata', function () {
    $photo = addPhotoTo($this->track);
    config(['media-library.max_file_size' => 10]);

    ($this->assign)($photo, $this->poi, 'App\Models\EcPoi')->assertJsonPath('danger', 'This photo is too large to be copied.');

    expect(Media::query()->count())->toBe(1);
});
