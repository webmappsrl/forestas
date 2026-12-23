---
paths:
  - "app/Services/Import/**"
  - "app/Console/Commands/**"
  - "app/Jobs/Import/**"
  - "app/Http/Clients/**"
  - "routes/console.php"
  - "app/Services/RegistroCatastale/**"
---

# Trappole: import da Sardegna Sentieri

**`sardegnasentieri:import` è DEPRECATO in tutto e per tutto**, con ogni sua opzione (`--reset` e
`--only=aree` compresi): il suo codice non si modifica, per nessun motivo. Vale anche per le fonti in
`Source/` e i job `ImportSardegnaSentieri*`. **`SardegnaSentieriImportService` non si usa per
sviluppo nuovo**: il codice nuovo non lo modifica e non lo chiama. Drupal viene dismesso, la sorgente del dato è forestas e in produzione
l'import non si lancia. Una funzionalità nuova va in un command a sé, e non si adatta l'import
perché ne tenga conto, nemmeno se un import lanciato a mano la cancellerebbe: si scrive nella
documentazione cosa rilanciare dopo (oc:9182). Le trappole qui sotto servono a capire i dati che
l'import ha già scritto, non a svilupparlo.

Forestas usa un import custom da Sardegna Sentieri (piattaforma Drupal), **non** l'import standard
da GeoHub. Comando `sardegnasentieri:import`, service
`app/Services/Import/SardegnaSentieriImportService.php`, fonte dei dati
`app/Services/Import/Source/SardegnaSentieriDatabaseSource.php` (la copia del DB Drupal), job in
`app/Jobs/Import/`. `SardegnaSentieriClient` scarica solo i GPX.

- **Il flusso GeoHub del package (`ImportTaxonomyActivityJob`, `ImportTaxonomyJob`,
  `wm-geohub-import.php`) non è usato qui**: indagando un bug su tassonomie, POI o track si perde
  tempo a leggerlo — la causa sta in `SardegnaSentieriImportService` (oc:8489)
- **`--reset` fa `TRUNCATE ... RESTART IDENTITY CASCADE` globale** su `ec_tracks`, `ec_pois` e i tipi
  di POI, non una cancellazione selettiva per `app_id`: su Forestas è innocuo perché l'app è
  una sola (`SardegnaSentieriImportService::IMPORT_APP_ID` = 1), diventerebbe un problema con più
  app nello stesso database (oc:8489). **Le attività invece non si troncano**: si cancellano a mano
  solo le righe di tracce e POI in `taxonomy_activityables` e `layerables`, e le relazioni dei layer
  restano (oc:8827)
- **L'import scrive le attività delle tracce senza eventi sul pivot**: i layer li ricalcola solo
  `RecalculateSardegnaSentieriLayersJob` nella catena di fine batch, prima del reindex. Un nuovo
  percorso che scrive attività sulle tracce fuori da quel batch deve accodarlo, altrimenti layer e
  `properties.layers` restano vecchi — vedi
  [docs/knowledge/8806-filtro-ec-tracce.md](../../docs/knowledge/8806-filtro-ec-tracce.md) (oc:8827)
- **Un layer di tipologia senza termini viene saltato dal ricalcolo**, e resta una mappa vuota.
  Dal modello unico i layer si legano ai termini di «Tipo percorso», non più alle attività
  storiche, e `sardegnasentieri:configure-layers` lo fa l'import a **ogni** giro, con o senza
  `--reset`: non c'è niente da lanciare a mano, e una modifica ai filtri dei layer fatta in Nova
  viene sovrascritta all'import successivo. Un layer assente su quell'ambiente viene saltato con un
  avvertimento, non fa fallire gli altri — vedi
  [docs/knowledge/8806-filtro-ec-tracce.md](../../docs/knowledge/8806-filtro-ec-tracce.md) (oc:8827, oc:8910, oc:9086)
- **Mai passare `--fresh` a `sardegnasentieri:configure-taxonomy-terms` da un percorso
  automatico**: svuota `taxonomy_terms`, e `taxonomy_termables` cade in cascata portando via anche
  le relazioni dei layer, che con l'import non c'entrano. I termini rinascono con id nuovi e i layer
  restano senza filtri. L'allineamento senza opzioni fa già tutto: cerca per `identifier`, e le
  righe fuori elenco le tolgono `renameIdentifiers()` e `removeRetired()` (oc:8910)
- **Nessun ambiente importa da solo, e nessuno scheduling va rimesso in `routes/console.php`**:
  forestas è la sorgente del dato, e un import che riparte da solo riscriverebbe il lavoro fatto
  in Nova. `NoImportScheduleTest` lo verifica. Il comando si lancia a mano, mai in produzione — vedi
  [docs/knowledge/ambienti-e-import.md](../../docs/knowledge/ambienti-e-import.md) (oc:9139)
- **`--reset` porta via anche ciò che non viene da Drupal**, per vincolo a cascata: la storia dei
  cambi di stato dei codici e le istanze di accatastamento. È **deliberato**: tronca esplicitamente
  anche `trail_applications`, che altrimenti sopravvivrebbe ai codici che aveva riservato lasciando
  istanze orfane, e i codici `reserved` non sono ricalcolabili da nessun comando. Su un ambiente con
  dati veri `--reset` non si lancia (oc:8489, oc:8607, oc:9139)
- **Senza `--reset` l'import non cancella**: marca i record spariti alla fonte con
  `properties->forestas->deleted_from_source = true` (oc:8489)
- **Il comando accoda e ritorna: quando termina, il database è ancora vuoto.** Nulla che dipenda
  dai dati importati va agganciato alla sua fine — va agganciato alla fine dei job. È il difetto
  che lasciava il Catasto senza anomalie dopo ogni reset:
  [docs/knowledge/import-asincrono-e-anomalie.md](../../docs/knowledge/import-asincrono-e-anomalie.md) (oc:8607)
- **I job di import stanno sulla coda `sardegnasentieri-import`, non su `default`.** Sulla `default`
  finivano dietro il post-processing che l'import stesso accoda — migliaia di conversioni immagine
  per ogni run — quindi un job ritentato rientrava in fondo e girava ore dopo, tenendo il batch
  aperto e il ricalcolo delle anomalie fermo con lui. La coda ha un supervisor suo in
  `config/horizon.php`: aggiungerne uno senza dichiarare il supervisor significa accodare job che
  nessuno lavora (oc:8607)
- **Due job che importano tracciati dello stesso tipo creano la stessa tassonomia insieme.**
  `sentiero` arriva da centinaia di tracciati, e un `firstOrNew` seguito da un `save` sono due
  passi: il secondo job viola l'unicità su `identifier` e muore. Le tassonomie si creano con
  `insertOrIgnore` più rilettura, non catturando l'eccezione — sotto transazione Postgres la
  aborta, e la rilettura fallirebbe con essa (oc:8607)
- **Dopo aver modificato un job, riavvia Horizon** (`docker restart horizon-<progetto>`): i worker
  tengono in memoria le classi vecchie, e una modifica appena scritta non ha effetto finché non
  ripartono (oc:8607)
- **In locale `--reset` si ferma sulla guardia del backup**, perché il disco `wmdumps` punta a un
  bucket S3 irraggiungibile dalla macchina: per provarlo si punta il disco al minio del container
  (`AWS_DUMPS_ENDPOINT`, `AWS_DUMPS_USE_PATH_STYLE_ENDPOINT` nel `.env`, non tracciato) e si crea
  il bucket `wmdumps` (oc:8607)
- **L'import scrive il codice del sentiero in `properties['ref']`** e il catasto lo legge da lì: il
  service non è parametrizzato, cambiare quella chiave richiede di aggiornare
  `WM_TRAIL_LEGACY_CODE_PROPERTY` — vedi [docs/knowledge/catasto-sentieri.md](../../docs/knowledge/catasto-sentieri.md) (oc:8489)
- **L'import riporta titoli e `ref` di Drupal** anche sulle tracce che hanno già un codice nel
  registro: dopo, si rilancia `forestas:clean-track-titles` —
  [docs/howto/pulire-i-titoli-delle-tracce.md](../../docs/howto/pulire-i-titoli-delle-tracce.md) (oc:9160)
- **Il job del registro catastale non aspetta il normalize senza `--reset`**: con `--reset`
  parte solo dopo un normalize riuscito, ma nell'import incrementale (senza `--reset`) parte
  **sempre**, a ogni giro: a fine batch, o subito dal comando se non c'è nessun job da accodare,
  perché lì non c'è un troncamento da ricalcolare prima. Con `--only`, e con `--reset` senza job,
  non parte:
  [docs/knowledge/registro-catastale.md](../../docs/knowledge/registro-catastale.md) (oc:8539)
- **`REGISTRO_CATASTALE_URL` va aggiunta a mano anche nel `.env` di ogni server**: non è coperta
  dal gate di `WM_TRAIL_REGISTRY_ENABLED`, e senza di essa il job del registro fallisce in lettura
  a ogni giro (oc:8539)
- **Un sentiero importato non ha lunghezza, dislivello, tempi né quote, ed è voluto**: l'import non
  scrive `manual_data` e non accoda il DEM. Non rimettere la mappatura dai campi di Drupal né
  accodare la catena DEM dall'import — a ogni `--reset` ricalcolerebbe tutti i sentieri:
  [docs/knowledge/8641-import-sardegna-sentieri-non-scrive-manual-data.md](../../docs/knowledge/8641-import-sardegna-sentieri-non-scrive-manual-data.md) (oc:8641)
- **La copia Drupal non c'è per forza**: prima di scrivere codice su
  `DB::connection('sardegnasentieri')` verifica che il container `mysql-sardegnasentieri-dump`
  sia acceso e caricato — vedi
  [docs/knowledge/copia-database-drupal.md](../../docs/knowledge/copia-database-drupal.md) (oc:8705)
- **Uno script che legge la copia Drupal dall'host usa sempre `127.0.0.1:3307`**, in locale come su
  UAT: per lavorare dal locale sulla copia di UAT si spegne il container locale e si apre il tunnel
  sulla 3307, mai su un'altra porta — vedi
  [docs/howto/copia-database-drupal.md](../../docs/howto/copia-database-drupal.md) (oc:8706)
- **Le bozze non si importano: non togliere `status = 1` da `changedList()` né
  `withoutDraftTranslations()` da `record()`**: le bozze tornerebbero sul sito e nell'app, con gli
  slug doppi. Una query nuova sui nodi filtra `status = 1` sulla riga `default_langcode = 1`, e un
  dato preso dal record ha già perso le traduzioni in bozza (oc:8999)
- **Il reindex di fine import non toglie le voci delle tracce sparite**: lo fa
  `PruneStaleTrackSearchDocumentsJob`, accodato da `CalculateNearbyTracksJob::regenerateOutputs()`.
  Un nuovo percorso che rigenera l'indice dopo un reset deve accodarlo anche lui, altrimenti gli id
  in più restano nella lista come doppioni dell'import prima (oc:8999)
- **Date della copia convertite in PHP, mai con `FROM_UNIXTIME`**: usa il fuso della sessione
  MySQL, e un `changed` spostato di un'ora fa reimportare tutto al primo giro (oc:8900)
- **URL dei file codificati segmento per segmento con `rawurlencode`**: l'URL è la chiave con cui
  `SardegnaSentieriMediaSyncService` riconosce un'immagine già scaricata, e un carattere diverso
  le fa cancellare e riscaricare tutte (oc:8900)
- **Gli enti sono uno specchio di Drupal**: l'import li riscrive quando cambia il loro `changed`,
  svuotando anche i campi svuotati là; una modifica fatta in Nova si perde al primo import che
  trova l'ente cambiato in Drupal, e a ogni `--reset`. Con Drupal congelato (oc:9139) succede solo
  se qualcuno lancia l'import a mano (oc:8513)
- **Il `--reset` svuota `enteables` ma non `entes`**: i collegamenti non hanno chiavi esterne e
  dopo `RESTART IDENTITY` punterebbero ai tracciati nuovi con lo stesso id; gli enti restano con il
  loro id e le loro immagini e vengono riscritti tutti (oc:8513)
- **Un dato di Drupal che l'import non usa ancora si prende dal record completo**
  (`SardegnaSentieriDatabaseSource::record()`), non con una query nuova: `DrupalRecordReader` legge
  già tutti i campi del tipo e le entità richiamate — vedi
  [docs/knowledge/copia-database-drupal.md](../../docs/knowledge/copia-database-drupal.md) (oc:8900)
- **L'import salva gli enti con `saveQuietly()`, che salta Scout**: chi cambia un ente fuori da
  `importOrUpdateEnte` e da `markRemovedEnti` deve chiamare `searchable()` / `unsearchable()` da sé,
  altrimenti la ricerca degli enti resta vecchia (oc:8965)
- **Il passo delle aree geografiche gira a ogni esecuzione, con e senza `--reset`, e i layer che
  crea nascono vuoti.** `--only=aree` gira senza la copia Drupal e non si combina con `--reset`.
  Un nuovo percorso che crea quei layer fuori dalla catena di fine batch deve accodare
  `SyncTaxonomyWhereJob` → `RecalculateSardegnaSentieriLayersJob` → `RegenerateTaxonomyWhereOutputsJob`,
  come fa il comando: altrimenti restano vuoti e la ricerca non trova i loro percorsi — vedi
  [docs/knowledge/9001-aree-geografiche-nell-import.md](../../docs/knowledge/9001-aree-geografiche-nell-import.md) (oc:9001)
- **Un ERROR `[registro-catastale] Foglio saltato` nel log `import` è previsto per il foglio
  «Galleria»**: Google non lo esporta in CSV (400 dal 01/12). Un foglio che non si scarica si salta,
  e il registro si ferma solo se non se ne scarica nessuno — vedi
  [docs/knowledge/registro-catastale.md](../../docs/knowledge/registro-catastale.md) (oc:9105)
- **Il registro scrive lunghezza e tempi dei sentieri in SQL, e reindicizza da sé**
  (`RegistroCatastaleImporter::run()`, dopo la transazione): un nuovo percorso che li scrive fuori
  da lì deve chiamare `searchable()`, altrimenti la lista del sito e dell'app mostra i km vecchi. Il
  file del dettaglio su AWS invece il registro non lo rigenera — vedi
  [docs/knowledge/registro-catastale.md](../../docs/knowledge/registro-catastale.md) (oc:9105)
- **Dopo un import a mano il `config.json` va rigenerato a mano, a batch chiuso**: gli observer lo
  riscrivono a metà import e l'ultima copia può avere i filtri incompleti, e da oc:9139 non c'è più
  la rigenerazione delle 08:00 — vedi
  [docs/howto/import-sardegna-sentieri-a-mano.md](../../docs/howto/import-sardegna-sentieri-a-mano.md) (oc:9105, oc:9139)
