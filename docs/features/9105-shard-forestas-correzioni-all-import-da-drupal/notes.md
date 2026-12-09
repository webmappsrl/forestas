> Ticket: oc:9105
> Overview approvata il 2026-12-07 · impronta `87d5fc94d30d713924d1381efd80d7ba73094a38`

# Notes — Shard Forestas: correzioni all'import da Drupal

## Modifiche ai requisiti

### 2026-12-09 — Il sito porta i vecchi link inglesi alla pagina nuova con l'alias inglese
- **Requisito:** [R10](overview.md#r10)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** il dev l'ha voluto nel ticket il 09/12. La versione approvata lo metteva fra gli out of scope (`inc/redirect-drupal.php` di wp-forestas, che dovrà
  leggere [R2](overview.md#r2)). Ora il child, nel branch `feature/oc-9105-…` di wp-forestas, dà al
  plugin per la pagina inglese il percorso di `forestas.url_en` senza `en/`; senza `url_en`, o con
  un `url_en` che non è `en/<base>/<slug>` di sardegnasentieri.it, resta il percorso italiano come
  prima. Test `tests/redirect-drupal.php` (casi 4 e 5). Sul sito locale collegato allo shard locale
  `/en/da-vedere/giuanne-stuppa-forest-ranger-station-start-si-z09` (POI 438, nid 1209) e
  `/en/da-vedere/sa-tilimba` (POI 642, nid 1345, in italiano `poi/sa-tilimba`) danno 301 verso la
  pagina inglese nuova. Sulla copia Drupal di UAT del 09/12 l'alias inglese è diverso dall'italiano in 287 POI su
  955 e in 150 percorsi su 776.
- **Testo nuovo:**
  > Sul sito WordPress (child di wp-forestas) il vecchio indirizzo inglese di Sardegna Sentieri di
  > un percorso o di un POI porta con un 301 alla pagina inglese nuova anche quando l'alias inglese
  > è diverso dall'italiano: per la pagina inglese vale il percorso di `forestas.url_en`
  > ([R2](overview.md#r2)) senza `en/`. Senza `url_en`, o con un indirizzo che non è
  > `en/<base>/<slug>` di sardegnasentieri.it, vale il percorso italiano.

### 2026-12-09 — Gli allegati del dettaglio dicono il formato del file
- **Requisito:** [R11](overview.md#r11)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** il dev l'ha voluto nel ticket il 09/12. La versione approvata lo metteva fra gli out of scope (`inc/dettaglio.php` di wp-forestas). Con
  [R7](overview.md#r7) il titolo è il testo del link di Drupal e non ha più l'estensione: ora nel
  dettaglio di percorsi e POI, dentro il link e dopo il nome, ci sono l'icona del file e il formato
  dall'estensione dell'indirizzo (`forestas_detail_file_format()`), come `file-link.html.twig` del
  tema Drupal, senza la dimensione che lo shard non dà. Il wireframe (copia di lavoro, Tavola 3,
  nota 17) ha la sezione «Allegati» come elenco di link arancio con il solo nome; del formato non
  dice niente. Il dev ha visto icona e formato sulla stessa riga del nome e li tiene così. Percorso 20
  in locale: «Carta Sentieri Bolotana 2021 PDF», contrasto del formato 5,74:1.
- **Scartato:** il solo nome, come la tavola: con [R7](overview.md#r7) il nome non dice più il
  formato. La dimensione del file, come Drupal: lo shard non la dà.
- **Testo nuovo:**
  > Nel dettaglio di percorsi e POI del sito, dopo il titolo di ogni allegato e dentro il suo link,
  > ci sono l'icona del file e il formato preso dall'estensione dell'indirizzo, in maiuscolo (per
  > esempio «PDF»); un indirizzo senza estensione non mostra il formato.

### 2026-12-09 — Il lavoro tocca anche il child di wp-forestas
- **Requisito:** [R9](overview.md#r9)
- **Effetto:** modificato
- **Decide:** dev, con le decisioni di [R10](overview.md#r10) e [R11](overview.md#r11)
- **Perché:** con [R10](overview.md#r10) e [R11](overview.md#r11) il lavoro tocca anche il child di wp-forestas; il vincolo che conta
  resta lo stesso, nessuna modifica a wm-package.
- **Testo nuovo:**
  > Nessuna modifica a wm-package: il lavoro sta in forestas e, per [R10](overview.md#r10) e
  > [R11](overview.md#r11), nel child di wp-forestas.

### 2026-12-09 — Nomi e icone concordati dei termini non tornano indietro a ogni import
- **Requisito:** [R12](overview.md#r12)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** il dev l'ha voluto nel ticket il 09/12, dalla voce 6 della pagina «Lacune dello
  shard». Il 02/12 su dev e UAT nomi e icone sono stati cambiati a mano; a ogni import
  `sardegnasentieri:configure-taxonomy-terms` riscrive i nomi delle attività da `ACTIVITY_NAMES` e le
  icone dei termini da `taxonomies()`, e il 09/12 su dev e UAT erano di nuovo «Percorsi
  accessibili», «Sentiero didattico», `txn-mobility-disability`, nessuna icona per la disabilità
  sensoriale e `txn-cognitive-disability`. L'icona dell'attività «accessible-trails» invece è
  rimasta `txn-disability-motor`, perché si scrive solo se manca: nel codice cambia per gli ambienti
  nuovi, in `ACTIVITY_ICONS` e nella mappa di riserva dell'import (`ICON_FALLBACK_MAP`).
- **Scartato:** rifarli a mano dopo ogni import; i nomi delle tre tipologie di disabilità (voce 23
  della stessa pagina), che il dev non ha chiesto.
- **Testo nuovo:**
  > A ogni import le attività `accessible-trails` ed `educational-trails` hanno il nome italiano
  > «Sentieri per tutti» e «Sentieri didattici» (in inglese restano «Accessible trails» ed
  > «Educational trail»), e i termini `inclusivity-disabilities-physical`, `-sensory` e `-cognitive`
  > hanno le icone `txn-disability-motor`, `txn-disability-sensory` e `txn-disability-cognitive`.
  > Un'attività `accessible-trails` senza icona prende `txn-disability-motor`.

## Divergenze dal piano, task per task

### Task 2

Il piano dava già verde, prima della modifica, il test «una lingua con il titolo
fatto solo di spazi non si porta»; invece falliva, perché oggi gli spazi non contano come titolo
vuoto. È diventato un test RED come gli altri.

### Task 3

I test di `url_en` nel dettaglio in uscita stanno in `TrackDetailForestasTest` e
`PoiDetailForestasTest`, dove ci sono già gli helper di traccia e POI salvati, e non in
`EnglishUrlTest`. In più `ForestasPoiData` e `ForestasTrackData` mettono `url_en` nel `forestas`
salvato solo quando c'è: [R2](overview.md#r2) dice che senza alias inglese la chiave non c'è, e
`pois.geojson` porta quel `forestas` così com'è. Il dettaglio in uscita la toglieva già.
L'import sostituisce `forestas` per intero, quindi un alias sparito non resta salvato. Test
«senza alias inglese non salva la chiave url_en».

### Task 5

Un sesto test, «chiede a Geohub una volta sola la stessa foto in un giro», per la
memoria delle foto già chieste che il piano prevedeva senza test. La memoria si svuota a ogni
`import()`, perché il service può vivere quanto un worker di Horizon. I layer dell'area si
cercano con `Layer::query()->whereHas('taxonomyWheres', …)` invece di `$taxonomyWhere->layers()`:
stesso risultato, ma PHPStan conosce il tipo `Layer` e i suoi metodi dei media.

### Task 7

I due test del reindex stanno in `RegistroCatastaleTrackWriterTest` e non in
`RegistroCatastaleImporterTest`, perché usano `writerTrack()` e `writerFakeSheet()` definiti lì.

### Task 8

PHPStan segnala 11 errori in `tests/Feature/Sus/*`
(`JWTAuth::fromUser()`), in file che il ticket non tocca e assenti dalla baseline; nei file
toccati nessun errore.

Il 09/12, oltre il piano, una prova in locale con i dati veri, con un dump del DB locale
prima in `/Volumes/WebmappDev/Backup/forestas-locale/`:
- [R4](overview.md#r4), `--only=aree`: 34 aree geografiche su 35 con foto hanno l'originale, e i
  layer ne hanno una sola (per esempio il layer 12, da 400×200 a 1,1 MB). Per la 14643 Geohub
  non ha risposto entro 10 secondi: l'area ha tenuto la miniatura con l'avviso nel log, e subito
  dopo la stessa richiesta rispondeva in 0,3–2,3 secondi.
- [R5](overview.md#r5) e [R6](overview.md#r6), `forestas:registro-import` sul foglio vero:
  «Galleria» saltato con l'ERROR, tutti i fogli AREA letti, 164 percorsi con i km del registro, e
  nell'indice la `distance` uguale (percorso 1: 4,554 km).
- [R2](overview.md#r2), [R3](overview.md#r3), [R7](overview.md#r7) e [R8](overview.md#r8): tutti
  i 1.824 nodi della copia di UAT passati dalla sorgente nuova senza errori. 0 nomi con spazi ai
  bordi; `url_en` (alias inglese pubblicato) per 456 POI e 411 percorsi, tutti con `/en/`, diverso dall'italiano
  per 287 POI e 150 percorsi; i 14 nodi nati in inglese con il
  nome italiano in `it`; il nodo 75 con «carta 1 BARONIE (progetto POR 2010)». Importati davvero
  il POI 1103 (327 in locale, nome italiano, niente `url_en` perché su Drupal non ha alias), i
  percorsi 164 e 867 (`url_en` nel dettaglio subito dopo `url`) e l'ente 103 (senza lo spazio in
  fondo).
- Sul WordPress locale collegato allo shard locale, con percorsi e POI passati dai job veri
  dell'import (traccia → media → file su MinIO) e `pois.geojson` rigenerato come a fine batch: il
  POI 1103 ha titolo e indirizzo italiani, il percorso 20 l'allegato «Carta Sentieri Bolotana
  2021» (prima «Carta_Sentieri_Bolotana_2021_IGM_1.pdf»), il percorso 1 «4,6 km» nella lista
  dei sentieri, la home le foto nuove delle aree (la 1440×500 del layer 12 nitida, sul dev è un
  ingrandimento della 400×200), il POI 137 `url_en` nell'API.

### Task 11

Task nuovo, non previsto dal piano: il redirect inglese in wp-forestas, vedi «Modifiche ai
requisiti».

La review di wp-forestas del 09/12 ha trovato che sui siti già installati i percorsi non avrebbero
mai preso il redirect inglese: il plugin legge gli indirizzi vecchi di un percorso una volta sola e
lo segna in `wmwp_detail_legacy_done`, mentre i POI si ricalcolano a ogni giro. Aggiunto il Passo 6
(`wp option delete wmwp_detail_legacy_done` su dev e UAT dopo il primo import con `url_en`),
documentato nella knowledge 9018 e nel `CLAUDE.md` di wp-forestas. Provato in locale con
l'itinerario nid 1142: dopo la cancellazione e la ricostruzione dell'indice da WP-CLI c'è la riga
`en-us` nuova e il vecchio link inglese risponde 301. Sulla copia Drupal di UAT del 09/12 l'alias
inglese è diverso dall'italiano in 150 percorsi su 776, e nessun percorso inglese di un elemento
coincide con il percorso italiano di un altro (0 collisioni su 955 POI e 776 percorsi).

### Task 12

Task nuovo, non previsto dal piano: il formato degli allegati in wp-forestas, vedi
«Modifiche ai requisiti».

### Task 13

Task nuovo, non previsto dal piano: nomi e icone concordati dei termini, vedi «Modifiche ai
requisiti».

## Bug trovati

Nessuno.

## Decisioni

- **La foto originale dell'area sostituisce tutte le foto del layer, anche quelle caricate a mano
  in Nova** (Rubens, 09/12): finché l'import è attivo vince il contenuto della fonte (Drupal, e
  Geohub per le aree), e dopo lo spegnimento di Drupal l'import non c'è più. Il layer resta con la
  sola originale; se ce l'ha già davanti, le altre foto si tolgono senza riscaricarla. Scartata la
  protezione delle foto caricate a mano, aggiunta dalla review finale del 07/12: per un giorno [R4](overview.md#r4)
  ha avuto quel testo, ora torna a quello approvato. Test «sostituisce anche una foto caricata a
  mano davanti al layer» e «con l'originale già davanti toglie le altre foto senza riscaricarla».
- **Il messaggio del foglio saltato** è `[registro-catastale] Foglio saltato: <motivo>`, con il
  motivo che la lettura dava già prima («Il foglio «POI» (gid 1001546814) ha risposto 400.», «… non
  è un CSV: …», «Impossibile scaricare …»): nome e gid ci sono sempre. Con zero fogli scaricati
  l'eccezione è «Nessun foglio si è scaricato: » seguito dai motivi di ciascun foglio.
- **Anche le aree catastali prendono la foto originale**, ma solo quando si lancia l'action Nova
  `ImportTaxonomyWhereFromLayersAction`, che usa lo stesso `TaxonomyWhereLayersImportService`
  delle geografiche ([R4](overview.md#r4) dice «ogni area importata da Geohub»).
- **La foto di un layer si sostituisce solo dopo che la nuova è scaricata**: se lo scaricamento
  fallisce, il layer tiene la foto di oggi e il log `import` ha un avviso.

## Follow-up

Lacune emerse preparando il lavoro e verificandolo. Le prime tre sono anche nella pagina «Lacune
dello shard» (sezioni «`config.json` e API dello shard» e «Dati da sistemare o da decidere»); quella
delle icone dell'import, trovata il 09/12, solo qui.

### 2026-12-04 — Il `config.json` dà la foto dei layer solo a 400×200

- **Cosa succede:** `AppConfigService` di wm-package mette in `MAP.layers[].feature_image` solo la
  conversione 400×200 del media del layer (`getThumbnailUrl()` → `thumbnailConversionName()`),
  come stringa, senza `sizes` né l'originale. Lo stesso fa Geohub (`ConfTrait.php:299-301`).
- **Chi la usa:** il sito nella card dell'area della mappa delle aree (`area-map.php:353` di
  wp-package) e le app nel box del layer e nel box del layer della home (`layer-box.component.html`,
  `home-layer.component.html` di wm-core, `develop`). Con una stringa `wm-img` usa l'URL così com'è:
  il `size="225x100"` del box non conta.
- **Cosa resta da fare:** con [R4](overview.md#r4) il media del layer è l'originale di Geohub, quindi
  le conversioni grandi (`thumbnail_1440_500`, `thumbnail_1920_1080`) diventano nitide. Serve che
  wm-package esponga nel `config.json` anche una misura grande (o `sizes`), e che wp-package e
  wm-core la usino dove la foto è grande. Si può anche ricavare dal sito l'indirizzo della
  conversione grande da quello della 400×200, ma dipende dal formato degli indirizzi dei media.
- **Verificato:** su UAT il 04/12, layer 45 (Sulcis): file originale 400×200, `thumbnail_1440_500` e
  `thumbnail_1920_1080` ingrandite; `config.json` uguale dai due indirizzi
  (`/api/app/webmapp/1/config.json` per il sito, `/wmfe/forestasuat/1/config.json` per le app).

### 2026-12-04 — Le descrizioni delle aree sono anteprime tagliate, scritte a mano su Geohub

- **Cosa succede:** sul dev 38 aree su 39 hanno la descrizione che finisce con «...», per esempio
  Sulcis «…Monte Ettoi - Monte Orri...»; Campidano di Oristano-Sinis-Arborea non ne ha.
- **Origine:** il testo è stato scritto a mano in Nova su Geohub dall'utente «Webmapp Team»: la
  Taxonomy Where «Sulcis» (13258) è nata il 09/05/2023 senza descrizione, che è stata aggiunta il
  10/05/2023, già con «...» (`action_events` di Geohub). Il layer 239 ha lo stesso testo. Nessun
  import di Geohub scrive aree o layer, e l'import dello shard copia il testo com'è.
- **Il testo intero non esiste:** su Geohub (DB e API del layer, che senza login risponde 401) c'è
  solo l'anteprima. Su Drupal il vocabolario `zona_geografica` ha 34 zone con testi lunghi (Sulcis,
  tid 4863: 3.948 caratteri), ma è un altro testo e un'altra divisione del territorio: il nome
  coincide con una delle 39 aree solo per circa 13 zone.
- **Cosa resta da fare:** il testo va scritto o scelto da chi gestisce i contenuti; poi va messo su
  Geohub (da cui arriva oggi) o nello shard.

### 2026-12-04 — Il dettaglio della traccia può non avere i km del registro

- **Cosa succede:** il file del dettaglio su AWS (`tracks/<versione>/<id>.json`, che il sito legge
  in `detail-render.php:86` di wp-package e le app leggono da wmfe) lo scrive `UpdateEcTrackAwsJob`,
  che rilegge la traccia dal DB e prende `distance` con la priorità MANUAL > OSM > DEM
  (`EcTrackPropertiesBuilder::applyDemFields()`). Durante l'import lo accoda
  `RegenerateTaxonomyWhereOutputsJob` (righe 81-85), nello stesso giro del reindex; il registro
  parte nel `finally` del batch e scrive con `DB::update`, senza eventi. Un file scritto prima del
  registro resta senza i km fino al prossimo salvataggio della traccia.
- **Cosa si vede:** dopo [R6](overview.md#r6) la lista ha i km del registro, il dettaglio della
  stessa traccia può non averli.
- **Rimedio a mano:** salvare la traccia da Nova (Scout la reindicizza e l'observer accoda
  `UpdateEcTrackAwsJob`), ma vale una traccia alla volta e fino al reset della notte dopo.
- **Cosa resta da fare:** dopo la scrittura del registro, accodare `UpdateEcTrackAwsJob` per i
  percorsi aggiornati, come fa già `ImportSardegnaSentieriTrackMediaJob`. Fuori da oc:9105 per
  decisione del 04/12.

### 2026-12-09 — L'import non trova le icone per nome e usa sempre la mappa di riserva

- **Cosa succede:** `SardegnaSentieriImportService::getIconNames()` legge `icons.json` dello shard
  (`/forestasdev/1/icons.json` sul dev) aspettandosi `icons[].properties.name`, ma il file è una
  mappa con il nome dell'icona come chiave (`txn-olive-tree`, `txn-spring`…): legge 0 nomi, su dev,
  UAT e in locale. Quindi `resolveIconNameByIdentifier()` non trova mai un'icona con il nome
  dell'identifier e usa sempre `ICON_FALLBACK_MAP`, anche per tipi di POI e attività nuovi.
- **Chi la usa:** l'icona di tipi di POI e attività che l'import crea senza icona.
- **Cosa resta da fare:** leggere il formato di oggi (le chiavi), e allineare i test di
  `TaxonomyNamesFromDrupalTest`, che scrivono ancora il formato con `icons[].properties.name`.
  Trovato preparando [R12](overview.md#r12), che non ne dipende: la mappa di riserva ha già
  `txn-disability-motor`.
- **Verificato:** sul dev il 09/12, con il metodo dell'import e con la lettura del file.

## Info per altri ticket

- **Il foglio del registro catastale è stato modificato il 01/12** con un foglio nuovo, «Galleria
  Sentieri - Monitoraggio Percorsi» (gid 1543787712), il cui `export?format=csv` risponde 400 (provato
  il 04/12; gli altri 12 fogli rispondono 200). Da quel giorno la lettura del registro si ferma a ogni
  import e i km dei percorsi sono a 0 su dev e UAT.
