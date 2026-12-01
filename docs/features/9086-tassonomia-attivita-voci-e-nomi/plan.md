> Ticket: oc:9086
> Stato: seguito, con 1 divergenza annotata in notes.md

# Tassonomia Attività: l'import detta voci e nomi — piano

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development
> (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use
> checkbox (`- [ ]`) syntax for tracking.
>
> **Nessun comando git va eseguito durante l'implementazione.** I blocchi `git commit` dei task
> sono istruzioni testuali: il primo commit lo fa il dev alla chiusura.

**Goal:** togliere all'import di Sardegna Sentieri il controllo sul contenuto di
`taxonomy_activities` — quali righe esistono e come si chiamano — e restituirlo a Forestas.

**Architecture:** due metà con la stessa radice. La prima sostituisce le tre righe che attività non
sono (`trail`, `itinerary`, `walk`) con i termini `route-type` che già le duplicano: l'import
smette di crearle, `ConfigureTaxonomyTermsCommand` le toglie a ogni giro, l'import non lascia layer
agganciati. La seconda fa di `ACTIVITY_NAMES` la fonte del nome in italiano e in inglese:
l'import non lo sovrascrive più, il comando lo riallinea sempre, e i termini `primary-activity` lo
ricopiano. Niente migration: tutto passa dal comando, che l'import chiama a ogni giro, quindi ogni
ambiente si allinea da sé.

**Tech Stack:** Laravel 12, PHP 8.4, PostgreSQL + PostGIS, Nova 5.7.6, Pest, PHPStan livello 5.

**Spec:** [overview.md](overview.md)

## Global Constraints

- **Due repo, in quest'ordine:** i task 1 e 2 sono in `wm-package/` (submodule), i task dal 3 in
  poi in `forestas`. La PR del package si mergia per prima; il bump del submodule entra nella PR di
  forestas (task 10).
- **Nessuna migration.** Ogni cambiamento al dato passa da `sardegnasentieri:configure-taxonomy-terms`
  o dall'import.
- **Identificatori in inglese**, anche con dominio italiano. Italiano solo in commenti, docblock e
  testi mostrati a persone.
- **Prima di lanciare la suite va verificato l'isolamento del database**
  ([.claude/rules/test.md](../../../.claude/rules/test.md)): `.env.testing` esiste e punta a
  `forestas_testing`, e quel database esiste. Se non è verificabile, non si lancia e si chiede.
  I test del package girano sul database `wm_package`, con la sua `phpunit.xml.dist`.
- **Comando dei test:** `docker exec -i php-forestas vendor/bin/pest --filter=<nome>`.
- **PHPStan livello 5** gira in CI: `docker exec -i php-forestas vendor/bin/phpstan analyse`.
- **I nomi delle sette attività** sono quelli di [R5](overview.md#r5) e della tabella sotto, uguali
  in ogni file toccato:

  | identifier | it | en |
  |---|---|---|
  | `trekking` | Trekking | Trekking |
  | `hiking` | Escursionismo | Hiking |
  | `mtb` | Mountain bike | Mountain bike |
  | `horse` | Equitazione | Horse riding |
  | `accessible-trails` | Percorsi accessibili | Accessible trails |
  | `nordic-walking` | Nordic Walking | Nordic walking |
  | `educational-trails` | Sentiero didattico | Educational trail |

## Review Focus

- **Un'attività fuori da `ACTIVITY_NAMES`** — le righe che nascono dal vocabolario Drupal
  `tipologia_sentieri` e non sono fra le sette devono continuare a prendere nome e lingue
  dall'import, altrimenti nascono senza nome e nessuno gliene dà uno (test nel task 4).
- **Un layer ancora agganciato a un'attività tolta** — su un ambiente rimasto indietro, le sue
  tracce sparirebbero in silenzio (test nel task 7).
- **Un identifier vecchio** (`sardegnasentieri:type:sentiero`) su un ambiente mai rinominato: non
  deve sopravvivere alla pulizia, ora che Nova non lo nasconde più (test nel task 6).
- **Un secondo giro del comando** — cancellazione e riallineamento girano a ogni import: devono
  essere idempotenti e non scrivere nulla quando non c'è niente da fare (test nel task 6).
- **Una traccia che è cammino** — perde l'attività `itinerary` e tiene solo `route-type-walk`:
  comportamento voluto, va fissato da un test perché non torni di nascosto (test nel task 5).

---

### Task 1: le etichette pubblicate non dicono più «Ippovia» — repo `wm-package`

Realizza [R7](overview.md#r7) e parte di [R9](overview.md#r9).

**Files:**
- Modify: `wm-package/src/Http/Controllers/Api/TrailRegistry/PatchApplicationController.php:166,168`
- Modify: `wm-package/src/TrailRegistry/Nova/Actions/ApproveTrailApplication.php:263`

**Interfaces:**
- Consumes: niente.
- Produces: niente per gli altri task; il bump del submodule è nel task 10.

- [ ] **Step 1: cambiare l'etichetta nei due `BodyParameter`**

In entrambe le tabelle Markdown dentro le descrizioni di `activities` (riga 166) e
`primary_activity` (riga 168), la riga `| `horse` | Ippovia |` diventa
`| `horse` | Equitazione |`. Nient'altro cambia: gli identificativi restano quelli.

- [ ] **Step 2: correggere il commento che cita «Alte vie»**

Il docblock a `ApproveTrailApplication.php:263` dice che in forestas i nomi non assomigliano agli
identifier, con `hiking` è «Alte vie». Dopo questo lavoro `hiking` è «Escursionismo»: il commento
va riscritto tenendo il punto vero (l'etichetta si legge dal database, non dall'identifier) e
cambiando l'esempio.

- [ ] **Step 3: verificare che non restino occorrenze**

Run: `grep -rn "Ippovia\|Alte vie" wm-package/src/`
Expected: nessun risultato.

- [ ] **Step 4: Commit**

```bash
git add src/Http/Controllers/Api/TrailRegistry/PatchApplicationController.php src/TrailRegistry/Nova/Actions/ApproveTrailApplication.php
git commit -m "fix(oc:9086): l'etichetta di horse e' Equitazione nella pagina delle API"
```

---

### Task 2: `realignNames()`, per riallineare i nomi senza reinstallare la famiglia — repo `wm-package`

Realizza [R6](overview.md#r6).

`PrimaryActivityTaxonomyInstaller::install()` oggi fa tre cose: crea la famiglia, scrive i nomi dei
termini copiandoli dalle `TaxonomyActivity`, e chiama `enableForExistingApps()`, che riscrive i
legami tassonomia-app di **ogni** app. Quel sync è documentato come trappola nel package: toglie
`EcTrack` da ogni tassonomia e lo rimette solo a quelle passate. Chiamando `install()` a ogni
import girerebbe ~24 volte al giorno. Serve il solo pezzo dei nomi.

**Files:**
- Modify: `wm-package/src/TrailRegistry/Services/PrimaryActivityTaxonomyInstaller.php`
- Test: `wm-package/tests/Feature/TrailRegistry/PrimaryActivityTaxonomyInstallerTest.php`

**Interfaces:**
- Consumes: niente.
- Produces: `PrimaryActivityTaxonomyInstaller::realignNames(): int` — riscrive il `name` dei
  termini figli della famiglia dell'attività primaria copiandolo dalla `TaxonomyActivity` con lo
  stesso identifier, e restituisce quanti ne ha cambiati. Non crea la famiglia, non tocca
  `sort_order`, non tocca le app. Se la famiglia non esiste, restituisce `0`. Usata dal task 8.

- [ ] **Step 1: Write the failing test**

```php
it('riallinea il nome dei termini dal nome dell\'attività, senza toccare le app', function () {
    app(PrimaryActivityTaxonomyInstaller::class)->install();

    TaxonomyActivity::query()->where('identifier', 'horse')
        ->first()->setTranslation('name', 'it', 'Equitazione')->save();

    $changed = app(PrimaryActivityTaxonomyInstaller::class)->realignNames();

    expect($changed)->toBe(1);
    expect(TaxonomyTerm::query()->where('identifier', 'primary-activity-horse')
        ->first()->getTranslation('name', 'it', false))->toBe('Equitazione');
});

it('non fa nulla se la famiglia non esiste', function () {
    expect(app(PrimaryActivityTaxonomyInstaller::class)->realignNames())->toBe(0);
});
```

Il primo test crea prima le attività che gli servono, con gli identifier di
`ApplicationSchema::activities()`, seguendo le factory già usate negli altri test del dominio.

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/pest --filter="riallinea il nome dei termini"` (nel package)
Expected: FAIL, `realignNames()` non esiste.

- [ ] **Step 3: Implement `realignNames(): int`**

Estrarre da `install()` il solo ciclo sui figli, nella forma: trovata la famiglia per
`taxonomyIdentifier()`, per ogni `suffix` di `ApplicationSchema::activities()` si cerca il termine
`"{$identifier}-{$suffix}"` e, se il nome calcolato da `activityName($suffix)` è diverso da quello
in tabella, lo si scrive e si conta. `install()` continua a fare quello che fa oggi.

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/pest --filter=PrimaryActivityTaxonomyInstaller`
Expected: PASS, compresi i test già esistenti su `install()`.

- [ ] **Step 5: Commit**

```bash
git add src/TrailRegistry/Services/PrimaryActivityTaxonomyInstaller.php tests/Feature/TrailRegistry/PrimaryActivityTaxonomyInstallerTest.php
git commit -m "feat(oc:9086): realignNames() riallinea i nomi della famiglia primary-activity"
```

---

### Task 3: `ACTIVITY_NAMES` è la fonte del nome, in due lingue — repo `forestas`

Realizza [R4](overview.md#r4) e [R5](overview.md#r5).

**Files:**
- Modify: `app/Console/Commands/ConfigureTaxonomyTermsCommand.php:63` (nome della famiglia),
  `:356` (`ACTIVITY_NAMES`), `:563` (`alignActivityNames()`)
- Test: `tests/Feature/Nova/ActivitiesAsTaxonomyTest.php`

**Interfaces:**
- Consumes: niente.
- Produces: `ACTIVITY_NAMES` come `array<string, array{it: string, en: string}>`, letta dal task 4.

- [ ] **Step 1: Write the failing test**

```php
it('allinea il nome delle attività anche quando ne hanno già uno', function () {
    TaxonomyActivity::query()->create([
        'identifier' => 'hiking',
        'name' => ['it' => 'Alte vie', 'en' => 'High routes'],
    ]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $hiking = TaxonomyActivity::query()->where('identifier', 'hiking')->first();
    expect($hiking->getTranslation('name', 'it', false))->toBe('Escursionismo');
    expect($hiking->getTranslation('name', 'en', false))->toBe('Hiking');
});

it('chiama equitazione l\'attività horse e la sua scala di difficoltà', function () {
    TaxonomyActivity::query()->create(['identifier' => 'horse', 'name' => ['it' => 'Turismo equestre']]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect(TaxonomyActivity::query()->where('identifier', 'horse')->first()
        ->getTranslation('name', 'it', false))->toBe('Equitazione');
    expect(TaxonomyTerm::query()->where('identifier', 'horse-difficulty')->first()
        ->getTranslation('name', 'it', false))->toBe('Difficoltà equitazione');
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `docker exec -i php-forestas vendor/bin/pest --filter="allinea il nome delle attività"`
Expected: FAIL, il nome resta «Alte vie».

- [ ] **Step 3: riscrivere `ACTIVITY_NAMES` e `alignActivityNames()`**

`ACTIVITY_NAMES` passa da `identifier => string` a `identifier => ['it' => …, 'en' => …]`, con i
valori della tabella in «Global Constraints». `alignActivityNames()` perde la guardia delle righe
574-577 («si tocca solo chi non ha ancora un nome proprio») e scrive entrambe le lingue quando
almeno una è diversa da quella in tabella, continuando a contare le righe cambiate. Il docblock
spiega perché la guardia è caduta: i nomi devono restare uguali fra tabella, termini
`primary-activity` e pagina delle API, e una modifica fatta in Nova spezzerebbe l'allineamento in
silenzio. Alla riga 63 il nome della famiglia `horse-difficulty` diventa «Difficoltà equitazione».

- [ ] **Step 4: Run tests to verify they pass**

Run: `docker exec -i php-forestas vendor/bin/pest --filter=ActivitiesAsTaxonomy`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Console/Commands/ConfigureTaxonomyTermsCommand.php tests/Feature/Nova/ActivitiesAsTaxonomyTest.php
git commit -m "feat(oc:9086): i nomi delle attivita' li decide ACTIVITY_NAMES, in due lingue"
```

---

### Task 4: l'import non sovrascrive più i nomi delle sette — repo `forestas`

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-4-limport-non-sovrascrive-più-i-nomi-delle-sette)

Realizza [R4](overview.md#r4). Copre il primo punto di «Review Focus».

**Files:**
- Modify: `app/Services/Import/SardegnaSentieriImportService.php:2004` (`applyTaxonomyNames()`)
- Test: `tests/Feature/Import/SardegnaSentieriImportServiceTest.php`

**Interfaces:**
- Consumes: `ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES` dal task 3.
- Produces: niente.

- [ ] **Step 1: Write the failing test**

```php
it('non riscrive il nome di un\'attività dichiarata', function () {
    // l'attività hiking ha già il nome deciso da Forestas; l'import porta quello di Drupal
    // e non deve vincere
    // …import di un termine `tipologia_sentieri` con geohub_identifier `hiking` e nome «Alte vie»
    expect($hiking->getTranslation('name', 'it', false))->toBe('Escursionismo');
});

it('scrive il nome di un\'attività non dichiarata, in tutte le lingue', function () {
    // …import di un termine con geohub_identifier `speleologia`, nome it «Speleologia», en «Caving»
    expect($new->getTranslation('name', 'it', false))->toBe('Speleologia');
    expect($new->getTranslation('name', 'en', false))->toBe('Caving');
});
```

I due test seguono la forma già usata nel file per `importTrackTaxonomies()`, con la sorgente
finta.

- [ ] **Step 2: Run tests to verify they fail**

Run: `docker exec -i php-forestas vendor/bin/pest --filter="attività dichiarata"`
Expected: FAIL sul primo: il nome diventa «Alte vie».

- [ ] **Step 3: far saltare `applyTaxonomyNames()` sulle sole attività dichiarate**

`applyTaxonomyNames()` riceve già la tassonomia: quando è una `TaxonomyActivity` il cui
`identifier` è una chiave di `ACTIVITY_NAMES`, non scrive nessuna lingua e ritorna. Per tutte le
altre righe — comprese le `TaxonomyPoiType` — il comportamento non cambia, lingue aggiuntive
comprese. Il docblock dice perché: su quelle sette il nome lo decide Forestas.

- [ ] **Step 4: Run tests to verify they pass**

Run: `docker exec -i php-forestas vendor/bin/pest --filter=SardegnaSentieriImportService`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Import/SardegnaSentieriImportService.php tests/Feature/Import/SardegnaSentieriImportServiceTest.php
git commit -m "feat(oc:9086): l'import non sovrascrive il nome delle attivita' dichiarate"
```

---

### Task 5: l'import non crea più `trail`, `itinerary` e `walk` — repo `forestas`

Realizza [R1](overview.md#r1). Copre il quinto punto di «Review Focus».

**Files:**
- Modify: `app/Services/Import/SardegnaSentieriImportService.php` — il blocco di `syncActivities()`
  alle righe 839-852, `resolveActivityByIdentifier()` (riga 877) e le costanti `TYPE_ACTIVITIES`
  (riga 59), `CAMMINO_ACTIVITY_IDENTIFIER` (riga 48), `CAMMINO_ACTIVITY_NAME` (riga 64)
- Modify: `app/Nova/EcTrack.php:150-166` — la lista `hidden` usa due di quelle costanti
- Test: `tests/Feature/Import/SardegnaSentieriImportServiceTest.php:550`

**Interfaces:**
- Consumes: niente.
- Produces: niente. `CAMMINI_TERM_ID` **resta**: la usa `routeTypeIdentifier()` (riga 1223) per i
  termini, e `itineraryTypeIdentifiers()` (riga 1247).

- [ ] **Step 1: Write the failing test**

```php
it('non crea attività dal tipo del tracciato né dal termine dei cammini', function () {
    // …import di una traccia di tipo `itinerario` con il termine 4728
    expect(TaxonomyActivity::query()->whereIn('identifier', ['trail', 'itinerary', 'walk'])->count())
        ->toBe(0);
});

it('un cammino tiene il termine route-type-walk e non quello di itinerario', function () {
    // …stessa traccia
    expect($track->taxonomyTerms->pluck('identifier'))->toContain('route-type-walk');
    expect($track->taxonomyTerms->pluck('identifier'))->not->toContain('route-type-itinerary');
});
```

Il test a riga 550, che oggi si aspetta `CAMMINO_ACTIVITY_IDENTIFIER` fra le attività della
traccia, va riscritto perché quell'attesa è esattamente ciò che cambia.

- [ ] **Step 2: Run tests to verify they fail**

Run: `docker exec -i php-forestas vendor/bin/pest --filter="non crea attività dal tipo"`
Expected: FAIL, le tre righe vengono create.

- [ ] **Step 3: togliere la creazione e le costanti**

In `syncActivities()` restano solo le attività che vengono dal vocabolario `tipologia_sentieri`
(`resolveActivityIdsForVocabulary`): spariscono il ramo su `$response->type` e quello sul termine
4728, e con loro `resolveActivityByIdentifier()` e le tre costanti, se nessun altro le usa. In
`app/Nova/EcTrack.php` la lista `hidden` non ha più niente da nascondere:
`legacyTaxonomies()` torna a `parent::legacyTaxonomies()` e il docblock superato se ne va con lei.

- [ ] **Step 4: Run tests to verify they pass**

Run: `docker exec -i php-forestas vendor/bin/pest --filter=SardegnaSentieriImportService`
Expected: PASS.

- [ ] **Step 5: verificare che non resti nessun uso delle costanti**

Run: `grep -rn "TYPE_ACTIVITIES\|CAMMINO_ACTIVITY" app/ tests/`
Expected: nessun risultato.

- [ ] **Step 6: Commit**

```bash
git add app/Services/Import/SardegnaSentieriImportService.php app/Nova/EcTrack.php tests/Feature/Import/SardegnaSentieriImportServiceTest.php
git commit -m "feat(oc:9086): l'import non crea piu' le attivita' del tipo di percorso"
```

---

### Task 6: il comando toglie le tre attività, a ogni giro — repo `forestas`

Realizza [R2](overview.md#r2). Copre il terzo e il quarto punto di «Review Focus».

**Files:**
- Modify: `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` — una costante
  `RETIRED_ACTIVITIES` accanto a `RETIRED_TERMS`, un metodo `removeRetiredActivities()`, e la sua
  chiamata in `handle()` dopo `renameActivityIdentifiers()` (riga 541)
- Test: `tests/Feature/Nova/ActivitiesAsTaxonomyTest.php`

**Interfaces:**
- Consumes: niente.
- Produces: `RETIRED_ACTIVITIES` — gli identifier da togliere: `trail`, `itinerary`, `walk` e i tre
  vecchi di `RENAMED_ACTIVITIES` (`sardegnasentieri:type:sentiero`,
  `sardegnasentieri:type:itinerario`, `sardegnasentieri:cammino`), perché su un ambiente mai
  rinominato sopravvivrebbero, e ora Nova non li nasconde più.

- [ ] **Step 1: Write the failing test**

```php
it('toglie le attività del tipo di percorso e le loro relazioni', function () {
    $trail = TaxonomyActivity::query()->create(['identifier' => 'trail', 'name' => ['it' => 'Sentiero']]);
    $track = EcTrack::factory()->create();
    $track->taxonomyActivities()->attach($trail);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect(TaxonomyActivity::query()->where('identifier', 'trail')->exists())->toBeFalse();
    expect(DB::table('taxonomy_activityables')->where('taxonomy_activity_id', $trail->id)->count())->toBe(0);
});

it('toglie anche gli identifier vecchi mai rinominati', function () {
    TaxonomyActivity::query()->create(['identifier' => 'sardegnasentieri:cammino', 'name' => ['it' => 'Cammini']]);

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect(TaxonomyActivity::query()->where('identifier', 'like', 'sardegnasentieri:%')->exists())->toBeFalse();
});

it('non scrive nulla al secondo giro', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')
        ->doesntExpectOutputToContain('Tolgo')
        ->assertSuccessful();
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `docker exec -i php-forestas vendor/bin/pest --filter="toglie le attività del tipo di percorso"`
Expected: FAIL, la riga resta.

- [ ] **Step 3: Implement `removeRetiredActivities(bool $dry): int`**

Per ogni identifier di `RETIRED_ACTIVITIES`: trovata la riga, cancella le sue righe in
`taxonomy_activityables` e poi la riga stessa, contando quante ne ha tolte e scrivendo una riga di
log per ciascuna. Non è `removeRetired()`, che si ferma davanti ai collegamenti: qui i collegamenti
sono il duplicato da togliere, perché la stessa informazione è nei termini `route-type`. Il
docblock lo dice, e cita [R2](overview.md#r2). Chiamata in `handle()` subito dopo
`renameActivityIdentifiers()`, così un ambiente mai rinominato viene ripulito nello stesso giro.

- [ ] **Step 4: Run tests to verify they pass**

Run: `docker exec -i php-forestas vendor/bin/pest --filter=ActivitiesAsTaxonomy`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Console/Commands/ConfigureTaxonomyTermsCommand.php tests/Feature/Nova/ActivitiesAsTaxonomyTest.php
git commit -m "feat(oc:9086): il comando toglie le attivita' sostituite dai termini"
```

---

### Task 7: nessun layer resta agganciato alle attività tolte — repo `forestas`

Realizza [R2](overview.md#r2) e [R3](overview.md#r3). Copre il secondo punto di «Review Focus».

Oggi `sardegnasentieri:configure-layers` riaggancia i layer ai termini, ma l'import lo chiama solo
con `--reset` (riga 211), per una ragione scritta nel codice: «un `sync()` a ogni ora
sovrascriverebbe ogni modifica fatta in Nova (oc:8910)». Quella regola qui cambia, per la stessa
decisione presa sui nomi: su questi layer comanda il codice.

**Files:**
- Modify: `app/Console/Commands/ImportSardegnaSentieriCommand.php:205-213`
- Test: `tests/Feature/Import/ImportSardegnaSentieriCommandTest.php`

**Interfaces:**
- Consumes: `removeRetiredActivities()` dal task 6.
- Produces: niente.

- [ ] **Step 1: Write the failing test**

```php
it('non lascia layer agganciati alle attività tolte', function () {
    $trail = TaxonomyActivity::query()->create(['identifier' => 'trail', 'name' => ['it' => 'Sentiero']]);
    $layer = Layer::factory()->create(['name' => ['it' => 'Sentieri']]);
    $layer->taxonomyActivities()->attach($trail);

    // …import orario, senza --reset

    expect(DB::table('taxonomy_activityables')
        ->where('taxonomy_activityable_type', Layer::class)
        ->where('taxonomy_activity_id', $trail->id)->count())->toBe(0);
    expect($layer->fresh()->taxonomyTerms->pluck('identifier'))->toContain('route-type-trail');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `docker exec -i php-forestas vendor/bin/pest --filter="non lascia layer agganciati"`
Expected: FAIL, il layer resta agganciato all'attività.

- [ ] **Step 3: chiamare `configure-layers` anche fuori dal reset**

La chiamata a `sardegnasentieri:configure-layers --no-recalc` esce dal `if ($this->option('reset'))`
e vale per ogni import. Il commento sopra va riscritto: non più «non si chiama nell'import orario»,
ma il motivo per cui la regola è cambiata — le attività del tipo di percorso non esistono più, e un
layer rimasto agganciato a loro resterebbe vuoto in silenzio; su questi filtri comanda il codice.
Il rimando a oc:8910 resta, accanto a oc:9086.

- [ ] **Step 4: Run tests to verify they pass**

Run: `docker exec -i php-forestas vendor/bin/pest --filter=ImportSardegnaSentieriCommand`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Console/Commands/ImportSardegnaSentieriCommand.php tests/Feature/Import/ImportSardegnaSentieriCommandTest.php
git commit -m "feat(oc:9086): l'import riaggancia i layer ai termini a ogni giro"
```

---

### Task 8: i termini `primary-activity` seguono i nomi delle attività — repo `forestas`

Realizza [R6](overview.md#r6).

**Files:**
- Modify: `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` — `handle()`, dopo
  `alignActivityNames()`
- Test: `tests/Feature/Nova/ActivitiesAsTaxonomyTest.php`

**Interfaces:**
- Consumes: `PrimaryActivityTaxonomyInstaller::realignNames(): int` dal task 2.
- Produces: niente.

- [ ] **Step 1: Write the failing test**

```php
it('porta i nomi nuovi anche nei termini dell\'attività primaria', function () {
    app(PrimaryActivityTaxonomyInstaller::class)->install();

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect(TaxonomyTerm::query()->where('identifier', 'primary-activity-horse')->first()
        ->getTranslation('name', 'it', false))->toBe('Equitazione');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `docker exec -i php-forestas vendor/bin/pest --filter="attività primaria"`
Expected: FAIL, il termine conserva il nome vecchio.

- [ ] **Step 3: chiamare `realignNames()` in `handle()`**

Subito dopo `alignActivityNames()`, perché copia da quello che quella riga ha appena scritto. Il
conteggio restituito entra nella riga di riepilogo che il comando già stampa. Si chiama
`realignNames()` e non `install()`: `install()` riscriverebbe anche i legami tassonomia-app di ogni
app a ogni import.

- [ ] **Step 4: Run tests to verify they pass**

Run: `docker exec -i php-forestas vendor/bin/pest --filter=ActivitiesAsTaxonomy`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Console/Commands/ConfigureTaxonomyTermsCommand.php tests/Feature/Nova/ActivitiesAsTaxonomyTest.php
git commit -m "feat(oc:9086): i termini dell'attivita' primaria seguono i nomi delle attivita'"
```

---

### Task 9: Nova e la pagina delle API in forestas — repo `forestas`

Realizza [R7](overview.md#r7), [R8](overview.md#r8) e il resto di [R9](overview.md#r9).

**Files:**
- Modify: `config/scramble.php:421,780`
- Modify: `tests/Feature/EcTrack/EcTrackFiltersTest.php:448,456` (fixture «Alte vie»)
- Test: `tests/Feature/EcTrack/EcTrackFiltersTest.php`

**Interfaces:**
- Consumes: il comando del task 6.
- Produces: niente.

`EcTrackActivityFilter` non va modificato: costruisce le opzioni da `TaxonomyActivity::query()`,
quindi quando le righe spariscono smette da solo di proporle. Il test lo fissa.

- [ ] **Step 1: Write the failing test**

```php
it('non propone le attività del tipo di percorso fra le opzioni del filtro', function () {
    $options = collect((new EcTrackActivityFilter)->options(NovaRequest::create('/')))
        ->pluck('value');

    expect($options)->not->toContain('trail', 'itinerary', 'walk');
});
```

- [ ] **Step 2: Run test to verify it fails or passes for the right reason**

Run: `docker exec -i php-forestas vendor/bin/pest --filter="opzioni del filtro"`
Expected: PASS solo se le tre righe non esistono nel database di test; se il test le crea, FAIL.

- [ ] **Step 3: correggere la pagina delle API e le fixture**

In `config/scramble.php` «Ippovia» diventa «Equitazione» alla riga 421 (tabella del campo 36) e
alla 780 (sezione delle difficoltà). In `EcTrackFiltersTest.php` le fixture «Alte vie» diventano
«Escursionismo», così il test non fissa un nome che non esiste più.

- [ ] **Step 4: verificare che non restino occorrenze**

Run: `grep -rn "Ippovia\|Alte vie" app/ config/ tests/ docs/knowledge/`
Expected: nessun risultato fuori da `docs/features/`.

- [ ] **Step 5: Run tests to verify they pass**

Run: `docker exec -i php-forestas vendor/bin/pest --filter=EcTrackFilters`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add config/scramble.php tests/Feature/EcTrack/EcTrackFiltersTest.php
git commit -m "fix(oc:9086): Equitazione nella pagina delle API e nelle fixture"
```

---

### Task 10: messa in opera, bump del submodule, documentazione — repo `forestas`

**Files:**
- Modify: `wm-package` (puntatore del submodule), in un commit suo
- Modify: `docs/knowledge/8806-filtro-ec-tracce.md`

**Interfaces:**
- Consumes: i task 1 e 2, già mergiati nel package.
- Produces: niente.

- [ ] **Step 1: verifica completa prima della messa in opera**

Run: `docker exec -i php-forestas vendor/bin/pest` (dopo aver verificato l'isolamento del database)
Run: `docker exec -i php-forestas vendor/bin/phpstan analyse`
Expected: entrambi verdi.

- [ ] **Step 2: provare il giro intero in locale**

Run: `docker exec -i php-forestas php artisan sardegnasentieri:configure-taxonomy-terms --dry-run`
Expected: elenca le tre attività da togliere e le attività da rinominare, senza scrivere.
Poi senza `--dry-run`, e si controlla in Nova che l'elenco Attività abbia solo le sette, con i nomi
nuovi. In locale `SARDEGNASENTIERI_DAILY_RESET=false`, quindi gli output (geojson, `config.json`,
indice) si rigenerano solo con un `sardegnasentieri:import --reset`, che prima fa un backup del
database e si ferma se il backup fallisce.

- [ ] **Step 3: aggiornare la pagina di conoscenza**

In `docs/knowledge/8806-filtro-ec-tracce.md` la voce sul filtro Attività dice oggi che fra le
opzioni ci sono anche «Itinerario», «Sentiero» e «Cammini di Sardegna», «che si sovrappongono al
Tipo percorso»: va riscritta, perché quelle opzioni non esistono più. La stessa sezione dice che
l'import scrive le attività dal tipo del nodo Drupal e dal termine 4728: anche quella parte va
corretta, e il motivo — i termini `route-type` hanno preso il posto delle attività — va in «Come ci
siamo arrivati» con il rimando a oc:9086.

- [ ] **Step 4: bump del submodule, in un commit separato**

```bash
git add wm-package
git commit -m "chore(oc:9086): bump wm-package con le etichette e realignNames()"
```

- [ ] **Step 5: Commit della documentazione**

```bash
git add docs/knowledge/8806-filtro-ec-tracce.md
git commit -m "docs(oc:9086): il filtro Attivita' non propone piu' il tipo di percorso"
```

- [ ] **Step 6: promemoria per la messa in opera**

Dopo il deploy va **riavviato Horizon** (`docker restart horizon-forestas`): i worker già avviati
tengono in memoria le classi vecchie e continuerebbero a ricreare le tre attività con
`insertOrIgnore` mentre il comando le toglie. Su UAT il reset notturno fa il resto.
