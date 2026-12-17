<?php

declare(strict_types=1);

use App\Dto\Import\SardegnaSentieriImageManifest;
use App\Jobs\Import\ImportSardegnaSentieriPoiMediaJob;
use App\Jobs\Import\ImportSardegnaSentieriTrackMediaJob;
use App\Jobs\RefreshRelatedTrackCardsJob;
use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\Ente;
use App\Models\User;
use App\Services\Import\SardegnaSentieriMediaSyncService;
use App\Services\Import\Source\DrupalRecordReader;
use App\Services\Import\Source\SardegnaSentieriDatabaseSource;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\Conversions\ConversionCollection;
use Spatie\MediaLibrary\Downloaders\Downloader;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcPoi;
use Wm\WmPackage\Models\EcTrack;

uses(RefreshDatabase::class);

/**
 * Allegati e video: letti dalla copia Drupal con il titolo del media e
 * copiati nelle collection `attachments` e `videos` (oc:8932).
 */

/**
 * Downloader di Spatie senza rete: scrive un file «sparse» della dimensione
 * indicata nell'URL (`?size=<byte>`), 1 KB se manca.
 */
class SizedFileDownloader implements Downloader
{
    public function getTempFile(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $size = (int) ($query['size'] ?? 1024);

        $file = tempnam(sys_get_temp_dir(), 'media-library');
        $handle = fopen($file, 'w');
        ftruncate($handle, $size);
        fclose($handle);

        return $file;
    }
}

/**
 * @return array<string, mixed>
 */
function drupalFileMedia(string $fileField, string $file, string $title, ?string $description = null): array
{
    // `description` è la colonna `<campo>_description` del file, senza prefisso come la scrive
    // DrupalRecordReader::fieldItems().
    $item = ['entity' => ['uri' => "public://{$file}"]];
    if ($description !== null) {
        $item['description'] = $description;
    }

    return [
        'target_id' => '1',
        'entity' => [
            'langcode' => 'it',
            'translations' => ['it' => ['name' => $title]],
            'fields' => [$fileField => ['it' => [0 => $item]]],
        ],
    ];
}

/**
 * @param  array<string, array<string, array<int, array<string, mixed>>>>  $fields
 */
function drupalSource(string $bundle, array $fields): SardegnaSentieriDatabaseSource
{
    $record = [
        'entity_type' => 'node',
        'id' => 10,
        'bundle' => $bundle,
        'langcode' => 'it',
        'translations' => ['it' => ['title' => 'Titolo', 'created' => 1760000000, 'changed' => 1760000000]],
        'fields' => $fields,
        'aliases' => [],
    ];

    $reader = Mockery::mock(DrupalRecordReader::class);
    $reader->shouldReceive('node')->with(10)->andReturn($record);

    return new SardegnaSentieriDatabaseSource($reader);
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
    config([
        'media-library.max_file_size' => 1024 * 1024 * 20,
        'media-library.media_downloader' => SizedFileDownloader::class,
    ]);
});

it('copia gli allegati di un sentiero nella collection attachments', function () {
    $detail = drupalSource('sentiero', [
        'field_allegati_media' => ['it' => [
            0 => drupalFileMedia('field_media_document', 'carta 1.pdf', 'Carta 1'),
            1 => drupalFileMedia('field_media_document', 'carta 2.pdf', 'Carta 2'),
        ]],
    ])->getTrackDetail(10);

    $base = rtrim((string) config('forestas.sardegnasentieri.files_url'), '/');
    $ente = Ente::create(['sardegnasentieri_id' => '1', 'name' => ['it' => 'Ente'], 'properties' => []]);

    app(SardegnaSentieriMediaSyncService::class)->syncImportedFiles(
        $ente,
        SardegnaSentieriMediaSyncService::ATTACHMENTS_COLLECTION,
        SardegnaSentieriImageManifest::fromFiles($detail->attachmentFiles),
    );

    $media = $ente->fresh()->getMedia('attachments');

    // `properties.forestas.allegati` resta com'è: gli indirizzi continuano a esserci.
    expect($detail->allegati)->toBe(["{$base}/carta%201.pdf", "{$base}/carta%202.pdf"])
        ->and($media)->toHaveCount(2)
        ->and($media[0]->custom_properties['sardegnasentieri_source_url'])->toBe("{$base}/carta%201.pdf")
        ->and($media[1]->order_column)->toBe(1)
        ->and($ente->fresh()->getMedia('default'))->toHaveCount(0);
});

it('salva il titolo che Drupal mostra sull\'allegato', function () {
    $detail = drupalSource('sentiero', [
        'field_allegati_media' => ['it' => [0 => drupalFileMedia('field_media_document', 'CARTA n.14_IT_EN.pdf', 'Carta 14 - Italiano/Inglese')]],
    ])->getTrackDetail(10);
    $ente = Ente::create(['sardegnasentieri_id' => '1', 'name' => ['it' => 'Ente'], 'properties' => []]);

    $sync = app(SardegnaSentieriMediaSyncService::class);
    $files = SardegnaSentieriImageManifest::fromFiles($detail->attachmentFiles);
    $sync->syncImportedFiles($ente, 'attachments', $files);
    // Un secondo giro (un job nuovo ricarica il modello) non duplica il file.
    $sync->syncImportedFiles($ente->fresh(), 'attachments', $files);

    $media = $ente->fresh()->getMedia('attachments');

    expect($media)->toHaveCount(1)
        ->and($media[0]->name)->toBe('Carta 14 - Italiano/Inglese')
        ->and($media[0]->custom_properties['sardegnasentieri_title'])->toBe('Carta 14 - Italiano/Inglese')
        ->and($media[0]->file_name)->toEndWith('.pdf');
});

it('usa come titolo la descrizione del file, il testo del link su Drupal', function () {
    // Nodo 75, media 8725 sulla copia di UAT: il nome del media è il nome del file, che Drupal
    // scrive da solo; il link mostra la descrizione (oc:9105).
    $detail = drupalSource('sentiero', [
        'field_allegati_media' => ['it' => [0 => drupalFileMedia(
            'field_media_document',
            'carta 1 BARONIE  (POR 2010).pdf',
            'carta 1 BARONIE  (POR 2010).pdf',
            description: 'carta 1 BARONIE (progetto POR 2010)',
        )]],
    ])->getTrackDetail(10);

    expect($detail->attachmentFiles[0]['title'])->toBe('carta 1 BARONIE (progetto POR 2010)');
});

it('copia gli allegati dei POI, che oggi sono sempre vuoti', function () {
    $detail = drupalSource('poi', [
        'field_posizione' => ['it' => [0 => ['lon' => 9.1, 'lat' => 41.1]]],
        'field_allegati_media' => ['it' => [0 => drupalFileMedia('field_media_document', 'scheda.pdf', 'Scheda del punto')]],
    ])->getPoiDetail(10);

    $base = rtrim((string) config('forestas.sardegnasentieri.files_url'), '/');
    expect($detail->allegati)->toBe(["{$base}/scheda.pdf"])
        ->and($detail->attachmentFiles)->toBe([['url' => "{$base}/scheda.pdf", 'title' => 'Scheda del punto']]);

    $poi = EcPoi::withoutEvents(fn () => EcPoi::query()->create([
        'name' => ['it' => 'POI'], 'properties' => [], 'app_id' => 1, 'user_id' => User::first()->id,
        'geometry' => DB::raw("ST_GeomFromText('POINT(9.1 41.1)', 4326)"),
    ]));

    (new ImportSardegnaSentieriPoiMediaJob(
        $poi->id,
        [],
        SardegnaSentieriImageManifest::fromFiles($detail->attachmentFiles),
        SardegnaSentieriImageManifest::fromFiles($detail->uploadedVideos),
    ))->handle(app(SardegnaSentieriMediaSyncService::class));

    expect($poi->fresh()->getMedia('attachments'))->toHaveCount(1);
});

it('copia i video caricati su Drupal, anche quello da 78 MB', function () {
    $detail = drupalSource('sentiero', [
        'field_video_media' => ['it' => [
            0 => drupalFileMedia('field_media_video_file', '2024-03/Rio Oridda.mp4', 'Rio Oridda'),
            // Un video di YouTube: nessun file, resta in `video`.
            1 => ['target_id' => '2', 'entity' => [
                'langcode' => 'it',
                'translations' => ['it' => ['name' => 'YouTube']],
                'fields' => ['field_media_oembed_video' => ['it' => [0 => ['value' => 'https://youtu.be/abc']]]],
            ]],
        ]],
    ])->getTrackDetail(10);

    expect($detail->video)->toBe(['https://youtu.be/abc'])
        ->and($detail->uploadedVideos)->toHaveCount(1);

    $files = SardegnaSentieriImageManifest::fromFiles($detail->uploadedVideos);
    $files[0]['url'] .= '?size=78185555';
    $ente = Ente::create(['sardegnasentieri_id' => '1', 'name' => ['it' => 'Ente'], 'properties' => []]);

    app(SardegnaSentieriMediaSyncService::class)->syncImportedFiles($ente, 'videos', $files);

    $media = $ente->fresh()->getMedia('videos');

    expect($media)->toHaveCount(1)
        ->and($media[0]->size)->toBe(78185555)
        ->and($media[0]->name)->toBe('Rio Oridda')
        ->and(config('media-library.max_file_size'))->toBe(1024 * 1024 * 20);
});

it('toglie dalla collection gli allegati che Drupal non ha più', function () {
    $ente = Ente::create(['sardegnasentieri_id' => '1', 'name' => ['it' => 'Ente'], 'properties' => []]);
    $sync = app(SardegnaSentieriMediaSyncService::class);

    $sync->syncImportedFiles($ente, 'attachments', [['url' => 'https://example.org/a.pdf', 'title' => 'A', 'order' => 0]]);
    $sync->syncImportedFiles($ente->fresh(), 'attachments', []);

    expect($ente->fresh()->getMedia('attachments'))->toHaveCount(0);
});

it('il job dei punti di interesse mette video in videos e allegati in attachments', function () {
    $poi = EcPoi::withoutEvents(fn () => EcPoi::query()->create([
        'name' => ['it' => 'POI'], 'properties' => [], 'app_id' => 1, 'user_id' => User::first()->id,
        'geometry' => DB::raw("ST_GeomFromText('POINT(9.1 41.1)', 4326)"),
    ]));

    (new ImportSardegnaSentieriPoiMediaJob(
        $poi->id,
        [],
        [['url' => 'https://example.org/scheda.pdf', 'title' => 'Scheda', 'order' => 0]],
        [['url' => 'https://example.org/video.mp4', 'title' => 'Video', 'order' => 0]],
    ))->handle(app(SardegnaSentieriMediaSyncService::class));

    $poi = $poi->fresh();

    expect($poi->getMedia('attachments')->pluck('name')->all())->toBe(['Scheda'])
        ->and($poi->getMedia('videos')->pluck('name')->all())->toBe(['Video'])
        ->and($poi->getMedia('default'))->toHaveCount(0);
});

it('il job delle tracce mette video in videos e allegati in attachments', function () {
    Bus::fake([UniqueUpdateEcTrackAwsJob::class]);
    $track = EcTrack::withoutEvents(fn () => EcTrack::query()->create([
        'name' => ['it' => 'Traccia'], 'properties' => [], 'app_id' => 1, 'user_id' => User::first()->id,
        'geometry' => DB::raw("ST_GeomFromText('LINESTRING(9.1 41.1, 9.2 41.2)', 4326)"),
    ]));

    (new ImportSardegnaSentieriTrackMediaJob(
        $track->id,
        [],
        [['url' => 'https://example.org/carta.pdf', 'title' => 'Carta', 'order' => 0]],
        [['url' => 'https://example.org/clip.mp4', 'title' => 'Clip', 'order' => 0]],
    ))->handle(app(SardegnaSentieriMediaSyncService::class));

    $track = $track->fresh();

    expect($track->getMedia('attachments')->pluck('name')->all())->toBe(['Carta'])
        ->and($track->getMedia('videos')->pluck('name')->all())->toBe(['Clip'])
        ->and($track->getMedia('default'))->toHaveCount(0);
    Bus::assertDispatched(UniqueUpdateEcTrackAwsJob::class);
});

it('le miniature si registrano sulle immagini e non su allegati e video', function () {
    config(['wm-package.thumbnail_sizes' => [['width' => 100, 'height' => 100]]]);
    $ente = Ente::create(['sardegnasentieri_id' => '1', 'name' => ['it' => 'Ente'], 'properties' => []]);
    $poi = EcPoi::withoutEvents(fn () => EcPoi::query()->create([
        'name' => ['it' => 'POI'], 'properties' => [], 'app_id' => 1, 'user_id' => User::first()->id,
        'geometry' => DB::raw("ST_GeomFromText('POINT(9.1 41.1)', 4326)"),
    ]));
    $sync = app(SardegnaSentieriMediaSyncService::class);
    $sync->syncImportedImages($poi, [['url' => 'https://example.org/f.jpg', 'autore' => '', 'credits' => '', 'order' => 0]]);
    $poi = $poi->fresh();
    $sync->syncImportedFiles($poi, 'attachments', [['url' => 'https://example.org/a.pdf', 'title' => 'A', 'order' => 0]]);
    $sync->syncImportedFiles($poi->fresh(), 'videos', [['url' => 'https://example.org/v.mp4', 'title' => 'V', 'order' => 0]]);
    $poi = $poi->fresh();

    $conversions = fn ($media) => ConversionCollection::createForMedia($media)
        ->filter(fn ($conversion) => $conversion->shouldBePerformedOn($media->collection_name))
        ->count();

    expect($conversions($poi->getMedia('default')->first()))->toBeGreaterThan(0)
        ->and($conversions($poi->getMedia('attachments')->first()))->toBe(0)
        ->and($conversions($poi->getMedia('videos')->first()))->toBe(0);
});

it('riscrive il file della traccia dopo allegati e video, non solo dopo le foto', function () {
    // Il primo dispatch sta prima dello scaricamento dei file pesanti, perché quelli possono
    // sforare il timeout e la scrittura delle foto non deve restarne travolta. Il prezzo era che
    // allegati e video non entravano mai nel file, fino al giro di import successivo: serve una
    // seconda scrittura, a contenuto completo.
    Bus::fake([UniqueUpdateEcTrackAwsJob::class]);
    $track = EcTrack::withoutEvents(fn () => EcTrack::query()->create([
        'name' => ['it' => 'Traccia'], 'properties' => [], 'app_id' => 1, 'user_id' => User::first()->id,
        'geometry' => DB::raw("ST_GeomFromText('LINESTRING(9.1 41.1, 9.2 41.2)', 4326)"),
    ]));

    // Sotto Bus::fake il primo job non parte mai, e il suo lock di unicità scarterebbe il secondo
    // dispatch. In coda reale il lock si libera quando il primo job parte (R4): lo si simula fra
    // foto e file pesanti, rilasciandolo come fa il worker.
    $sync = new class extends SardegnaSentieriMediaSyncService
    {
        public ?UniqueUpdateEcTrackAwsJob $firstJob = null;

        public function syncImportedFiles(Model&HasMedia $model, string $collection, array $files): void
        {
            parent::syncImportedFiles($model, $collection, $files);
            (new UniqueLock(app(CacheRepository::class)))->release($this->firstJob);
        }
    };
    $sync->firstJob = new UniqueUpdateEcTrackAwsJob($track);

    (new ImportSardegnaSentieriTrackMediaJob(
        $track->id,
        [],
        [['url' => 'https://example.org/carta.pdf', 'title' => 'Carta', 'order' => 0]],
        [['url' => 'https://example.org/clip.mp4', 'title' => 'Clip', 'order' => 0]],
    ))->handle($sync);

    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 2);
});

it('riscrive il file della traccia anche quando lo scaricamento dei file pesanti fallisce', function () {
    // L'ultimo tentativo fallito passa da `failed()`, timeout compresi: senza, una traccia le cui
    // foto sono arrivate resterebbe con un file vecchio perché il job è morto sui video.
    Bus::fake([UniqueUpdateEcTrackAwsJob::class]);
    $track = EcTrack::withoutEvents(fn () => EcTrack::query()->create([
        'name' => ['it' => 'Traccia'], 'properties' => [], 'app_id' => 1, 'user_id' => User::first()->id,
        'geometry' => DB::raw("ST_GeomFromText('LINESTRING(9.1 41.1, 9.2 41.2)', 4326)"),
    ]));

    (new ImportSardegnaSentieriTrackMediaJob($track->id, [], [], []))
        ->failed(new RuntimeException('scaricamento non riuscito'));

    Bus::assertDispatched(UniqueUpdateEcTrackAwsJob::class);
});

it('aggiorna le card delle tracce vicine, che l import tiene spente durante le foto', function () {
    // Le foto si sincronizzano dentro `withoutRefresh()`, contando sulla passata di fine import.
    // Ma questo job gira fuori dal batch: se le foto di una traccia arrivano dopo quella passata,
    // i file delle tracce che la mostrano fra i correlati restano con la card vecchia.
    Bus::fake([UniqueUpdateEcTrackAwsJob::class, RefreshRelatedTrackCardsJob::class]);
    $track = EcTrack::withoutEvents(fn () => EcTrack::query()->create([
        'name' => ['it' => 'Traccia'], 'properties' => [], 'app_id' => 1, 'user_id' => User::first()->id,
        'geometry' => DB::raw("ST_GeomFromText('LINESTRING(9.1 41.1, 9.2 41.2)', 4326)"),
    ]));

    (new ImportSardegnaSentieriTrackMediaJob($track->id, [], [], []))
        ->handle(app(SardegnaSentieriMediaSyncService::class));

    Bus::assertDispatched(RefreshRelatedTrackCardsJob::class);
});
