<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Models\User;
use App\Nova\EcTrack as EcTrackResource;
use App\Services\Import\SardegnaSentieriImportService;
use App\Services\Import\SardegnaSentieriMediaSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Tabs\TabsGroup;
use Spatie\MediaLibrary\Downloaders\Downloader;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Nova\Fields\ImageCredits;
use Wm\WmPackage\Nova\Fields\Images as WmImages;

uses(RefreshDatabase::class);

/**
 * Una foto importata da Sardegna Sentieri, ritagliata in Nova, resta riconosciuta dall'import
 * successivo: non si riscarica e non nasce un doppione (oc:9184).
 *
 * Il ritaglio sostituisce il media. Il campo foto del package ricopia sul media nuovo le
 * proprietà di quello vecchio, comprese le chiavi con cui l'import riconosce le sue foto.
 */
class CroppedPhotoCountingDownloader implements Downloader
{
    public static int $calls = 0;

    public function getTempFile(string $url): string
    {
        self::$calls++;
        $file = tempnam(sys_get_temp_dir(), 'media-library');
        file_put_contents($file, 'x');

        return $file;
    }
}

beforeEach(function () {
    config(['cache.stores.redis.driver' => 'array', 'database.redis.client' => 'predis']);
    Storage::fake(config('wm-media-library.disk_name'));
    Queue::fake();
    config(['media-library.media_downloader' => CroppedPhotoCountingDownloader::class]);
    CroppedPhotoCountingDownloader::$calls = 0;

    $user = User::factory()->create();
    App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID, 'user_id' => $user->id]);
});

it('recognises a cropped imported photo at the next import', function () {
    $url = 'https://www.sardegnasentieri.it/sites/default/files/a.jpg';
    $track = EcTrack::find(Wm\WmPackage\Models\EcTrack::factory()->createQuietly([
        'app_id' => SardegnaSentieriImportService::IMPORT_APP_ID,
        'properties' => [],
        'osmid' => null,
    ])->id);

    // La foto come la crea l'import.
    $imported = $track->addMedia(UploadedFile::fake()->image('a.jpg', 800, 600))
        ->withCustomProperties([
            'sardegnasentieri_import' => true,
            'sardegnasentieri_source_url' => $url,
            ImageCredits::AUTHOR => 'Gianluca Schirru',
            ImageCredits::CREDITS => 'Agenzia Forestas',
        ])
        ->toMediaCollection('default');

    // Il salvataggio di Nova dopo il ritaglio: un file nuovo, con l'id della foto che sostituisce.
    $field = collect((new EcTrackResource($track))->fields(NovaRequest::create('/nova-api/x', 'GET')))
        ->flatMap(fn ($f) => $f instanceof TabsGroup ? collect($f->tabs)->flatMap(fn ($t) => $t->data) : [$f])
        ->first(fn ($f) => $f instanceof WmImages && $f->attribute === 'default');
    $request = NovaRequest::create('/nova-api/ec-tracks/'.$track->id, 'PUT', [
        '__media-custom-properties__' => ['default' => [0 => [
            ImageCredits::CAPTION => '',
            ImageCredits::AUTHOR => 'Gianluca Schirru',
            ImageCredits::CREDITS => 'Agenzia Forestas',
            WmImages::SOURCE_MEDIA_ID => $imported->id,
        ]]],
    ], [], ['__media__' => ['default' => [0 => UploadedFile::fake()->image('a.jpg', 400, 300)]]]);
    ($field->fill($request, $track->fresh()))();

    $cropped = $track->fresh()->getFirstMedia('default');
    expect($cropped->id)->not->toBe($imported->id);

    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($track->fresh(), [
        ['url' => $url, 'autore' => 'Gianluca Schirru', 'credits' => 'Agenzia Forestas', 'order' => 1],
    ]);

    $photos = $track->fresh()->getMedia('default');

    expect($photos)->toHaveCount(1)
        ->and($photos[0]->id)->toBe($cropped->id)
        ->and(CroppedPhotoCountingDownloader::$calls)->toBe(0);
});
