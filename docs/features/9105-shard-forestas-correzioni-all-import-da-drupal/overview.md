> Ticket: oc:9105
> Stato: approvata il 2026-12-07

# Shard Forestas: correzioni all'import da Drupal

## Cosa cambia

L'import notturno da Sardegna Sentieri (`sardegnasentieri:import --reset`, ogni giorno alle 06:00
su dev e UAT) porta nello shard dati completi e corretti su otto punti:

- il `config.json` dell'App viene rigenerato a import finito, quindi i filtri delle attività sono completi;
- POI e percorsi pubblicano anche l'indirizzo della pagina inglese di Drupal;
- il nome italiano è quello della traduzione italiana;
- le aree hanno la foto originale di Geohub;
- il registro catastale si legge anche quando un foglio del file Google non si scarica;
- i km del registro arrivano nell'indice;
- il titolo degli allegati è quello che Drupal mostra;
- i nomi non hanno spazi all'inizio e alla fine.

## Perché

Il sito WordPress e l'App leggono lo shard, e oggi l'import lascia dati sbagliati o mancanti:

- su dev e UAT dal 01/12 i km sono 0 per 776 percorsi su 776;
- il 07/12 sul dev il `config.json`, scritto alle 06:18 a metà import, ha fra i filtri solo `hiking`
  invece delle 7 attività;
- 14 nodi (12 sentieri e 2 POI) hanno il nome inglese anche in italiano;
- le aree mostrano una foto 400×200;
- 35 percorsi e 48 POI finiscono in cima all'ordine alfabetico per uno spazio o una tabulazione davanti al nome;
- i vecchi link inglesi di Sardegna Sentieri non si possono portare alla pagina nuova.

I dati sono verificati su dev e UAT il 04/12, il `config.json` il 07/12. La rigenerazione del `config.json` nello scheduler,
e non nel cron, è stata decisa da Giuseppe allo scrum del 30/11 (14:41).

## Punto di partenza

- **`config.json`**: lo genera `UpdateAppConfigJob` di wm-package, accodato dagli observer del
  package (`TaxonomyTerm`, layer, tile) a ogni modifica. Durante l'import viene quindi scritto più
  volte, anche a metà. `routes/console.php` pianifica solo l'import delle 06:00; a import finito
  nessuno lo rigenera. Il comando accoda i job e ritorna subito, quindi un `->then()` sullo
  schedule non vede la fine dell'import (oc:8607).
- **Alias**: `SardegnaSentieriDatabaseSource::aliasPath()` sceglie un solo alias da `path_alias` di
  Drupal: l'italiano, se manca quello della lingua originale. `url()` lo mette in
  `properties.forestas.url`, per POI e percorsi. Sulla copia Drupal di UAT del 04/12 l'alias
  inglese pubblicato è diverso dall'italiano per 287 POI su 955, 78 sentieri su 616 e 72 itinerari
  su 160.
- **Lingue**: `SardegnaSentieriDatabaseSource::languages()` mette nella chiave `it` la traduzione
  originale del nodo, anche quando è `en`, e ignora la traduzione italiana di un nodo nato in
  inglese. `titles()` e gli altri testi passano da `byLanguage()`, che usa quelle chiavi.
  Esempio: POI 327 «Tonara town center, GAL BMG itinerary starting point» invece di «Centro abitato
  di Tonara, partenza itinerario GAL BMG».
- **Foto delle aree**: `TaxonomyWhereLayersImportService` copia in `properties.feature_image` della
  Taxonomy Where il `feature_image` del layer nel `config.json` di Geohub (app 32), che per quasi
  tutte le aree è `EcMedia/Resize/400x200/<id>_400x200.jpg`. `LayerService::createLayerFromTaxonomyWhere()`
  di wm-package scarica quell'URL nel media del layer solo quando il layer nasce: su UAT 41 delle 42
  foto dei layer delle aree vengono dalla 400×200, e anche il file originale del media è 400×200
  (layer 45, Sulcis), quindi le conversioni grandi (`thumbnail_1440_500`, `thumbnail_1920_1080`)
  sono ingrandimenti. `api/ec/media/<id>` di Geohub dà l'originale in `properties.url` (media
  21091: 1920×1280). Il `config.json` dello shard, letto da sito e app, espone per il layer solo
  la conversione 400×200 (`AppConfigService` di wm-package).
- **Registro catastale**: `RegistroCatastaleSheetReader` scarica in CSV tutti i fogli elencati
  dalla pagina `htmlview` e lancia `RegistroCatastaleReadException` alla prima che non risponde;
  `ImportRegistroCatastaleJob` la registra e non scrive nulla. Dal 01/12 il foglio «Galleria
  Sentieri - Monitoraggio Percorsi» (gid 1543787712) risponde 400; i 7 fogli «AREA …», che sono i
  registri, rispondono 200.
- **Km nell'indice**: `RegistroCatastaleTrackWriter` scrive lunghezza e tempi in
  `properties.manual_data` con `DB::update`, senza eventi del modello e senza reindex.
  `ImportRegistroCatastaleJob` parte nel `finally` del batch, accanto alla catena che reindicizza
  i percorsi, quindi `distance` nell'indice dipende dall'ordine fra le due (UAT 27/11: lunghezze
  scritte per 587 tracce, `distance` a 0 per tutte). Nell'indice `manual_data` prevale già sul
  DEM (`classifyField()` di wm-package).
- **Allegati**: `SardegnaSentieriDatabaseSource::namedFiles()` usa come titolo il nome del media,
  che Drupal riempie da solo con il nome del file (1.385 documenti su 1.385 sulla copia di UAT).
  Il testo del link che Drupal mostra è invece la descrizione del file
  (`field_media_document_description`): il modulo file di Drupal la definisce «the label of the
  link to the file» (`FileWidget.php:419`) e la mostra al posto del nome del file, come fa
  `file-link.html.twig` del tema. È una riga di al massimo 128 caratteri, e c'è in 246 allegati su
  405. Esempio: nodo 75, «carta 1 BARONIE (progetto POR 2010)» su Drupal, «carta 1
  BARONIE  (POR 2010).pdf» nello shard.
- **Spazi**: `titles()` copia il titolo di Drupal com'è. Sul dev 35 percorsi su 776 e 48 POI su
  955 hanno spazi o tabulazioni ai lati del nome, per esempio «\tCMSB - TAPPA 04 – DA BUGGERRU A
  PORTIXEDDU». Lo stesso fa `getNodeDetail()` per gli enti: 19 su 93 hanno uno spazio alla fine
  del nome (nessuno all'inizio), per esempio l'ente 18 «Complesso Forestale Parchi, Ente foreste
  della Sardegna, Servizio Territoriale di Sassari ».

## Requisiti

- <a id="r1"></a>**R1** — Con il reset notturno acceso, ogni giorno alle 08:00 lo scheduler di
  Laravel rigenera il `config.json` dell'App. Dopo le 08:00 `MAP.filters.activities` contiene
  tutte le attività dei percorsi, anche se una copia scritta durante l'import era incompleta.
- <a id="r2"></a>**R2** — POI e percorsi pubblicano in `properties.forestas.url_en`, accanto a `url` e
  nella sua stessa forma, l'indirizzo completo della pagina inglese di Drupal, con il prefisso `/en` (per
  esempio `https://www.sardegnasentieri.it/en/<alias inglese>`), quando il nodo ha un alias inglese
  pubblicato. Senza alias inglese la chiave non c'è. `url` resta com'è.
- <a id="r3"></a>**R3** — Per un nodo nato in inglese che ha la traduzione italiana, `name.it` e gli altri
  testi in `it` sono quelli della traduzione italiana, e `en` porta l'originale inglese. Senza
  traduzione italiana, in `it` resta la lingua originale.
- <a id="r4"></a>**R4** — Il media del layer di ogni area importata da Geohub è la foto originale del
  media su Geohub; quando l'originale cambia, il media del layer si sostituisce. Se Geohub non dà
  l'originale, resta l'immagine di oggi.
- <a id="r5"></a>**R5** — Un foglio del file del registro che non si scarica viene saltato, con una riga
  di livello ERROR nel log `import` che ne riporta nome e gid; gli altri fogli si leggono e i loro
  km arrivano sui percorsi. Se non si raggiunge il file stesso, o non si legge nessun foglio, la
  lettura si ferma come oggi.
- <a id="r6"></a>**R6** — A fine import i percorsi a cui il registro ha scritto lunghezza e tempi vengono
  reindicizzati: `distance` nell'indice è la lunghezza del registro.
- <a id="r7"></a>**R7** — Il titolo di un allegato è la descrizione del file su Drupal; il nome del media
  solo quando la descrizione manca.
- <a id="r8"></a>**R8** — I nomi di percorsi, POI ed enti arrivano nello shard senza spazi né
  tabulazioni all'inizio e alla fine, in ogni lingua.
- <a id="r9"></a>**R9** — Il lavoro sta tutto in forestas: nessuna modifica a wm-package.

## Rischi

- **Il `config.json` resta incompleto fra la scrittura a metà import e le 08:00.** Sul dev l'import
  del 04/12 è durato dalle 06:00 alle 06:45, su UAT fino alle 06:05: per quella finestra i filtri
  possono restare incompleti. Accettato: è la decisione dello scrum del 30/11.
- **L'import del dev potrebbe un giorno superare le 08:00** e la rigenerazione cadrebbe a metà
  import. Oggi il margine è di 1 ora e 15 minuti.
- **Un foglio «AREA» che non risponde** lascerebbe senza km, per quella notte, i percorsi di
  quell'area. Il log dice quale foglio è stato saltato, con una riga ERROR.
- **Il foglio «Galleria» scrive un ERROR ogni giorno** finché risponde 400, come oggi: di un foglio
  che non si scarica il codice non può leggere l'intestazione, e quindi non può sapere se è un
  registro. Accettato il 04/12: un foglio «AREA» rotto non deve passare per un avviso.
- **Il sito vede i filtri completi solo dopo il suo rinnovo del `config.json`**: wp-package ne tiene
  una copia e la rinnova con WP-Cron ogni ora (il predefinito del pannello di aggiornamento; su dev
  e UAT nessun intervallo è stato scelto), e WP-Cron gira solo quando qualcuno visita il sito. Dopo
  le 08:00 i filtri completi arrivano sul sito entro circa un'ora, o subito con «Aggiorna ora».
- **I percorsi che nel registro non ci sono restano a 0 km su dev e UAT** (il 30/11 il registro ha
  scritto i km di 589 percorsi su 776): l'import non calcola il DEM di proposito (oc:8641).

## Out of scope

- **Le descrizioni delle aree finiscono con «...»** (38 su 39): il testo è stato inserito a mano
  nel 2023 in Geohub, già tagliato, e il testo intero non esiste in nessuna fonte. Resta fra i
  follow-up in `notes.md`.
- **Una misura più grande della foto delle aree nel `config.json`**, e il suo uso nel sito
  (`area-map.php` di wp-package) e nelle app (box del layer di wm-core): oggi il `config.json`
  espone solo la 400×200, e cambiarlo tocca wm-package. Resta fra i follow-up in `notes.md`.
- **Il redirect dei vecchi link inglesi sul sito** (`inc/redirect-drupal.php` di wp-forestas), che
  dovrà leggere l'indirizzo inglese di [R2](#r2).
- **Il file del dettaglio della traccia su AWS dopo il registro**: [R6](#r6) riguarda solo
  l'indice, e il dettaglio può restare senza i km del registro fino al prossimo salvataggio della
  traccia. Resta fra i follow-up in `notes.md`.
- **Il formato del file accanto al link dell'allegato** nel dettaglio del sito
  (`inc/dettaglio.php` di wp-forestas): con [R7](#r7) il titolo non finisce più con `.pdf`. Resta
  fra i follow-up in `notes.md`.
- **Il calcolo del DEM per i percorsi fuori dal registro** su dev e UAT (oc:8641).
- **Il regime con l'import orario**, senza reset (macchine locali): la rigenerazione delle 08:00
  vale solo con il reset notturno.

## Moduli toccati

Previsti, tutti in forestas:

- `routes/console.php`
- `app/Services/Import/Source/SardegnaSentieriDatabaseSource.php`
- `app/Dto/Api/ApiPoiResponse.php`, `app/Dto/Api/ApiTrackResponse.php` e i DTO dell'import che
  portano `url`
- `app/Services/Import/TaxonomyWhereLayersImportService.php`
- `app/Services/RegistroCatastale/RegistroCatastaleSheetReader.php`,
  `RegistroCatastaleImporter.php`, `app/Jobs/Import/ImportRegistroCatastaleJob.php`
- test in `tests/Feature/Import/` e `tests/Feature/RegistroCatastale/`
- pagine di `docs/knowledge/` su registro catastale, dettaglio di POI e percorsi, aree geografiche,
  copia del DB Drupal (le nuove eccezioni in «Come l'import replica le API», che
  `sardegnasentieri:compare-source` segnala come differenze attese)
