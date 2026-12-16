> Ticket: oc:9159
> Stato: in approvazione

# Piano — collegamenti a legacy, web app e sito dalla dashboard

**Obiettivo:** una card sulla dashboard del catasto con i collegamenti ai tre sistemi esterni, presi
dalla configurazione dell'ambiente.

**Spec:** [overview.md](overview.md)

## Vincoli che valgono per ogni task

- Nessun indirizzo scritto nel codice ([R2](overview.md#r2)): tutto da `config('forestas.links.*')`.
- Un indirizzo vuoto non produce un collegamento, e nessun indirizzo non produce la card
  ([R3](overview.md#r3)). Il controllo è sulla stringa ripulita con `trim()`, perché una variabile
  presente e vuota dà `''`, non `null`.
- Nessun commit durante l'esecuzione: li fa il dev alla chiusura.
- Identificatori in inglese; commenti, docblock e documentazione in italiano.
- Prima di lanciare la suite vanno verificate le condizioni di
  [.claude/rules/test.md](../../../.claude/rules/test.md): senza isolamento del database, non si
  lancia.
- Il task 1 dipende dal package: fino al bump del puntatore (task 4) la card generica non esiste.

### Task 1: la card dello shard

**File**
- Crea: `app/Nova/Cards/ExternalLinksCard.php`
- Modifica: `config/forestas.php`
- Modifica: `.env-example`, `.env-deploy`
- Test: `tests/Feature/Nova/MainDashboardTest.php` (file esistente)

**Interfacce**
- Consuma: `Wm\WmPackage\Nova\Cards\ApiLinksCard\LinksCard` dal package (task 1 del suo piano).
- Produce: `ExternalLinksCard::__construct()`, senza parametri: legge la configurazione da sé.

- [ ] **Passo 1: scrivi i test che falliscono**

```php
it('mostra i tre collegamenti configurati', function () {
    config(['forestas.links' => [
        'legacy' => 'https://legacy.test',
        'webapp' => 'https://map.test',
        'website' => 'https://www.test',
    ]]);

    $links = (new ExternalLinksCard)->jsonSerialize()['links'];

    expect(array_column($links, 'url'))
        ->toBe(['https://legacy.test', 'https://map.test', 'https://www.test']);
});

it('salta il collegamento il cui indirizzo non è configurato', function () {
    config(['forestas.links' => ['legacy' => '', 'webapp' => '  ', 'website' => 'https://www.test']]);

    $links = (new ExternalLinksCard)->jsonSerialize()['links'];

    expect($links)->toHaveCount(1)
        ->and($links[0]['url'])->toBe('https://www.test');
});

it('si dichiara vuota quando non è configurato nessun indirizzo', function () {
    config(['forestas.links' => ['legacy' => null, 'webapp' => '', 'website' => null]]);

    expect((new ExternalLinksCard)->jsonSerialize()['links'])->toBeEmpty();
});

it('compare sulla dashboard e non solo nelle detail view', function () {
    expect((new ExternalLinksCard)->onlyOnDetail)->toBeFalse();
});
```

L'ultimo pesa più di quanto sembri: la card del package ha `onlyOnDetail = true`, e
`availableCards()` di Nova scarta quelle card dalla dashboard senza dire niente
([R1](overview.md#r1)).

- [ ] **Passo 2: lancia i test e verifica che falliscano**

`vendor/bin/pest tests/Feature/Nova/MainDashboardTest.php`

- [ ] **Passo 3: aggiungi il gruppo `links` a `config/forestas.php`**

```php
'links' => [
    'legacy' => env('FORESTAS_LINKS_LEGACY'),
    'webapp' => env('FORESTAS_LINKS_WEBAPP'),
    'website' => env('FORESTAS_LINKS_WEBSITE'),
],
```

Con il commento che spiega: indirizzi dei sistemi che circondano il catasto, uno per ambiente, e
vuoto significa nessun collegamento.

- [ ] **Passo 4: aggiungi le variabili a `.env-example` e `.env-deploy`**

```
FORESTAS_LINKS_LEGACY=
FORESTAS_LINKS_WEBAPP=
FORESTAS_LINKS_WEBSITE="${FORESTAS_WEBSITE_URL}"
```

`FORESTAS_LINKS_WEBSITE` va scritta **dopo** `FORESTAS_WEBSITE_URL` nel file: phpdotenv risolve
`${...}` leggendo dall'alto, e una variabile riferita prima di essere definita resta vuota.

- [ ] **Passo 5: scrivi `ExternalLinksCard`**

Estende `LinksCard`. Mette `$onlyOnDetail = false` e `$width = 'full'`. Nel costruttore compone
l'elenco dalle tre chiavi, nell'ordine legacy, web app, sito, saltando quelle vuote dopo `trim()`,
e passa alla classe madre il titolo `__('External links')`. Le etichette: `__('Legacy site (read
only)')`, `__('Web app')`, `__('Website')`.

- [ ] **Passo 6: lancia i test e verifica che passino**

`vendor/bin/pest tests/Feature/Nova/MainDashboardTest.php`

### Task 2: il montaggio sulla dashboard

⚠️ Eseguito diversamente: vedi [notes.md](notes.md#task-2--la-card-sta-in-testa-non-in-coda).


**File**
- Modifica: `app/Nova/Dashboards/Main.php`
- Test: `tests/Feature/Nova/MainDashboardTest.php`

- [ ] **Passo 1: scrivi i test che falliscono**

```php
it('monta la card dei collegamenti esterni', function () {
    config(['forestas.links' => ['legacy' => 'https://legacy.test', 'webapp' => null, 'website' => null]]);

    expect(collect((new Main)->cards())->first(fn ($card) => $card instanceof ExternalLinksCard))
        ->not->toBeNull();
});
```

Il test «si costruisce senza errori per ogni ruolo che entra in Nova», già nel file, copre
[R4](overview.md#r4) anche per la card nuova senza bisogno di aggiungerne un altro: la card non ha
`canSee`, e quel test gira su Administrator, Editor, Validator e Contributor.

- [ ] **Passo 2: lancia il test e verifica che fallisca**

- [ ] **Passo 3: aggiungi la card in coda a `cards()` di `Main`**

In coda, non in testa: le tre card del Catasto restano la prima cosa che si legge entrando. Con il
commento che dice perché la card sta qui e non nel menu.

- [ ] **Passo 4: lancia tutto il file di test e verifica che passi**

`vendor/bin/pest tests/Feature/Nova/MainDashboardTest.php`

### Task 3: le etichette in italiano e in inglese

**File**
- Modifica: `lang/it.json`, `lang/en.json`
- Test: `tests/Unit/TranslationKeysTest.php` (file esistente, da leggere prima: potrebbe già
  controllare che le chiavi usate esistano nei due file)

- [ ] **Passo 1: aggiungi le quattro chiavi**

`External links`, `Legacy site (read only)`, `Web app`, `Website`. In italiano: «Collegamenti
esterni», «Sito legacy (sola lettura)», «Web app», «Sito web».

L'etichetta del legacy dice «sola lettura» di proposito: è l'unico posto in cui chi clicca può
capire, prima di trovarsi davanti la richiesta di utente e password, che sta andando su un sistema
dismesso e riservato ([rischio del basic auth](overview.md#rischi)).

- [ ] **Passo 2: lancia la suite dei due file toccati**

`vendor/bin/pest tests/Unit/TranslationKeysTest.php tests/Feature/Nova/MainDashboardTest.php`

### Task 4: il puntatore del submodule

⚠️ Non eseguito in questa sessione: vedi [notes.md](notes.md#task-4--il-puntatore-del-submodule).


- [ ] **Passo 1: il package va mergiato per primo**

Il bump del puntatore si fa quando il branch del package è stato mergiato, e va in un commit suo,
separato da quelli di lavoro ma nella stessa PR dello shard.

- [ ] **Passo 2: verifica che la card generica ci sia**

```bash
docker exec php-forestas php -r "var_dump(class_exists('Wm\\WmPackage\\Nova\\Cards\\ApiLinksCard\\LinksCard'));"
```
Atteso: `true`.

### Passi di deploy, da fare a mano

Non sono task di codice, ma senza di loro la feature non si vede e nessuno se ne accorge.

- [ ] Su ogni macchina (dev, UAT, produzione) valorizzare `FORESTAS_LINKS_LEGACY` e
  `FORESTAS_LINKS_WEBAPP` **prima** di `php artisan optimize`, che congela la configurazione.
- [ ] Verificare che `FORESTAS_WEBSITE_URL` sia valorizzata sulla macchina: se è vuota, il
  collegamento al sito non compare, e la causa non è evidente da nessun log.
- [ ] Dopo il deploy, aprire la dashboard e contare i collegamenti attesi per quell'ambiente.
