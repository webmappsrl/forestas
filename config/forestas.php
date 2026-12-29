<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Password dell'utente Admin Team
    |--------------------------------------------------------------------------
    |
    | Usata da SardegnaSentieriSeeder per creare team@webmapp.it. Se vuota il
    | seeder non crea l'utente. Va letta da qui e non con env(): con la
    | configurazione in cache (`php artisan optimize`) env() fuori da config/
    | restituisce null. Oggi il deploy non la mette in cache (oc:9142).
    |
    */

    'admin_password' => env('APP_ADMIN_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Token del sito WordPress (oc:8965)
    |--------------------------------------------------------------------------
    |
    | Segreto condiviso con il sito WordPress per le rotte che chiama (oggi
    | `api/v1/entes`), verificato da VerifyWpApiToken. Vuoto: le rotte rispondono
    | 403. Va impostato nel `.env` del server.
    |
    */

    'wp_api_token' => env('WP_API_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Indirizzo del sito WordPress (oc:8982)
    |--------------------------------------------------------------------------
    |
    | Base del rimando stampato nel QR code delle schede PDF:
    | `<base>/?wmwp_detail=track|poi&wmwp_id=<id>`, che il plugin del sito
    | risolve nella pagina di dettaglio. Solo schema e dominio, es.
    | `https://www.sardegnasentieri.it`. Vuoto: schede senza QR code.
    |
    | È anche l'indirizzo della voce «Scheda completa» fra i link delle tracce
    | nella app (oc:9240): vuoto toglie anche quella. Sta scritto nei file delle
    | tracce, che vanno rigenerati quando il dominio cambia.
    |
    */

    'website_url' => env('FORESTAS_WEBSITE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Dizionario delle traduzioni per i TaxonomyPoiType
    |--------------------------------------------------------------------------
    |
    | Percorso al file usato da SyncTaxonomyPoiTypeTranslationsCommand quando
    | non viene passata l'opzione da riga di comando.
    |
    */

    'taxonomy_poi_types_dictionary' => env('TAXONOMY_POI_TYPES_DICTIONARY'),

    /*
    |--------------------------------------------------------------------------
    | Registro catastale dei sentieri (oc:8539)
    |--------------------------------------------------------------------------
    |
    | Il file Google che Forestas mantiene con il CAI, condiviso con chi ha il
    | link. Solo l'URL: i fogli si ricavano a ogni giro.
    |
    */

    'registro_catastale' => [
        'url' => env('REGISTRO_CATASTALE_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sardegna Sentieri: file dalla copia del DB Drupal (oc:8900)
    |--------------------------------------------------------------------------
    |
    | La copia ha solo il percorso dei file (`public://...`): l'URL si ricostruisce
    | su questa base e il file si scarica da lì. Il default è il sito pubblico,
    | così nessun server deve aggiungere la variabile al `.env`; si cambia il
    | giorno in cui i file di Drupal vengono spostati.
    |
    */

    'sardegnasentieri' => [
        'files_url' => env('SARDEGNASENTIERI_FILES_URL', 'https://www.sardegnasentieri.it/sites/default/files'),

        // I vocabolari Drupal da cui si prendono le immagini delle tassonomie. Due elenchi perché
        // le due destinazioni sono tabelle diverse: i termini di `taxonomy_terms` dichiarano il
        // term id in `properties->source->drupal_tid`, le `TaxonomyActivity` in
        // `properties->source_id`, e su `tipologia_sentieri` più termini Drupal confluiscono nella
        // stessa attività. Aggiungere un vocabolario è una riga, non codice nuovo (oc:9080).
        'taxonomy_image_vocabularies' => ['tipologia_itinerari'],
        'activity_image_vocabularies' => ['tipologia_sentieri'],

        // Il lock che scripts/drupal-dump-reload.sh tiene durante la ricarica
        // della copia: lo script lo scrive in storage/drupal-dump/ sull'host,
        // che è la stessa cartella vista dal container.
        'reload_lock_path' => storage_path('drupal-dump/reload.lock'),

        // Dove sardegnasentieri:compare-source salva le risposte delle API.
        'compare_cache_path' => storage_path('app/sardegnasentieri-compare-cache'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Intervalli dei tre valori di inclusività (oc:8910)
    |--------------------------------------------------------------------------
    |
    | AF accessibilità fisica, AA presenza di ausili, AD accessibilità digitale:
    | li compila un operatore in Nova, estremi compresi. Come le classi qui sotto,
    | il Tavolo Tecnico Regionale può cambiarli ogni anno, quindi stanno qui e non
    | sparsi fra il campo Nova, la sua etichetta e le regole di validazione.
    |
    | Da qui nascono il controllo lato server e il minimo e massimo del campo: il
    | secondo da solo è solo un attributo del campo nel browser, che una richiesta
    | fuori dall'interfaccia scavalca senza accorgersene.
    |
    */

    'inclusivity_ranges' => [
        'physical' => ['min' => 11, 'max' => 55],
        'aids' => ['min' => 1, 'max' => 23],
        'digital' => ['min' => 0, 'max' => 22],
    ],

    /*
    |--------------------------------------------------------------------------
    | Classi di inclusività A1-A6 (oc:8910)
    |--------------------------------------------------------------------------
    |
    | Intervalli del punteggio (somma dei tre valori, da 12 a 100), estremi compresi.
    | Il Tavolo Tecnico Regionale può cambiarli ogni anno. Le classi già scritte
    | nell'indice Elasticsearch non si aggiornano da sole: dopo una modifica serve
    | un reindex (basta quello normale, il mapping non cambia).
    |
    | ATTENZIONE: solo A1 e A2 vengono dalla call; le soglie di A3-A6 sono
    | provvisorie, da sostituire con quelle del regolamento regionale.
    |
    */

    'inclusivity_classes' => [
        'A1' => ['min' => 80, 'max' => 100],
        'A2' => ['min' => 57, 'max' => 79],
        'A3' => ['min' => 43, 'max' => 56],
        'A4' => ['min' => 29, 'max' => 42],
        'A5' => ['min' => 15, 'max' => 28],
        'A6' => ['min' => 0, 'max' => 14],
    ],

    /*
    |--------------------------------------------------------------------------
    | Collegamenti ai sistemi che circondano il catasto (oc:9159)
    |--------------------------------------------------------------------------
    |
    | Indirizzi che la dashboard di Nova offre a chi entra nel catasto: il sito
    | Drupal dismesso tenuto in sola lettura, la web app e il sito WordPress.
    | Cambiano per ambiente — locale, dev, UAT e produzione puntano a sistemi
    | diversi — quindi vivono nel `.env` e non qui.
    |
    | Vuoto significa nessun collegamento: un ambiente non configurato non manda
    | nessuno sulla produzione del cliente per sbaglio. Il sito prende il valore
    | di FORESTAS_WEBSITE_URL, la variabile del QR code, perché nel `.env` è
    | scritto `FORESTAS_LINKS_WEBSITE="${FORESTAS_WEBSITE_URL}"`: il legame sta
    | dove si legge, e il giorno che il QR dovesse puntare altrove basta dare a
    | questa un valore suo.
    |
    */

    'links' => [
        'legacy' => env('FORESTAS_LINKS_LEGACY'),
        'webapp' => env('FORESTAS_LINKS_WEBAPP'),
        'website' => env('FORESTAS_LINKS_WEBSITE'),
    ],

];
