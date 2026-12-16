# Scrittura del GeoJSON delle tracce e miniature delle foto con Exif difettoso

## Come funziona oggi

### Un solo `UpdateEcTrackAwsJob` in attesa per traccia

Ogni dispatch di forestas che riscrive il file di una traccia su wmfe passa da
`App\Jobs\UniqueUpdateEcTrackAwsJob`: `RefreshRelatedTrackCardsJob` e i tre dispatch di
`ImportSardegnaSentieriTrackMediaJob` (dopo le foto, dopo allegati e video, in `failed()`). Un test
di architettura, `tests/Unit/UpdateEcTrackAwsJobArchTest.php`, fallisce se qualcosa in `app/` usa
di nuovo la classe del package. Le scelte sul lock (unico finché il job non parte, redis, 600 s,
stessa chiave di `WithoutOverlapping` del padre, liberato anche quando il job fallisce) e il loro
perché sono nel docblock della classe.

Restano senza deduplicazione i job accodati dal package, fra gli altri `RegenerateTaxonomyWhereOutputsJob`
(uno per ogni traccia dell'app), `TaxonomyTermableObserver`, l'azione Nova `UpdateTracksOnAws` ed
`EcTrackController`. Nella misura in locale del 16/12/2026 i 600 job accodati dal package sono
passati tutti al primo tentativo.

### Tornare indietro

Il nome `UniqueUpdateEcTrackAwsJob` è serializzato nei payload della coda `aws`: un revert si fa a
coda vuota. Se non si può aspettare, dopo il deploy del revert le tracce i cui job sono andati persi
si riaccodano a mano con `UpdateEcTrackAwsJob::dispatch($track)` da tinker.

### Miniature delle foto con Exif difettoso

Forestas richiede `spatie/image` `^3.9.10`, e quindi `"php": "^8.4"`: dalla 3.9.9 la libreria
richiede PHP 8.4, e il vincolo su PHP si toglie solo togliendo anche quello su `spatie/image`. Cosa
fanno quelle foto, la correzione del package per gli shard che non possono aggiornare e come
rigenerare le foto già colpite: `wm-package/docs/knowledge/media-e-avatar.md`, sezione «Foto che
non generano le miniature (finfo)».

## Perché così

- **Deduplicazione nello shard, non nel package** (oc:9141): decisione del dev. In forestas la
  quantità di job nasce dal refresh delle card dei correlati, che è codice dello shard; il package
  resta com'è per gli altri shard.
- **`spatie/image` aggiornato in forestas oltre alla correzione del package** (oc:9141): la sola
  correzione del package genera le miniature senza leggere l'Exif, cioè senza rotazione.

## Come ci siamo arrivati

- **Un `UpdateEcTrackAwsJob` per ogni traccia che mostra quella aggiornata fra i correlati**
  (oc:9141, superata): nell'import del 15/12/2026 in produzione le tracce con più correlati (239:
  33, 217: 31, 642: 26, contro una media di 4,1) hanno ricevuto decine di job ciascuna. Si
  rimettevano in coda a vicenda sul lock di `WithoutOverlapping` ogni 10 s, e 143 sono finiti in
  `MaxAttemptsExceededException` dopo 25 tentativi. In locale la traccia bersaglio è passata da 35
  job con fino a 10 tentativi a 2 job con un tentativo ciascuno.
