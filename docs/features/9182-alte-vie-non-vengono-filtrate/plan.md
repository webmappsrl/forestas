> Ticket: oc:9182
> Stato: approvato il 2026-12-21; task 1–5 eseguiti il 2026-12-21, task 6 dopo il merge

# Alte vie: non vengono filtrate — piano di implementazione

> **Per chi esegue con agenti:** sub-skill richiesta `superpowers:subagent-driven-development`
> (consigliata) o `superpowers:executing-plans`. I passi usano le caselle (`- [ ]`).

**Obiettivo:** l'attività `high-routes` («Alte vie») assegnata una volta, da un command, ai
sentieri oltre i 1000 m, visibile su sito e app, e conservata dall'import.

**Architettura:** un command dello shard (`forestas:assign-high-routes`) crea l'attività, calcola
il DEM che manca una traccia alla volta, applica la regola e pubblica solo le tracce toccate.
L'import smette di togliere le attività senza provenienza Drupal. wm-package non si tocca.

**Stack:** Laravel 12, PHP 8.4, Pest, PostgreSQL + PostGIS, Scout/Elasticsearch, Horizon.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- **Nessun commit durante l'esecuzione**: i passi «Commit» sono istruzioni per la chiusura. Il
  primo commit lo fa il dev. Nessun subagent committa.
- **Identificatori in inglese** (classi, metodi, variabili, chiavi); commenti, docblock e output
  rivolto alle persone in italiano.
- **Test solo con l'isolamento verificato** (`.claude/rules/test.md`): `.env.testing` punta a
  `forestas_testing` e il database esiste. Se non è verificabile, non si lanciano: si chiede al dev.
- **Nessun test chiama `dem.maphub.it`**: ogni test del command ha `Http::fake()`
  (`tests/TestCase.php` ha `Http::preventStrayRequests()`).
- **wm-package resta com'è**: niente modifiche e niente puntatore nuovo.
- **La regola**: tipo di percorso `route-type-trail`, `dem_data.ele_max` **maggiore** di 1000,
  confronto numerico.
- **Lanci uno dopo l'altro**: dev, poi UAT solo a command finito su dev, poi produzione.

## Punti da guardare in review

1. **Quota scritta come testo**: `'998' > '1000'` è vero fra stringhe. Il test del task 2 usa 998.
2. **Sentiero senza termine `route-type`** (succede alle tracce nate da un'istanza): resta fuori.
   Test nel task 2.
3. **Risposta DEM senza `ele_max`**: conta come calcolo fallito, la traccia non riceve nulla. Test
   nel task 3.
4. **Le altre chiavi di `properties` dopo il calcolo del DEM** (`forestas`, `manual_data`…):
   restano identiche. Test nel task 3.
5. **Import di una traccia con «Alte vie» quando le attività Drupal cambiano**: `high-routes` resta,
   quella Drupal tolta sparisce. Test nel task 1.

---

### Task 1: l'import toglie solo le attività che vengono da Drupal

> ⚠️ Annullato nella review del 22/12/2026: vedi [notes.md](notes.md#modifiche-ai-requisiti).

> ⚠️ Divergenza: il setup del test esistente «fix P1» è cambiato, vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task).

Realizza [R6](overview.md#r6).

**File:**
- Modifica: `app/Services/Import/SardegnaSentieriImportService.php` (`syncTrackActivities()`)
- Test: `tests/Feature/Import/SardegnaSentieriImportServiceTest.php`

**Interfacce:**
- Produce: `private static function isFromDrupal(TaxonomyActivity $activity): bool` — vero se
  `properties.source_id` è valorizzato. È la provenienza che l'import scrive su ogni attività che
  crea (blocco `findOrNewActivity()` + `source_id`/`vocabulary`).

- [x] **Passo 1: test che falliscono**, con gli helper del file (`mockSardegnaSentieriSource()`,
  `minimalTrackFeature()`, `makeServiceWith()`, `gpxWithoutNamespace()`), sul modello del test
  `rimuove le TaxonomyActivity quando la API restituisce lista vuota (fix P1)`:
  - `it('conserva le attività senza provenienza Drupal, come high-routes (oc:9182)')`: attività
    `high-routes` creata senza `source_id` e attaccata a mano alla traccia 75; reimport della 75
    con `tipologia_sentieri = ['111']` → la traccia ha `escursionismo` **e** `high-routes`.
  - `it('toglie ancora le attività Drupal che Drupal non manda più (oc:9182)')`: dopo un primo
    import con `111`, la traccia ha anche `high-routes`; un secondo import senza tassonomie →
    resta solo `['high-routes']`.
- [x] **Passo 2:** `vendor/bin/pest tests/Feature/Import/SardegnaSentieriImportServiceTest.php` →
  i due test nuovi FALLISCONO (l'import toglie `high-routes`).
- [x] **Passo 3:** in `syncTrackActivities()`, prima del `sync()`, aggiungere agli `$ids` gli id
  delle attività già sulla traccia per cui `isFromDrupal()` è falso. Il `sync()` resta uno solo,
  dentro `TaxonomyActivityable::withoutEvents()`. Aggiornare il docblock.
- [x] **Passo 4:** stesso comando → PASS, compreso il test `fix P1` esistente. Se quel test
  fallisce, l'attività del test non ha `source_id`: va capito prima di cambiare il test.
- [ ] **Passo 5: commit** (alla chiusura) — `feat(oc:9182): l'import conserva le attività che non vengono da Drupal`

### Task 2: command, attività e regola

Realizza [R1](overview.md#r1), [R2](overview.md#r2), [R4](overview.md#r4).

**File:**
- Crea: `app/Console/Commands/AssignHighRoutesCommand.php`
- Modifica: `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` (`ACTIVITY_NAMES`,
  `ACTIVITY_ICONS`)
- Test: `tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php`

**Interfacce:**
- Produce, in `AssignHighRoutesCommand`:
  - firma `forestas:assign-high-routes {--dry-run} {--pause=1000}`: la pausa è in millisecondi fra
    due chiamate DEM, e la usa il task 3;
  - `public const IDENTIFIER = 'high-routes'`, `public const MIN_ELE_MAX = 1000`,
    `public const ROUTE_TYPE = 'route-type-trail'`;
  - `private function trails(): Builder`: tracce con il termine `ROUTE_TYPE` (`taxonomyTerms`);
  - `private function eligible(): Builder`: `trails()` con
    `NULLIF(properties->'dem_data'->>'ele_max','')::numeric > MIN_ELE_MAX` e senza `high-routes`;
  - `private function ensureActivity(): TaxonomyActivity`: `firstOrNew` per identifier. Se è nuova,
    nomi da `ACTIVITY_NAMES['high-routes']`, icona da `ACTIVITY_ICONS['high-routes']`,
    `saveQuietly()`. Mai `properties.source_id`;
  - `private function assign(TaxonomyActivity $activity): Collection`: dà l'attività alle tracce di
    `eligible()` e restituisce le `EcTrack` toccate in questo lancio (le usa il task 4).
- Produce, in `ConfigureTaxonomyTermsCommand`:
  `'high-routes' => ['it' => 'Alte vie', 'en' => 'High routes']` e `'high-routes' => 'txn-mountain'`.

- [x] **Passo 1: test che falliscono.** Helper del file:
  `highRoutesTrack(?float $eleMax, ?string $routeType = 'route-type-trail'): EcTrack`, con
  `EcTrack::factory()->createQuietly()` del package, `properties.dem_data.ele_max` e il termine
  attaccato. Famiglia e termini `route-type` come in `tests/Feature/Nova/ResourceSaveTest.php`.
  Tutti i test chiamano il command con `--pause=0`.
  - `it('dà high-routes ai soli sentieri oltre i 1000 m')`: sentieri 1001 e 1818 sì; sentieri
    1000 e 998 no; itinerario 1500 e cammino 1500 no; traccia senza `route-type` a 1500 no.
  - `it('crea l\'attività con nomi, icona e senza provenienza Drupal')`: `name` it «Alte vie», en
    «High routes», `icon` `txn-mountain`, nessun `source_id`. Nessun termine `primary-activity`
    `…-high-routes` creato.
  - `it('non toglie né cambia le altre attività della traccia')`: sentiero 1200 con `hiking` →
    `hiking` e `high-routes`.
  - `it('è idempotente e non toglie le assegnazioni a mano')`: due lanci → righe del pivot uguali;
    sentiero 500 con `high-routes` messa a mano → la tiene.
  - `it('--dry-run non scrive e non chiama il DEM')`: `Http::fake()` + `Http::assertNothingSent()`;
    nessuna attività creata, nessuna riga nel pivot; l'output nomina il sentiero 1200 e, per una
    traccia senza `dem_data`, contiene «Sentieri senza DEM da calcolare: 1».
- [x] **Passo 2:** `vendor/bin/pest tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php` →
  FAIL (command inesistente).
- [x] **Passo 3:** costanti in `ConfigureTaxonomyTermsCommand`, poi il command. L'assegnazione è
  per traccia, `syncWithoutDetaching([$activity->id])` dentro
  `TaxonomyActivityable::withoutEvents()`: senza eventi, perché l'observer del pivot riscriverebbe
  le icone dell'app a ogni riga (la pubblicazione la fa il task 4). L'output elenca id e nome delle
  tracce assegnate, e un `Log::info('forestas:assign-high-routes', ['assigned' => $ids])` le
  registra.
- [x] **Passo 4:** stesso comando → PASS. Poi
  `vendor/bin/pest tests/Feature/Taxonomy/ConfigureTaxonomyTermsCommandTest.php tests/Feature/Import`
  → PASS: la costante in più non deve rompere chi conta le attività.
- [ ] **Passo 5: commit** — `feat(oc:9182): command che assegna «Alte vie» ai sentieri oltre i 1000 m`

### Task 3: DEM calcolato una traccia alla volta

> ⚠️ Divergenza: le `properties` vuote (`[]`) richiedono un caso a parte nella query, vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task).

Realizza [R3](overview.md#r3) e la parte DEM di [R4](overview.md#r4).

**File:**
- Modifica: `app/Console/Commands/AssignHighRoutesCommand.php`
- Test: `tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php`

**Interfacce:**
- Consuma: `trails()`, l'opzione `--pause` (task 2); `EcTrack::getGeojson(): array`; dal package
  `EcTrackService::fetchDemTechData(array $geojson, ?int $timeout = null): array` e
  `normalizeDemData(array $properties): array` (riceve `$response['properties']`), con
  `app(EcTrackService::class)`, come fa `updateDemData()`.
- Produce: `private function computeMissingDem(int $pauseMs): array{computed: int, failed: list<int>}`,
  chiamata prima di `eligible()` e mai con `--dry-run`.

- [x] **Passo 1: test che falliscono**, con una risposta finta sul modello di `demOk()` in
  `wm-package/tests/Feature/TrailRegistry/ApplicationDemServiceTest.php` più `ele_max`:
  - `it('calcola il DEM che manca e poi applica la regola')`: sentiero senza `dem_data`, con
    `properties.forestas = ['nid' => 1]`; `Http::fake(['*' => Http::response(<ele_max 1200>)])` →
    `dem_data.ele_max = 1200`, `high-routes` assegnata, `properties.forestas` identico.
  - `it('non ricalcola il DEM che c\'è già')`: solo sentieri con `ele_max` → `Http::assertNothingSent()`.
  - `it('un DEM fallito non ferma gli altri')`: due sentieri senza DEM; `Http::fakeSequence()` con
    un 500 e poi una risposta a 1100 → il secondo ha `high-routes`, il primo no. L'output nomina
    l'id fallito e il command esce con `FAILURE` dopo aver finito.
  - `it('una risposta senza ele_max conta come fallita')`: risposta senza `ele_max` → nessuna
    assegnazione, id nell'elenco dei falliti, `dem_data` non scritto.
- [x] **Passo 2:** `vendor/bin/pest tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php` → i
  quattro test nuovi FALLISCONO.
- [x] **Passo 3:** `computeMissingDem()`. Per ogni id dei `trails()` senza `ele_max`, in ordine di
  id:
  - ricarica la traccia;
  - chiama il DEM;
  - scrive **solo** `dem_data` con un `UPDATE ec_tracks SET properties = jsonb_set(COALESCE(properties, '{}'::jsonb), '{dem_data}', ?::jsonb) WHERE id = ?`;
  - eccezione o risposta senza `ele_max`: id nei falliti e `Log::warning`;
  - `usleep($pauseMs * 1000)` fra due chiamate.

  Non si usa `updateDemData()`, che salva tutte le `properties` lette prima della chiamata e
  sovrascriverebbe le modifiche fatte nel frattempo. Le tracce col DEM calcolato ma senza «Alte
  vie» non si ripubblicano: su dev e UAT il loro DEM resta a database finché la traccia non si
  salva.
- [x] **Passo 4:** stesso comando → PASS.
- [ ] **Passo 5: commit** — `feat(oc:9182): il command calcola il DEM mancante una traccia alla volta`

### Task 4: pubblicazione delle tracce toccate

> ⚠️ Divergenza: i test usano `Bus::fake` e non `Queue::fake`, vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task). Dopo la review la pubblicazione copre anche le tracce con il DEM calcolato, aggiorna `updated_at` e ha `--republish`: vedi [notes.md](notes.md#modifiche-ai-requisiti).

Realizza [R5](overview.md#r5).

**File:**
- Modifica: `app/Console/Commands/AssignHighRoutesCommand.php`
- Test: `tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php`

**Interfacce:**
- Consuma: le tracce restituite da `assign()` (task 2); `App\Jobs\UniqueUpdateEcTrackAwsJob`
  (costruttore `EcTrack`); `Wm\WmPackage\Jobs\Pbf\DispatcherAppPbfsDebouncedJob(int $appId)`, che
  rigenera le tile di tutta l'app; `Wm\WmPackage\Jobs\UpdateAppConfigJob(int $appId)`;
  `AppIconsService::writeIconsOnAws(int $appId)`, risolto dal container perché il test lo
  sostituisce.
- Produce: `private function publish(Collection $tracks): void`, chiamata solo se ci sono tracce
  assegnate in questo lancio.

- [x] **Passo 1: test che falliscono**, con `Queue::fake()` e
  `$this->mock(AppIconsService::class)`:
  - `it('pubblica solo le tracce che ricevono Alte vie')`: un sentiero a 1200 e uno a 800 sulla
    stessa app → `UniqueUpdateEcTrackAwsJob` accodato per il primo soltanto;
    `DispatcherAppPbfsDebouncedJob` e `UpdateAppConfigJob` accodati una volta con l'`app_id`;
    `writeIconsOnAws($appId)` chiamato una volta.
  - `it('un secondo lancio non ripubblica nulla')`: dopo il primo lancio, `Queue::fake()` di nuovo
    → nessun job accodato, `writeIconsOnAws` mai chiamato.
- [x] **Passo 2:** stesso file di test → FAIL.
- [x] **Passo 3:** `publish()`:
  - per traccia: `searchable()` e `UniqueUpdateEcTrackAwsJob`;
  - per ogni `app_id` distinto: `DispatcherAppPbfsDebouncedJob`, `UpdateAppConfigJob` e
    `writeIconsOnAws()`.

  Le tile si rigenerano una volta per l'app e non traccia per traccia: `GenerateEcTrackPBFBatch`
  accoda le tile dallo zoom 7 al 14 del riquadro di ogni traccia, e 114 sentieri vicini
  rigenererebbero molte volte le stesse tile. È lo stesso job che parte quando si riordinano i
  layer.

  Alla fine l'output ricorda che il sito mostra i sentieri al primo rinnovo della copia delle
  tracce, o subito con «Aggiorna ora».
- [x] **Passo 4:** stesso comando → PASS. Poi la suite intera (`vendor/bin/pest`), `composer
  format` e `vendor/bin/phpstan analyse` → PASS e nessun errore nuovo.
- [ ] **Passo 5: commit** — `feat(oc:9182): il command pubblica le tracce con «Alte vie», config e icone dell'app`

### Task 5: documentazione

> ⚠️ Divergenza: aggiornate anche due righe del `CLAUDE.md`, vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task).

Nello stesso branch, prima della PR. Ogni aggiunta passa da `wm-context-guard` (fase
`update-context` del workflow).

**File:**
- Modifica: `docs/knowledge/classificazioni-e-inclusivita.md`. «Alte vie» è un'attività dello
  shard: niente provenienza Drupal e una regola fissa, quella del command. Come si rilancia il
  command, e come si torna indietro: si cancellano le righe del pivot con `high-routes`.
- Modifica: `docs/knowledge/8806-filtro-ec-tracce.md`. L'import toglie solo le attività con
  `properties.source_id`.
- Modifica: `.claude/rules/import-sardegna-sentieri.md`. Dopo un `--reset` si rilancia
  `forestas:assign-high-routes`: il reset cancella le tracce, quindi anche «Alte vie» e il DEM.

- [x] **Passo 1:** le tre aggiunte, controllate con `wm-context-guard`.
- [ ] **Passo 2: commit** — `docs(oc:9182): «Alte vie» e attività che l'import conserva`

### Task 6: messa in opera, un ambiente alla volta

Realizza la verifica di [R2](overview.md#r2), [R5](overview.md#r5), [R7](overview.md#r7). Si fa dopo
il merge in `develop` (dev e UAT si aggiornano col deploy automatico,
`docs/howto/deploy-automatico.md`). La produzione arriva dopo il rilascio in `main`.

- [ ] **Passo 1: dev.**
  - In Nova o nel database, `hiking` deve chiamarsi «Escursionismo»: con il nome di prima di
    oc:9105 («Alte vie») il filtro mostrerebbe due «Alte vie». Se serve, prima
    `sardegnasentieri:configure-taxonomy-terms --dry-run`, poi senza `--dry-run`.
  - `docker exec php-forestasdev php artisan forestas:assign-high-routes --dry-run`: atteso circa
    615 sentieri senza DEM, nessuna chiamata.
  - Poi il lancio vero dentro `screen` sull'host, con `--isolated`.
  - Se il riepilogo dice «Pubblicazione non riuscita», si ripara con `--republish`.
  - Atteso: riepilogo con assegnati, DEM calcolati e falliti; exit 0, oppure l'elenco dei falliti
    da rilanciare. In locale, il 21/12, 4 chiamate su 166 sono andate in timeout: il secondo
    lancio ricalcola solo le tracce senza DEM.
- [ ] **Passo 2: verifiche su dev.**
  - Filtro «Attività» di Nova con «Alte vie».
  - `config.json` dell'app con l'opzione.
  - Sul sito, dopo «Aggiorna ora», `/sentieri/?activity=high-routes` con i sentieri.
  - Il dettaglio di una traccia con il tag.
  - Nell'App, filtro con l'icona e linee visibili.
  - In Nova si aggiunge e si toglie «Alte vie» a una traccia e si guarda se arriva al sito: se non
    arriva, è un bug da annotare in `notes.md` prima di proseguire ([R7](overview.md#r7)).
- [ ] **Passo 3: UAT**, solo a command finito su dev: stessi passi 1 e 2 con `php-forestasuat`.
  Lì il container del database non si chiama `postgres-forestas`: il nome si legge con
  `docker ps` prima di interrogarlo.
- [ ] **Passo 4: produzione**, dopo il rilascio in `main`.
  - `docker exec php-forestas php artisan forestas:assign-high-routes --dry-run`: atteso 0 DEM da
    calcolare e circa 114 sentieri. Il numero può cambiare con i sentieri nati dopo il 21/12.
  - Poi il lancio vero e le verifiche del passo 2, senza la modifica di prova in Nova.
- [ ] **Passo 5: chiusura.** Elenchi per la risposta al cliente: le alte vie di Drupal rimaste
  fuori e i sentieri nuovi. Da qui oc:9201 può cambiare il link del pulsante della home in
  produzione: avvisare quella sessione.
