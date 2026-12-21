> Ticket: oc:9141
> Stato: seguito, con 9 divergenze annotate in notes.md

# Miniature e GeoJSON delle tracce — piano di implementazione (forestas)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** forestas genera le miniature delle foto con Exif «difficile» conservandone la rotazione, e non accoda più decine di `UpdateEcTrackAwsJob` per la stessa traccia.

**Architecture:** `spatie/image` passa a `^3.9.10` (PHP `^8.4`). Una sottoclasse `App\Jobs\UniqueUpdateEcTrackAwsJob` del job del package diventa `ShouldBeUniqueUntilProcessing` per traccia, con lock su Redis e `uniqueFor` 600 s; tutti i dispatch di `app/` passano da lei. La correzione del crash per tutti gli shard sta nel package ([piano del package](../../../wm-package/docs/features/9141-finfo-file-su-certe-foto-fa-fallire-la-scrittura-del-geojson-e-le-miniature/plan.md)), che si mergia prima.

**Tech Stack:** Laravel 12, PHP 8.4, Horizon, spatie/laravel-medialibrary 11.21.0, Pest 3 con `pest-plugin-arch`.

**Spec:** [overview.md](overview.md)

## Global Constraints

- `composer.json`: `"spatie/image": "^3.9.10"`, `"php": "^8.4"` ([R2](overview.md#r2)).
- `uniqueFor` = 600 s; `uniqueVia()` = `Cache::store('redis')` ([R5](overview.md#r5)).
- La chiave di `WithoutOverlapping` resta quella del padre, `upload-ectrack-to-aws-<id>` ([R10](overview.md#r10)).
- Il `wm-package` non si tocca in questo piano, a parte il puntatore ([R6](overview.md#r6)).
- Nome della sottoclasse definitivo: finisce nei payload in coda.
- Identificatori in inglese, commenti in italiano.
- **Nessun commit, `git add` o push durante l'esecuzione.**
- **Test**: prima di lanciarli verificare l'isolamento come da `.claude/rules/test.md` (`.env.testing` → `forestas_testing`, DB esistente). Se non verificabile, non lanciarli e chiedere.

## Review Focus

1. Due dispatch consecutivi per la stessa traccia sotto `Bus::fake` diventano uno: i test esistenti che contano due dispatch (`AttachmentsImportTest.php:321`) cambiano significato — Task 3 li aggiorna dicendo perché.
2. Il `Bus::fake` di `tests/TestCase.php` confronta la classe esatta: senza la sottoclasse nell'elenco, i suoi job girerebbero davvero sulla coda `sync` — Task 2.
3. Tracce diverse non si deduplicano fra loro — test `keeps one pending job per track` (Task 2).
4. Una traccia il cui job è partito accetta un nuovo dispatch ([R4](overview.md#r4)) — test `accepts a new dispatch once the pending job starts` (Task 2).
5. `failed()` di `ImportSardegnaSentieriTrackMediaJob` accoda la sottoclasse — coperto dal test di architettura (Task 3).

---

### Task 0: misura di partenza dell'emulazione (prima di toccare il codice)

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-0-misura-di-partenza-dellemulazione-prima-di-toccare-il-codice)

Prima metà di [R8](overview.md#r8). Si esegue sul branch appena creato, **prima** di ogni modifica, con Horizon locale attivo.

- [ ] **Step 1: Annotare lo stato di partenza**

```bash
docker exec php-forestas php artisan tinker --execute='echo DB::table("failed_jobs")->where("exception","like","%UpdateEcTrackAwsJob has been attempted too many times%")->count();'
```
Atteso: `0` (già verificato il 16/12).

- [ ] **Step 2: Lanciare il picco di dispatch**

Traccia bersaglio: quella con più correlati (in locale la 234, 33 correlati). Per ogni traccia `N` fra i correlati del bersaglio (`ec_track_related_tracks` con `ec_track_id` = bersaglio), accodare quello che accoda la fine di `ImportSardegnaSentieriTrackMediaJob`: due `Wm\WmPackage\Jobs\Track\UpdateEcTrackAwsJob::dispatch($n)` e `App\Support\RelatedTrackCards::refresh($n->id)`; poi un `RegenerateTaxonomyWhereOutputsJob::dispatch(<app della traccia>)`. Da tinker in `php-forestas`, in un solo comando.

Effetti: riscrive in locale i JSON delle tracce su MinIO e reindicizza le tracce dell'app su Elasticsearch locale, con gli stessi dati. Non tocca i dati importati.

- [ ] **Step 3: Attendere la coda vuota e contare**

Attendere che la coda `aws` sia vuota (`horizon` dashboard o `Queue::size('aws')` = 0), poi rifare la query dello Step 1 limitata ai fallimenti con `failed_at` successivo al lancio, e contarli per traccia (come la query usata in produzione il 16/12).
Atteso: almeno un `MaxAttemptsExceededException` sul bersaglio. **Se è zero, fermarsi e dirlo al dev**: l'emulazione non riproduce il guasto e [R8](overview.md#r8) va ridiscusso.

- [ ] **Step 4: Annotare il risultato in `notes.md`** (numeri, bersaglio, data). Le righe di `failed_jobs` prodotte restano: servono al confronto e sono solo locali.

### Task 1: `spatie/image` 3.9.10+ e PHP 8.4

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-1-spatieimage-3910-e-php-84)

Realizza [R1](overview.md#r1), [R2](overview.md#r2).

**Files:**
- Modify: `composer.json`, `composer.lock`
- Test: `tests/Feature/Media/ExifFileinfoPhotoTest.php`

**Interfaces:**
- Consumes: la foto di prova del package, `base_path('wm-package/tests/fixtures/exif-fileinfo-limit.jpg')` (Task 1 del piano del package).

- [ ] **Step 1: Scrivere il test (fallisce su 3.9.4)**

`recovers the exif orientation of a photo that breaks libmagic` → `expect(Spatie\Image\Image::load($fixture)->exif()['Orientation'] ?? null)->toBe(2)` (`upper-right`).
`generates every conversion of a photo that breaks libmagic` → `App\Models\EcTrack` da factory, `addMedia($fixture)->preservingOriginal()->toMediaCollection('default')`, `expect(array_filter($media->fresh()->generated_conversions))->toHaveCount(12)`.

- [ ] **Step 2: Vederlo fallire**

Run: `docker exec php-forestas vendor/bin/pest tests/Feature/Media/ExifFileinfoPhotoTest.php`
Atteso: FAIL con `ErrorException: finfo_file(): Failed identify data` (il secondo test può già passare se il package del Task 1 è nel puntatore: il primo no).

- [ ] **Step 3: Aggiornare le dipendenze**

In `composer.json`: `"php": "^8.4"`, aggiungere `"spatie/image": "^3.9.10"`. Poi:
```bash
docker exec php-forestas composer update spatie/image --with-dependencies
```
Atteso: `spatie/image` 3.9.11 nel lock, nessun altro pacchetto diretto cambiato oltre alle sue dipendenze.

- [ ] **Step 4: Vederlo passare, poi la suite dei media e dell'import**

Run: `docker exec php-forestas vendor/bin/pest tests/Feature/Media tests/Feature/Import`
Atteso: verde.

- [ ] **Step 5: Commit (istruzione per il dev)**

```bash
git add composer.json composer.lock tests/Feature/Media/ExifFileinfoPhotoTest.php
git commit -m "fix(oc:9141): spatie/image 3.9.11, le foto con Exif che manda in errore libmagic hanno le miniature"
```

### Task 2: `UniqueUpdateEcTrackAwsJob`

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2-uniqueupdateectrackawsjob)
> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#review-formale-wm-review-ticket)
> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#test-della-rotazione-tolto)

Realizza [R3](overview.md#r3), [R4](overview.md#r4), [R5](overview.md#r5), [R10](overview.md#r10).

**Files:**
- Create: `app/Jobs/UniqueUpdateEcTrackAwsJob.php`
- Modify: `tests/TestCase.php` (elenco del `Bus::fake`, riga 30)
- Test: `tests/Feature/EcTrack/UniqueUpdateEcTrackAwsJobTest.php`

**Interfaces:**
- Produces: `App\Jobs\UniqueUpdateEcTrackAwsJob extends Wm\WmPackage\Jobs\Track\UpdateEcTrackAwsJob implements ShouldBeUniqueUntilProcessing`
  - `public int $uniqueFor = 600;`
  - `public function uniqueId(): string` → `'unique-update-ectrack-aws-'.$this->ecTrack->id`
  - `public function uniqueVia(): Repository` → `Cache::store('redis')`
  - `public function lockKey(): string` → `$this->getLockKey()` (esposto per il test di [R10](overview.md#r10))
  - costruttore, coda e middleware ereditati.

- [ ] **Step 1: Scrivere i test (falliscono)**

`uses(RefreshDatabase::class)`; `Bus::fake([UniqueUpdateEcTrackAwsJob::class])`; tracce da factory come `cardTrack()` di `RelatedTrackCardsRefreshTest`.
- `keeps one pending job per track` → tre `UniqueUpdateEcTrackAwsJob::dispatch($a)` e uno per `$b`; `Bus::assertDispatchedTimes(UniqueUpdateEcTrackAwsJob::class, 2)`.
- `accepts a new dispatch once the pending job starts` → dispatch di `$a`; rilascio del lock come fa il worker all'avvio (`(new UniqueLock(Cache::store('redis')))->release(new UniqueUpdateEcTrackAwsJob($a))`); nuovo dispatch; `assertDispatchedTimes(..., 2)`.
- `lets the uniqueness lock expire` → `expect((new UniqueUpdateEcTrackAwsJob($a))->uniqueFor)->toBe(600)`.
- `shares the overlap lock key with the package job` → la chiave del middleware `WithoutOverlapping` della sottoclasse è uguale a quella del padre per la stessa traccia: confrontare `middleware()[0]->key` (proprietà pubblica di `WithoutOverlapping`) delle due istanze, e con `'upload-ectrack-to-aws-'.$a->id`.

- [ ] **Step 2: Vederli fallire**

Run: `docker exec php-forestas vendor/bin/pest tests/Feature/EcTrack/UniqueUpdateEcTrackAwsJobTest.php`
Atteso: FAIL, classe inesistente.

- [ ] **Step 3: Implementare la classe e aggiungerla al `Bus::fake` di `tests/TestCase.php`**

Docblock in italiano: perché (oc:9141, 143 `MaxAttemptsExceededException` in produzione il 15/12 sulle tracce con più correlati), perché `UntilProcessing` (una modifica a scrittura avviata deve produrre una nuova scrittura), perché Redis (trappola `25P02`, oc:8564), perché 600 s (circa 460 s di vita massima in attesa del lock), che il nome non si rinomina (payload in coda).

- [ ] **Step 4: Vederli passare**

Run: come allo Step 2. Atteso: 4 PASS.

- [ ] **Step 5: Commit (istruzione per il dev)**

```bash
git add app/Jobs/UniqueUpdateEcTrackAwsJob.php tests/TestCase.php tests/Feature/EcTrack/UniqueUpdateEcTrackAwsJobTest.php
git commit -m "fix(oc:9141): un solo UpdateEcTrackAwsJob in attesa per traccia dai dispatch di forestas"
```

### Task 3: i dispatch di `app/` passano dalla sottoclasse

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-3-i-dispatch-di-app-passano-dalla-sottoclasse)

Realizza [R3](overview.md#r3) e [R9](overview.md#r9).

**Files:**
- Modify: `app/Jobs/RefreshRelatedTrackCardsJob.php` (riga 61 e `use`, docblock riga 22)
- Modify: `app/Jobs/Import/ImportSardegnaSentieriTrackMediaJob.php` (righe 81, 89, 111 e `use`)
- Modify: `tests/Feature/EcTrack/RelatedTrackCardsRefreshTest.php`, `tests/Feature/Import/AttachmentsImportTest.php` — fake e asserzioni sulla sottoclasse
- Test: `tests/Arch/UpdateEcTrackAwsJobTest.php`

**Interfaces:**
- Consumes: `App\Jobs\UniqueUpdateEcTrackAwsJob` (Task 2).

- [ ] **Step 1: Scrivere il test di architettura (fallisce)**

```php
arch('app/ accoda il job AWS solo tramite la sottoclasse unica (oc:9141)')
    ->expect('App')
    ->not->toUse(Wm\WmPackage\Jobs\Track\UpdateEcTrackAwsJob::class)
    ->ignoring(App\Jobs\UniqueUpdateEcTrackAwsJob::class);
```
Run: `docker exec php-forestas vendor/bin/pest tests/Arch/UpdateEcTrackAwsJobTest.php` — atteso FAIL sui due file.

- [ ] **Step 2: Sostituire i dispatch** con `UniqueUpdateEcTrackAwsJob::dispatch($track)` nei due job.

- [ ] **Step 3: Aggiornare i test esistenti**

In `RelatedTrackCardsRefreshTest` e `AttachmentsImportTest`: `Bus::fake([...])` e `assertDispatched*` sulla sottoclasse. `AttachmentsImportTest.php:321` (`assertDispatchedTimes(..., 2)`) diventa `1`, con un commento: sotto `Bus::fake` il primo job non parte mai, quindi il secondo dispatch della stessa traccia viene scartato; in coda reale il secondo entra se il primo è già partito, altrimenti il primo legge da sé allegati e video ([R4](overview.md#r4)). `ForestasPropertiesInTrackVersionsTest` chiama `handle()` della classe base e resta com'è.

- [ ] **Step 4: Lanciare i test toccati e l'arch**

Run: `docker exec php-forestas vendor/bin/pest tests/Arch tests/Feature/EcTrack tests/Feature/Import`
Atteso: verde.

- [ ] **Step 5: PHPStan**

Run: `docker exec php-forestas vendor/bin/phpstan analyse` — atteso: nessun errore nuovo.

- [ ] **Step 6: Commit (istruzione per il dev)**

```bash
git add app/Jobs/RefreshRelatedTrackCardsJob.php app/Jobs/Import/ImportSardegnaSentieriTrackMediaJob.php tests/Arch/UpdateEcTrackAwsJobTest.php tests/Feature/EcTrack/RelatedTrackCardsRefreshTest.php tests/Feature/Import/AttachmentsImportTest.php
git commit -m "fix(oc:9141): refresh dei correlati e import dei media accodano il job AWS unico per traccia"
```

### Task 4: misura con la correzione

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-4-misura-con-la-correzione)

Seconda metà di [R8](overview.md#r8).

- [ ] **Step 1: Ricaricare Horizon**: `docker exec php-forestas php artisan horizon:terminate` (i worker girano con le classi caricate prima delle modifiche); attendere che il supervisor lo riavvii.
- [ ] **Step 2: Ripetere il Task 0, Step 2–3**, usando per i due dispatch per traccia `App\Jobs\UniqueUpdateEcTrackAwsJob` (è ciò che l'import accoda ora) e lasciando `RegenerateTaxonomyWhereOutputsJob` com'è.
Atteso: zero `MaxAttemptsExceededException` nuovi; il file del bersaglio su MinIO ha `last_modified` successivo all'ultimo dispatch.
- [ ] **Step 3: Annotare in `notes.md`** i due numeri a confronto. Se non è zero, fermarsi e portare il dato al dev: è il segnale per la deduplicazione nel package (Rischi dell'overview).

### Task 5: puntatore del package

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#review-finale)

- [ ] **Step 1**: dopo il merge della PR del package in `develop`, `cd wm-package && git checkout develop && git pull --ff-only`.
- [ ] **Step 2**: `docker exec php-forestas composer update wm/wm-package --no-scripts`, poi `grep -A1 '"name": "wm/wm-package"' composer.lock`: la versione non deve più essere `dev-feature/oc-9141-…`.
- [ ] **Step 3**: `docker exec php-forestas vendor/bin/pest tests/Feature/Media` — verde.
- [ ] **Step 4: Commit separato (istruzione per il dev)**

```bash
git add wm-package composer.lock
git commit -m "chore(oc:9141): puntatore di wm-package con le conversion tolleranti al warning di finfo"
```

### Task 6: dopo il deploy in produzione (con il via del dev)

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#review-finale)

Realizza [R7](overview.md#r7).

- [ ] **Step 1**: `ssh prod.forestas 'docker exec php-forestas php artisan media-library:regenerate --ids=300866,304753 --force'`.
- [ ] **Step 2**: a coda vuota, verificare in sola lettura che `generated_conversions` dei due media abbia 12 voci `true`, e che gli URL delle miniature nei file di `EcTrack` 606 e `EcPoi` 211 su wmfe rispondano 200 (`curl -sI`).
- [ ] **Step 3**: annotare l'esito in `notes.md` (riga `Verifica` di [R7](overview.md#r7) alla chiusura).
