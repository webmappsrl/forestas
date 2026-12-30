<?php

declare(strict_types=1);

use App\Models\Ente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\Media;

/**
 * «Crea Media» dalla pagina «Media» dei contenuti di Nova (oc:9234), con la richiesta che manda il form: i file arrivano in `__media__[photos][n]`, come nel form dei contenuti.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->editor = photoLibraryEditor();
    $this->actingAs($this->editor);
    $this->track = proximityTrack('9.0 40.5 0, 9.1 40.5 0', ['name' => ['it' => 'Sentiero di Cala Luna']]);

    $this->addPhotos = fn (array $files, mixed $contentId = null, mixed $type = 'App\Models\EcTrack', array $credits = []) => $this->post(
        '/nova-api/ec-media?editing=true&editMode=create',
        array_filter([
            'content_type' => $type,
            // Il valore porta anche il tipo; una stringa passa com'è.
            'content_id' => is_string($contentId) ? $contentId : $type.':'.($contentId ?? $this->track->id),
            '__media__' => ['photos' => $files],
            ...$credits,
        ], fn ($value) => $value !== '' && $value !== ['photos' => []]),
        ['Accept' => 'application/json'],
    );
    $this->fileNames = fn ($content): array => $content->fresh()->getMedia()->pluck('file_name')->all();
});

it('aggiunge due foto in fondo e la copertina resta la stessa', function () {
    addPhotoTo($this->track, 'copertina.png', order: 5);

    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg'), UploadedFile::fake()->image('due.jpg')])->assertCreated();

    expect(($this->fileNames)($this->track))->toBe(['copertina.png', 'uno.jpg', 'due.jpg']);
});

it('sul contenuto senza foto la prima aggiunta è la copertina', function () {
    $poi = proximityPoi('9.05 40.499');

    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg'), UploadedFile::fake()->image('due.jpg')], $poi->id, 'App\Models\EcPoi')->assertCreated();

    expect(($this->fileNames)($poi))->toBe(['uno.jpg', 'due.jpg']);
});

it('senza contenuto o senza foto non salva', function () {
    $photo = fn () => UploadedFile::fake()->image('uno.jpg');

    ($this->addPhotos)([$photo()], '')->assertStatus(422)->assertJsonValidationErrors('content_id');
    ($this->addPhotos)([$photo()], type: '')->assertStatus(422)->assertJsonValidationErrors('content_type');
    ($this->addPhotos)([])->assertStatus(422)->assertJsonValidationErrors('photos');

    expect(Media::query()->count())->toBe(0);
});

it("un file che non è un'immagine blocca tutto", function () {
    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg'), UploadedFile::fake()->create('scheda.pdf', 10, 'application/pdf')])
        ->assertStatus(422)->assertJsonValidationErrors('photos');

    expect(Media::query()->count())->toBe(0);
});

it("l'Editor non aggiunge foto a un'altra app, nemmeno scrivendo l'id a mano", function () {
    $otherApp = App::factory()->createQuietly(['id' => 9234]);
    $otherTrack = proximityTrack('9.0 40.5 0, 9.1 40.5 0', ['app_id' => $otherApp->id]);

    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg')], $otherTrack->id)
        ->assertStatus(422)->assertJsonPath('errors.content_id.0', 'You cannot change the photos of this content.');
    // Un tipo che non è fra i quattro della pagina.
    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg')], $otherApp->id, 'App\Models\App')->assertStatus(422);
    // Un contenuto cancellato nel frattempo.
    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg')], 999999)
        ->assertStatus(422)->assertJsonPath('errors.content_id.0', 'This content no longer exists.');

    expect(Media::query()->count())->toBe(0);
});

it('pubblica il contenuto una volta sola', function () {
    // Si contano i salvataggi dell'ente: il job delle tracce è unico, e un secondo dispatch non si vedrebbe.
    $ente = Ente::withoutEvents(fn () => Ente::create(['sardegnasentieri_id' => 'add-photos', 'name' => ['it' => 'Ente'], 'properties' => []]));
    $saved = 0;
    Ente::saved(function () use (&$saved) {
        $saved++;
    });

    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg'), UploadedFile::fake()->image('due.jpg')], $ente->id, 'App\Models\Ente')->assertCreated();

    expect(($this->fileNames)($ente))->toBe(['uno.jpg', 'due.jpg'])
        ->and($saved)->toBe(1);
});

it('aggiunge foto a un layer', function () {
    $layer = Layer::factory()->createQuietly(['app_id' => $this->track->app_id, 'properties' => []]);

    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg')], $layer->id, 'App\Models\Layer')->assertCreated();

    expect(($this->fileNames)($layer))->toBe(['uno.jpg']);
});

it('rifiuta un contenuto di un tipo diverso da quello scelto', function () {
    // La richiesta di chi conferma prima che l'elenco dei contenuti si aggiorni al nuovo tipo.
    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg')], "App\Models\EcTrack:{$this->track->id}", 'App\Models\EcPoi')
        ->assertStatus(422)->assertJsonValidationErrors('content_id');

    expect(Media::query()->count())->toBe(0);
});

it('cambiando tipo il contenuto si svuota, invece di passare al primo dell\'elenco', function () {
    $field = collect($this->getJson('/nova-api/ec-media/creation-fields?editing=true&editMode=create')->assertOk()->json('fields'))->firstWhere('attribute', 'content_id');

    // `SelectField.vue` sceglie da solo la prima opzione se il campo non è `nullable`.
    expect($field['nullable'])->toBeTrue();
});

it('dice che la foto è troppo grande, senza salvare le altre', function () {
    $limit = (int) (min(config('media-library.max_file_size'), UploadedFile::getMaxFilesize()) / 1024);
    $tooBig = UploadedFile::fake()->image('grande.jpg')->size($limit + 1);
    // Oltre il limite di PHP il file arriva vuoto e con un errore.
    $refusedByPhp = new UploadedFile(UploadedFile::fake()->image('enorme.jpg')->getPathname(), 'enorme.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    foreach ([$tooBig, $refusedByPhp] as $file) {
        $errors = ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg'), $file])->assertStatus(422)->json('errors.photos');
        expect($errors[0])->toContain('too large');
    }
    expect(Media::query()->count())->toBe(0);
});

it('rifiuta un invio che PHP può aver tagliato', function () {
    $files = array_map(fn (int $n) => UploadedFile::fake()->image("{$n}.jpg"), range(1, (int) ini_get('max_file_uploads')));

    $errors = ($this->addPhotos)($files)->assertStatus(422)->json('errors.photos');

    expect($errors[0])->toContain('at a time')
        ->and(Media::query()->count())->toBe(0);
});

it('fa scegliere solo i contenuti che si possono modificare, con il nome e l\'id', function () {
    $otherApp = App::factory()->createQuietly(['id' => 9234]);
    $otherTrack = proximityTrack('9.0 40.5 0, 9.1 40.5 0', ['app_id' => $otherApp->id, 'name' => ['it' => 'Altrove']]);
    $admin = User::factory()->create();
    $admin->assignRole('Administrator');

    // La richiesta che Nova fa quando si sceglie il tipo.
    $options = fn (): array => collect($this->patchJson(
        '/nova-api/ec-media/creation-fields?editing=true&editMode=create&field=content_id&component=select.select-field.content_id',
        ['content_type' => 'App\Models\EcTrack']
    )->assertOk()->json('options'))->pluck('label', 'value')->all();

    expect($options())->toBe(["App\\Models\\EcTrack:{$this->track->id}" => "Sentiero di Cala Luna (#{$this->track->id})"]);
    $this->actingAs($admin);
    expect(array_keys($options()))->toEqualCanonicalizing(["App\\Models\\EcTrack:{$this->track->id}", "App\\Models\\EcTrack:{$otherTrack->id}"]);
});

it('il form ha solo i campi utili a chi carica', function () {
    $fields = collect($this->getJson('/nova-api/ec-media/creation-fields?editing=true&editMode=create')->assertOk()->json('fields'));

    expect($fields->firstWhere('attribute', 'content_id')['name'])->toBe('Use in');
    expect($fields->pluck('attribute')->all())->toBe(['content_type', 'content_id', 'photos', 'caption', 'author', 'credits'])
        ->and($fields->firstWhere('attribute', 'photos')['multiple'])->toBeTrue();
});

it('scrive didascalia, autore e crediti su tutte le foto caricate', function () {
    $credits = ['caption' => 'La spiaggia', 'author' => 'Autore della foto', 'credits' => 'Archivio'];

    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg'), UploadedFile::fake()->image('due.jpg')], credits: $credits)->assertCreated();

    $photos = $this->track->fresh()->getMedia();
    expect($photos)->toHaveCount(2);
    foreach ($photos as $photo) {
        expect(collect($photo->custom_properties)->only(array_keys($credits))->all())->toEqual($credits)
            ->and($photo->user_id)->toBe($this->editor->id);
    }
});

it('i campi lasciati vuoti non si scrivono', function () {
    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg')], credits: ['caption' => ' ', 'author' => ''])->assertCreated();

    expect(array_intersect(['caption', 'author', 'credits'], array_keys($this->track->fresh()->getMedia()->sole()->custom_properties)))->toBe([]);
});

it('dopo il salvataggio apre la foto, o la index se sono più di una', function () {
    $one = ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg')])->assertCreated();
    expect($one->json('redirect.url'))->toEndWith('/resources/ec-media/'.$one->json('id'));

    $two = ($this->addPhotos)([UploadedFile::fake()->image('due.jpg'), UploadedFile::fake()->image('tre.jpg')])->assertCreated();
    expect($two->json('redirect.url'))->toEndWith('/resources/ec-media');
});

it('chi non apre la pagina non aggiunge foto, anche se può modificare il contenuto', function () {
    $ecEditor = User::factory()->create();
    $ecEditor->assignRole('EcEditor', $this->track->app_id);
    expect($ecEditor->can('update', $this->track))->toBeTrue();

    $this->actingAs($ecEditor);
    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg')])->assertForbidden();

    expect(Media::query()->count())->toBe(0);
});

it('se lo storage non risponde lo dice nel form e non salva nulla', function () {
    // Come MinIO spento in locale: nessuno ascolta su quella porta.
    config(['filesystems.disks.wmfe' => [
        'driver' => 's3', 'key' => 'x', 'secret' => 'x', 'region' => 'eu-west-1', 'bucket' => 'wmfe',
        'endpoint' => 'http://127.0.0.1:1', 'use_path_style_endpoint' => true, 'retries' => 0,
    ]]);
    Storage::forgetDisk('wmfe');

    ($this->addPhotos)([UploadedFile::fake()->image('uno.jpg')])
        ->assertStatus(422)
        ->assertJsonPath('errors.photos.0', 'The photo storage is not responding: nothing was saved. Try again later.');

    expect(Media::query()->count())->toBe(0);
});
