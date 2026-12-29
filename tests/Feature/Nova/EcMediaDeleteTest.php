<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\Media;

/**
 * Cancellare una foto dalla pagina «Media» dei contenuti di Nova (oc:9234): una alla volta, senza toccare le copie, e
 * solo sui contenuti che si possono modificare.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->editor = photoLibraryEditor();
    $this->track = proximityTrack('9.0 40.5 0, 9.1 40.5 0');
    $this->poi = proximityPoi('9.05 40.499');
    $this->deletePhotos = fn (array|string $ids) => $this->deleteJson('/nova-api/ec-media?'.http_build_query(['resources' => $ids]));
});

it('cancella una foto con il suo file e lascia le copie', function () {
    $photo = addPhotoTo($this->track, 'cala-luna.png');
    $copy = addPhotoTo($this->poi, 'cala-luna.png');
    $disk = Storage::disk($photo->disk);
    expect($disk->exists($photo->getPathRelativeToRoot()))->toBeTrue();

    $this->actingAs($this->editor);
    ($this->deletePhotos)([$photo->id])->assertOk();

    expect(Media::query()->find($photo->id))->toBeNull()
        ->and($disk->exists($photo->getPathRelativeToRoot()))->toBeFalse()
        ->and(Media::query()->find($copy->id))->not->toBeNull()
        ->and($disk->exists($copy->getPathRelativeToRoot()))->toBeTrue();
});

it('non cancella più foto insieme', function () {
    $photos = [addPhotoTo($this->track, 'a.png'), addPhotoTo($this->track, 'b.png')];
    $admin = User::factory()->create();
    $admin->assignRole('Administrator');

    $this->actingAs($admin);
    ($this->deletePhotos)([$photos[0]->id, $photos[1]->id])
        ->assertStatus(500)
        ->assertJsonFragment(['message' => 'Photos are deleted one at a time: select only one.']);
    // «Seleziona tutto».
    ($this->deletePhotos)('all')->assertStatus(500);

    expect(Media::query()->count())->toBe(2);
});

it("l'Editor non cancella le foto di un'altra app", function () {
    $otherApp = App::factory()->createQuietly(['id' => 9234]);
    $photo = addPhotoTo(proximityTrack('9.0 40.5 0, 9.1 40.5 0', ['app_id' => $otherApp->id]));

    $this->actingAs($this->editor);
    ($this->deletePhotos)([$photo->id]);

    expect(Media::query()->find($photo->id))->not->toBeNull();
});

it('un media fuori elenco non si cancella', function () {
    $document = $this->track->addMediaFromString('%PDF-1.4')->usingFileName('scheda.pdf')->toMediaCollection('attachments');
    $admin = User::factory()->create();
    $admin->assignRole('Administrator');

    $this->actingAs($admin);
    ($this->deletePhotos)([$document->id]);

    expect(Media::query()->find($document->id))->not->toBeNull();
});

it('dalla voce «Media» di «Admin» l\'Editor continua a non cancellare', function () {
    $photo = addPhotoTo($this->track);

    $this->actingAs($this->editor);
    $this->deleteJson('/nova-api/media?'.http_build_query(['resources' => [$photo->id]]));

    expect(Media::query()->find($photo->id))->not->toBeNull();
});
