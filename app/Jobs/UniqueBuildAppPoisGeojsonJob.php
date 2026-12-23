<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Throwable;
use Wm\WmPackage\Jobs\BuildAppPoisGeojsonJob;

/**
 * `BuildAppPoisGeojsonJob` che non perde le richieste arrivate mentre sta scrivendo (oc:9228).
 *
 * Quello del package è `ShouldBeUnique` fino alla fine: se un ente cambia mentre il file si rigenera,
 * il nuovo dispatch viene scartato e il file resta con i nomi di prima. Qui il lock si libera quando il
 * job parte, come in `UniqueUpdateEcTrackAwsJob` (oc:9141), e una modifica arrivata dopo accoda una
 * nuova scrittura. `WithoutOverlapping` la fa aspettare: con due scritture insieme resterebbe il file
 * di chi finisce per ultimo, che può essere il più vecchio. Vale solo fra i job di questa classe: quello
 * del package non ha un lock e può girare insieme, ma gli enti si leggono all'ultimo, in `storePois()`.
 *
 * Il lock sta su redis, come nel padre: il motivo è in `UniqueUpdateEcTrackAwsJob`.
 *
 * Il nome della classe finisce nei payload in coda: non va rinominata.
 */
class UniqueBuildAppPoisGeojsonJob extends BuildAppPoisGeojsonJob implements ShouldBeUniqueUntilProcessing
{
    /** Ogni attesa del lock di `WithoutOverlapping` consuma un tentativo: uno solo farebbe fallire chi aspetta. */
    public $tries = 25;

    /** Gli errori veri, che `tries` non deve far ripetere 25 volte. */
    public int $maxExceptions = 3;

    public int $backoff = 30;

    /** La scrittura dura pochi secondi; i 1700 del padre terrebbero il lock mezz'ora se il worker muore. */
    public $timeout = 120;

    public $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'unique-build-pois-geojson-'.$this->appId;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('build-pois-geojson-'.$this->appId))
                ->releaseAfter(10)
                ->expireAfter($this->timeout + 60),
        ];
    }

    /**
     * Libera il posto quando il job fallisce: Laravel non lo fa per gli `UntilProcessing`, e un job
     * fallito senza essere partito scarterebbe ogni nuova scrittura fino a 600 s.
     */
    public function failed(Throwable $exception): void
    {
        parent::failed($exception);

        (new UniqueLock(Cache::store('redis')))->release($this);
    }
}
