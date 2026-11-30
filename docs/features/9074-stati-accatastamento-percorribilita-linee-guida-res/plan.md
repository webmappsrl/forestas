> Ticket: oc:9074
> Stato: da approvare

# Piano — Gli stati di accatastamento e di percorribilità seguono le Linee guida regionali R.E.S.

**Obiettivo:** portare le due famiglie di tassonomia del sentiero sulle scale dell'Allegato I alla
Delib.G.R. n. 40/40 del 29.7.2026 — sette stati 0-6 per l'accatastamento, sei stati 0-5 per la
percorribilità — con identifier numerici, e allineare tutto ciò che le legge.

**Architettura:** entrambe le famiglie vengono dichiarate in
`ConfigureTaxonomyTermsCommand::taxonomies()`, che l'import lancia a ogni giro e che fa upsert per
identifier; la rinomina dei termini esistenti passa da `RENAMED`, così i sentieri restano
agganciati. Il valore-indicatore è il `sort_order`, l'identifier lo rispecchia. Chi legge le scale
— import, scheda PDF, anomalie del registro, pagina delle API — viene allineato a valle.

**Stack:** Laravel 12, PHP 8.4 nel container, PostgreSQL, Pest, Nova 5.7.6, Scramble.

**Spec:** [overview.md](overview.md)

**Nessun commit.** Il primo commit lo fa il dev dopo aver letto il diff: i task finiscono con la
verifica, non con un `git commit`. I comandi si lanciano nel container (`docker exec -it
php-forestas …`); `php -l` sull'host usa la 7.4 e dà errori falsi.

## Vincoli globali

- Le due scale, i valori e le descrizioni sono quelle dei §5.1.1 e §5.1.2 dell'Allegato I alla
  Delib.G.R. n. 40/40 del 29.7.2026, link
  `https://delibere.regione.sardegna.it/api/assets/d532a985-946e-4625-95aa-eec7608e3857`.
- Identifier: `validation-status-0` … `validation-status-6`, `walkability-status-0` …
  `walkability-status-5`. Il `sort_order` del termine è il valore-indicatore e coincide con il
  numero nell'identifier.
- Il `wm-package` **non si tocca**: `WalkabilityTaxonomyInstaller` conserva la scala generica a
  quattro valori per gli altri shard.
- Niente migration nuove: si modifica quella esistente.
- Documentazione, commenti e messaggi in italiano; nomi nel codice in inglese.
- Nella pagina delle API non compaiono numeri di ticket: la fonte si cita per esteso.

## Review Focus

Cose che la spec implica e che nessun task eserciterebbe da sé; ognuna ha il suo test nel task che
possiede il codice.

1. **Un sentiero con un identifier vecchio ancora in tabella** (database non riallineato): la
   scheda PDF e le anomalie non devono andare in errore, ma trattarlo come stato sconosciuto →
   Task 6 e Task 7.
2. **Un termine con `sort_order` diverso dal numero nell'identifier**: deve far fallire un test,
   non passare in silenzio → Task 3.
3. **Un sentiero senza alcun termine di accatastamento** (i 21 senza tid): la scheda PDF stampa
   oggi «0 su 5» per assenza di termine, e deve continuare a stampare lo stato di assenza sul
   nuovo totale → Task 6.
4. **Il comando lanciato due volte di fila**: `renameIdentifiers()` non trova più nulla da fare e
   non deve creare un doppione né avvisare → Task 1.
5. **Un tid di Drupal non in mappa**: l'import oggi ricade su `DRUPAL_TERM_PREFIX.$statoId` e deve
   continuare a farlo, senza inventare un accatastamento → Task 4.

---

### Task 1: La scala dell'accatastamento, sette stati con identifier numerici

**File:**
- Modifica: `app/Console/Commands/ConfigureTaxonomyTermsCommand.php:131-143` (i termini di
  `validation-status`), `RENAMED`, `RETIRED_TERMS`
- Test: `tests/Feature/Taxonomy/ConfigureTaxonomyTermsCommandTest.php`

**Interfacce:**
- Produce: gli identifier `validation-status-0` … `validation-status-6`, letti dai task 3, 4, 6, 7
  e da `ConfigureTaxonomyTermsCommand::termIdentifiersOf('validation-status')`, che la Resource
  Nova `EcTrack` usa già per la `Rule::in`.

- [ ] **Step 1: scrivi i test che falliscono**

In `ConfigureTaxonomyTermsCommandTest.php`, accanto a quelli esistenti:

```php
it('dichiara i sette stati di accatastamento della delibera', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $terms = TaxonomyTerm::query()
        ->whereHas('parent', fn ($q) => $q->where('identifier', 'validation-status'))
        ->orderBy('sort_order')
        ->pluck('sort_order', 'identifier');

    expect($terms->toArray())->toBe([
        'validation-status-0' => 0,
        'validation-status-1' => 1,
        'validation-status-2' => 2,
        'validation-status-3' => 3,
        'validation-status-4' => 4,
        'validation-status-5' => 5,
        'validation-status-6' => 6,
    ]);
});

it('rinomina gli identifier vecchi senza staccare i sentieri', function () {
    // un termine con l'identifier vecchio e un sentiero agganciato
    $term = /* validation-status-validated, figlio di validation-status, sort_order 5 */;
    $track = /* un EcTrack con quel termine */;

    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect($term->fresh()->identifier)->toBe('validation-status-5')
        ->and($track->fresh()->term('validation-status')->id)->toBe($term->id);
});

it('è idempotente sulla rinomina', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')
        ->doesntExpectOutputToContain('vanno unite a mano')
        ->assertSuccessful();

    expect(TaxonomyTerm::query()->where('identifier', 'like', 'validation-status-%')->count())->toBe(7);
});
```

I test esistenti che citano `validation-status-unverified`, `-under-review`,
`-pre-registration`, `-validated`, `-certified` vanno riscritti sui nuovi identifier nello stesso
step.

- [ ] **Step 2: lancia i test e verifica che falliscano**

`docker exec -it php-forestas vendor/bin/pest --filter=ConfigureTaxonomyTerms`
Atteso: FAIL, i sette identifier numerici non esistono.

- [ ] **Step 3: dichiara i sette termini**

In `taxonomies()`, nella voce `validation-status`, l'elenco `terms` diventa — nome italiano,
identifier, `sort_order`:

```php
['Non ancora catalogato', 'validation-status-0', 0],
['In fase di accreditamento — primo accatastamento', 'validation-status-1', 1],
['In validazione o in revisione', 'validation-status-2', 2],
['Incompleta percorribilità', 'validation-status-3', 3],
['Iter di accatastamento completato', 'validation-status-4', 4],
['Tracciato validato tappa per tappa', 'validation-status-5', 5],
['Tracciato completo e gestito', 'validation-status-6', 6],
```

Il commento sopra l'elenco dice da dove vengono i nomi (§5.1.1 dell'Allegato I) e che il
`sort_order` è il valore-indicatore della delibera.

- [ ] **Step 4: aggiungi le rinomine**

In `RENAMED`: `validation-status-unverified` → `-0`, `under-review` → `-2`, `validated` → `-5`,
`certified` → `-6`. **Non** `pre-registration`: il 3 della delibera è «Incompleta percorribilità»,
un'altra cosa, quindi quell'identifier finisce in `RETIRED_TERMS` accanto ai due di terreno. Il
commento di `RETIRED_TERMS` ricorda che il termine si toglie solo se nessun sentiero lo usa, e che
i suoi sentieri li sposta prima il comando del Task 5.

- [ ] **Step 5: lancia i test e verifica che passino**

`docker exec -it php-forestas vendor/bin/pest --filter=ConfigureTaxonomyTerms`
Atteso: PASS.

---

### Task 2: La scala della percorribilità dichiarata da forestas

**File:**
- Modifica: `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` (nuova famiglia
  `walkability-status` in `taxonomies()`, `RENAMED`), `align()` per il nome inglese
- Modifica: `database/migrations/2026_11_16_160916_zz_2026_11_17_000002_install_walkability_taxonomy.php`
- Test: `tests/Feature/Taxonomy/ConfigureTaxonomyTermsCommandTest.php`

**Interfacce:**
- Consuma: `WalkabilityService::taxonomyIdentifier()`, che legge
  `wm-package.features.trail_registry.walkability_taxonomy` e vale `walkability-status`.
- Produce: gli identifier `walkability-status-0` … `walkability-status-5`, letti dai task 3, 4, 5,
  6, 7; e una tupla di termine a quattro elementi `[nome it, identifier, sort_order, nome en]`, con
  il quarto opzionale.

- [ ] **Step 1: scrivi i test che falliscono**

```php
it('dichiara i sei stati di percorribilità della delibera', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $terms = TaxonomyTerm::query()
        ->whereHas('parent', fn ($q) => $q->where('identifier', 'walkability-status'))
        ->orderBy('sort_order')
        ->pluck('sort_order', 'identifier');

    expect($terms->toArray())->toBe([
        'walkability-status-0' => 0,
        'walkability-status-1' => 1,
        'walkability-status-2' => 2,
        'walkability-status-3' => 3,
        'walkability-status-4' => 4,
        'walkability-status-5' => 5,
    ]);
});

it('scrive le descrizioni della percorribilità in italiano e in inglese', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $term = TaxonomyTerm::query()->where('identifier', 'walkability-status-4')->first();

    expect($term->getTranslation('name', 'it', false))->toBe('Tracciato percorribile')
        ->and($term->getTranslation('name', 'en', false))->toBe('Walkable trail');
});

it('porta i quattro termini del package sui nuovi identifier', function () {
    // i quattro termini installati dal package, con un sentiero su 'walkability-status-walkable'
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    expect($term->fresh()->identifier)->toBe('walkability-status-4')
        ->and($track->fresh()->term('walkability-status')->id)->toBe($term->id);
});
```

- [ ] **Step 2: lancia i test e verifica che falliscano**

`docker exec -it php-forestas vendor/bin/pest --filter=ConfigureTaxonomyTerms`

- [ ] **Step 3: dichiara la famiglia e i sei termini**

In `taxonomies()`, accanto a `validation-status`:
`['identifier' => 'walkability-status', 'name' => 'Percorribilità', 'single_choice' => true,
'properties' => ['tab' => 'Status'], 'terms' => [...]]`, con i sei termini — nome italiano,
identifier, `sort_order`, nome inglese:

| `sort_order` | italiano | inglese |
|---|---|---|
| 0 | Sconosciuta / non verificato | Unknown / not verified |
| 1 | Non percorribile | Not walkable |
| 2 | In revisione | Under review |
| 3 | Parzialmente percorribile / in manutenzione | Partially walkable / under maintenance |
| 4 | Tracciato percorribile | Walkable trail |
| 5 | Tracciato controllato | Checked trail |

In `RENAMED`: `walkability-status-unknown` → `-0`, `not-walkable` → `-1`,
`partially-walkable` → `-3`, `walkable` → `-4`. Attenzione all'ordine: i `sort_order` del package
sono le posizioni 0-3 e vanno riscritti sui valori della delibera, cosa che fa già `align()`.

- [ ] **Step 4: fai scrivere a `align()` anche il nome inglese**

`align()` scrive oggi solo `['it' => …]` all'insert e `setTranslation('name','it',…)`
all'update. Aggiungi la stessa cosa per `en`, quando la tupla porta il quarto elemento: senza,
l'inglese che il package aveva messo andrebbe perso al primo riallineamento.

- [ ] **Step 5: togli l'installazione della scala del package dalla migration**

In `2026_11_16_160916_zz_…_install_walkability_taxonomy.php`, `up()` non chiama più
`WalkabilityTaxonomyInstaller::install()`: su forestas la famiglia la dichiara il comando, che
l'import lancia a ogni giro e che il deploy esegue. Il commento esistente — perché stava in
migration — resta, con l'aggiunta del motivo per cui su questo shard non vale più: la scala è
quella della delibera regionale, non quella generica del package. `down()` resta vuoto.

- [ ] **Step 6: lancia i test e verifica che passino**

`docker exec -it php-forestas vendor/bin/pest --filter=ConfigureTaxonomyTerms`
Poi `docker exec -it php-forestas vendor/bin/pest --filter=WalkabilityTaxonomyInstall` per
verificare che il test del package continui a passare: la sua scala non è stata toccata.

---

### Task 3: Il test di coerenza fra identifier e `sort_order`

**File:**
- Crea: `tests/Feature/Taxonomy/StatusScalesTest.php`

**Interfacce:**
- Consuma: gli identifier dei task 1 e 2.

- [ ] **Step 1: scrivi il test**

Per ciascuna delle due famiglie, dopo aver lanciato il comando: ogni termine ha un identifier che
finisce con un numero, e quel numero è uguale al suo `sort_order`; i numeri sono contigui e
partono da 0; sono sette per `validation-status` e sei per `walkability-status`.

```php
it('tiene insieme identifier e valore-indicatore', function (string $family, int $count) {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $terms = TaxonomyTerm::query()
        ->whereHas('parent', fn ($q) => $q->where('identifier', $family))
        ->get(['identifier', 'sort_order']);

    expect($terms)->toHaveCount($count);
    foreach ($terms as $term) {
        expect($term->identifier)->toBe($family.'-'.$term->sort_order);
    }
    expect($terms->pluck('sort_order')->sort()->values()->all())->toBe(range(0, $count - 1));
})->with([
    ['validation-status', 7],
    ['walkability-status', 6],
]);
```

- [ ] **Step 2: lancia il test e verifica che passi**

`docker exec -it php-forestas vendor/bin/pest --filter=StatusScales`
Atteso: PASS. (Il test nasce verde: è una rete sui task 1 e 2, non guida codice nuovo. Per
verificare che sia una rete vera, cambia a mano un `sort_order` nell'elenco del comando, rilancia e
controlla che fallisca, poi rimetti il valore giusto.)

---

### Task 4: La mappa dei tid di Drupal

**File:**
- Modifica: `app/Services/Import/SardegnaSentieriImportService.php:124-148` (le due mappe) e
  `:1030-1044` (il ramo che decide cosa valorizzare)
- Test: `tests/Feature/Import/ValidationStatusTest.php`,
  `tests/Feature/Import/WalkabilityImportTest.php`

**Interfacce:**
- Consuma: gli identifier dei task 1 e 2.
- Produce: `SardegnaSentieriImportService::VALIDATION_STATUS_TERMS` (tid → identifier di
  accatastamento, tutti e sette i tid) e `WALKABILITY_STATUS_TERMS` (tid → identifier di
  percorribilità, tre tid).

- [ ] **Step 1: scrivi i test che falliscono**

Un dataset con i sette tid e l'accatastamento atteso, e uno con i tre tid che portano anche la
percorribilità:

```php
it('porta ogni tid sul suo accatastamento', function (string $tid, string $expected) {
    $track = importedTrackWithDrupalTid($tid);
    expect(validationStatusOf($track))->toBe([$expected]);
})->with([
    'non verificato' => ['4871', 'validation-status-0'],
    'in revisione-validazione' => ['4869', 'validation-status-2'],
    'controllato e/o validato' => ['4188', 'validation-status-6'],
    'certificato' => ['4189', 'validation-status-6'],
    'non percorribile' => ['4870', 'validation-status-6'],
    'in verifica o manutenzione' => ['4868', 'validation-status-6'],
    'percorribile' => ['4187', 'validation-status-6'],
]);

it('porta i tre tid del terreno anche sulla percorribilità', function (string $tid, string $expected) {
    $track = importedTrackWithDrupalTid($tid);
    expect(walkabilityOf($track))->toBe($expected);
})->with([
    'non percorribile' => ['4870', 'walkability-status-1'],
    'in verifica o manutenzione' => ['4868', 'walkability-status-3'],
    'percorribile' => ['4187', 'walkability-status-4'],
]);

it('non dà percorribilità agli altri tid', function (string $tid) {
    expect(walkabilityOf(importedTrackWithDrupalTid($tid)))->toBeNull();
})->with(['4871', '4869', '4188', '4189']);

it('lascia il tid sconosciuto al suo prefisso', function () {
    expect(validationStatusOf(importedTrackWithDrupalTid('9999')))->toBe(['drupal-term-9999']);
});
```

L'ultimo fissa il comportamento di ricaduta già esistente (`DRUPAL_TERM_PREFIX.$statoId`): va
scritto con il valore esatto che la costante produce.

- [ ] **Step 2: lancia i test e verifica che falliscano**

`docker exec -it php-forestas vendor/bin/pest --filter="ValidationStatus|WalkabilityImport"`

- [ ] **Step 3: riscrivi le due mappe e il ramo**

`VALIDATION_STATUS_TERMS` porta tutti e sette i tid sul proprio accatastamento;
`WALKABILITY_STATUS_TERMS` porta `4870` → `walkability-status-1`, `4868` →
`walkability-status-3`, `4187` → `walkability-status-4`. Nel ramo di `:1030-1044` l'accatastamento
non è più forzato a `unverified` quando il tid porta una percorribilità: si legge sempre da
`VALIDATION_STATUS_TERMS`, e la percorribilità si aggiunge se il tid è anche in
`WALKABILITY_STATUS_TERMS`. Il commento sopra le mappe va riscritto: i quattro tid `4188`, `4870`,
`4868`, `4187` descrivono sentieri già a catasto, i tre di terreno portano in più la percorribilità.

- [ ] **Step 4: lancia i test e verifica che passino**

`docker exec -it php-forestas vendor/bin/pest --filter="ValidationStatus|WalkabilityImport"`

---

### Task 5: Il comando che riallinea i sentieri già importati

**File:**
- Crea: `app/Console/Commands/AlignTrailStatusToGuidelinesCommand.php`
- Test: `tests/Feature/AlignTrailStatusToGuidelinesTest.php`

**Interfacce:**
- Consuma: `WalkabilityService::set(EcTrack $track, string $identifier, ?string $note, ?Carbon
  $at, TrailStatusEventSource $source)`, come fa `MoveWalkabilityFromValidationCommand`.
- Produce: il comando `sardegnasentieri:align-trail-status`.

Serve solo dove il database non viene rifatto: su dev e UAT il rilancio dell'import con `--reset`
produce lo stesso risultato passando dal Task 4. Il comando è la strada per un ambiente in cui
quel reset non gira, e deve essere rilanciabile senza effetti.

- [ ] **Step 1: scrivi i test che falliscono**

```php
it('porta a 6 i sentieri con una percorribilità', function (string $walkability) {
    $track = trackWith('validation-status-0', $walkability);
    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();
    expect(validationStatusOf($track->fresh()))->toBe(['validation-status-6']);
})->with(['walkability-status-1', 'walkability-status-3', 'walkability-status-4']);

it('porta i sentieri di pre-accatastamento a 6 con percorribilità 3', function () {
    $track = trackWith('validation-status-pre-registration', null);
    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();
    expect(validationStatusOf($track->fresh()))->toBe(['validation-status-6'])
        ->and(walkabilityOf($track->fresh()))->toBe('walkability-status-3');
});

it('non tocca chi è già a posto e si può rilanciare', function () {
    $track = trackWith('validation-status-2', null);
    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();
    $this->artisan('sardegnasentieri:align-trail-status')->assertSuccessful();
    expect(validationStatusOf($track->fresh()))->toBe(['validation-status-2'])
        ->and(walkabilityOf($track->fresh()))->toBeNull();
});
```

- [ ] **Step 2: lancia i test e verifica che falliscano**

`docker exec -it php-forestas vendor/bin/pest --filter=AlignTrailStatus`

- [ ] **Step 3: scrivi il comando**

Firma: `sardegnasentieri:align-trail-status {--dry-run}`. Tre regole, nell'ordine: un sentiero con
una percorribilità diversa da `walkability-status-0` riceve l'accatastamento
`validation-status-6`; un sentiero su `validation-status-pre-registration` riceve
`validation-status-6` e la percorribilità `walkability-status-3`; gli altri non si toccano. La
percorribilità si scrive con `WalkabilityService::set(..., TrailStatusEventSource::Migration)`,
mai attaccando il termine a mano, perché è il service che registra l'evento di storia. A fine
esecuzione il comando stampa i conteggi e avverte che serve un reindex, come fa
`MoveWalkabilityFromValidationCommand`.

- [ ] **Step 4: lancia i test e verifica che passino**

`docker exec -it php-forestas vendor/bin/pest --filter=AlignTrailStatus`

---

### Task 6: La scheda PDF sulle due scale nuove

**File:**
- Modifica: `app/Support/ForestasPrintSheet.php:55-86` (le due scale e i colori), `validation()`
  a `:357`, `walkability()` a `:382`
- Modifica: `lang/it.json`, `lang/en.json`
- Test: `tests/Feature/Print/ForestasPrintOverrideTest.php`

**Interfacce:**
- Consuma: gli identifier dei task 1 e 2.

- [ ] **Step 1: scrivi i test che falliscono**

Il dataset esistente sugli stati di validazione va riscritto sui sette valori, con totale 6 e i
colori a fasce; va aggiunto il dataset gemello per la percorribilità, con totale 5:

```php
dataset('validazione', [
    ['validation-status-0', '\ForestasScala{st-1}{0}{6}'],
    ['validation-status-1', '\ForestasScala{st-1}{1}{6}'],
    ['validation-status-2', '\ForestasScala{st-3}{2}{6}'],
    ['validation-status-3', '\ForestasScala{st-3}{3}{6}'],
    ['validation-status-4', '\ForestasScala{st-4}{4}{6}'],
    ['validation-status-5', '\ForestasScala{st-4}{5}{6}'],
    ['validation-status-6', '\ForestasScala{st-4}{6}{6}'],
]);

it('stampa lo stato di assenza per un sentiero senza accatastamento', function () {
    // nessun termine di validation-status
    expect($output)->toContain('0 su 6');
});

it('non va in errore su un identifier che non è nella scala', function () {
    printOverrideTerm($track, 'validation-status', 'validation-status-pre-registration', 'Vecchio');
    // livello 0, colore di assenza, nessuna eccezione
});
```

- [ ] **Step 2: lancia i test e verifica che falliscano**

`docker exec -it php-forestas vendor/bin/pest --filter=ForestasPrintOverride`

- [ ] **Step 3: riscrivi le scale**

`VALIDATION_LEVELS` ha sette voci, `VALIDATION_TOTAL` diventa 6; `WALKABILITY_LEVELS` ha sei voci
(la chiave resta il suffisso dell'identifier, che ora è il numero), `WALKABILITY_TOTAL` diventa 5.
I colori non sono più per livello ma per fascia, uguali nelle due scale: `st-1` per 0 e 1, `st-3`
per 2 e 3, `st-4` da 4 in su — una sola costante `STATUS_COLORS` al posto di `VALIDATION_COLORS` e
dei colori dentro `WALKABILITY_LEVELS`. Resta lo stato di assenza: un sentiero senza termine tiene
`ink-3` e l'etichetta «Dato non ancora disponibile» per la percorribilità, come oggi.

Le etichette: `VALIDATION_LEVELS` porta la chiave di `lang/`, e le sette chiavi nuove vanno
aggiunte a `lang/it.json` e `lang/en.json` con i nomi della delibera (in inglese l'accatastamento
non li ha mai avuti: si traducono qui, ed è l'unico posto dove esistono).

- [ ] **Step 4: lancia i test e verifica che passino**

`docker exec -it php-forestas vendor/bin/pest --filter=ForestasPrint`

---

### Task 7: Le anomalie del registro sulle nuove soglie

**File:**
- Modifica: `app/Services/TrailRegistry/WalkabilityInconsistencyService.php:30-36`
- Test: `tests/Feature/MissingWalkabilityTest.php`

**Interfacce:**
- Consuma: gli identifier dei task 1 e 2.

L'anomalia `MissingWalkability` segnala i sentieri la cui pratica presuppone che qualcuno li abbia
percorsi, ma che non hanno percorribilità. Oggi quegli stati sono `validated` e `certified`, cioè
5 e 6; con la scala nuova sono gli stessi due numeri, ma gli identifier cambiano.
`knownWalkabilityIdentifiers()` legge dal database e non si tocca.

- [ ] **Step 1: aggiorna i test**

Nei test esistenti, `validation-status-validated` → `validation-status-5`,
`validation-status-certified` → `validation-status-6`, `validation-status-under-review` →
`validation-status-2`, `walkability-status-unknown` → `walkability-status-0`. Aggiungi:

```php
it('non segnala un sentiero fermo a un accatastamento basso', function (string $validation) {
    // percorribilità walkability-status-0, nessuna anomalia attesa
})->with(['validation-status-0', 'validation-status-1', 'validation-status-3', 'validation-status-4']);
```

- [ ] **Step 2: lancia i test e verifica che falliscano**

`docker exec -it php-forestas vendor/bin/pest --filter="MissingWalkability"`

- [ ] **Step 3: aggiorna le due costanti**

`VALIDATED_STATES` diventa `['validation-status-5', 'validation-status-6']`,
`UNKNOWN_WALKABILITY` diventa `'walkability-status-0'`. Il commento dice che sono i due stati più
alti della scala del §5.1.1.

- [ ] **Step 4: lancia i test e verifica che passino**

`docker exec -it php-forestas vendor/bin/pest --filter="MissingWalkability"`

---

### Task 8: La pagina delle API descrive le due scale con la loro fonte

**File:**
- Modifica: `config/scramble.php`, dentro il blocco `MARKDOWN` della `description`, dopo la
  sezione «I valori ammessi dei campi a scelta chiusa» (`:387`)

**Interfacce:**
- Consuma: gli identifier e i valori dei task 1 e 2.

- [ ] **Step 1: scrivi le due sezioni**

Due sottosezioni nello stile di quelle esistenti («Campo 38 — `existing_signage`…»): una per lo
stato di accatastamento, una per il livello di percorribilità. Ogni riga della tabella porta il
**valore-indicatore**, l'**identificativo** e la **descrizione** della delibera, accorciata ma
fedele. Sopra le due tabelle, la frase che dice da dove vengono:

> Le due scale sono quelle dell'**Allegato I al Regolamento tecnico regionale** — *Linee guida
> regionali e procedure di validazione*, allegato alla Delib.G.R. n. 40/40 del 29 luglio 2026 —
> paragrafi 5.1.1 (validazione catastale) e 5.1.2 (percorribilità). Il documento:
> https://delibere.regione.sardegna.it/api/assets/d532a985-946e-4625-95aa-eec7608e3857

Nessun `oc:` nel testo. Va detto anche che il valore-indicatore è numerico e che è quello la chiave
da usare, come concordato con Engineering.

- [ ] **Step 2: verifica che la pagina si generi**

`docker exec -it php-forestas php artisan scramble:export --path=/tmp/openapi.json`
Atteso: nessun errore, e `grep "5.1.1" /tmp/openapi.json` trova la sezione nuova. Poi apri
`/docs/api` in locale e controlla che le due tabelle si vedano.

---

### Task 9: Il giro completo

- [ ] **Step 1: lancia la suite**

Verifica prima l'isolamento del database come dice
[.claude/rules/test.md](../../../.claude/rules/test.md), poi
`docker exec -it php-forestas vendor/bin/pest` in background, con l'output su file.
Atteso: verde. I test che citano identifier ritirati nei comandi storici
(`MoveWalkabilityFromValidationTest`, i dataset di `MoveValidationStatusToTerms`) **non** si
toccano: parlano di chiavi che esistevano allora.

- [ ] **Step 2: lancia PHPStan**

`docker exec -it php-forestas vendor/bin/phpstan analyse`
Atteso: nessun errore nuovo rispetto alla baseline.

- [ ] **Step 3: formatta solo i file toccati**

`docker exec -it php-forestas vendor/bin/pint <file>` sui file modificati, mai sull'intero
progetto.

- [ ] **Step 4: prova il giro vero in locale**

`docker exec -it php-forestas php artisan sardegnasentieri:configure-taxonomy-terms --dry-run`
Atteso: elenca sette rinomine e i termini nuovi, nessun avviso «vanno unite a mano». Poi senza
`--dry-run`, e in Nova, nella detail view di un sentiero, il tab Status mostra i sette stati di
accatastamento e i sei di percorribilità con le etichette della delibera.
