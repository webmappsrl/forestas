> Ticket: oc:9093
> Stato: in approvazione

# I file dei media cancellati restano su MinIO

## Cosa cambia

L'import da Sardegna Sentieri smette di cancellare e riscaricare tutte le foto a ogni reset
notturno. Ogni media importato porta con sé il nid del contenuto Drupal da cui viene, e il media
sync riconosce le foto da quel nid invece che dall'id della riga `ec_tracks` o `ec_pois`, che il
`TRUNCATE ... RESTART IDENTITY` del reset ricicla ogni notte.

Il reset, prima di troncare, cancella i media dei contenuti che Drupal non ha più e **stacca**
tutti gli altri mettendoli a `model_id = 0`: per la durata dell'import non appartengono a nessun
contenuto e non sono visibili da nessuna parte. Ogni contenuto si riprende i suoi quando il suo
job gira. Quelli che restano staccati — i job falliti — li recupera il giro dopo, o li cancella
quando il loro contenuto sparisce dalla fonte.

Un command a parte, da lanciare a mano, rimuove dal bucket `wmfe` le cartelle dei media che a
database non esistono più — l'arretrato che si è accumulato finora: 130.600 cartelle su dev,
e su UAT quelle riformate dopo la pulizia del 02/12.

La correzione che fa sparire davvero i file insieme alla riga sta nel package, e ha un suo
`overview.md` in [wm-package/docs/features/9093-file-dei-media-cancellati-restano-su-minio/](../../../wm-package/docs/features/9093-file-dei-media-cancellati-restano-su-minio/overview.md).

**L'ordine del rilascio conta**, perché da esso dipende quanto resta da pulire: merge sul package,
bump del submodule qui, poi la notte del reset — che riscarica un'ultima volta e scrive il nid,
cancellando i media vecchi stavolta con i loro file — e infine il command di pulizia, che toglie
solo l'accumulo dei mesi precedenti. Con il package già corretto, quell'ultima notte non produce
nuovi orfani.

## Perché

Il 02/12/2026 il disco di UAT è arrivato al 91%. Elasticsearch, che pretende almeno 30 GB liberi
per la *high watermark*, ha rifiutato di allocare lo shard primario dell'indice `ec_tracks_1796146866`;
quell'indice è il *write index* dell'alias `ec_tracks`, quindi il cluster è andato in stato `red` e
ogni `save()` di una EcTrack falliva nell'observer di Scout. All'operatore, in Nova, arrivava
«There was a problem submitting the form».

Il bucket `wmfe` pesava 192 GB su 262 GB occupati, con 266.550 cartelle media contro 5.665 righe
nella tabella `media`: il 98% erano file di media cancellati dal database mesi prima. La pulizia a
mano del 02/12 ha liberato 174 GB e riportato il cluster a `green`, ma è stato uno sblocco, non
una soluzione: il meccanismo che li genera è rimasto.

I due difetti che lo generano sono indipendenti e si moltiplicano. Il package lascia su disco le
12 conversioni di ogni media cancellato. L'import, per via del reset, cancella e ricrea circa
5.600 media a notte: da solo non lascerebbe nulla, ma combinato con il primo produce ~67.000 file
al giorno. In una quarantina di notti si arriva ai 192 GB di UAT.

## Punto di partenza

L'import riconosce già una foto scaricata e non la riscarica: `syncOne()`
([SardegnaSentieriMediaSyncService.php:88](../../../app/Services/Import/SardegnaSentieriMediaSyncService.php))
cerca fra i media del modello quello con lo stesso `custom_properties.sardegnasentieri_source_url`
e, se lo trova, fa solo un `updateQuietly` di nome, ordine e didascalia.

Quel riconoscimento regge finché il media è attaccato al contenuto giusto, e il reset lo rompe.
`resetData()` ([ImportSardegnaSentieriCommand.php:913](../../../app/Console/Commands/ImportSardegnaSentieriCommand.php))
esegue `TRUNCATE TABLE ec_tracks RESTART IDENTITY CASCADE`, ma `media` ha chiavi esterne solo verso
`apps` e `users` e il legame con la traccia è polimorfico, senza vincolo: le righe dei media
sopravvivono al troncamento, mentre le tracce rinascono con gli id da 1. Il media che apparteneva
alla vecchia traccia 5 si ritrova sulla nuova traccia 5, che è un altro sentiero. `syncOne()` non
trova l'URL che cerca e scarica; `pruneRemoved()`
([SardegnaSentieriMediaSyncService.php:169](../../../app/Services/Import/SardegnaSentieriMediaSyncService.php))
vede che gli URL dei media ereditati non sono nel manifest e li cancella.

Su dev e UAT gira solo l'import con `--reset`, alle 06:00: `SARDEGNASENTIERI_DAILY_RESET=true` in
entrambi i `.env`, e in [routes/console.php:41-58](../../../routes/console.php) l'import orario
incrementale sta nel ramo `else`, quindi su quegli ambienti non gira mai.

Non esiste oggi nessun command che rimuova i file senza riga: l'unica pulizia dello storage è
`wm:print-cleanup`, che tocca solo i temporanei della stampa PDF.

## Requisiti

- <a id="r1"></a>**R1** — Ogni media scaricato dall'import porta nei `custom_properties` la chiave
  `sardegnasentieri_nid` con l'id del contenuto Drupal a cui appartiene, accanto a
  `sardegnasentieri_import` e `sardegnasentieri_source_url`. Vale per foto, allegati e video, su
  tracce, POI ed enti.
- <a id="r2"></a>**R2** — Un import con `--reset` non riscarica le foto già presenti: le riconosce
  dal nid e le riattacca al contenuto rinato, **su qualunque `model_id` si trovino**, zero
  compreso, così un media rimasto staccato da un giro precedente viene ripreso senza scaricarlo di
  nuovo. Fa eccezione il primo reset dopo il rilascio, quando i media esistenti non hanno ancora
  la chiave e vengono ripresi un'ultima volta.
- <a id="r3"></a>**R3** — Durante un import con `--reset` nessun contenuto mostra le foto di un
  altro: prima del troncamento i media importati vengono staccati (`model_id = 0`), e tornano
  visibili solo quando il contenuto a cui appartengono se li riprende. Un media staccato non è
  restituito da `getMedia()` di nessun modello.
- <a id="r6"></a>**R6** — Prima del troncamento, i media il cui nid non compare fra i contenuti
  che l'import sta per importare vengono cancellati, file compresi, uno per uno. Il criterio è il
  nid e non il contenuto a cui sono attaccati, quindi la cancellazione raggiunge anche i media
  rimasti staccati dai giri precedenti.
- <a id="r7"></a>**R7** — La cancellazione di [R6](#r6) non parte se la lista dei contenuti da
  importare è vuota o se toccherebbe più di una quota dei media importati: in quel caso l'import
  si ferma con un ERROR senza cancellare nulla. Una lista vuota significa che la fonte non ha
  risposto, non che i contenuti non esistono più.
- <a id="r8"></a>**R8** — Un media importato **senza** la chiave del nid non viene né cancellato
  da [R6](#r6) né staccato da [R3](#r3): segue il comportamento di oggi. È la condizione del primo
  reset dopo il rilascio, quando nessun media ha ancora la chiave.
- <a id="r4"></a>**R4** — Un command rimuove dal disco `wmfe` le cartelle `<shard>/<app_id>/media/<id>/`
  il cui `<id>` non ha una riga nella tabella `media`. Si lancia a mano, non è schedulato, e ha
  un'opzione che mostra cosa toglierebbe senza toccare niente.
- <a id="r5"></a>**R5** — Prima di cancellare, il command dimostra di essere puntato sull'ambiente
  giusto: si ferma se la tabella `media` risponde zero righe, e si ferma se un campione di media
  vivi presi dal database non trova le proprie cartelle sul bucket. Stampa endpoint, bucket,
  prefisso e i due conteggi, chiede conferma, e scrive su file l'elenco dei prefissi cancellati.

## Rischi

- **Il command confronta il database di un ambiente con il bucket di un altro.** Richiede un
  `.env` modificato a mano solo nelle righe `AWS_*`, quindi non capita da sé; ma il danno sarebbe
  la cancellazione di tutte le foto vive. Mitigato da [R5](#r5): verifica a campione che i media
  vivi esistano sul bucket, stampa di endpoint, bucket e prefisso, conferma prima di cancellare.
- **Il command lanciato mentre l'import scarica** cancella la cartella di un media creato dopo la
  lettura della lista, lasciando la riga senza file. Mitigato ignorando le cartelle scritte nelle
  ultime ore e rileggendo la riga `media` subito prima di ogni cancellazione.
- **Job di media falliti lasciano i loro media staccati.** Non è una perdita: al giro dopo il
  contenuto se li riprende senza riscaricarli, e se nel frattempo è sparito dalla fonte li
  cancella [R6](#r6). Il command di pulizia stampa quanti ne restano, perché altrimenti non si
  vedrebbero.
- **Media che restano staccati dopo la dismissione dell'import.** Finché l'import gira, un media
  a `model_id = 0` ha due sole uscite: il suo contenuto torna e se lo riprende, oppure il
  contenuto sparisce dalla fonte e [R6](#r6) lo cancella. Se però l'import viene dismesso mentre
  qualcosa è ancora staccato, nessun giro successivo arriva a decidere. Dopo l'ultimo import vanno
  contate le righe con `model_id = 0`: o sono zero, o sono poche e si guardano una per una.
- **La sentinella `model_id = 0` non è rappresentabile nello schema.** `model_id` e `model_type`
  sono `not null` e la create della tabella sta nel package: lo zero evita una migration
  condivisa, ma è una convenzione che va spiegata a chi legge quella tabella. L'unico punto che
  risolve `$media->model` è `MediaObserver::creating()` nel package, che il modello mancante lo
  gestisce già; il distacco avviene con un update, quindi non passa di lì.
- **Non riscaricare toglie una riparazione involontaria**: oggi un file corrotto o mancante viene
  rifatto entro 24 ore dal reset, dopo non più, perché il riconoscimento guarda nid e URL e non il
  disco.

## Out of scope

- **Il controllo sullo spazio libero del disco** (terza voce del «Da fare» del ticket): resta da
  fare, come lavoro di infrastruttura che riguarda tutti gli shard, e non entra qui.
- **Il reindex di `ec_tracks` interrotto il 01/12**, che il ticket stesso segnala come punto
  aperto da trattare a parte: l'indice `ec_tracks_1796146866` contiene 6 documenti contro i 776
  del precedente.
- **Un command di backfill del nid sui media esistenti**: non serve, perché il primo reset dopo il
  rilascio riscarica un'ultima volta e scrive la chiave sui media nuovi, al costo di un giro che su
  dev e UAT avviene comunque ogni notte.

## Moduli toccati

Previsti, tutti in questo repo:

- `app/Services/Import/SardegnaSentieriMediaSyncService.php` — la chiave nei `custom_properties`,
  il nid ricavato dal modello, la selezione dei media per nid in `syncOne()`, `pruneRemoved()` e
  `pruneDuplicates()`, con il riaggancio dei media staccati
- `app/Console/Commands/ImportSardegnaSentieriCommand.php` — in `resetData()`: la guardia, la
  cancellazione dei nid spariti e il distacco prima del troncamento
- `app/Console/Commands/` — il command di pulizia delle cartelle orfane
- `tests/Feature/Import/` e `tests/Feature/Media/` — i test

I job dei media non vengono toccati: il sync ricava il nid dal modello che riceve già.
