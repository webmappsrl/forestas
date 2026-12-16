<?php

declare(strict_types=1);

namespace App\Jobs\Import;

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\EcTrack;
use App\Services\Import\SardegnaSentieriMediaSyncService;
use App\Support\RelatedTrackCards;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class ImportSardegnaSentieriTrackMediaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    /**
     * @param  list<array{url: string, autore: string, credits: string, caption?: string, order: int}>  $items
     * @param  list<array{url: string, title: string, order: int}>  $attachments
     * @param  list<array{url: string, title: string, order: int}>  $videos
     */
    public function __construct(
        public readonly int $ecTrackId,
        public readonly array $items,
        public readonly array $attachments = [],
        public readonly array $videos = [],
    ) {
        $this->onQueue('aws');
    }

    /**
     * Mai due esecuzioni insieme sullo stesso contenuto (oc:8932).
     *
     * Il `timeout` di questo job e' 300 s, ma la coda riconsegna dopo 90 s
     * (`queue.connections.redis.retry_after`): la seconda esecuzione parte mentre la prima sta
     * ancora scaricando, e `syncOne()` riconosce i file gia' presi leggendo i media che il
     * modello ha in memoria — due esecuzioni non si vedono fra loro e scaricano entrambe. Cosi'
     * sono nate 120 righe doppie su 57 file, alcune senza la didascalia.
     *
     * Si scarta il doppione invece di rimetterlo in coda: il lavoro lo sta gia' facendo
     * l'esecuzione in corso. Il lock scade da se' poco dopo il timeout, cosi' un worker morto
     * davvero non blocca il contenuto fino al giro dopo.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping(self::class.'-'.$this->ecTrackId))
                ->dontRelease()
                ->expireAfter($this->timeout + 60),
        ];
    }

    public function handle(SardegnaSentieriMediaSyncService $sync): void
    {
        $track = EcTrack::query()->find($this->ecTrackId);
        if ($track === null) {
            return;
        }

        // Senza aggiornare le card dei correlati foto per foto: a fine import si rigenerano tutti
        // i file (oc:8959).
        RelatedTrackCards::withoutRefresh(fn () => $sync->syncImportedImages($track, $this->items));

        // Subito dopo le foto e prima dei file pesanti: EcTrackResource deve includere gli URL media,
        // e lo scaricamento di allegati e video (fino a 78 MB) può portare il job a sforare il timeout:
        // l'upload AWS non deve restarne travolto.
        UniqueUpdateEcTrackAwsJob::dispatch($track);

        $sync->syncImportedFiles($track, SardegnaSentieriMediaSyncService::ATTACHMENTS_COLLECTION, $this->attachments);
        $sync->syncImportedFiles($track, SardegnaSentieriMediaSyncService::VIDEOS_COLLECTION, $this->videos);

        // Seconda scrittura, a contenuto completo: la prima e' avvenuta prima dei file pesanti e
        // porta solo le foto, quindi allegati e video non entrerebbero mai nel file — fino al
        // giro di import successivo, che li troverebbe gia' scaricati e non riscriverebbe niente.
        UniqueUpdateEcTrackAwsJob::dispatch($track);

        // Le card delle tracce vicine: le foto si sincronizzano dentro `withoutRefresh()`,
        // contando sulla passata di fine import. Ma questo job gira fuori dal batch, e se le foto
        // arrivano dopo quella passata i file di chi mostra questa traccia fra i correlati
        // restano con la card vecchia. Il job e' unico per traccia, quindi non si accumula.
        RelatedTrackCards::refresh($track->id);
    }

    /**
     * L'ultimo tentativo fallito, timeout compresi.
     *
     * Senza, una traccia le cui foto sono arrivate ma i cui video hanno fatto sforare il job
     * resterebbe con il file scritto a meta' e nessuno a rimetterlo a posto: il giro dopo i media
     * risultano gia' presi e non si riscrive niente. Non ripara il contenuto mancante, ma
     * riallinea il file a cio' che la traccia ha davvero.
     */
    public function failed(\Throwable $exception): void
    {
        $track = EcTrack::query()->find($this->ecTrackId);

        if ($track !== null) {
            UniqueUpdateEcTrackAwsJob::dispatch($track);
        }
    }
}
