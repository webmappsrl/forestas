<?php

use App\Services\Import\SardegnaSentieriImportService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Allineamento con Sardegna Sentieri.
 *
 * Due regimi, scelti da un interruttore esplicito e non dal nome
 * dell'ambiente.
 *
 * Il nome non serve: i due server si chiamano `develop` e `production` — il
 * collaudo gira come `production` perche' un vero ambiente di produzione non
 * esiste ancora. Legare il troncamento a quei nomi vorrebbe dire che, il
 * giorno in cui la produzione vera nascera', erediterebbe la regola e si
 * cancellerebbe i dati ogni notte. (Il codice precedente cercava `staging`,
 * che non e' il nome di nessuno dei due: il ramo con `--reset` non e' mai
 * scattato.)
 *
 * Con l'interruttore acceso (server di sviluppo e collaudo): una volta al
 * giorno si cancella tutto ciò che viene dall'importazione e lo si riprende
 * da capo, così la piattaforma è lo specchio di Drupal — ciò che il gestore
 * ha eliminato alla fonte sparisce anche qui, cosa che un'importazione
 * incrementale non saprebbe fare.
 *
 * Spento (produzione, e le macchine di sviluppo): importazione oraria
 * incrementale, che aggiorna senza distruggere.
 *
 * Nota (oc:8999): in produzione non è previsto nessun import. L'import serve
 * a tenere dev e collaudo allineati a Drupal durante il lavoro, e in
 * produzione resterà l'ultima copia importata: al passaggio in produzione lo
 * schedule orario va spento.
 */
if (env('SARDEGNASENTIERI_DAILY_RESET', false)) {
    // Il ricalcolo delle anomalie non sta più qui. Stava in un `->then()`
    // che partiva alla fine del comando, ma il comando accoda i job e ritorna:
    // il normalize leggeva un archivio ancora vuoto e scriveva zero anomalie
    // senza segnalare nulla. Ora è agganciata al batch dei job, dentro il
    // comando, che è l'unico punto a sapere quando l'archivio è completo
    // (oc:8607).
    Schedule::command('sardegnasentieri:import --reset')->dailyAt('06:00');

    // Il config.json dell'App lo scrivono gli observer del package a ogni modifica, quindi
    // durante l'import anche a metà: una copia scritta a metà può avere fra i filtri una sola
    // attività. Alle 08:00 l'import è finito da un pezzo (sul dev, il più lento, verso le
    // 06:45) e la copia si riscrive intera. A orario e non a fine catena per decisione di
    // Giuseppe allo scrum del 30/11; solo con il reset, l'unico regime che svuota e riscrive
    // tutto ogni notte (oc:9105).
    Schedule::job(new UpdateAppConfigJob(SardegnaSentieriImportService::IMPORT_APP_ID))->dailyAt('08:00');
} else {
    Schedule::command('sardegnasentieri:import')->hourly();
}
