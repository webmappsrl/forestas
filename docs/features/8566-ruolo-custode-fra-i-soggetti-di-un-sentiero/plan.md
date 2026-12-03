> Ticket: oc:8566

# Ruolo «custode» fra i soggetti di un sentiero — piano di implementazione

> **Per chi esegue:** si usa superpowers:executing-plans, task per task; i passi sono caselle
> (`- [ ]`) da spuntare.

**Obiettivo:** un ente si collega a un sentiero come custode dalla detail view della Resource
`Ente`, e i sei campi per ruolo scrivono e staccano solo il proprio ruolo.

**Architettura:** le sei relazioni per ruolo di `Ente` passano da un metodo privato comune, che
scrive il ruolo con `withPivotValue` e carica l'`id` del `pivot`, così Nova cancella una riga
sola. Il custode resta in Nova: `ForestasDetailParts::organizations()` e
`EnteController::index()` lo escludono.

**Stack:** Laravel 12, Nova 5.7.6, Pest, PostgreSQL.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- Identificatori in inglese, commenti e docblock in italiano; il valore del ruolo nel database è
  `custode`, come gli altri cinque (`gestore`, `manutentore`, `rilevatore`, `operatore`,
  `complesso_forestale`).
- Nessun commit durante l'esecuzione: le righe «Commit» sono il testo che userà il dev.
- I test si lanciano solo con l'isolamento verificato (`.claude/rules/test.md`): `.env.testing` punta a
  `forestas_testing`, che esiste (controllato il 2026-12-02).
- `wm-package`, `wp-forestas`, l'import da Sardegna Sentieri e il reset notturno non si toccano.
- Le etichette nuove passano da `__()` con la chiave in inglese, tradotte in `lang/it.json` e
  `lang/en.json`.

## Review Focus

1. Un ente già gestore di un sentiero viene collegato anche come custode dello stesso sentiero:
   Nova lo accetta e le righe diventano due (test nel Task 2).
2. «Detach» dal campo «Track custode» di un ente che è anche manutentore dello stesso sentiero:
   resta il manutentore (test nel Task 2).
3. Lo stesso sentiero collegato due volte dallo stesso campo: Nova risponde 422, non un 500 dal
   vincolo di unicità (test nel Task 2).
4. «Detach» con tutti i sentieri del campo selezionati (`resources=all`): restano gli altri ruoli
   (test nel Task 2).
5. Un sentiero di cui l'ente è gestore e custode: nell'API degli enti esce con `roles` uguale a
   `['gestore']` e con i campi della card (test nel Task 3).

---

### Task 1: il ruolo dal metodo comune, il custode e la cancellazione di una riga sola

Realizza [R1](overview.md#r1), [R2](overview.md#r2) e [R6](overview.md#r6) sul modello.

**File:**
- Modifica: `app/Models/Ente.php` (relazioni per ruolo, righe 100-129)
- Crea: `tests/Feature/Ente/EnteTrackRolesTest.php`

**Interfacce:**
- Produce: `Ente::KEEPER_ROLE = 'custode'` (costante pubblica), `Ente::ecTracksKeeper(): MorphToMany`,
  `private Ente::ecTracksWithRole(string $role): MorphToMany`. Le firme di
  `ecTracksGestore()`, `ecTracksManutentore()`, `ecTracksRilevatore()`, `ecTracksOperatore()` ed
  `ecTracksComplessoForestale()` non cambiano.

- [x] **Passo 1: scrivi i test che falliscono**

  `uses(RefreshDatabase::class)`, `beforeEach` con `App::factory()->createQuietly()`. Helper con
  nomi propri del file (Pest li rende globali): `keeperTestTrack()` crea la traccia come
  `traccia()` di `EcTrackFiltersTest` (`EcTrack::factory()->createQuietly` con `properties` e
  `geometry`), `keeperTestEnte()` crea un `Ente` con `sardegnasentieri_id` univoco.

  ```php
  const KEEPER_TEST_RELATIONS = [
      'ecTracksGestore' => 'gestore',
      'ecTracksManutentore' => 'manutentore',
      'ecTracksRilevatore' => 'rilevatore',
      'ecTracksOperatore' => 'operatore',
      'ecTracksComplessoForestale' => 'complesso_forestale',
      'ecTracksKeeper' => 'custode',
  ];

  it('scrive con attach il ruolo del campo e mostra il sentiero solo lì', function (string $relation, string $role) {
      // $ente->{$relation}()->attach($track->id)
      expect(DB::table('enteables')->where('ente_id', $ente->id)->pluck('ruolo')->all())->toBe([$role]);
      foreach (KEEPER_TEST_RELATIONS as $other => $otherRole) {
          expect($ente->{$other}()->pluck('ec_tracks.id')->all())->toBe($other === $relation ? [$track->id] : []);
      }
  })->with(fn () => array_map(null, array_keys(KEEPER_TEST_RELATIONS), KEEPER_TEST_RELATIONS));

  it('cancellando il pivot di un ruolo lascia gli altri ruoli della coppia', function () {
      // righe gestore e complesso_forestale per la stessa coppia, inserite con DB::table
      $ente->ecTracksGestore()->first()->getRelation('pivot')->delete();
      expect(DB::table('enteables')->where('ente_id', $ente->id)->pluck('ruolo')->all())->toBe(['complesso_forestale']);
  });
  ```

- [x] **Passo 2: lancia i test e guardali fallire**

  `docker exec php-forestas vendor/bin/pest tests/Feature/Ente/EnteTrackRolesTest.php`
  Atteso: FAIL. `ecTracksKeeper` non esiste, gli attach falliscono per `ruolo` nullo e la
  cancellazione toglie tutte e due le righe.

- [x] **Passo 3: implementa in `app/Models/Ente.php`**

  - `public const KEEPER_ROLE = 'custode';`
  - `private function ecTracksWithRole(string $role): MorphToMany` restituisce
    `$this->ecTracks()->withPivot('id')->withPivotValue('ruolo', $role)`. Nel docblock: il ruolo lo
    scrive `withPivotValue` anche su «Attach» di Nova; l'`id` serve perché `MorphPivot::delete()`,
    senza `id`, cancella tutti i ruoli della coppia (oc:8566).
  - Le cinque relazioni esistenti restituiscono `$this->ecTracksWithRole('<ruolo>')`.
  - `public function ecTracksKeeper(): MorphToMany` restituisce
    `$this->ecTracksWithRole(self::KEEPER_ROLE)`, con un docblock: il custode del format FORES_02,
    solo in Nova.

- [x] **Passo 4: rilancia i test**

  Stesso comando, più `--filter=ecTracksGestore` su `tests/Feature/EcTrack/EcTrackFiltersTest.php`
  (l'unico altro uso delle relazioni). Atteso: PASS.

- [x] **Passo 5: commit (lo scrive il dev)**

  `feat(oc:8566): il ruolo del sentiero si scrive e si stacca dal campo dell'ente`

### Task 2: il campo «Track custode» e «Attach» e «Detach» da Nova

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2-il-campo-track-custode-e-attach-e-detach-da-nova)

Realizza [R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3) e [R6](overview.md#r6)
dalle richieste HTTP di Nova.

**File:**
- Modifica: `app/Nova/Ente.php` (campi `MorphToMany`, righe 124-133), `lang/it.json`, `lang/en.json`
- Crea: `tests/Feature/Nova/EnteTrackRolesFieldsTest.php`

**Interfacce:**
- Usa: `Ente::ecTracksKeeper()`, `Ente::KEEPER_ROLE` (Task 1).
- Produce: il campo Nova con attributo `ecTracksKeeper`, etichetta `__('Keeper tracks')`.

- [x] **Passo 1: scrivi i test che falliscono**

  `beforeEach` come `EcTrackFiltersTest`: `Bus::fake()`, `RolesAndPermissionsService::seedDatabase()`,
  `App::factory()->createQuietly()`. Utente con ruolo `Administrator`. Helper con nomi propri del
  file (`novaRolesTrack()`, `novaRolesEnte()`, `novaRolesAdmin()`), righe di partenza inserite con
  `DB::table('enteables')` ed `enteable_type` uguale a `App\Models\EcTrack`.

  Richieste:
  - attach: `POST /nova-api/entes/{ente}/attach-morphed/ec-tracks` con
    `['ec-tracks' => $track->id, 'ec-tracks_trashed' => 'false', 'viaRelationship' => $relation]`;
  - lista del campo: `GET /nova-api/ec-tracks?viaResource=entes&viaResourceId={ente}&viaRelationship={relation}&relationshipType=morphToMany`;
  - detach: `DELETE /nova-api/ec-tracks/detach?viaResource=entes&viaResourceId={ente}&viaRelationship={relation}`
    con `resources[]={track}&pivots[]={pivotId}`, oppure `resources=all`;
  - enti del sentiero: `GET /nova-api/entes?viaResource=ec-tracks&viaResourceId={track}&viaRelationship=enti&relationshipType=morphToMany`.

  Test:
  - `collega da Nova con il ruolo del campo`, sulle sei coppie campo-ruolo del Task 1, riscritte
    in questo file (la costante dell'altro file non c'è quando si lancia questo da solo): attach
    `assertOk()`; la riga ha il ruolo del campo; la lista del campo dà `[$track->id]`.
  - `collega come custode un sentiero che l ente già gestisce`: riga `gestore` già presente, attach
    su `ecTracksKeeper` `assertOk()`, ruoli della coppia `['custode', 'gestore']` (ordinati).
  - `rifiuta lo stesso sentiero due volte nello stesso campo`: secondo attach su `ecTracksKeeper`
    `assertUnprocessable()`, una sola riga.
  - `stacca da Nova solo il ruolo del campo`, con dataset
    `[ecTracksGestore, gestore, complesso_forestale]` e `[ecTracksKeeper, custode, manutentore]`:
    righe dei due ruoli già presenti; dalla lista del campo `resources.0.id.pivotValue` non è
    `null`; detach con quel `pivots[]` `assertOk()`; resta solo il secondo ruolo.
  - `stacca solo il ruolo del campo anche con tutti i sentieri selezionati`: come sopra con
    `resources=all` e senza `pivots`.
  - `mostra il custode fra gli enti del sentiero`: riga `custode`; negli enti del sentiero il
    campo con `attribute` uguale a `ruolo` di `resources.0.fields` vale `custode`.

- [x] **Passo 2: lancia i test e guardali fallire**

  `docker exec php-forestas vendor/bin/pest tests/Feature/Nova/EnteTrackRolesFieldsTest.php`
  Atteso: FAIL sugli attach di `ecTracksKeeper` (404: il campo non c'è); gli altri test, con il
  Task 1 già fatto, passano già, e confermano che il metodo comune funziona anche dentro Nova.

- [x] **Passo 3: implementa**

  - In `app/Nova/Ente.php`, dopo «Track complesso forestale»:
    `MorphToMany::make(__('Keeper tracks'), 'ecTracksKeeper', EcTrack::class)->display('name')->hideFromIndex()`.
  - `lang/it.json`: `"Keeper tracks": "Track custode"`; `lang/en.json`: `"Keeper tracks": "Keeper tracks"`.

- [x] **Passo 4: rilancia i test**

  Stesso comando. Atteso: PASS.

- [x] **Passo 5: commit (lo scrive il dev)**

  `feat(oc:8566): campo «Track custode» nella detail view dell'ente`

### Task 3: il custode non esce dallo shard

Realizza [R4](overview.md#r4).

**File:**
- Modifica: `app/Support/ForestasDetailParts.php` (`organizations()`, riga 90 e docblock),
  `app/Http/Controllers/Api/EnteController.php` (`index()`, relazione `ecTracks`)
- Test: `tests/Feature/EcTrack/TrackDetailForestasTest.php`, `tests/Feature/Entes/EnteIndexTest.php`

**Interfacce:**
- Usa: `Ente::KEEPER_ROLE` (Task 1).

- [x] **Passo 1: scrivi i test che falliscono**

  - In `TrackDetailForestasTest`, `non porta il custode fra gli enti del dettaglio`: un ente
    `gestore` e `custode` della traccia, un altro solo `custode`; `detailForestas($track)['organizations']`
    è uguale (`toEqual`) a `['manager' => [<primo ente>]]`.
  - In `EnteIndexTest`, `non porta il custode fra i sentieri e i ruoli dell ente`: con
    `entesLinkTrack`, traccia `A` `gestore` e `custode`, traccia `B` solo `custode`;
    `array_column($data[0]['tracks'], 'ref')` è `['A']`, `$data[0]['tracks'][0]['roles']` è
    `['gestore']` e la voce ha la chiave `route_type`.

- [x] **Passo 2: lancia i test e guardali fallire**

  `docker exec php-forestas vendor/bin/pest tests/Feature/EcTrack/TrackDetailForestasTest.php tests/Feature/Entes/EnteIndexTest.php`
  Atteso: FAIL. `organizations` ha la chiave `custode`, e `tracks` contiene `B` e il ruolo `custode`.

- [x] **Passo 3: implementa**

  - `organizations()`: salta il ruolo `Ente::KEEPER_ROLE` prima della mappa. Il docblock dice che
    il custode (oc:8566) per ora è un dato di Nova e non esce; il ruolo non previsto continua a
    uscire con il nome del database, come prova il test esistente.
  - `EnteController::index()`: nella relazione `ecTracks` caricata con `with()`, aggiungi
    `->wherePivot('ruolo', '!=', Ente::KEEPER_ROLE)` e dichiara il parametro della closure come
    `MorphToMany` (`wherePivot` non è di `Relation`). Un commento rimanda a oc:8566.

- [x] **Passo 4: rilancia i test**

  Stesso comando, più `tests/Feature/EcPoi/PoiDetailForestasTest.php` (usa `organizations()`).
  Atteso: PASS.

- [x] **Passo 5: commit (lo scrive il dev)**

  `feat(oc:8566): il custode resta fuori dal dettaglio della traccia e dall'API degli enti`

### Task 4: controlli dell'intero branch

- [x] **Passo 1:** `docker exec php-forestas composer format`; poi `git diff --stat`: solo i file dei
  task 1-3.
- [x] **Passo 2:** `docker exec php-forestas vendor/bin/phpstan analyse`. Atteso: nessun errore
  nuovo rispetto a `phpstan-baseline.neon`.
- [x] **Passo 3:** `docker exec php-forestas vendor/bin/pest`. Atteso: PASS. Dopo la suite,
  controllo che l'indice Elasticsearch locale non abbia voci di prova (`.claude/rules/test.md`).

### Task 5: verifica su dev e UAT

Realizza [R5](overview.md#r5); va fatta nello stesso giorno del deploy, prima del reset delle
06:00, che svuota `enteables`.

- [ ] **Passo 1: scegli la coppia.** Sul server, in sola lettura, con `tinker`: un ente che è
  `gestore` di un sentiero e non ne è `custode`. Annota id dell'ente, id e nome del sentiero.
- [ ] **Passo 2: dal browser (agente).** Nella detail view dell'ente, «Attach» del sentiero dal
  campo «Track custode». Il sentiero compare in «Track custode» e resta in «Track gestiti»;
  nella detail view del sentiero il campo «Enti» mostra l'ente due volte, con `gestore` e `custode`.
- [ ] **Passo 3: dal browser (agente).** «Detach» del sentiero da «Track custode»: il sentiero
  resta in «Track gestiti».
- [ ] **Passo 4: dal browser (dev).** Il dev ripete i passi 2 e 3 su un'altra coppia.
- [ ] **Passo 5: sul server.** Con `tinker`, in sola lettura: le righe della coppia in `enteables`
  dopo ogni passo; con un custode collegato, `organizations` del dettaglio del sentiero e la voce
  dell'ente in `api/v1/entes` non contengono `custode`.
- [ ] **Passo 6:** stessi passi su UAT dopo il suo deploy.
