> Ticket: oc:9231
> Stato: seguito, con 8 divergenze annotate in notes.md

# Avvisi puntuali sui sentieri — piano di forestas

> **Per chi esegue:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development oppure superpowers:executing-plans, un task alla volta.

**Goal:** POI e tracce si collegano da soli per vicinanza, e un POI «Avvertenze» esce su sito e app con il triangolo rosso.

**Architecture:** un service calcola i vicini di un solo elemento e riscrive solo le sue righe, in una transazione con un lock Postgres comune a tutti i ricalcoli. Un job lo chiama dopo il commit e ripubblica le tracce coinvolte. Gli observer e le creazioni che li saltano accodano lo stesso job. Colore, type e foto degli avvisi si decidono in uscita, in un punto solo.

**Tech Stack:** Laravel 12, PHP 8.4, PostGIS, Nova 5, Pest.

**Spec:** [overview.md](overview.md). Il pulsante e la mappa di Nova sono in `wm-package/docs/features/9231-avvisi-puntuali-sulla-mappa/plan.md`, da eseguire **prima** di questo.

## Global Constraints

- **Nessun commit durante l'esecuzione**: i messaggi in fondo ai task sono testo per il dev.
- Prima di ogni test si verifica l'isolamento secondo `.claude/rules/test.md`: `.env.testing` e `phpunit.xml` puntano a `forestas_testing`. Vale anche per i subagent.
- `app/Jobs/Import`, `ImportSardegnaSentieriCommand` e `SardegnaSentieriImportService` non si modificano (oc:9182).
- Raggi solo da config: `sardegnasentieri.poi_tracks_radius_meters` (1000) e `sardegnasentieri.nearby_tracks_radius_meters` (50).
- Le pivot si scrivono con `DB::table()`, senza eventi: `EcPoiEcTrackObserver` aggiungerebbe i POI ai layer delle tracce.
- **Nessuna migration:** i doppioni si evitano con il lock comune. L'import non lo prende: rischio ipotetico, accettato.

## Review Focus

- POI senza nessuna traccia entro 1 km: si salva, zero collegamenti, nessun errore (Task 1).
- Elemento cancellato prima che il job parta: il job finisce senza errori (Task 2).
- Salvataggio annullato da un'eccezione: nessun job accodato (Task 2).
- Type «Avvertenze» tolto da un POI: colore e icona tornano normali (Task 5).
- Command degli avvisi lanciato due volte, o dopo che la redazione ha cancellato o spostato un avviso: non cambia nulla (Task 6).

---

### Task 1: calcolo dei collegamenti di un solo elemento

> ⚠️ Realizzato in modo diverso: si confrontano anche le distanze, e il raggio lo decide `ST_Distance`. Vedi [notes.md](notes.md#divergenze-dal-piano).

Requisiti: [R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3), [R16](overview.md#r16).

**Files:** Create `app/Services/ProximityLinksService.php`, `app/Support/ProximityChange.php`; Test `tests/Feature/Proximity/ProximityLinksServiceTest.php`

**Interfaces — Produces:**
- `final readonly class ProximityChange { public function __construct(public array $trackIds, public bool $changed) }`: `trackIds` sono le tracce da ripubblicare, prima e dopo il ricalcolo, senza ripetizioni.
- `ProximityLinksService::relinkPoi(int $poiId, bool $write = true): ProximityChange`
- `ProximityLinksService::relinkTrack(int $trackId, bool $write = true): ProximityChange`, che comprende la traccia stessa

- [ ] **Step 1:** test:
  - `links a poi only to tracks of the same app within the radius`
  - `moving a poi replaces its links and reports old and new tracks`
  - `links a track to pois and to nearby tracks in both directions`
  - `does not touch links between other elements` (confronto dell'intera pivot prima e dopo)
  - `gives the same rows as the import job` (`CalculatePoiTracksChunkJob` e `CalculateNearbyTracksChunkJob` sugli stessi dati)
  - `write false reports the change without writing`
  - `poi far from every track has no links`
- [ ] **Step 2:** eseguirli: falliscono.
- [ ] **Step 3:** implementare. Ogni metodo apre una transazione e prende `pg_advisory_xact_lock` con una costante unica, **poi** legge la geometria: chi aspetta il lock vede l'ultima posizione. `order` è la distanza in metri arrotondata, come nell'import. `changed` confronta gli insiemi di id, non `order`.
- [ ] **Step 4:** i test passano.
- [ ] **Step 5:** prova di concorrenza sul database di test con due connessioni: la seconda aspetta la prima e la coppia compare una volta sola.

Commit: `feat(oc:9231): collegamenti per vicinanza di un solo elemento`

### Task 2: ricalcolo al salvataggio

> ⚠️ Realizzato in modo diverso: la ripubblicazione è un job a parte. Vedi [notes.md](notes.md#divergenze-dal-piano).

Requisiti: [R1](overview.md#r1), [R2](overview.md#r2), [R4](overview.md#r4), [R5](overview.md#r5), [R17](overview.md#r17).

**Files:**
- Create `app/Jobs/RelinkProximityJob.php`, `app/Observers/ProximityObserver.php`
- Modify `app/Support/TrackPublisher.php`, `app/Providers/AppServiceProvider.php`
- Test `tests/Feature/Proximity/RelinkOnSaveTest.php`

**Interfaces — Produces:**
- `RelinkProximityJob::forPoi(int $id): self`, `RelinkProximityJob::forTrack(int $id): self`; coda `default`, 3 tentativi, attese di 30 e 120 secondi.
- `TrackPublisher::republishLinks(array $trackIds): array`: aggiorna `updated_at`, accoda `UniqueUpdateEcTrackAwsJob` e chiama `searchable()`. Non rigenera le tile, che non contengono i POI. Restituisce gli errori, come `publish()`.

- [ ] **Step 1:** test: creare un POI e una traccia accoda il job giusto; cambiare nome no; cambiare geometria o `app_id` sì; una transazione annullata non accoda nulla; dopo il job le tracce vecchie e nuove hanno `updated_at` nuovo e il job del JSON accodato; il PDF risulta da rigenerare (`PrintService::isFresh()` falso); un elemento già cancellato non dà errore; `failed()` scrive un `Log::error` con tipo e id.
- [ ] **Step 2:** eseguirli: falliscono.
- [ ] **Step 3:** implementare. L'observer è registrato su `App\Models\EcTrack`, `App\Models\EcPoi` e `Wm\WmPackage\Models\EcPoi`, usa `wasChanged(['geometry', 'app_id'])` e accoda con `afterCommit()`. Se `republishLinks()` restituisce errori il job fallisce e viene ritentato.
- [ ] **Step 4:** i test passano, poi l'intera suite: con la coda `sync` i test che creano POI e tracce ora scrivono anche le pivot.

Commit: `feat(oc:9231): collegamenti ricalcolati quando si salva un POI o una traccia`

### Task 3: creazioni che saltano gli observer

Requisiti: [R1](overview.md#r1), [R2](overview.md#r2), [R7](overview.md#r7).

**Files:**
- Modify `app/Observers/TrailRegistryCodeObserver.php`, `app/Nova/EcPoi.php`
- Create `app/Nova/Actions/UploadPoiFileWithLinks.php`
- Test `tests/Feature/Proximity/RelinkOnOtherCreationsTest.php`

- [ ] **Step 1:** test con i percorsi veri: `TrailRegistryService::approve()` accoda il job per la traccia creata; l'action `ConvertUgcPoiToEcPoi` lo accoda per il POI; l'upload Excel lo accoda per i POI creati e per quelli spostati.
- [ ] **Step 2:** eseguirli: Catasto ed Excel falliscono; l'UGC passa già grazie al Task 2.
- [ ] **Step 3:** implementare. Catasto: quando `ec_track_id` del codice viene valorizzato, `RelinkProximityJob::forTrack()` dopo il commit. Excel: la sottoclasse di `UploadPoiFile` chiama il padre e accoda il job per i POI con `updated_at` non precedente all'inizio dell'upload; in `actions()` prende il posto di quella del package. Un POI in più ricalcolato non fa danni.
- [ ] **Step 4:** i test passano.

Commit: `feat(oc:9231): collegamenti anche per Catasto, UGC e upload Excel`

### Task 4: cancellazione dei POI

> ⚠️ Realizzato in modo diverso: la ripubblicazione passa da un job. Vedi [notes.md](notes.md#divergenze-dal-piano).

Requisiti: [R8](overview.md#r8), [R18](overview.md#r18).

**Files:** Modify `app/Models/EcPoi.php`, `app/Nova/EcPoi.php`, `lang/en.json`, `lang/it.json`; Test `tests/Feature/EcPoi/DeletePoiTest.php`

- [ ] **Step 1:** test: un POI collegato a due tracce si cancella da Nova, le righe spariscono e le due tracce si ripubblicano; se la cancellazione fallisce i collegamenti restano; due POI selezionati, o «seleziona tutti», ricevono un errore e **nessuno** dei due sparisce; un solo POI selezionato dalla index si cancella.
- [ ] **Step 2:** eseguirli: falliscono.
- [ ] **Step 3:** implementare. `App\Models\EcPoi::delete()` toglie i collegamenti e chiama il padre nella stessa transazione, poi `republishLinks()` dopo il commit. In `App\Nova\EcPoi::authorizedToDelete()`, se la richiesta è una `DeleteResourceRequest` e `isForSingleResource()` è falso, `abort(500, …)`: Nova filtra in silenzio i record non autorizzati, e mostra il messaggio solo con un 500, come già fa `EcPoiObserver`. Testo it: «I POI si cancellano uno alla volta: selezionane uno solo.»
- [ ] **Step 4:** i test passano; verificare nel browser che il messaggio si legga.

Commit: `feat(oc:9231): un POI collegato si cancella, uno alla volta`

### Task 5: come escono gli avvisi

> ⚠️ Realizzato in modo diverso: il punto di aggancio è `ForestasGeoJsonService`. Vedi [notes.md](notes.md#divergenze-dal-piano).

Requisiti: [R9](overview.md#r9), [R10](overview.md#r10), [R11](overview.md#r11).

**Files:**
- Create `app/Support/WarningPoi.php`
- Modify `app/Services/ForestasStorageService.php`, `app/Models/EcTrack.php`
- Test `tests/Feature/EcPoi/WarningPoiOutputTest.php`

**Interfaces — Produces:** `WarningPoi::IDENTIFIER = 'warnings'`, `ICON = 'txn-warning'`, `COLOR = '#ff0000'`; `WarningPoi::decorate(array $properties): array`, che lascia identiche le proprietà di un POI senza quel type.

- [ ] **Step 1:** test su `pois.geojson` e su `getDetailGeojson()` della traccia: un avviso ha `color` `#ff0000` e `taxonomy.poi_type.identifier` `warnings` anche quando è il secondo type; nella traccia, con una foto e `show_image_on_map` acceso, esce `feature_image.show_image_on_map = false` e la foto resta; un POI normale è identico a prima; tolto il type, il colore sparisce; `getFeatureCollectionMap()` dà `pointIcon` `txn-warning` e `pointIconColor` `#ff0000`.
- [ ] **Step 2:** eseguirli: falliscono.
- [ ] **Step 3:** implementare. In `storePois()` il colore è indipendente dagli enti: se uno dei due passi fallisce l'altro si scrive lo stesso, e gli oggetti vuoti restano `{}`. In `getDetailGeojson()` i `related_pois` sono `JsonResource`: si risolvono prima di decorarli.
- [ ] **Step 4:** i test passano.

Commit: `feat(oc:9231): gli avvisi escono rossi e con il triangolo`

### Task 6: command che recupera gli avvisi di GeoHub

> ⚠️ Realizzato in modo diverso: l'icona si aggiunge con `InclusivityIconSet`. Vedi [notes.md](notes.md#divergenze-dal-piano).

Requisiti: [R9](overview.md#r9), [R13](overview.md#r13), [R14](overview.md#r14), [R15](overview.md#r15), [R19](overview.md#r19), [R20](overview.md#r20).

**Files:**
- Create `app/Console/Commands/RestoreGeohubWarningsCommand.php`, `resources/icons/txn-warning.svg`
- Modify `app/Services/InclusivityIconSet.php`
- Test `tests/Feature/EcPoi/RestoreGeohubWarningsCommandTest.php`, `tests/Feature/Inclusivity/InclusivityIconSetTest.php`

**Interfaces — Produces:** `forestas:restore-geohub-warnings {--dry-run}`; `InclusivityIconSet::missing(array $names = self::ICONS)` e `addMissing(array $names = self::ICONS)`.

Dati, solo in italiano come su GeoHub:

| geohub_id | Nome | lon | lat | Descrizione |
|---|---|---|---|---|
| 105639 | Frana | 8.379731923 | 39.374565946 | Presenti delle piccole frane sul sentiero D 301 nei pressi della spiaggia di Cala Domestica |
| 106276 | Frana | 8.903535 | 39.191115 | Presenti frane, pietrame instabile e tratti esposti |
| 105640 | Vegetazione invadente | 8.967131 | 40.176165 | Alcuni tratti risultano non praticabili per la crescita della vegetazione |
| 106278 | Ponte Tibetano NON praticabile | 9.261345863 | 39.780046602 | Evitare i periodi di piena del Rio Nuluttu: non essendo attraversabile tramite il ponte tibetano, è possibile guadarlo solo con poca acqua |

- [ ] **Step 1:** test: il primo lancio crea type (it «Avvertenze», en «Warnings») e 4 POI con `properties.geohub_id`, senza `out_source_feature_id`; il secondo non crea nulla; un avviso cancellato non torna; uno modificato resta com'è; un type già creato a mano si riusa; se il set di icone non si può scrivere, esce con errore e il database non cambia; `--dry-run` non scrive; nessuna richiesta HTTP; un POI «Ponte tibetano sul rio Nuluttu» già presente non cambia.
- [ ] **Step 2:** eseguirli: falliscono.
- [ ] **Step 3:** implementare. Prima l'icona, poi una transazione con type e POI. Gli id già ripristinati stanno in `properties.restored_geohub_ids` del type, che `getJson()` non pubblica: è ciò che impedisce di ricreare un avviso cancellato. `txn-warning.svg` ha un solo `<path>`, con i tre tracciati di GeoHub uniti, perché `drawing()` ne legge uno. Autore dei POI: quello degli altri POI dell'app. Alla fine rigenera l'`icons.json` dell'app con `AppIconsService`; i collegamenti li fa il Task 2.
- [ ] **Step 4:** i test passano; lanciarlo in locale con `--dry-run`, poi davvero, e controllare che i 4 avvisi abbiano tracce collegate.

Commit: `feat(oc:9231): command che recupera gli avvisi di GeoHub`

### Task 7: command per i contenuti già presenti

> ⚠️ Realizzato in modo diverso: il command ha anche `--republish` e la copia sta in `storage/app/private/`. Vedi [notes.md](notes.md#divergenze-dal-piano).

Requisiti: [R6](overview.md#r6).

**Files:** Create `app/Console/Commands/RelinkProximityCommand.php`; Test `tests/Feature/Proximity/RelinkProximityCommandTest.php`

**Interfaces — Produces:** `forestas:relink-proximity {--dry-run} {--poi=*} {--track=*}`, `Isolatable`; senza id passa tutti i POI e tutte le tracce.

- [ ] **Step 1:** test: collega un POI e una traccia creati senza eventi; non ripubblica chi non cambia; `--dry-run` elenca e non scrive; prima di scrivere salva una copia delle due pivot; un errore su un elemento non ferma gli altri e il command esce con errore.
- [ ] **Step 2:** eseguirli: falliscono.
- [ ] **Step 3:** implementare. Copia in `storage/app/proximity-links/<data>.json`; se non si scrive, il command si ferma. Ripubblica una volta sola, alla fine, le tracce degli elementi con `changed`.
- [ ] **Step 4:** i test passano. Lanciarlo in locale con `--dry-run`: deve segnalare la traccia di prova 781. Annotare la durata: nell'import 100 tracce impiegavano 124 secondi.

Commit: `feat(oc:9231): command che ricalcola i collegamenti già presenti`

### Task 8: configurazione del package e testo guida

> ⚠️ Realizzato in modo diverso: testo guida più corto. Vedi [notes.md](notes.md#divergenze-dal-piano).

Requisiti: [R7](overview.md#r7), [R12](overview.md#r12).

**Files:** Modify `app/Providers/AppServiceProvider.php`, `app/Support/ResourceFieldHelp.php`, `lang/en.json`, `lang/it.json`, puntatore `wm-package`; Test `tests/Feature/Nova/ResourceFieldHelpTest.php`, `tests/Feature/Proximity/CreatePoiFromTrackTest.php`

- [ ] **Step 1:** test: un POI creato in Nova partendo da una traccia, ma a più di 1 km, non resta collegato; a meno di 1 km è collegato una volta sola; il testo guida dei type contiene la spiegazione nuova.
- [ ] **Step 2:** eseguirli: falliscono.
- [ ] **Step 3:** `wm-package.attach_new_poi_to_source_track` a `false` in `register()`. Aggiungere al testo dei type: «Usa «Avvertenze» per un problema in un punto preciso, come una frana: esce sulla mappa con un triangolo rosso. Un messaggio sull'intero sentiero si scrive nella traccia, in «Stato»; i rischi fissi, come le zecche, sono fra le sue tassonomie.»
- [ ] **Step 4:** i test passano.

Commit: `feat(oc:9231): testo guida sugli avvisi e configurazione del package`

### Task 9: documentazione e verifica finale

**Files:** Create `docs/knowledge/9231-avvisi-puntuali-sulla-mappa.md`, `docs/howto/recuperare-gli-avvisi-di-geohub.md`; Modify `docs/knowledge/dettaglio-del-poi-dati-forestas.md`, `app/Nova/Concerns/HasMirroredRelations.php` (solo il commento), `CLAUDE.md`

- [ ] **Step 1:** pagina di conoscenza: quando scatta il ricalcolo, il lock, chi salta gli observer, come escono gli avvisi. Howto: ordine dei due command su ogni ambiente (prima gli avvisi, poi il ricalcolo) e come tornare indietro.
- [ ] **Step 2:** `docker exec php-forestas composer check`.
- [ ] **Step 3:** prova completa in locale: dalla traccia 771 creare un avviso con il pulsante, controllare collegamenti, JSON e `pois.geojson`, poi cancellarlo e ricontrollare. Aprire la 781, verificare i correlati e **cancellarla**.
- [ ] **Step 4:** su dev, dopo il rilascio: triangolo rosso sulla mappa generale e su quella della traccia, nell'app e nella webapp; avviso visibile aprendo il layer dell'area.

Commit: `docs(oc:9231): avvisi puntuali e collegamenti automatici`
