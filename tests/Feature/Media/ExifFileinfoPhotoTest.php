<?php

declare(strict_types=1);

use App\Models\EcTrack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Image\Image;
use Wm\WmPackage\Models\EcTrack as PackageEcTrack;
use Wm\WmPackage\Services\Models\MediaService;

/**
 * Alcune foto hanno un Exif che fa lanciare a libmagic «finfo_file(): Failed identify data»:
 * spatie/image prima della 3.9.10 lo trasforma in eccezione e la foto perde miniature e rotazione.
 * Dalla 3.9.10 il warning è tollerato e l'Exif si legge comunque (oc:9141). La foto di prova è la
 * stessa dei test di spatie/image (licenza MIT), copiata anche nel package.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config(['filesystems.disks.s3.region' => 'eu-west-1', 'filesystems.disks.wmfe.region' => 'eu-west-1']);
    Storage::fake('wmfe');
    Storage::fake('s3');
});

function exifLimitFixture(): string
{
    return base_path('tests/Fixtures/exif-fileinfo-limit.jpg');
}

it('recovers the exif orientation of a photo that breaks libmagic', function () {
    // Orientation 6 = da ruotare di 90° (è il valore letto da exif_read_data; libmagic ne dà un altro, ed è lui a fallire)
    expect(Image::load(exifLimitFixture())->exif()['Orientation'] ?? null)->toBe(6);
});

it('generates every conversion of a photo that breaks libmagic', function () {
    $track = EcTrack::find(PackageEcTrack::factory()->createQuietly(['osmid' => null])->id);

    $media = $track->addMedia(exifLimitFixture())->preservingOriginal()->toMediaCollection('default');

    expect(array_filter($media->fresh()->generated_conversions))->toHaveCount(count(MediaService::make()->getThumbnailSizes()));
});
