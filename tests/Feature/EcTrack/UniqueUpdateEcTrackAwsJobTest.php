<?php

declare(strict_types=1);

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\EcTrack;
use App\Services\Import\SardegnaSentieriImportService;
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Wm\WmPackage\Jobs\Track\UpdateEcTrackAwsJob;
use Wm\WmPackage\Models\App;

/**
 * Un solo UpdateEcTrackAwsJob in attesa per traccia (oc:9141).
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake([UniqueUpdateEcTrackAwsJob::class]);
    App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
});

function uniqueAwsTrack(): EcTrack
{
    $track = Wm\WmPackage\Models\EcTrack::factory()->createQuietly([
        'app_id' => SardegnaSentieriImportService::IMPORT_APP_ID,
        'osmid' => null,
    ]);

    return EcTrack::find($track->id);
}

it('keeps one pending job per track', function () {
    $a = uniqueAwsTrack();
    $b = uniqueAwsTrack();

    UniqueUpdateEcTrackAwsJob::dispatch($a);
    UniqueUpdateEcTrackAwsJob::dispatch($a);
    UniqueUpdateEcTrackAwsJob::dispatch($a);
    UniqueUpdateEcTrackAwsJob::dispatch($b);

    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 2);
});

it('accepts a new dispatch once the pending job starts', function () {
    $a = uniqueAwsTrack();

    UniqueUpdateEcTrackAwsJob::dispatch($a);
    (new UniqueLock(Cache::store('redis')))->release(new UniqueUpdateEcTrackAwsJob($a));
    UniqueUpdateEcTrackAwsJob::dispatch($a);

    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 2);
});

it('frees the track when the pending job fails before starting', function () {
    $a = uniqueAwsTrack();

    // Un job rimandato indietro da WithoutOverlapping fino a esaurire i tentativi fallisce senza
    // essere mai partito, e Laravel non libera il lock degli UntilProcessing in failed().
    UniqueUpdateEcTrackAwsJob::dispatch($a);
    (new UniqueUpdateEcTrackAwsJob($a))->failed(new RuntimeException('attempted too many times'));
    UniqueUpdateEcTrackAwsJob::dispatch($a);

    Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 2);
});

it('lets the uniqueness lock expire', function () {
    expect((new UniqueUpdateEcTrackAwsJob(uniqueAwsTrack()))->uniqueFor)->toBe(600);
});

it('shares the overlap lock key with the package job', function () {
    $a = uniqueAwsTrack();

    $key = (new UniqueUpdateEcTrackAwsJob($a))->middleware()[0]->key;

    expect($key)->toBe((new UpdateEcTrackAwsJob($a))->middleware()[0]->key)
        ->and($key)->toBe('upload-ectrack-to-aws-'.$a->id);
});
