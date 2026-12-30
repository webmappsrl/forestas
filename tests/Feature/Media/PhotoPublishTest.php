<?php

declare(strict_types=1);

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\Ente;
use App\Services\Import\SardegnaSentieriImportService;
use App\Services\PhotoLibraryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Scout\Jobs\MakeSearchable;
use Wm\WmPackage\Jobs\BuildAppPoisGeojsonJob;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\Media;

/**
 * Dopo una modifica dalla pagina «Media» dei contenuti app e sito ricevono i dati aggiornati (oc:9234). Si cancella la
 * seconda foto: gli observer dei media coprono già la prima delle tracce, non le altre.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(photoLibraryEditor());

    $this->deleteSecondPhoto = function ($content): void {
        addPhotoTo($content, 'prima.png');
        $second = addPhotoTo($content, 'seconda.png');
        DB::table($content->getTable())->where('id', $content->id)->update(['updated_at' => '2026-01-01 00:00:00']);
        // Contano solo i job della cancellazione, non quelli delle foto appena create. L'elenco serve:
        // senza, sarebbe finto anche il job con cui Nova cancella.
        // I job unici accodati per le foto appena create tengono ancora il loro lock.
        Cache::forgetDriver('redis');
        Bus::fake([UniqueUpdateEcTrackAwsJob::class, BuildAppPoisGeojsonJob::class, UpdateAppConfigJob::class, MakeSearchable::class]);

        $this->deleteJson('/nova-api/ec-media?'.http_build_query(['resources' => [$second->id]]))->assertOk();
        expect(Media::query()->find($second->id))->toBeNull();
    };
    $this->updatedAt = fn ($content): string => (string) DB::table($content->getTable())->where('id', $content->id)->value('updated_at');
});

it('riscrive il file della traccia e la aggiorna nella ricerca', function () {
    config(['scout.queue' => true]);
    $track = proximityTrack('9.0 40.5 0, 9.1 40.5 0');
    ($this->deleteSecondPhoto)($track);

    Bus::assertDispatched(UniqueUpdateEcTrackAwsJob::class);
    Bus::assertDispatched(MakeSearchable::class, fn (MakeSearchable $job) => $job->models->contains('id', $track->id));
    expect(($this->updatedAt)($track))->not->toStartWith('2026-01-01');
});

it('riscrive i POI dell\'app', function () {
    $poi = proximityPoi('9.05 40.499');
    ($this->deleteSecondPhoto)($poi);

    Bus::assertDispatched(BuildAppPoisGeojsonJob::class);
    expect(($this->updatedAt)($poi))->not->toStartWith('2026-01-01');
});

it('riscrive la configurazione dell\'app per un layer', function () {
    $layer = Layer::factory()->createQuietly(['app_id' => SardegnaSentieriImportService::IMPORT_APP_ID, 'properties' => []]);
    ($this->deleteSecondPhoto)($layer);

    Bus::assertDispatched(UpdateAppConfigJob::class);
});

it('risalva l\'ente, che così torna nell\'indice', function () {
    $ente = Ente::withoutEvents(fn () => Ente::create(['sardegnasentieri_id' => 'photo-publish', 'name' => ['it' => 'Ente'], 'properties' => []]));
    $saved = 0;
    Ente::saved(function () use (&$saved) {
        $saved++;
    });
    ($this->deleteSecondPhoto)($ente);

    expect($saved)->toBe(1)
        ->and(($this->updatedAt)($ente))->not->toStartWith('2026-01-01');
});

it('per un layer accoda la configurazione solo dopo il commit', function () {
    // Il job accodato dall'observer dei media può partire mentre le altre foto si stanno ancora caricando.
    $layer = Layer::factory()->createQuietly(['app_id' => SardegnaSentieriImportService::IMPORT_APP_ID, 'properties' => []]);
    Cache::forgetDriver('redis');
    Bus::fake([UpdateAppConfigJob::class]);

    DB::transaction(function () use ($layer): void {
        app(PhotoLibraryService::class)->publishContent($layer);
        Bus::assertNotDispatched(UpdateAppConfigJob::class);
    });

    Bus::assertDispatched(UpdateAppConfigJob::class, fn (UpdateAppConfigJob $job) => $job->appId === $layer->app_id);
});
