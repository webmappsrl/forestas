> Ticket: oc:9216
> Stato: seguito, con 6 divergenze annotate in notes.md

# Attività dell'inclusività: piano di implementazione

> **Per chi esegue:** SUB-SKILL RICHIESTA: `superpowers:subagent-driven-development` oppure
> `superpowers:executing-plans`, un task alla volta. I passi usano le caselle (`- [ ]`).

**Obiettivo:** «Sentieri accessibili» e «Sentieri per tutti» seguono i dati di inclusività, al
salvataggio in Nova e con un command che allinea un ambiente intero.

**Architettura:** la regola sta in una classe pura; un service la applica a una traccia e pubblica
le tracce cambiate. Lo usano sia la Resource Nova `EcTrack` sia il command nuovo. Le card della HOME
le trasforma una seconda classe pura, chiamata solo dal command.

**Stack:** Laravel 12, Nova 5.7, PostgreSQL, Scout/Elasticsearch, Pest.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- **Nessuna operazione git.** Il primo commit lo fa il dev. I messaggi di commit sono indicazioni.
- **Non si modificano** `ImportSardegnaSentieriCommand` e `SardegnaSentieriImportService`
  ([R11](overview.md#r11)), né `wm-package` e `wp-forestas`. `overview.md` non si tocca: un requisito
  che cambia va in `notes.md`.
- **Identificatori in inglese**, commenti e testi in italiano.
- **Nomi esatti:** `accessible-trails` = «Sentieri accessibili» / «Accessible trails»;
  `trails-for-everyone` = «Sentieri per tutti» / «Trails for everyone», senza icona.
- **Test:** prima si leggono le condizioni di `.claude/rules/test.md`. Si lanciano nel container
  (`docker exec php-forestas vendor/bin/pest --filter=…`), dove il database è `forestas_testing`.
  Se l'isolamento non è verificabile, ci si ferma e si chiede.
- **Sul database locale vero** il command si lancia solo con `--dry-run`, finché il dev non dice sì.
- **Job AWS:** da `app/` solo `UniqueUpdateEcTrackAwsJob`, mai `UpdateEcTrackAwsJob`
  (`UpdateEcTrackAwsJobArchTest`).

## Casi da non dimenticare

Ognuno ha il suo test nel task indicato.

1. Il redattore cambia solo un punteggio, senza toccare attività e termini: l'attività si allinea lo
   stesso (Task 3).
2. Il redattore seleziona a mano «Sentieri per tutti» su una traccia senza classe: dopo il
   salvataggio non c'è (Task 3).
3. L'attività nuova non esiste ancora: il salvataggio riesce (Task 2 e 3).
4. `config_home` vuoto, illeggibile o senza box delle attività: il command finisce senza errori e
   non lo scrive (Task 4 e 5).
5. L'attività è già stata rinominata da `configure-taxonomy-terms`: il command non rinomina e non
   ripubblica; per farlo c'è `--republish` (Task 5).

## File

| File | Responsabilità |
|---|---|
| `app/Support/InclusivityActivities.php` (nuovo) | la regola: quali attività spettano a una traccia |
| `app/Services/InclusivityActivitiesService.php` (nuovo) | allinea una traccia, pubblica le tracce |
| `app/Support/InclusivityHomeCards.php` (nuovo) | trasforma le card di `config_home` |
| `app/Console/Commands/AlignInclusivityActivitiesCommand.php` (nuovo) | porta un ambiente allo stato voluto |
| `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` | i nomi in `ACTIVITY_NAMES` |
| `app/Nova/EcTrack.php`, `lang/it.json`, `lang/en.json` | allineamento al salvataggio, testo di aiuto |
| `config/scramble.php` | il nome dell'attività nella documentazione delle API |

---

### Task 1: nomi e regola

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-1-la-regola-accetta-il-modello-dello-shard)

Realizza [R1](overview.md#r1) (nome dell'attività), [R3](overview.md#r3), [R4](overview.md#r4).

**File:**
- Crea: `app/Support/InclusivityActivities.php`
- Modifica: `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` (`ACTIVITY_NAMES`), `config/scramble.php:422`
- Test: `tests/Feature/Inclusivity/InclusivityActivitiesTest.php`, `tests/Feature/Taxonomy/ConfigureTaxonomyTermsCommandTest.php:59`

**Interfacce prodotte:**
- `InclusivityActivities::ACCESSIBLE = 'accessible-trails'`, `InclusivityActivities::FOR_EVERYONE = 'trails-for-everyone'`
- `InclusivityActivities::identifiers(): list<string>`
- `InclusivityActivities::expectedFor(EcTrack $track): array<string, bool>`, con `EcTrack` di
  `Wm\WmPackage\Models`, chiave = identifier

- [ ] **Passo 1: scrivi i test che falliscono.** In `ConfigureTaxonomyTermsCommandTest.php` il nome
  atteso di `accessible-trails` diventa `['it' => 'Sentieri accessibili', 'en' => 'Accessible trails']`.
  In `InclusivityActivitiesTest.php`, su tracce create con la factory del package:

```php
it('dà «per tutti» solo con tutti e tre i punteggi', …);
// 33/20/16 => FOR_EVERYONE true; 33/20/null => false; 11/1/0 (classe A6) => true

it('dà «accessibili» con una disabilità accolta o con un grado', …);
// solo inclusivity-disabilities-physical => ACCESSIBLE true
// solo inclusivity-difficulty-AE => true; nessuno dei due => false
// un termine di un'altra tassonomia (hiking-difficulty-E) => false
```

- [ ] **Passo 2: lanciali e verifica che falliscano.**
  `docker exec php-forestas vendor/bin/pest --filter='InclusivityActivities|ConfigureTaxonomyTerms'`
- [ ] **Passo 3: implementa.** «Per tutti» è `InclusivityScore::for($track) !== null`. `InclusivityScore`
  accetta `App\Models\EcTrack`: verifica il tipo del parametro e, se la traccia è del package,
  ricaricala come `App\Models\EcTrack`. «Accessibili» è una query sui termini della traccia il cui
  padre è `inclusivity-disabilities` o `inclusivity-difficulty`; non leggere la relazione già
  caricata, che dopo un salvataggio Nova può essere vecchia. In `ACTIVITY_NAMES` cambia
  `accessible-trails` e aggiungi `trails-for-everyone`; niente voce in `ACTIVITY_ICONS`, con un
  commento che dice perché. Aggiorna l'etichetta in `config/scramble.php`.
- [ ] **Passo 4: rilancia, devono passare.** Commit: `feat(oc:9216): regola e nomi delle attività dell'inclusività`

---

### Task 2: allineare e pubblicare una traccia

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2-e-5-due-parametri-in-più-nel-service)

Realizza [R6](overview.md#r6), [R14](overview.md#r14).

**File:**
- Crea: `app/Services/InclusivityActivitiesService.php`
- Test: `tests/Feature/Inclusivity/InclusivityActivitiesServiceTest.php`

**Interfacce:**
- Usa: `InclusivityActivities` del Task 1.
- Produce:
  - `changesFor(EcTrack $track): array{added: list<string>, removed: list<string>}`: solo lettura
  - `align(EcTrack $track): array{added: list<string>, removed: list<string>}`: applica `changesFor()`
  - `publish(array $trackIds): list<string>`: gli errori, vuoto se è andato tutto bene

- [ ] **Passo 1: scrivi i test che falliscono.** Stesso `Bus::fake` di
  `AssignHighRoutesCommandTest.php`, con `DispatcherAppPbfsDebouncedJob`.

```php
it('aggiunge e toglie solo le due attività', …);
// traccia con hiking + accessible-trails, senza dati, con classe =>
// added ['trails-for-everyone'], removed ['accessible-trails'], hiking resta con le sue durate

it('non cambia niente se la traccia è già allineata', …);
// added [] e removed []; gli id delle righe del pivot restano gli stessi

it("salta l'attività che non esiste ancora", …);
// nessuna riga trails-for-everyone in taxonomy_activities: nessuna eccezione, added []

it('pubblica una traccia', …);
// updated_at avanza; dispatch di UniqueUpdateEcTrackAwsJob (1), DispatcherAppPbfsDebouncedJob e
// UpdateAppConfigJob per la sua app

it('non pubblica niente senza tracce', …); // publish([]) => [] e nessun dispatch
```

- [ ] **Passo 2: lanciali e verifica che falliscano.** `--filter=InclusivityActivitiesService`
- [ ] **Passo 3: implementa.** `align()` usa `attach`/`detach` delle sole differenze dentro
  `TaxonomyActivityable::withoutEvents()`, poi `unsetRelation('taxonomyActivities')`. `publish()`
  segue `AssignHighRoutesCommand::publish()`: `updated_at`, `searchable()` e job AWS per traccia;
  tile e `config.json` una volta per app. Niente `icons.json`, perché non nasce nessuna icona. Le
  tile partono con cinque minuti di ritardo, la finestra per cui il job è pensato: più salvataggi
  vicini le rigenerano una volta sola. Un errore su una traccia non ferma le altre.
- [ ] **Passo 4: rilancia, devono passare.** Commit: `feat(oc:9216): allineamento e pubblicazione delle attività di una traccia`

---

### Task 3: il salvataggio in Nova

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-3-il-confronto-parte-da-prima-del-salvataggio)

Realizza [R5](overview.md#r5), [R6](overview.md#r6), [R7](overview.md#r7), [R14](overview.md#r14).

**File:**
- Modifica: `app/Nova/EcTrack.php`, `lang/it.json`, `lang/en.json`
- Test: `tests/Feature/Nova/InclusivityActivitiesSaveTest.php`

**Interfacce:** usa `align()` e `publish()` del Task 2.

- [ ] **Passo 1: scrivi i test che falliscono**, con richieste vere (`putJson` e `postJson` su
  `/nova-api/ec-tracks`, utente `Administrator`), come in `EcTrackInclusivityFieldsTest.php:218`.

```php
it('accende «per tutti» cambiando solo i punteggi', …);
it('spegne «per tutti» svuotando un punteggio', …);
it('toglie «per tutti» scelta a mano senza la classe', …);   // legacy_taxonomy_activities la contiene
it('rimette «accessibili» deselezionata se i dati ci sono', …);
it('lascia le altre attività come le ha scelte il redattore', …);
it('allinea anche una traccia appena creata', …);
it("salva senza errori se l'attività nuova non esiste", …);
it('pubblica solo se cambia una delle due attività', …);
// titolo cambiato e attività allineate => DispatcherAppPbfsDebouncedJob non accodato
it('spiega sotto il campo che le due attività si assegnano da sole', …); // helpText in it e en
```

- [ ] **Passo 2: lanciali e verifica che falliscano.** `--filter=InclusivityActivitiesSave`
- [ ] **Passo 3: implementa** `public static function afterCreate(NovaRequest $request, Model $model): void`
  e `afterUpdate(…)`. Sono il punto giusto perché Nova li chiama dopo i callback dei campi, che
  scrivono le relazioni; `afterTaxonomyFieldsSaved()` no, perché non scatta quando cambiano solo i
  punteggi. La pubblicazione va in `DB::afterCommit()`, solo se `align()` ha cambiato qualcosa.
- [ ] **Passo 4: aggiungi l'aiuto** in `makeTermFieldsByTab()`, sul campo da form con attributo
  `legacy_taxonomy_activities`. Chiave inglese in entrambi i file di `lang/`:
  - en: `Accessible trails and Trails for everyone are assigned automatically from the data in the Inclusivity tab.`
  - it: `«Sentieri accessibili» e «Sentieri per tutti» si assegnano da sole in base ai dati del tab Inclusività.`

  Controlla che il nome italiano del tab sia quello mostrato in Nova.
- [ ] **Passo 5: rilancia**, insieme a `ActivitiesAsTaxonomyTest`, `EcTrackInclusivityFieldsTest`,
  `ResourceSaveTest` e `TranslationKeysTest`: devono passare. Commit: `feat(oc:9216): le attività dell'inclusività seguono i dati al salvataggio`

---

### Task 4: le card della HOME

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-4-la-card-nuova-si-cerca-in-tutta-la-home)

Realizza [R9](overview.md#r9).

**File:**
- Crea: `app/Support/InclusivityHomeCards.php`
- Test: `tests/Unit/InclusivityHomeCardsTest.php`

**Interfaccia prodotta:** `InclusivityHomeCards::apply(array $home): array`. Riceve `config_home`
decodificato e lo restituisce, identico se non c'è niente da fare.

- [ ] **Passo 1: scrivi i test che falliscono.**

```php
it('rinomina la card vecchia e aggiunge accanto quella nuova', …);
// card nuova subito dopo: ['title' => ['it' => 'Sentieri per tutti', 'en' => 'Trails for everyone'],
//                          'res' => 'trails-for-everyone', 'image_url' => '']
// la card rinominata conserva il suo image_url
it('applicata due volte dà lo stesso risultato', …);
it('non tocca un titolo già cambiato dalla redazione', …); // 'Per tutti noi' resta; la nuova si aggiunge
it('non aggiunge la card se manca quella di accessible-trails', …);
it('lascia identici gli altri box e una home senza box delle attività', …);
```

- [ ] **Passo 2: lanciali e verifica che falliscano.** `--filter=InclusivityHomeCards`
- [ ] **Passo 3: implementa.** Considera solo i box `horizontal_scroll` con `item_type` = `activities`.
  Il titolo vecchio è `it` = «Sentieri per tutti» sulla card con `res` = `accessible-trails`; può
  essere anche una stringa semplice. I titoli nuovi vengono da `ACTIVITY_NAMES`.
- [ ] **Passo 4: rilancia, devono passare.** Commit: `feat(oc:9216): card della HOME per le due attività`

---

### Task 5: il command

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2-e-5-due-parametri-in-più-nel-service)
> e [notes.md](notes.md#task-5-il-command-crea-anche-accessible-trails)

Realizza [R1](overview.md#r1), [R2](overview.md#r2), [R8](overview.md#r8), [R9](overview.md#r9),
[R10](overview.md#r10), [R13](overview.md#r13).

**File:**
- Crea: `app/Console/Commands/AlignInclusivityActivitiesCommand.php`
- Test: `tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php`

**Interfacce:** usa i Task 1, 2 e 4. Firma:
`forestas:align-inclusivity-activities {--dry-run} {--skip-home} {--republish} {--tracks=}`, classe `Isolatable`.

**Ordine di `handle()`:** calcola i cambiamenti → log → in una transazione: nomi, attività nuova,
`PrimaryActivityTaxonomyInstaller::realignNames()`, tracce, `config_home` → pubblicazione →
`UpdateAppConfigJob` per ogni app, sempre.

- [ ] **Passo 1: scrivi i test che falliscono.**

```php
it('rinomina accessible-trails, anche nel termine primary-activity-accessible-trails', …);
it('crea trails-for-everyone senza icona e senza termine di attività primaria', …);
it("non tocca l'icona scelta in Nova", …);
it('allinea le tracce ai dati di inclusività', …);          // una accesa, una spenta, una invariata
it('col rinomino ripubblica tutte le tracce accessibili', …); // anche quella che non cambia attività
it('rilanciato non cambia e non ripubblica nessuna traccia', …);
it('riscrive il config.json anche senza cambiamenti', …);
it('aggiorna le card della HOME di ogni app', …);
it('ignora config_home vuoto o illeggibile', …);
it('con --dry-run elenca e non scrive niente', …);           // database identico, nessun dispatch, nessun log di modifica
it('con --republish ripubblica le tracce con una delle due attività', …);
it('registra nel log id, durate tolte e config_home precedente', …);
it('esce con errore se la pubblicazione fallisce', …);        // e suggerisce --republish
```

- [ ] **Passo 2: lanciali e verifica che falliscano.** `--filter=AlignInclusivityActivities`
- [ ] **Passo 3: implementa.** Le tracce si leggono a blocchi (`chunkById`). `config_home` si legge con
  `getRawOriginal()` e si scrive con una UPDATE che confronta il valore letto, come
  `UpdateAppConfigHomeLayerIdsJob`; se nel frattempo è cambiato, avviso e uscita con errore. Le tracce
  col termine primario rinominato entrano fra quelle da ripubblicare. Il docblock spiega quando si
  rilancia: dopo un import e dopo un cambio delle soglie delle classi.
- [ ] **Passo 4: rilancia, devono passare.** Poi in locale, in sola lettura:
  `docker exec php-forestas php artisan forestas:align-inclusivity-activities --dry-run`.
  Atteso: la 389 riceve «Sentieri per tutti», nessuna traccia perde un'attività.
  Commit: `feat(oc:9216): command che allinea le attività dell'inclusività`

---

### Task 6: icona di prova

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-6-licona-sta-nel-codice-e-non-fra-i-documenti)

Realizza [R12](overview.md#r12).

**File:** crea `docs/features/9216-…/icona-sentieri-per-tutti.svg`.

- [ ] **Passo 1: disegna l'icona**: gruppo di persone che richiama l'inclusione, disegno originale e
  non ricalcato dall'immagine di Vecteezy. Un colore solo, `viewBox="0 0 1024 1024"`, solo `<path>`,
  senza testo: è il formato del set di icone.
- [ ] **Passo 2: confrontala** in un'immagine a 24, 32 e 128 px accanto a `txn-hiking` e `txn-groups`,
  e mostrala al dev. Non va caricata in nessun `icons.json`.

---

### Task 7: documentazione e controlli

- [ ] **Passo 1: aggiorna** `docs/knowledge/classificazioni-e-inclusivita.md` (la regola, il command,
  quando rilanciarlo, il ritorno indietro dal log) e `docs/howto/import-sardegna-sentieri-a-mano.md`
  (dopo un import si rilancia il command).
- [ ] **Passo 2: verifica** che `git diff --stat` non contenga i due file dell'import
  ([R11](overview.md#r11)).
- [ ] **Passo 3: lancia** `docker exec php-forestas composer check`: stile, PHPStan, migration e test
  devono passare.

---

## Rilascio, per ogni ambiente

Prima dev, poi UAT, poi produzione.

1. Dopo il deploy: `forestas:align-inclusivity-activities --dry-run`. Si salva l'elenco; in produzione
   lo guarda il dev prima di andare avanti.
2. `docker exec -e LOG_LEVEL=info php-<app> php artisan forestas:align-inclusivity-activities --isolated`.
   Aggiunge al set dello shard anche le icone che mancano. Il livello di log va alzato per il lancio:
   su dev e in produzione è `warning`, e il log per tornare indietro non verrebbe scritto.
   Subito dopo, `docker exec horizon-<app> php artisan horizon:terminate`: i worker tengono in memoria
   il set di prima, e dal container PHP il comando non li trova. Il container riparte da solo.
3. Nella HOME si controllano le immagini: logo su «Sentieri per tutti», foto su «Sentieri accessibili».
4. Si controllano HOME, filtro «Attività» e dettaglio di un sentiero, su app e sito. Su dev si guarda
   in particolare l'icona di «Sentieri per tutti» nel filtro.
5. Se la pubblicazione si interrompe: `--republish --tracks=<id>`. La riga pronta la stampa il command;
   se il processo muore, gli id sono nel log, alla voce `published`.
6. Se prima del punto 2 è girato un import o `sardegnasentieri:configure-taxonomy-terms`, il nome è già
   quello nuovo e le tracce accessibili non vengono ripubblicate: si lancia anche `--republish`.
7. Nei lanci successivi si usa `--skip-home`.
