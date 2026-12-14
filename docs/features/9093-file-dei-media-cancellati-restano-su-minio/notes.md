> Ticket: oc:9093

# Note di lavorazione

**Impronta dell'overview approvata:** `539b9de16719f7a44b7388642ebb3ea61cc73f7a`

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano

- **Task 3 — la guardia della lista vuota scatta solo se c'e' qualcosa da proteggere.** Se nessun
  media porta ancora il nid, `handOverImportedMedia()` esce subito senza interrogare la fonte: non
  c'e' niente da cancellare ne' da staccare. Senza questa condizione un reset su un archivio
  ancora privo di nid — il primo dopo il rilascio, e ogni test che usa una fonte finta vuota — si
  sarebbe fermato con un ERROR.
- **Task 4 — niente `--min-age-hours`.** Al suo posto il command non tocca le cartelle il cui id
  e' piu' alto dell'id massimo della tabella `media`: un media creato da un import in corso ha
  sempre un id nuovo, quindi la sua cartella e' protetta per costruzione. La data su S3 non esiste
  per una cartella, e leggerla file per file su 130.000 cartelle sarebbe costato ore.
- **Task 2 — `mediaForSource()` comprende anche i media del contenuto che non hanno ancora il
  nid.** Senza quell'insieme, al primo giro i media gia' scaricati non verrebbero riconosciuti e
  sarebbero riscaricati tutti anche quando sono ancora attaccati al contenuto giusto.
- **`ImportResetGuardsTest` aggiornato**: invocava `resetData()` via Reflection e la firma ora
  prende la fonte e il `runId`.

## Decisioni

- **Il disegno è cambiato durante la pianificazione, due volte.** La prima versione reclamava i
  media per nid lasciandoli attaccati dov'erano, e accettava come limite noto che le foto di un
  contenuto sparito da Drupal restassero visibili sul contenuto che ne aveva ereditato l'id. Il
  dev ha proposto di staccare tutti i media all'inizio del reset e cancellare alla fine quelli non
  riassegnati. Un consulente interpellato sui due disegni ha scartato entrambi: il distacco del
  secondo è giusto, ma la cancellazione «a fine import» confonde il contenuto sparito con il job
  caduto, e il batch è `allowFailures()`. Da qui il disegno adottato: cancellazione all'inizio,
  confrontando i nid con quelli che la fonte elenca, poi distacco, poi reclamo.
- **`model_id = 0` come sentinella, niente migration.** `model_id` e `model_type` sono `not null`
  e la create di `media` sta nel package: una colonna nullable andrebbe propagata a tutti gli
  shard e applicata a mano su UAT, per uno stato che dura le ore di un import.
- **Niente backfill del nid sui media esistenti.** Il primo reset dopo il rilascio li riscarica
  un'ultima volta e scrive la chiave; su dev e UAT quel giro avviene comunque ogni notte.
- **`resetData()` interroga la fonte da sé.** Gira alla riga 186 del command, prima dei metodi
  che costruiscono la lista dei nid, quindi chiama `getPoiList()`, `getTrackList()` e
  `getEnteList()` che verranno richiamate poco dopo. Tre letture di elenco in più su un reset da
  tre quarti d'ora.
- **Il conteggio dei media senza nid sta nel command di pulizia, non a fine import.** Nel
  `finally` del batch i job dei media sono ancora in coda — li lancia il job della traccia con un
  `dispatch()` semplice, fuori dal batch — quindi lì il numero sarebbe sempre sbagliato.

## Bug trovati

- **PHPStan non gira in parallelo nel container**: il worker muore su
  `build/phpstan/cache/nette.configurator`, che non riesce a scrivere. Non dipende da questo
  lavoro. I file toccati sono stati verificati in modalita' sequenziale (`--debug`) e non hanno
  errori.
- **Tre test dei media nel package non sono eseguibili**: `LayerLogoMediaTest`,
  `LayerMediaObserverTest` e `UserAvatarMediaTest` importano `Tests\TestCase`, che nel package non
  esiste (li' e' `Wm\WmPackage\Tests\TestCase`). Preesistente, non toccato.

## I media che non vengono da Drupal

Il sync e il reset agiscono **solo** sui media che portano `sardegnasentieri_import`: tutto il
resto — loghi dei layer, immagini di termini e attivita', allegati delle istanze del Catasto, foto
caricate a mano in Nova — non viene ne' cancellato, ne' staccato, ne' riusato. In locale sono 103
e dopo la pulizia sono ancora tutti al loro posto.

Nel command di pulizia quel filtro non c'e', e non puo' esserci: una cartella senza riga non dice
piu' da dove veniva, perche' l'origine sta nei `custom_properties` della riga cancellata. Li' il
criterio e' un altro e non riguarda Drupal: si toglie cio' che nessuna riga rivendica, qualunque
ne fosse la provenienza.

**Limite noto, deciso dal dev il 14/12:** 33 media non importati hanno la riga e puntano a un
modello che il `TRUNCATE` ha portato via — 31 allegati di istanze e 2 foto caricate a mano su
tracce (misura sul DB locale). Nessuno li tocca: il command salva i file perche' la riga c'e', e
il nid non li riguarda. Il reset notturno li porta via con le loro tabelle, e quando il reset
sara' spento il caso non si presentera' piu'. Nessun ticket.

## Decisioni

- **Gli allegati delle istanze si cancellano sempre al reset** (dev, 14/12): «quelle legate a
  trailapplication le puoi cancellare tutte sempre». `resetData` tronca `trail_applications` con
  `RESTART IDENTITY` (oc:8607) e i suoi media non hanno una chiave esterna che li segua: in locale
  ne erano rimasti 46 appesi a id che la prossima istanza avrebbe ricevuto. Aggiunto
  `deleteTrailApplicationMedia()`, chiamato prima di quel `TRUNCATE`, con due test in
  `ResetMediaHandoverTest`. Non e' un requisito dell'overview: e' lo stesso difetto del riciclo
  degli id su dati che non vengono da Drupal.

- **Il distacco riguarda solo tracce e POI** (dev, 14/12, su consulenza esterna): sono le sole
  tabelle che il reset tronca con `RESTART IDENTITY`, quindi le sole in cui un id torna libero.
  `entes` non si tronca — il reset svuota `enteables`, non gli enti (oc:8513) — e staccare un logo
  lo rendeva invisibile fino al job del suo ente, per sempre se quel job non girava. Il 14/12 in
  locale sono rimasti cosi' 68 loghi con `model_id = 0`.
- **Il morph dei media e' quello dello shard**, `App\Models\EcTrack` e `App\Models\EcPoi`: il
  comando importa le classi del package, e un filtro scritto con `EcTrack::class` non avrebbe
  trovato nulla, disattivando in silenzio cancellazione e distacco. I test allineano il
  `model_type` a quello di produzione, perche' la factory istanzia il modello del package.

- **I residui senza nid si cancellano nel reset, non nel command** (dev, 14/12): «falla». Sono i
  media importati prima che il nid esistesse, rimasti su un id che il troncamento non ha piu'
  assegnato — 266 in locale, 565 MB. Nessuno li reclama e il command di pulizia salta i loro file
  perche' la riga c'e'. `handOverImportedMedia` e' l'unico momento in cui «il contenuto non
  esiste» significa qualcosa: dopo il `TRUNCATE` lo sembrerebbero tutti. Passano dalla stessa
  guardia del 20% delle altre cancellazioni, e l'insieme si svuota da se', perche' ogni media
  nuovo nasce con il nid. Proposta arrivata dalla consulenza esterna, che la preferiva al command
  per il tempismo: il primo reset dopo il rilascio li crea, il secondo li toglie.

## Prove

- **Pulizia vera sul MinIO locale (14/12):** 69.565 cartelle rimosse, nessuna saltata. Alla fine
  le cartelle sul bucket sono 5.592, esattamente quante le righe `media`, e un secondo dry-run
  dice «Cartelle senza riga: 0». La cartella `forestas/1/media` e' passata da 51 GB (misurati a
  meta' pulizia) a 14 GB, con 81.439 file per 5.592 media, cioe' circa 14 a testa fra originale e
  thumbnail.
- **Dry-run sul MinIO locale (14/12):** 75.157 cartelle sul bucket contro 5.592 righe `media`,
  69.565 cartelle senza riga (93%). Le guardie sono passate e il comando non ha toccato niente.
  Stampa anche i due conteggi del passaggio: 5.489 media importati senza nid, 0 staccati.
- **Suite:** `tests/Feature/Import` e `tests/Feature/Media` di forestas, 398 test passati e 9
  saltati; `tests/Feature/Media` del package, 6 passati. Il test del package fallisce rimettendo
  lo slash, quindi copre davvero il difetto.

## Follow-up

- **Il controllo sullo spazio libero del disco**, terza voce del «Da fare» del ticket, resta da
  fare come lavoro di infrastruttura che riguarda tutti gli shard.
- **Il reindex di `ec_tracks` interrotto il 01/12**: l'indice `ec_tracks_1796146866` contiene 6
  documenti contro i 776 del precedente.
- **Dopo l'ultimo import da Drupal, contare le righe `media` con `model_id = 0`**: finché
  l'import gira i media staccati si riassorbono da soli, dopo la dismissione no.
- **Gli altri 13 call site di `StorageService::getShardBasePath()`** continuano a ricevere il
  prefisso con lo slash iniziale: non sono stati esaminati, e il difetto corretto nel package
  riguarda solo il path generator dei media.
