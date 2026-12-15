<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Qui stava l'allineamento automatico con Sardegna Sentieri: il troncamento
 * notturno con `sardegnasentieri:import --reset` alle 06:00, la riscrittura del
 * `config.json` dell'App alle 08:00 e, sull'altro ramo, un import incrementale
 * ogni ora. Tolto tutto alla messa in produzione.
 *
 * Drupal viene dismesso e forestas diventa la sorgente del dato: un import che
 * riparte da solo riscriverebbe sopra il lavoro fatto qui, e il troncamento
 * cancellerebbe anche cio' che da Drupal non viene — la storia dei cambi di
 * stato dei codici e le istanze di accatastamento, che cadono in cascata.
 * Questo vale su ogni ambiente, non solo in produzione: anche dev e UAT, che
 * finora tenevano l'interruttore acceso, da qui in avanti non importano piu' da
 * soli.
 *
 * Il comando `sardegnasentieri:import` resta e si lancia a mano quando serve,
 * con o senza `--reset`. Con questo blocco e' uscita di scena anche la
 * variabile `SARDEGNASENTIERI_DAILY_RESET`, che nessuno legge piu'.
 */
