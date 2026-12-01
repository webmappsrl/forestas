> Ticket: oc:9086
> Stato: chiusa il 2026-12-01 · approvata il 2026-12-01

# Tassonomia Attività: l'import detta voci e nomi

## Cosa cambia

La tabella `taxonomy_activities` smette di essere scritta dall'import di Sardegna Sentieri e
torna a dire quello che Forestas ha deciso.

Da una parte spariscono le tre righe che attività non sono — `trail` «Sentiero», `itinerary`
«Itinerario», `walk` «Cammini di Sardegna»: non è una cancellazione, è una sostituzione, perché
quel dato è già nei termini della famiglia `route-type`, con una semantica migliore. Dall'altra le
sette attività vere prendono il nome dichiarato in `ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES`,
in italiano e in inglese, e l'import non lo riscrive più con quello del termine Drupal: «Alte vie»
diventa «Escursionismo», «Dorsali escursionistiche a tappe (per esperti)» diventa «Trekking».

Lo stesso nome arriva ai termini della famiglia `primary-activity`, che il client SUS usa per
l'attività principale di una domanda, e alla pagina delle API, dove `horse` passa da «Ippovia» a
«Equitazione» — in forestas e nel package. Con lui cambia nome anche la sua scala di difficoltà,
che si chiamava «Difficoltà ippovia».

## Perché

Due problemi diversi con la stessa radice: sul contenuto di `taxonomy_activities` comanda la
sorgente Drupal, non noi.

Le tre voci di troppo erano note e già mezze gestite: `app/Nova/EcTrack.php` le nasconde dalla
scheda del sentiero, e il suo commento dice perché non si potevano cancellare — i layer
«Sentieri», «Itinerari» e «Cammini di Sardegna» le usavano per raccogliere le tracce. Quella
condizione non esiste più: dal modello unico delle classificazioni (oc:8910) quei layer filtrano
sui termini `route-type`, quindi la sostituzione che il commento rimandava si può fare adesso.

I nomi sbagliati sono l'altra faccia: `ACTIVITY_NAMES` esiste dal 19/11 ma non ha mai avuto
effetto, perché `alignActivityNames()` tocca solo le attività che non hanno ancora un nome
proprio, e l'import gliene scrive sempre uno per primo. Il risultato è che lo stesso identifier ha
tre nomi in tre posti — oc:9038 lo aveva già annotato — e quello che l'operatore legge in Nova non
è quello che Engineering legge nella pagina delle API.

> «in attività sono rimaste, non lo so perché» · «eravamo rimasti che si toglievano da qua e si
> mettevano a parte» — Giuseppe Bonfanti, scrum del 01/12/2026, call delle 10:30
>
> «Questo non è un'attività» — Rubens Garofalo, stessa call

## Punto di partenza

Oggi, su `develop`:

- `SardegnaSentieriImportService::resolveActivityByIdentifier()`
  ([riga 877](../../../app/Services/Import/SardegnaSentieriImportService.php)) fa `insertOrIgnore`
  su `taxonomy_activities` a ogni traccia importata: `trail` e `itinerary` dal campo `type` del
  tracciato via `TYPE_ACTIVITIES`, `walk` dal termine Drupal 4728 via `CAMMINO_ACTIVITY_*`;
- `applyTaxonomyNames()` (riga 2004) scrive il nome di ogni attività in tutte le lingue che Drupal
  manda, senza condizioni, dentro `importTrackTaxonomies()`;
- `ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES` (riga 356) dichiara i sette nomi italiani, ma
  `alignActivityNames()` (riga 563) salta ogni attività il cui nome è già diverso dall'identifier,
  quindi non ne applica nessuno; la famiglia `horse-difficulty` si chiama «Difficoltà ippovia»
  (riga 63);
- `App\Nova\EcTrack::legacyTaxonomies()` nasconde `trail`, `itinerary` e `walk` dal campo attività
  della scheda, e il suo docblock dichiara che cancellarle spegnerebbe i layer;
- `PrimaryActivityTaxonomyInstaller` (wm-package) crea i termini `primary-activity-*` copiando il
  nome dalla `TaxonomyActivity` omonima, ma gira solo dalla migration del dominio, quindi una
  volta sola;
- le etichette delle attività sono pubblicate in **due repo**: `config/scramble.php` (righe
  418-424 e 780) e `wm-package/src/Http/Controllers/Api/TrailRegistry/PatchApplicationController.php`
  (righe 166 e 168, due `BodyParameter`), tutte con «Ippovia»;
- `sardegnasentieri:configure-layers` riaggancia i layer ai termini, ma l'import lo chiama solo
  con `--reset` (`ImportSardegnaSentieriCommand` riga 211);
- nessun comando e nessuna migration cancella righe da `taxonomy_activities`: il reset notturno
  tronca solo i pivot.

Stato in locale il 01/12/2026: `trail` 610 relazioni, `itinerary` 151, `walk` 53; i termini
`route-type` corrispondenti ne hanno 610, 98 e 53, sulle stesse tracce. Lo scarto di `itinerary`
sono i 53 cammini, che fra le attività prendono sia `itinerary` sia `walk` mentre fra i termini
prendono solo `route-type-walk`.

## Requisiti

- <a id="r1"></a>**R1** — L'import non crea più le attività `trail`, `itinerary` e `walk`: dopo un
  import completo quelle righe non ricompaiono.
  - Verifica: [SardegnaSentieriImportServiceTest.php](../../../tests/Feature/Import/SardegnaSentieriImportServiceTest.php) › `non crea attività dal tipo del tracciato né dal termine dei cammini (oc:9086)`
- <a id="r2"></a>**R2** — Dopo un import nessuno usa più quelle tre attività e le righe non
  esistono: né le relazioni delle tracce in `taxonomy_activityables`, né un layer che le abbia fra
  i propri filtri. È `sardegnasentieri:configure-taxonomy-terms`, che l'import chiama a ogni giro,
  a toglierle anche da un ambiente che le avesse ancora.
  - Verifica: [ActivitiesAsTaxonomyTest.php](../../../tests/Feature/Nova/ActivitiesAsTaxonomyTest.php) › `toglie le attività del tipo di percorso e le loro relazioni` e `toglie anche gli identifier vecchi mai rinominati`
- <a id="r3"></a>**R3** — Le tracce restano classificate: i termini della famiglia `route-type`
  continuano a dire di ogni traccia se è un sentiero, un itinerario o un cammino, e i layer
  «Sentieri», «Itinerari» e «Cammini di Sardegna» contengono le stesse tracce di prima.
  Conseguenza voluta: un cammino non risulta più «anche un itinerario», com'è già nei termini —
  «Il cammino esce dall'itinerario, non si somma» (oc:8910).
  - Verifica: [ImportSardegnaSentieriCommandTest.php](../../../tests/Feature/Import/ImportSardegnaSentieriCommandTest.php) › `non lascia layer agganciati alle attività tolte`
  - Verifica: [SardegnaSentieriImportServiceTest.php](../../../tests/Feature/Import/SardegnaSentieriImportServiceTest.php) › `un cammino tiene il termine route-type-walk e non quello di itinerario (oc:9086)`
  - Verifica: a mano — agente, 2026-12-01: sul database locale i layer «Sentieri», «Itinerari» e «Cammini di Sardegna» contengono 610, 98 e 53 tracce dopo la pulizia, gli stessi numeri che avevano le attività tolte, e nessun layer ha più legami in `taxonomy_activityables`
- <a id="r4"></a>**R4** — Il nome italiano e inglese delle sette attività è quello dichiarato in
  `ACTIVITY_NAMES`, che è la fonte: l'import non lo riscrive con quello del termine Drupal, e il
  comando lo riallinea a ogni giro. Una modifica fatta a mano in Nova non sopravvive, ed è voluto:
  quei nomi devono restare uguali fra tabella, termini `primary-activity` e pagina delle API.
  - Verifica: [ActivitiesAsTaxonomyTest.php](../../../tests/Feature/Nova/ActivitiesAsTaxonomyTest.php) › `allinea il nome delle attività anche quando ne hanno già uno`
  - Verifica: [SardegnaSentieriImportServiceTest.php](../../../tests/Feature/Import/SardegnaSentieriImportServiceTest.php) › `non riscrive il nome di un'attività dichiarata (oc:9086)`
  - Verifica: [SardegnaSentieriImportServiceTest.php](../../../tests/Feature/Import/SardegnaSentieriImportServiceTest.php) › `una riga dichiarata nuova nasce con i nomi di Forestas e non con quelli di Drupal (oc:9086)`
  - Verifica: [SardegnaSentieriImportServiceTest.php](../../../tests/Feature/Import/SardegnaSentieriImportServiceTest.php) › `scrive il nome di un'attività non dichiarata, in tutte le lingue (oc:9086)`
- <a id="r5"></a>**R5** — `horse` si chiama «Equitazione» in italiano e «Horse riding» in inglese,
  ovunque: in Nova, nei termini `primary-activity`, nella pagina delle API, nella scheda PDF e nel
  nome della sua scala di difficoltà, che diventa «Difficoltà equitazione».
  - Verifica: [ActivitiesAsTaxonomyTest.php](../../../tests/Feature/Nova/ActivitiesAsTaxonomyTest.php) › `chiama equitazione l'attività horse e la sua scala di difficoltà`
  - Verifica: [it.json](../../../lang/it.json) › `Horse riding`
  - Verifica: [ForestasPrintSheet.php](../../../app/Support/ForestasPrintSheet.php) › `ACTIVITY_TAXONOMIES`
- <a id="r6"></a>**R6** — I termini della famiglia `primary-activity` portano gli stessi nomi delle
  attività omonime, e restano allineati dopo una correzione dei nomi, senza rilanciare la
  migration del dominio.
  - Verifica: [ActivitiesAsTaxonomyTest.php](../../../tests/Feature/Nova/ActivitiesAsTaxonomyTest.php) › `porta i nomi nuovi anche nei termini dell'attività primaria`
  - Verifica: [ActivitiesAsTaxonomyTest.php](../../../tests/Feature/Nova/ActivitiesAsTaxonomyTest.php) › `in dry-run non tocca i termini dell'attività primaria`
  - Verifica: wm-package tests/Feature/TrailRegistry/PrimaryActivityTaxonomyInstallerTest.php › `riallinea il nome dei termini dal nome dell'attività, senza toccare le app`
- <a id="r7"></a>**R7** — La pagina delle API non nomina più «Ippovia», in nessuno dei due repo che
  la compongono: né nella prosa di `config/scramble.php`, né nelle tabelle dei `BodyParameter` del
  package. Gli identificativi scambiati sul canale SUS non cambiano.
  - Verifica: [scramble.php](../../../config/scramble.php) › `Equitazione`
  - Verifica: wm-package src/Http/Controllers/Api/TrailRegistry/PatchApplicationController.php › `Equitazione`
- <a id="r8"></a>**R8** — In Nova non resta traccia delle tre voci tolte: il campo attività della
  scheda non ha più niente da nascondere e il filtro «Attività» della lista EC Tracce non le
  propone fra le opzioni.
  - Verifica: [EcTrackFiltersTest.php](../../../tests/Feature/EcTrack/EcTrackFiltersTest.php) › `non propone le attività del tipo di percorso fra le opzioni del filtro (oc:9086)`
  - Verifica: a mano — agente, 2026-12-01: `grep -c legacyTaxonomies app/Nova/EcTrack.php` restituisce 0, l'override non esiste più
- <a id="r9"></a>**R9** — I commenti e le fixture che descrivono lo stato superato sono corretti:
  `EcTrack::legacyTaxonomies()` e `RENAMED_ACTIVITIES` in forestas, che dichiaravano che i layer
  dipendono da quelle attività; `ApproveTrailApplication` nel package, che diceva che in
  forestas `hiking` è «Alte vie»; le fixture di `EcTrackFiltersTest.php`.
  - Verifica: [ConfigureTaxonomyTermsCommand.php](../../../app/Console/Commands/ConfigureTaxonomyTermsCommand.php) › `RENAMED_ACTIVITIES`
  - Verifica: a mano — agente, 2026-12-01: `grep -ni "ippovia\|alte vie"` su `app/ config/ tests/ docs/knowledge/ .claude/` nei due repo non trova più nessuna etichetta, solo i commenti che spiegano il cambio e tre input di test

## Rischi

- **Horizon con le classi vecchie.** Se i worker già avviati restassero in piedi dopo il deploy,
  continuerebbero a ricreare le tre attività con `insertOrIgnore` mentre il comando le toglie — e
  stavolta senza il `hidden` di Nova che prima le teneva fuori dalla scheda, per cui [R1](#r1),
  [R2](#r2) e [R8](#r8) fallirebbero insieme e in modo visibile. **Non succede**: il deploy
  automatico se ne occupa già in due passi — `scripts/deploy.sh` esegue `horizon:terminate`, e
  `deploy.yml` ricrea poi il container con `up -d horizon`, dopo `php`, «così non riparte con
  vendor vecchio e database non migrato». Nessuna azione a mano alla messa in opera.
- **Svuotare i layer dell'app.** `LayerService::trackIdsMatchingLayerFilters()` (wm-package, riga
  354) combina attività, zone e termini in AND: un layer agganciato a un'attività che non esiste
  più non trova nulla, in silenzio. **Risolto**: i layer erano già passati ai termini `route-type`,
  e [R2](#r2) chiede che sia l'import a non lasciarne agganciati. Verificato sul database locale
  dopo la pulizia: zero legami in `taxonomy_activityables` e i tre layer pieni come prima. Gli
  ambienti importano dallo stesso SQL con lo stesso import, quindi la verifica locale vale anche
  per dev e UAT.
- **Il cambio non si vede.** Il nome esce in `properties.taxonomy.activity`, nei geojson dei layer,
  in `config.json` e nell'indice: quei file si rifanno col reset, che su UAT gira ogni notte.
  In locale `SARDEGNASENTIERI_DAILY_RESET=false`, quindi per vederlo serve un `--reset` a mano, che
  prima fa un backup del database e si ferma se il backup fallisce (`backupBeforeReset`, riga 872).
- **Una modifica fatta in Nova non sopravvive.** Tre decisioni di questo ticket hanno la stessa
  forma — i nomi delle attività, i filtri dei layer, le tre righe cancellate — e il risultato è che
  il codice riscrive Nova a ogni import, in silenzio. È voluto e motivato una per una, ma l'unico
  modo di accorgersi che una correzione fatta a mano è sparita è notarlo. Se un giorno servisse una
  difesa, il posto è un log di livello `warn` quando `alignActivityNames()` riscrive un nome
  diverso dal precedente.
- **Cambiare cosa leggono le app.** I nomi nuovi si vedono da fuori: è l'effetto voluto, già
  previsto nel docblock di `alignActivityNames()`. Nessun identifier cambia, quindi niente si
  rompe.
- **Toccare la documentazione che legge Engineering.** Solo per `horse`: le altre sei etichette
  coincidono già con i nomi nuovi. Il cliente non ha ancora iniziato a lavorare sull'integrazione
  (dev, 01/12/2026), quindi il cambio non interferisce con un lavoro in corso.

## Out of scope

- **I filtri del sito WordPress**, dove `hiking` è «Camminate giornaliere»
  (`wp-forestas/themes/forestas-child/inc/search.php`): le etichette sono dichiarate provvisorie in
  attesa di oc:8932, e il sito è un altro submodule.
- **Rivedere quali delle sette siano davvero attività.** `accessible-trails` e `educational-trails`
  nominano un tipo di sentiero più che un'attività, ma hanno famiglie di termini che dipendono da
  loro (`educational-trails-difficulty`, l'inclusività): spostarle è un lavoro di modello dati.
- **Portare le attività nella tabella unica `taxonomy_terms`.** Discusso nello scrum del
  01/12/2026, rimandato nella call stessa: «ci metteremo non subito anche attività».
- **Far leggere a `ApplicationSchema::ACTIVITIES` la tabella invece della costante.** Dopo questo
  lavoro la ragione per cui è scritta a mano cade, ma la lista è concordata col cliente e vive nel
  package condiviso.
- **Spostare le descrizioni dei campi SUS dal package allo shard.** Il debito è noto e resta: qui
  si cambia una sola etichetta dove si trova oggi.

## Moduli toccati

Il lavoro tocca **due repo**: `wm-package` per le etichette pubblicate, `forestas` per tutto il
resto. Il package si mergia per primo, poi il bump del submodule entra nella PR di forestas.

**wm-package** (commit `c4bd53db`)

- `src/TrailRegistry/Services/PrimaryActivityTaxonomyInstaller.php` — `realignNames()`
- `src/Http/Controllers/Api/TrailRegistry/PatchApplicationController.php` — «Equitazione» nei due
  `BodyParameter`
- `src/Nova/Concerns/BuildsTaxonomyFields.php` — i due commenti, resi generici
- `src/TrailRegistry/Nova/Actions/ApproveTrailApplication.php` — il commento che citava «Alte vie»
- `tests/Feature/TrailRegistry/PrimaryActivityTaxonomyInstallerTest.php`,
  `tests/Feature/Nova/LegacyTaxonomyRowsTest.php` — i test di `realignNames()` e la copertura del
  meccanismo `hidden`, ricostruita qui perché è del package
- `docs/knowledge/installare-una-famiglia-di-tassonomia.md`,
  `docs/knowledge/tassonomie-nel-dettaglio-di-tracce-e-poi.md` — gli esempi con «Alte vie»

**forestas** (commit `a2123eb`)

- `app/Services/Import/SardegnaSentieriImportService.php` — via la creazione delle tre attività e
  le costanti che la reggevano; il nome delle sette non si sovrascrive più
- `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` — `ACTIVITY_NAMES` con italiano e
  inglese, `alignActivityNames()` senza guardia, `RETIRED_ACTIVITIES` e
  `removeRetiredActivities()`, il nome della famiglia `horse-difficulty`, il richiamo a
  `realignNames()`
- `app/Console/Commands/ImportSardegnaSentieriCommand.php` — `configure-layers` a ogni import
- `app/Console/Commands/ConfigureSardegnaSentieriLayersCommand.php` — il docblock
- `app/Nova/EcTrack.php` — via l'override `legacyTaxonomies()` e il suo docblock
- `config/scramble.php`, `lang/it.json` — «Equitazione» al posto di «Ippovia», anche nella scheda PDF
- `tests/Feature/Import/ImportSardegnaSentieriCommandTest.php` (nuovo) e sette file di test
  esistenti
- `docs/knowledge/8806-filtro-ec-tracce.md`, `docs/knowledge/classificazioni-e-inclusivita.md`,
  `.claude/rules/import-sardegna-sentieri.md`

Il puntatore del submodule entra in un commit a sé, dopo il merge della PR del package.
