> Ticket: oc:9141
> Overview approvata il 2026-12-16 · impronta `e2820b87243b3043f3a3fd42810598ab5d89b109`

# Notes — finfo_file() su certe foto fa fallire la scrittura del GeoJSON e le miniature

## Modifiche ai requisiti

### 2026-12-16 — [R8](overview.md#r8) misura tentativi e job, non i fallimenti
- **Requisito:** [R8](overview.md#r8)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** l'emulazione in locale su `develop` non produce nessun `MaxAttemptsExceededException`
  (vedi [Task 0](#task-0-misura-di-partenza-dellemulazione-prima-di-toccare-il-codice)), ma
  riproduce la contesa sul lock: i job della traccia bersaglio consumano fino a 10 tentativi.
- **Scartato:** caricare l'emulazione finché `develop` non fallisce — si sarebbe tarato il carico
  per ottenere il fallimento; togliere [R8](overview.md#r8) — sarebbero rimasti solo test con `Bus::fake`.
- **Testo nuovo:**
  > Un'emulazione in locale del picco di dispatch di un import, sulla traccia con più correlati
  > (i dispatch di fine `ImportSardegnaSentieriTrackMediaJob` per ognuna delle tracce che la
  > mostrano fra i correlati, più un `RegenerateTaxonomyWhereOutputsJob` dell'app), accoda con la
  > correzione meno `UpdateEcTrackAwsJob` per la traccia bersaglio, e ciascuno consuma meno
  > tentativi, che su `develop`; nessuno arriva a `MaxAttemptsExceededException`.

### 2026-12-16 — Foto di produzione rigenerate dopo il deploy
- **Requisito:** [R7](overview.md#r7)
- **Effetto:** non fatto
- **Decide:** dev
- **Perché:** le due foto si rigenerano in produzione, con il codice nuovo già in linea: è il Task 6
  del piano, dopo il deploy e con il via del dev. Fino ad allora il ticket non va chiuso come `done`.

## Divergenze dal piano, task per task

### Task 0: misura di partenza dell'emulazione (prima di toccare il codice)

Lanciata il 16/12 alle 12:48:57 UTC su `develop` (forestas `a1cb610`, package `34f9d381`),
Horizon con 29 worker, bersaglio la traccia locale 234 (33 correlati). La coda `aws` ha toccato 465
job e si è svuotata in circa 5 minuti. **Nessun** fallimento in `failed_jobs`: lo Step 3 si è
fermato e il dev ha cambiato la misura di [R8](overview.md#r8). Misura presa dai job completati di
Horizon (`getCompleted()`, tutte le pagine, `reserved_at` dopo il lancio):

| | Job | Tentativi mediana | Tentativi max |
|---|---|---|---|
| Tutti gli `UpdateEcTrackAwsJob` | 1648 | 1 | 10 |
| Traccia 234 | 35 | 6 | 10 |

Durata di una scrittura in locale su MinIO: da 0,35 a 4,7 s, mediana 1,3 s. Il Task 4 ripete la
stessa misura.

### Task 1: `spatie/image` 3.9.10+ e PHP 8.4

- **Orientation 6, non 2.** Il piano diceva `toBe(2)` leggendo `orientation=upper-right` dalla
  descrizione di libmagic, che è proprio la parte che si rompe. Il valore Exif vero della foto di
  prova, letto con `exif_read_data` e da spatie/image 3.9.11, è `6`: il test usa quello.
- **Dipendenze di spatie/image aggiornate insieme**: spatie/image-optimizer 1.8.1 → 1.10.1,
  spatie/temporary-directory 2.3.1 → 2.4.1, symfony/polyfill-php80 1.33.0 → 1.43.0,
  symfony/process 7.4.5 → 7.4.27.
- **Il lock ha registrato `wm/wm-package` come `dev-feature/oc-9141-…`**, perché il submodule è sul
  branch del ticket. Si rigenera al Task 5, con il package su `develop`, prima del commit del
  puntatore.

### Task 2: `UniqueUpdateEcTrackAwsJob`

- **Niente `lockKey()`.** Il piano lo esponeva per il test di [R10](overview.md#r10), che invece
  legge la chiave da `middleware()[0]->key`: il metodo restava inutilizzato ed è stato tolto.
- **Docblock sui 600 s**: dice che il conto di circa 460 s non comprende l'attesa in coda, e che
  con una coda `aws` ferma per più di 600 s i job in attesa per una traccia possono tornare a
  essere due (rilievo del revisore: `UniqueLock::release()` usa `forceRelease`).

### Task 3: i dispatch di `app/` passano dalla sottoclasse

- **Il test di architettura sta in `tests/Unit/`, non in `tests/Arch/`**: `phpunit.xml` esegue solo
  le suite `Unit` e `Feature`, e un test in `tests/Arch` non girerebbe mai in CI.

### Task 4: misura con la correzione

Lanciata il 16/12 alle 13:37:01 UTC sul branch del ticket (working tree con i Task 1–3, Horizon
riavviato con `horizon:terminate` nel container `horizon-forestas`, 29 worker), stesso bersaglio e
stessi dispatch del Task 0 ma con `App\Jobs\UniqueUpdateEcTrackAwsJob`. La coda `aws` ha toccato
462 job e si è svuotata in circa 6 minuti. Stessa misura del Task 0:

| | Job prima | Job dopo | Tentativi max prima | Tentativi max dopo |
|---|---|---|---|---|
| Tutti gli `UpdateEcTrackAwsJob` | 1648 | 690 | 10 | 1 |
| Traccia 234 | 35 | 2 | 10 | 1 |

Dei 690, 600 sono ancora `UpdateEcTrackAwsJob` del package: li accoda `RegenerateTaxonomyWhereOutputsJob`,
che resta fuori dalla deduplicazione (Rischi dell'overview), ma nessuno ha più dovuto riprovare.
Zero righe nuove in `failed_jobs`. `forestas/tracks/234.json` su MinIO ha `lastModified`
13:39:36 UTC, dopo l'ultimo dispatch: [R8](overview.md#r8) è soddisfatto.

### Review finale

- **`--force` su `media-library:regenerate`** (Task 6 e pagina sui media del package): il comando
  usa `ConfirmableTrait` e in produzione, senza terminale, si annulla da solo.
- **Il Task 5 rigenera `composer.lock`** con `composer update wm/wm-package` dopo il checkout di
  `develop` nel submodule, e il lock entra nel commit del puntatore: oggi registra il package come
  `dev-feature/oc-9141-…`.

### Review formale (wm-review-ticket)

- **Il test della seconda scrittura prova la seconda scrittura.** Il Task 3 portava
  `assertDispatchedTimes` da 2 a 1, perché sotto `Bus::fake` il lock di unicità scarta il secondo
  dispatch. Così però il test non provava più che allegati e video entrano nel file: in
  `AttachmentsImportTest` una sottoclasse anonima del service libera il lock fra foto e file
  pesanti, come fa il worker quando il primo job parte, e il test torna ad aspettarsi 2 dispatch.
- **`failed()` nella sottoclasse libera il lock.** `CallQueuedHandler::failed()` di Laravel non lo
  fa per gli `UntilProcessing`: un job rimandato indietro da `WithoutOverlapping` fino a esaurire
  i tentativi avrebbe tenuto la traccia bloccata fino a 600 s. Test
  `frees the track when the pending job fails before starting`.
- **La foto di prova è copiata anche in `tests/Fixtures/`**, così il test di forestas non dipende
  da un file del package; il numero di conversion viene da `getThumbnailSizes()` e non è scritto
  a mano.

### Test della rotazione tolto

Il test `recovers the exif orientation of a photo that breaks libmagic` passava nel container e su
un `php:8.4-cli` ufficiale (8.4.28, la versione della CI), ma sul runner di GitHub `exif()`
restituiva vuoto: libmagic emette lo stesso warning (il test non veniva saltato), `spatie/image` è
3.9.11 e il driver GD anche lì, e aggiungere l'estensione `exif` al workflow non è servito. Il
motivo non è stato chiarito. Il dev ha deciso di togliere il test e lasciare la rotazione verificata
a mano; resta in CI il test delle miniature sulla stessa foto. Restano anche la precondizione su
libmagic in `ExifFileinfoPhotoTest` e `extensions: exif` in `run-tests.yml`, che allineano la CI ai
server.

## Bug trovati

## Decisioni

## Follow-up
