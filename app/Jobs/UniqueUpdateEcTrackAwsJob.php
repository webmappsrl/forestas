<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Support\Facades\Cache;
use Throwable;
use Wm\WmPackage\Jobs\Track\UpdateEcTrackAwsJob;

/**
 * `UpdateEcTrackAwsJob` con al più un job in attesa per traccia (oc:9141).
 *
 * Il 15/12 in produzione 143 job sono finiti in `MaxAttemptsExceededException`: le tracce con
 * molti sentieri correlati ricevono un dispatch per ogni correlato che cambia, e i job della stessa
 * traccia si rilasciano a vicenda sul lock di `WithoutOverlapping` fino a esaurire i tentativi.
 *
 * `UntilProcessing` e non `ShouldBeUnique`: il lock si libera quando il job parte, così una
 * modifica arrivata a scrittura già avviata produce una nuova scrittura, e il file finale riflette
 * l'ultimo stato. Un job rilasciato da `WithoutOverlapping` non è ancora partito e tiene il posto.
 *
 * Il lock sta su redis e non sullo store di default: il job si accoda dentro transazioni di Nova,
 * e con `CACHE_STORE=database` il lock farebbe fallire Postgres (trappola del package, oc:8564,
 * errore `25P02`).
 *
 * `uniqueFor` di 600 s copre la vita massima di un job in attesa del lock (25 rilasci da 10 s, 3
 * backoff da 30 s e un timeout da 120 s: circa 460 s): se un job si perde, la traccia non resta
 * bloccata più di così. Il conto non comprende l'attesa in coda: se la coda aws resta ferma per
 * più di 600 s il lock scade, e finché non si svuota i job in attesa possono tornare a essere due.
 *
 * Il nome della classe finisce nei payload in coda: non va rinominata. Coda, costruttore e
 * middleware (chiave `upload-ectrack-to-aws-<id>`) sono quelli del padre.
 */
class UniqueUpdateEcTrackAwsJob extends UpdateEcTrackAwsJob implements ShouldBeUniqueUntilProcessing
{
    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'unique-update-ectrack-aws-'.$this->ecTrack->id;
    }

    public function uniqueVia(): Repository
    {
        return Cache::store('redis');
    }

    /**
     * Libera la traccia quando il job fallisce. Laravel non lo fa per gli `UntilProcessing`
     * (`CallQueuedHandler::failed()`): un job rimandato indietro da `WithoutOverlapping` fino a
     * esaurire i tentativi fallisce senza essere mai partito, e terrebbe il lock fino a 600 s,
     * scartando ogni nuova scrittura della traccia. Se il job era già partito, il lock può essere di
     * un job successivo: liberarlo permette al più un secondo job in attesa, mai una scrittura persa.
     */
    public function failed(?Throwable $exception = null): void
    {
        (new UniqueLock(Cache::store('redis')))->release($this);
    }
}
