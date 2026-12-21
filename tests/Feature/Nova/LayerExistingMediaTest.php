<?php

use App\Models\User;
use App\Nova\Layer as LayerResource;
use App\Services\Import\SardegnaSentieriImportService;
use Ebess\AdvancedNovaMediaLibrary\Fields\Images;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Http\Requests\NovaRequest;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Nova\Fields\ImageCredits;
use Wm\WmPackage\Services\RolesAndPermissionsService;

/**
 * «Add Existing Media» sul campo «Immagine» dei layer (oc:9191).
 *
 * La redazione deve poter mettere su un'area una foto già caricata per un sentiero, come fa su
 * tracce, POI ed enti: il campo del package non accende la scelta, la Resource di forestas sì.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config(['filesystems.disks.s3.region' => 'eu-west-1', 'filesystems.disks.wmfe.region' => 'eu-west-1']);
    Storage::fake('wmfe');
    Storage::fake('s3');
    config(['cache.stores.redis.driver' => 'array', 'database.redis.client' => 'predis']);
    // Né conversioni né config.json: qui conta il media scritto nel database.
    Queue::fake();

    RolesAndPermissionsService::seedDatabase();
    $this->user = User::factory()->create();
    $this->user->assignRole('Administrator');
    $this->shardApp = App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
    $this->layer = Layer::factory()->createQuietly(['app_id' => $this->shardApp->id, 'properties' => []]);

    $this->imageFields = fn () => collect((new LayerResource($this->layer))->fields(NovaRequest::create('/nova-api/x', 'GET')))
        ->filter(fn ($field) => $field instanceof Images)
        ->keyBy('attribute');
});

it('mostra «Add Existing Media» sulla foto del layer, non sul logo', function () {
    $fields = ($this->imageFields)();

    expect($fields['default']->meta['existingMedia'] ?? null)->toBeTrue()
        ->and($fields['logo']->meta['existingMedia'] ?? null)->toBeNull();
});

it('tiene didascalia, autore e crediti sulla foto del layer', function () {
    $properties = collect(($this->imageFields)()['default']->meta()['customPropertiesFields'] ?? [])
        ->pluck('attribute')
        // `source_media_id` non è un dato della foto: serve al ritaglio per ricollegare la
        // nuova immagine a quella che sostituisce, e dopo il salvataggio non resta su nessun
        // media. Qui si misura cosa resta scritto sulla foto, quindi non entra nel conto.
        ->reject(fn (string $attribute) => $attribute === \Wm\WmPackage\Nova\Fields\Images::SOURCE_MEDIA_ID)
        ->values()
        ->all();

    expect($properties)->toBe([ImageCredits::CAPTION, ImageCredits::AUTHOR, ImageCredits::CREDITS]);
});

it('copia sul layer la foto di un sentiero con didascalia, autore e crediti', function () {
    $track = EcTrack::factory()->createQuietly(['app_id' => $this->shardApp->id, 'properties' => []]);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $credits = [
        ImageCredits::CAPTION => 'Il Flumendosa dal ponte',
        ImageCredits::AUTHOR => 'Autore della foto',
        ImageCredits::CREDITS => 'Archivio dell\'agenzia',
    ];
    $photo = $track->addMediaFromString($png)
        ->usingFileName('flumendosa.png')
        ->withCustomProperties($credits)
        ->toMediaCollection('default');

    // Come lo manda la pagina dopo la scelta: l'id del file e le sue proprietà, lette dal file scelto.
    $this->actingAs($this->user)
        ->putJson("/nova-api/layers/{$this->layer->id}", [
            'app' => $this->shardApp->id,
            'appOwner' => $this->shardApp->id,
            'translations_name_it' => 'Gerrei e bacini del Flumendosa',
            '__media__' => ['default' => [$photo->id]],
            '__media-custom-properties__' => ['default' => [$credits]],
        ])
        ->assertOk();

    $copies = $this->layer->fresh()->getMedia('default');
    expect($copies)->toHaveCount(1)
        ->and($copies->first()->id)->not->toBe($photo->id)
        ->and($copies->first()->file_name)->toBe('flumendosa.png')
        ->and(collect($copies->first()->custom_properties)->only(array_keys($credits))->all())->toBe($credits)
        // La foto del sentiero resta dov'era.
        ->and($track->fresh()->getMedia('default')->pluck('id')->all())->toBe([$photo->id]);
});

it('non lascia salvare la foto scelta a chi non entra in Nova', function () {
    $track = EcTrack::factory()->createQuietly(['app_id' => $this->shardApp->id, 'properties' => []]);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $photo = $track->addMediaFromString($png)->usingFileName('flumendosa.png')->toMediaCollection('default');

    // Il gate di Nova blocca Guest e Sus: la scelta del file non apre una strada in più. Sus non è fra i ruoli del
    // package, lo crea forestas (come in tests/Feature/Sus)
    Role::findOrCreate('Sus', 'web');
    foreach (['Guest', 'Sus'] as $role) {
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)
            ->putJson("/nova-api/layers/{$this->layer->id}", [
                'app' => $this->shardApp->id,
                'appOwner' => $this->shardApp->id,
                '__media__' => ['default' => [$photo->id]],
            ])
            ->assertForbidden();
    }

    expect($this->layer->fresh()->getMedia('default'))->toHaveCount(0);
});
