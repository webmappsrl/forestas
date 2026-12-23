> Ticket: oc:9160
> Stato: seguito, con divergenze in 3 task annotate in notes.md

# Codice del sentiero fuori dai titoli — piano di implementazione

> **Per chi esegue:** SUB-SKILL RICHIESTA: `superpowers:executing-plans` (o
> `superpowers:subagent-driven-development`), un task per volta. I passi hanno la casella `- [ ]`.

**Obiettivo:** un command toglie il codice dai titoli e scrive nel `ref` area e numero del registro;
da quel momento il `ref` segue il registro da solo.

**Come:** una classe legge il codice attivo della traccia e scrive il `ref`. La usano il command,
per le tracce che ci sono già, e un observer sul modello `TrailRegistryCode`, per i cambi futuri. Le
8 eccezioni sono un elenco fisso in forestas. Nessuna modifica a `wm-package` né a WordPress.

**Stack:** Laravel 12, PHP 8.4, PostgreSQL, Nova 5, Scout/Elasticsearch, Pest.

**Spec:** [overview.md](overview.md)

## Vincoli per tutti i task

- Nessun commit, `git add` o push durante l'esecuzione: il primo commit lo fa il dev.
- `overview.md` non si modifica: le variazioni vanno in `notes.md`.
- Identificatori in inglese; commenti, output e documentazione in italiano.
- Il messaggio delle 8 eccezioni compare **solo in Nova**: non esce dalle API, dai file su AWS, dal
  PDF né dal sito (dev, 2026-12-23).
- `sardegnasentieri:import` e `SardegnaSentieriImportService` non si toccano.
- Forma breve `G-602E`, forma completa `Z-SS-G-602E`. Il numero ha sempre due cifre dopo il settore;
  la variante `0` significa «nessuna» e non si scrive.
- `ec_tracks.properties` è `jsonb`: il `ref` si scrive con una query mirata, senza riscrivere le
  altre chiavi. `ref` vuoto vuol dire chiave assente, come nelle 165 tracce che oggi non l'hanno.
- I test si lanciano solo dopo il controllo di `.claude/rules/test.md`, in ambito ristretto:
  `docker exec php-forestas bash scripts/check.sh tests --filter=<nome>`.

## Nomi

Approvati dal dev il 2026-12-23.

| Cosa | Nome |
|---|---|
| Command | `forestas:clean-track-titles` (`CleanTrackTitlesCommand`), con `--dry-run` e `--republish` |
| Codice del registro di una traccia, e scrittura del `ref` | `App\Support\TrackRegistryCode` |
| Codice in fondo a un titolo | `App\Support\TrackTitleCode` |
| Elenco delle 8 eccezioni e messaggio | `App\Support\SignageCodeExceptions` |
| Ripubblicazione delle tracce | `App\Support\TrackPublisher` |
| Observer sul registro | `App\Observers\TrailRegistryCodeObserver` |
| Campo nell'indice di ricerca | `registry_code` |

## Casi da non dimenticare

Impliciti nell'overview; ognuno ha un test nel task indicato.

1. Prima del lancio uno degli 8 codici viene preso da un'istanza: la traccia si salta e si segnala
   (task 4).
2. Elasticsearch non risponde mentre si approva un'istanza: l'approvazione riesce, il `ref` è
   scritto, l'errore va nel log (task 2).
3. Un codice liberato passa a un'altra traccia: la prima perde il `ref`, la seconda lo riceve
   (task 2).
4. Un redattore salva un altro campo di «Properties» in Nova: il `ref` resta com'è (task 3).
5. Uno degli 8 nid non esiste nell'ambiente: il command lo dice e continua (task 4).

---

### Task 0: branch

- [ ] Con l'ok del dev, da `origin/develop` aggiornato:
  `git switch -c feature/oc-9160-codice-del-sentiero-fuori-dai-titoli origin/develop`, poi
  `git submodule update --init wm-package wp-forestas`. L'unica modifica in corso è la cartella di
  questa feature, che non è tracciata e resta al suo posto.

### Task 1: codice del registro, «Codice catastale» e ricerca

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-1-codice-del-registro-codice-catastale-e-ricerca)

Realizza [R5](overview.md#r5) e [R9](overview.md#r9); prepara [R3](overview.md#r3) e
[R4](overview.md#r4).

**File:**
- Crea: `app/Support/TrackRegistryCode.php`
- Modifica: `app/Support/ForestasTrackDetail.php:51`, `app/Models/EcTrack.php` (`toSearchableArray()`)
- Test: crea `tests/Feature/TrailRegistry/TrackRegistryCodeTest.php`; adegua
  `tests/Feature/EcTrack/TrackDetailForestasTest.php:93`,
  `tests/Feature/Print/ForestasPrintOverrideTest.php` (righe 274, 521, 540, 643, 762, 792)

**Interfaccia prodotta:**

```php
final class TrackRegistryCode
{
    /** La riga che occupa il codice (`TrailCodeStatus::active()`) per la traccia, se c'è. */
    public static function activeFor(int $trackId): ?TrailRegistryCode;
    public static function short(TrailRegistryCode $code): string;  // G-602E
    public static function full(TrailRegistryCode $code): string;   // Z-SS-G-602E
    /** L'inverso di full(). @return array{region: string, province: string, area: string, sector: string, number: int, variant: string} */
    public static function columns(string $fullCode): array;
    /** Porta il `ref` alla forma breve del codice attivo, o lo toglie se non c'è. @return bool vero se è cambiato */
    public static function syncRef(int $trackId): bool;
}
```

- [ ] **Passo 1: test che falliscono.** Le righe del registro si creano come in
  `RegistroTabTest.php:25`.

```php
it('scrive il codice in forma breve e completa', function (string $variant, int $number, string $short, string $full) {
    // regione Z, provincia SS, area G, settore 6
    expect(TrackRegistryCode::short($code))->toBe($short)
        ->and(TrackRegistryCode::full($code))->toBe($full)
        ->and(TrackRegistryCode::columns($full))->toBe([...]); // le stesse colonne della riga
})->with([['E', 2, 'G-602E', 'Z-SS-G-602E'], ['0', 5, 'G-605', 'Z-SS-G-605']]);

it('scrive il ref dal registro senza toccare le altre properties');
// properties ['ref' => '602E', 'from' => ['it' => 'Bono']] → syncRef() true, ref 'G-602E', from invariato;
// seconda chiamata → false

it('toglie il ref quando il codice è liberato');   // status Released → syncRef() true, chiave `ref` assente
it('mostra in Codice catastale il codice del registro e non quello di Drupal');
// forestas_registry_code 'Z-NU-G-602E', registro Z-SS-G-602E → detail registry_code 'Z-SS-G-602E';
// senza riga nel registro la chiave non esce
it('mette il codice completo nell\'indice di ricerca');
// toSearchableArray()['registry_code'] === ['Z-SS-G-602E', 'z-ss-g-602e'] e 'searchable' contiene 'Z-SS-G-602E';
// senza riga nel registro 'registry_code' è null
```

- [ ] **Passo 2:** `--filter=TrackRegistryCodeTest` → fallisce, la classe non esiste.
- [ ] **Passo 3: implementazione.** `syncRef()` fa un solo `UPDATE`: `jsonb_set` sulla chiave `ref`,
  o `properties - 'ref'`. Con `properties` nullo o `[]` parte da `{}`, come in
  `AssignHighRoutesCommand::computeMissingDem()`. `ForestasTrackDetail` usa `activeFor()` e
  `full()`, senza ripiego sulla colonna di Drupal.
- [ ] **Passo 4: test esistenti.** Dove il test si aspetta «Codice catastale», al posto di
  `forestas_registry_code` si crea la riga nel registro. In `ForestasPrintOverrideTest.php:643` si
  toglie solo il controllo su `Z\_NU\#1`: un codice del registro non può contenere quei caratteri, e
  l'escape resta provato dagli altri campi.
- [ ] **Passo 5:** `--filter='TrackRegistryCodeTest|TrackDetailForestasTest|ForestasPrintOverrideTest'`
  → tutti verdi.

### Task 2: il `ref` segue il registro

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2-il-ref-segue-il-registro)

Realizza [R4](overview.md#r4) e la ripubblicazione di [R8](overview.md#r8).

**File:**
- Crea: `app/Support/TrackPublisher.php`, `app/Observers/TrailRegistryCodeObserver.php`
- Modifica: `app/Providers/AppServiceProvider.php:167` (registrazione dell'observer),
  `tests/TestCase.php` (`DispatcherAppPbfsDebouncedJob` fra i job finti)
- Test: `tests/Feature/TrailRegistry/TrailRegistryCodeObserverTest.php`

**Interfaccia:** usa `TrackRegistryCode::syncRef()`. Produce:

```php
final class TrackPublisher
{
    /** @param list<int> $trackIds  @return list<string> gli errori, vuoto se è andato tutto bene */
    public static function publish(array $trackIds): array;
}
```

- [ ] **Passo 1: test che falliscono.**

```php
it('aggiorna il ref e ripubblica la traccia quando riceve un codice');
// reserve() + confirm() di TrailRegistryService → ref 'G-602E';
// Bus: UniqueUpdateEcTrackAwsJob per la traccia, un solo DispatcherAppPbfsDebouncedJob per l'app
it('lascia il ref giusto sulla traccia nata da un\'istanza approvata');
// TrailRegistryService::approve() → la traccia nuova ha il ref del codice riservato
it('sposta il ref quando un codice liberato passa a un\'altra traccia');
it('riscrive anche il file delle tracce che mostrano quella modificata fra i correlati');
it('non ripubblica se il ref non cambia');   // salvataggio della riga senza modifiche al codice → Bus::assertNotDispatched
it('non blocca l\'approvazione se la pubblicazione fallisce');
// un motore Scout che lancia un'eccezione → la riga è `assigned`, il ref è scritto, Log::error chiamato
```

- [ ] **Passo 2:** `--filter=TrailRegistryCodeObserverTest` → fallisce.
- [ ] **Passo 3: `TrackPublisher::publish()`.** Segue `AssignHighRoutesCommand::publish()`, senza
  `config.json` e `icons.json`: `updated_at`, poi per ogni traccia `searchable()` e
  `UniqueUpdateEcTrackAwsJob`; lo stesso job, una volta sola, per le tracce che le hanno fra i
  correlati (`ec_track_related_tracks`); infine un `DispatcherAppPbfsDebouncedJob` per app. Le tracce
  si caricano con `App\Models\EcTrack`: con il modello del package l'indice perderebbe i campi di
  forestas. Un passo che fallisce non ferma gli altri.
- [ ] **Passo 4: observer.** Eventi `saved` e `deleted`, per la traccia di adesso e per quella di
  prima (`getOriginal('ec_track_id')`). `syncRef()` gira subito, dentro la transazione
  dell'approvazione; se il `ref` è cambiato, `publish()` parte con `DB::afterCommit()` e i suoi errori
  vanno nel log. Si registra su `TrailRegistryClasses::code()`.
- [ ] **Passo 5:** `--filter='TrailRegistry|RegistroCatastale|SardegnaSentieriTrailRegistry'` → tutti
  verdi: sono i test che già scrivono righe del registro.

### Task 3: Nova

Realizza [R6](overview.md#r6) e [R11](overview.md#r11).

**File:**
- Crea: `app/Support/SignageCodeExceptions.php`
- Modifica: `app/Nova/EcTrack.php:66` (`fields()`), `app/Nova/TrailRegistryCode.php`,
  `lang/it.json`, `lang/en.json`
- Test: `tests/Feature/Nova/SignageCodeExceptionTest.php`

**Interfaccia prodotta:**

```php
final class SignageCodeExceptions
{
    /** nid di Drupal => [codice nel registro, settore in cui si trova]: le 8 righe di R10 */
    public const CODES = [2576 => ['Z-SS-G-602C', 'Z-SS-G-5'], /* … */];
    /** Il messaggio, solo se il nid è nell'elenco e il codice attivo è quello dell'elenco. */
    public static function messageFor(?int $trackId): ?string;
}
```

- [ ] **Passo 1: test che falliscono.**

```php
it('spiega l\'eccezione nella detail view della traccia e del codice');
// locale it, nid 2246 con Z-SU-D-132 → il primo campo delle due Resource contiene:
// «Eccezione: il codice Z-SU-D-132 è quello scritto sui cartelli, ma il sentiero si trova nel settore
//  Z-SU-D-3. Resta così finché non viene rifatta la segnaletica.»
it('non mostra il messaggio sulle altre tracce');
it('non fa uscire il messaggio dal dettaglio pubblico');       // getDetailGeojson() e toSearchableArray() senza il testo
it('toglie il messaggio quando la traccia cambia codice');   // nid 2246 con Z-SU-D-319 → null
it('tiene il ref in sola lettura e non lo cambia salvando un altro campo');
// il campo `properties->ref` ha isReadonly() vero; un salvataggio che manda anche
// `properties->ref` = 'X' lascia il ref com'era
```

- [ ] **Passo 2:** `--filter=SignageCodeExceptionTest` → fallisce.
- [ ] **Passo 3: implementazione.** Il messaggio è un `Heading` in testa ai campi, aggiunto solo se
  `$request->isResourceDetailRequest()`: così l'index non fa una query per riga. Chiave inglese,
  tradotta nei due file: `Exception: the code :code is the one on the signs, but the trail lies in
  sector :sector. It stays this way until the signs are redone.` Il `ref` diventa readonly sul
  `Panel` «Properties» che `fields()` ha già estratto.
- [ ] **Passo 4:** `--filter='SignageCodeExceptionTest|ImportedFieldsTest|ResourceSaveTest|RegistroTabTest|TranslationKeys'`
  → tutti verdi.

### Task 4: il command

Realizza [R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3), [R7](overview.md#r7),
[R8](overview.md#r8) e [R10](overview.md#r10).

**File:**
- Crea: `app/Support/TrackTitleCode.php`, `app/Console/Commands/CleanTrackTitlesCommand.php`
- Test: `tests/Unit/TrackTitleCodeTest.php`,
  `tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php`

**Interfaccia:** usa `TrackRegistryCode`, `TrackPublisher::publish()`, `SignageCodeExceptions::CODES`.
Produce:

```php
final class TrackTitleCode
{
    /** Il titolo senza il codice in fondo, o null se non c'è, non è `$number` o il titolo resterebbe vuoto. */
    public static function strip(string $title, string $number): ?string;   // $number: settore, numero e variante, «602E»
    /** Il titolo finisce con un codice: fra parentesi, o senza parentesi ma con la lettera dell'area. */
    public static function endsWithCode(string $title): bool;
}
```

La regola è quella provata sulla copia di produzione. Le parentesi valgono solo in coppia; il
confronto con `$number` si fa su maiuscole e senza spazi né trattini, sulle ultime tre cifre più
l'eventuale lettera:

```php
'/^(?P<title>.*?)[\s\-–—]*(?P<open>\(?)\s*(?:Trail\s+)?(?P<code>(?<![A-Za-zÀ-ÿ])(?:Z[ \-]*[A-Z]{2}[ \-]*)?(?P<area>[A-Za-z]?)[ \-–]*(?<!\d)\d{3}[ \-–]*[A-Za-z]?)\s*(?P<close>\)?)\s*$/su'
```

- [ ] **Passo 1: test della regola** (`TrackTitleCodeTest`, senza database).

| Titolo | `$number` | `strip()` |
|---|---|---|
| `Sos Nibberos - Monte Rasu (G 602E)` | `602E` | `Sos Nibberos - Monte Rasu` |
| `Pedras Rujas  - Sa Pala (G 602 C)` | `602C` | `Pedras Rujas  - Sa Pala` |
| `Monte Novo (Trail E 303)` | `303` | `Monte Novo` |
| `Frontigheddu G-611B` | `611B` | `Frontigheddu` |
| `Monte Novo - (D-207)` | `207` | `Monte Novo` |
| `Nolau T-513` | `513C` | null, ma `endsWithCode()` vero |
| `Z-CA-D-122` | `122` | null, ma `endsWithCode()` vero |
| `Su Cantaru - b. 111-111A` | `111A` | null, `endsWithCode()` falso |
| `Genna Duio - Statale 389` | `389` | null, `endsWithCode()` falso |

- [ ] **Passo 2: test del command.** Tracce, codici e settori creati nel test; `Storage::fake('local')`.

```php
it('pulisce i titoli in ogni lingua e scrive il ref');
it('elenca i titoli che non può pulire e non li tocca');       // id, lingua, titolo, codice del registro
it('non tocca le tracce senza codice nel registro');           // titolo e ref invariati
it('non scrive nulla con --dry-run');                          // né database, né file, né job
it('rilanciato non cambia nulla e non ripubblica');
it('salva titoli e ref di prima in un file con data e ora');   // e se il file non si scrive, non modifica nulla
it('aggiunge al registro le eccezioni e pulisce anche i loro titoli');
// nid 2246 «Da Gutturu Abis a Scoveri (D 132)» → riga Z SU D 1 32 '0', assigned, origine `nome`,
// settore ZSUD1; titolo «Da Gutturu Abis a Scoveri», ref 'D-132'; l'anomalia resta
it('salta un\'eccezione il cui codice è già di un\'altra traccia, e lo dice');
it('continua se un nid dell\'elenco non esiste');
it('ripubblica tutte le tracce con un codice con --republish');
```

- [ ] **Passo 3:** `--filter='TrackTitleCodeTest|CleanTrackTitlesCommandTest'` → falliscono.
- [ ] **Passo 4: implementazione**, `Isolatable`, in quest'ordine:
  1. calcola le modifiche senza scrivere, contando le eccezioni come già nel registro; `--dry-run` le
     mostra e si ferma;
  2. senza modifiche lo dice ed esce;
  3. scrive sul disco `local` `track-titles/<AAAA-MM-GG_HHMMSS>.json`, con id, nid, titoli e `ref` di
     prima e i codici che aggiunge, e ne stampa il percorso. `storage/` non è tracciata: il file
     sopravvive ai deploy;
  4. in una sola transazione crea le righe delle eccezioni, poi scrive titoli e `ref`. Le righe si
     creano senza eventi, così l'observer non pubblica una per una. Il settore di riferimento si
     cerca per `full_code`, perché l'id cambia fra gli ambienti;
  5. pubblica **tutte** le tracce con un codice, non solo quelle modificate: anche le altre devono
     ricevere il campo di ricerca e il «Codice catastale» nuovi;
  6. stampa i conteggi e l'elenco dei titoli da controllare. Se la pubblicazione fallisce, esce con
     errore e indica `--republish`.
- [ ] **Passo 5:** stesso filtro → verdi.

### Task 5: prova sui dati veri e controlli finali

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-5-prova-sui-dati-veri-e-controlli-finali)

- [ ] **Passo 1: `--dry-run` sulla copia di produzione**
  (`docker exec -e DB_DATABASE=forestas_prod php-forestas php artisan forestas:clean-track-titles --dry-run`).
  Atteso: 924 titoli su 615 tracce, 558 `ref`, 8 codici aggiunti, 5 titoli in elenco (29, 30, 408,
  592 in inglese; 777 in italiano).
- [ ] **Passo 2: lancio vero sulla copia**, che poi si butta, con code e indice spenti
  (`QUEUE_CONNECTION=null`, `SCOUT_DRIVER=null`) e un `CACHE_PREFIX` suo. Prima si controlla che
  Laravel risponda `forestas_prod`. Poi:
  - secondo lancio: 0 modifiche. L'elenco sale da 5 a 8 voci, perché 348 e 753 (it, en) finiscono con
    il codice di un altro sentiero che fa parte del nome;
  - `trail-registry:normalize --dry-run`: ancora 8 anomalie «settore discordante», 0 codici non
    interpretabili;
  - ogni `ref` uguale alla forma breve del registro, 618 su 618.
- [ ] **Passo 3: database locale e indice locale.** Lancio vero, poi ricerca della traccia 4 (o di
  una con codice) nelle sei forme di [R9](overview.md#r9). In Nova: messaggio sulla traccia con nid
  2246 e sul suo codice, `ref` in sola lettura.
- [ ] **Passo 4:** `docker exec php-forestas composer check` in background → tutto verde.
- [ ] **Passo 5: documentazione**, nella chiusura: `docs/knowledge/catasto-sentieri.md` (il `ref`
  segue il registro, le 8 eccezioni, il command) e
  `docs/knowledge/dettaglio-della-traccia-dati-forestas.md` (`registry_code` viene dal registro).

### Dopo il merge: lancio su dev, UAT e produzione

Un ambiente per volta, ognuno con l'ok del dev, **subito dopo il deploy**: finché il command non
gira, alle 8 eccezioni manca il «Codice catastale».

1. `--dry-run`, e confronto dei numeri con quelli del task 5.
2. `php artisan forestas:clean-track-titles --isolated`, e copia del file con i valori di prima.
3. Code di Horizon smaltite, nessun job fallito.
4. «Aggiorna ora» su WordPress, poi controllo di una traccia comune, una delle 8 e una ricerca.
5. In produzione: elenco dei titoli da correggere a mano, per Forestas.
