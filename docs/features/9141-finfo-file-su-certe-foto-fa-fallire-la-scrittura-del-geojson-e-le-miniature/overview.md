> Ticket: oc:9141
> Stato: chiusa il 2026-12-16 · approvata il 2026-12-16

# finfo_file() su certe foto fa fallire la scrittura del GeoJSON e le miniature

## Cosa cambia

Il ticket riunisce due guasti emersi nello stesso import del 15/12/2026 in produzione, con cause
diverse:

1. **Miniature.** Le foto JPEG con un blocco Exif che libmagic non riesce a identificare
   ottengono le loro conversion invece di far fallire `PerformConversionsJob`. Il crash si
   corregge nel `wm-package`, per tutti gli shard
   ([overview del package](../../../wm-package/docs/features/9141-finfo-file-su-certe-foto-fa-fallire-la-scrittura-del-geojson-e-le-miniature/overview.md));
   forestas, che gira su PHP 8.4, aggiorna anche `spatie/image` alla versione che recupera l'Exif
   di quelle foto e ne conserva la rotazione.
2. **GeoJSON delle tracce.** Forestas non accoda più decine di `UpdateEcTrackAwsJob` per la
   stessa traccia: un solo job per traccia in attesa di partire, così nessuno esaurisce i 25
   tentativi aspettando il lock e il file su wmfe resta allineato al record.

Le due foto di produzione rimaste senza conversion vengono rigenerate dopo il deploy.

## Perché

- **Miniature.** La chiamata che fallisce è `finfo_file()` dentro `GdDriver::setExif()` di
  spatie/image 3.9.4, senza `@`: libmagic emette un warning (`name use count (50) exceeded`) che
  Laravel trasforma in `ErrorException`. Le foto non sono rotte. spatie/image 3.9.10 corregge
  esattamente questo caso (#337: `@finfo_file` e recupero dell'Exif quando finfo restituisce
  `false`), ma dalla 3.9.9 richiede PHP `^8.4`: gli shard su PHP più vecchi non possono
  aggiornare, e per questo il crash si corregge nel package.
- **GeoJSON.** In produzione i 143 fallimenti di `UpdateEcTrackAwsJob` sono tutti
  `MaxAttemptsExceededException` (25 tentativi su 25), non errori di `finfo`: la descrizione del
  ticket li aveva attribuiti alla stessa causa. Si concentrano sulle tracce con più sentieri
  correlati (239: 33, 217: 31, 642: 26, contro una media di 4,1): l'import di ogni vicino accoda,
  via `RefreshRelatedTrackCardsJob`, un `UpdateEcTrackAwsJob` per ognuna delle tracce che lo
  mostrano fra i correlati. Decine di job della stessa traccia si contendono il lock
  `WithoutOverlapping`, che ogni 10 secondi rimette in coda chi lo trova occupato consumando un
  tentativo. Scrivono tutti lo stesso file: conta solo l'ultimo.
- Il dev ha deciso che, per ora, la deduplicazione del GeoJSON vive solo in forestas.

## Punto di partenza

- `composer.lock` di forestas: `spatie/image` 3.9.4, arrivato come dipendenza di
  `spatie/laravel-medialibrary` 11.21.0 (`wm-package/composer.json`: `^11.12`, che accetta
  `spatie/image` `^3.3.2`). Nessuno dei due `composer.json` dichiara `spatie/image`. Il container
  e la CI di forestas sono su PHP 8.4.
- `wm-package/src/Jobs/Track/UpdateEcTrackAwsJob.php`: coda `aws`, `tries = 25`,
  `maxExceptions = 3`, `backoff = 30`, `WithoutOverlapping` per traccia con `releaseAfter(10)` ed
  `expireAfter(timeout + 60)`. Non è unico.
- `app/Jobs/RefreshRelatedTrackCardsJob.php`: unico per traccia finché non parte, ma per ogni
  traccia che mostra quella aggiornata fra i correlati accoda `UpdateEcTrackAwsJob::dispatch()`
  del package.
- `app/Jobs/Import/ImportSardegnaSentieriTrackMediaJob.php`: accoda `UpdateEcTrackAwsJob` del
  package due volte per traccia (dopo le foto e dopo allegati e video), una terza in `failed()`,
  poi chiama `RelatedTrackCards::refresh()`.
- Produzione: media 300866 (`EcPoi` 211, Nikon D200) e 304753 (`EcTrack` 606, Xiaomi MI 9) senza
  nessuna delle 12 conversion; i loro `PerformConversionsJob` sono in `failed_jobs`.

## Requisiti

- <a id="r1"></a>**R1** — In forestas una foto JPEG il cui Exif fa fallire libmagic ottiene tutte
  le conversion, e la rotazione indicata dall'Exif resta applicata.
  - Verifica: a mano — Claude, 2026-12-16: `Image::load()` sulla foto di prova restituisce Orientation 6 nel container (PHP 8.4.27, come i server) e su `php:8.4-cli` (8.4.28); il test automatico è stato tolto, vedi [notes.md](notes.md#test-della-rotazione-tolto)
  - Verifica: [ExifFileinfoPhotoTest.php](../../../tests/Feature/Media/ExifFileinfoPhotoTest.php) › `generates every conversion of a photo that breaks libmagic`
- <a id="r2"></a>**R2** — Il `composer.json` di forestas richiede `spatie/image` `^3.9.10`, così
  un aggiornamento futuro delle dipendenze non può riportare una versione che perde l'Exif di
  quelle foto, e dichiara `"php": "^8.4"`, la versione che quella libreria richiede e che
  container, CI e server di dev, UAT e produzione già usano.
  - Verifica: [composer.json](../../../composer.json) › `"spatie/image": "^3.9.10"`
  - Verifica: a mano — Claude, 2026-12-16: `php -v` via SSH su dev, UAT e produzione dà PHP 8.4.27; container e CI di forestas sono su PHP 8.4
- <a id="r3"></a>**R3** — Per ogni traccia, i dispatch di forestas (refresh dei correlati e import
  dei media) lasciano in coda al più un `UpdateEcTrackAwsJob` non ancora partito: i dispatch
  successivi per la stessa traccia, finché quello non parte, non ne aggiungono altri.
  - Verifica: [UniqueUpdateEcTrackAwsJobTest.php](../../../tests/Feature/EcTrack/UniqueUpdateEcTrackAwsJobTest.php) › `keeps one pending job per track`
- <a id="r4"></a>**R4** — Un dispatch che arriva mentre la scrittura di quella traccia è in corso
  accoda una nuova scrittura: il file finale riflette sempre l'ultima modifica.
  - Verifica: [UniqueUpdateEcTrackAwsJobTest.php](../../../tests/Feature/EcTrack/UniqueUpdateEcTrackAwsJobTest.php) › `accepts a new dispatch once the pending job starts`
- <a id="r5"></a>**R5** — Un job unico che si perde (worker ucciso, coda svuotata) non blocca per
  sempre i dispatch successivi della stessa traccia: il lock di unicità scade dopo 600 secondi,
  più della vita massima di un job in attesa del lock (25 rilasci da 10 s, 3 backoff da 30 s, un
  timeout da 120 s: circa 460 s).
  - Verifica: [UniqueUpdateEcTrackAwsJobTest.php](../../../tests/Feature/EcTrack/UniqueUpdateEcTrackAwsJobTest.php) › `lets the uniqueness lock expire`
  - Verifica: [UniqueUpdateEcTrackAwsJobTest.php](../../../tests/Feature/EcTrack/UniqueUpdateEcTrackAwsJobTest.php) › `frees the track when the pending job fails before starting`
- <a id="r6"></a>**R6** — La deduplicazione del GeoJSON vive solo in forestas: nel `wm-package`
  `UpdateEcTrackAwsJob` resta com'è.
  - Verifica: a mano — Claude, 2026-12-16: nel package il diff del ticket non tocca `src/Jobs/` (`git diff 34f9d381 -- src/Jobs` vuoto)
- <a id="r7"></a>**R7** — Dopo il deploy, le foto 300866 e 304753 di produzione hanno tutte e 12
  le conversion, e gli URL delle miniature che i file di `EcTrack` 606 e `EcPoi` 211 su wmfe già
  contengono rispondono invece di dare 404.
  - Non fatto: [si fa dopo il deploy in produzione](notes.md#2026-12-16--foto-di-produzione-rigenerate-dopo-il-deploy)
- <a id="r8"></a>**R8** — Un'emulazione in locale del picco di dispatch di un import, sulla traccia
  con più correlati (i dispatch di fine `ImportSardegnaSentieriTrackMediaJob` per ognuna delle
  tracce che la mostrano fra i correlati, più un `RegenerateTaxonomyWhereOutputsJob` dell'app),
  accoda con la correzione meno `UpdateEcTrackAwsJob` per la traccia bersaglio, e ciascuno consuma
  meno tentativi, che su `develop`; nessuno arriva a `MaxAttemptsExceededException`.
  - Verifica: a mano — Claude, 2026-12-16: emulazione in locale sulla traccia 234, da 35 job con fino a 10 tentativi a 2 job con un tentativo, nessun fallimento ([notes](notes.md#task-4-misura-con-la-correzione))
- <a id="r9"></a>**R9** — In `app/` nessun codice accoda direttamente l'`UpdateEcTrackAwsJob` del
  package: passa sempre dalla sottoclasse unica.
  - Verifica: [UpdateEcTrackAwsJobArchTest.php](../../../tests/Unit/UpdateEcTrackAwsJobArchTest.php) › `app/ accoda il job AWS solo tramite la sottoclasse unica (oc:9141)`
- <a id="r10"></a>**R10** — La sottoclasse usa per `WithoutOverlapping` la stessa chiave del job
  del package, così le sue scritture restano serializzate con quelle delle catene del package.
  - Verifica: [UniqueUpdateEcTrackAwsJobTest.php](../../../tests/Feature/EcTrack/UniqueUpdateEcTrackAwsJobTest.php) › `shares the overlap lock key with the package job`

## Rischi

- **Superati.** Il lock su redis evita il `25P02` ([R3](#r3)). L'aggiornamento di `spatie/image`
  ha passato la suite dei media e quella dell'import. La misura di [R8](#r8) ha mostrato che il
  refresh dei correlati era la causa: i job che accoda il package sono passati tutti al primo
  tentativo.
- **Aperti, nella pagina di conoscenza**
  [9141-finfo-file-su-certe-foto-fa-fallire-la-scrittura-del-geojson-e-le-miniature.md](../../knowledge/9141-finfo-file-su-certe-foto-fa-fallire-la-scrittura-del-geojson-e-le-miniature.md): il nome della classe da non rinominare, il revert a coda vuota, le
  fonti del package che restano senza deduplicazione, la coda ferma oltre i 600 s.
- **Ordine dei merge**: resta nel Task 5 del piano: il package si mergia prima, poi forestas
  committa il puntatore e il `composer.lock` rigenerato nella stessa PR.

## Out of scope

- La deduplicazione di `UpdateEcTrackAwsJob` nel package, per tutti gli shard.
- L'aggiornamento di `spatie/image` sugli altri shard.
- I 12 fallimenti di catene per timeout verso `dem.maphub.it` dello stesso import.
- Le 12 conversion fallite nel DB locale di sviluppo.

## Moduli toccati

In forestas:

- `composer.json`, `composer.lock`
- `app/Jobs/UniqueUpdateEcTrackAwsJob.php`
- `app/Jobs/RefreshRelatedTrackCardsJob.php`
- `app/Jobs/Import/ImportSardegnaSentieriTrackMediaJob.php`
- `tests/TestCase.php`
- `tests/Feature/EcTrack/UniqueUpdateEcTrackAwsJobTest.php`,
  `tests/Feature/EcTrack/RelatedTrackCardsRefreshTest.php`
- `tests/Feature/Import/AttachmentsImportTest.php`
- `tests/Feature/Media/ExifFileinfoPhotoTest.php`, `tests/Fixtures/exif-fileinfo-limit.jpg`
- `tests/Unit/UpdateEcTrackAwsJobArchTest.php`
- `docs/knowledge/9141-finfo-file-su-certe-foto-fa-fallire-la-scrittura-del-geojson-e-le-miniature.md`
- `CLAUDE.md` — riga nella tabella «Conoscenza»
- `docs/features/9141-finfo-file-su-certe-foto-fa-fallire-la-scrittura-del-geojson-e-le-miniature/`
- `wm-package` — puntatore del submodule (Task 5, dopo il merge del package)

Nel `wm-package`: vedi la sua overview.
