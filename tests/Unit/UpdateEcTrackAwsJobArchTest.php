<?php

declare(strict_types=1);

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use Wm\WmPackage\Jobs\Track\UpdateEcTrackAwsJob;

// I dispatch di app/ passano dalla sottoclasse unica per traccia (oc:9141): un dispatch diretto
// del job del package riaccoderebbe decine di scritture del GeoJSON per la stessa traccia.
arch('app/ accoda il job AWS solo tramite la sottoclasse unica (oc:9141)', function () {
    expect('App')
        ->not->toUse(UpdateEcTrackAwsJob::class)
        ->ignoring(UniqueUpdateEcTrackAwsJob::class);
});
