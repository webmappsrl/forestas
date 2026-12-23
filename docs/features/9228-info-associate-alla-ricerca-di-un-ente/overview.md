> Ticket: oc:9228
> Stato: approvata il 2026-12-23

# Info associate alla ricerca di un ente

## Cosa cambia

Cercando il nome di un ente sul sito escono anche i percorsi che l'ente gestisce e i POI legati a
lui o a quei percorsi. Oggi escono solo quelli che citano l'ente nel proprio testo.

| «Comune di Esterzili» | Oggi | Dopo |
|---|---|---|
| Percorsi | 1 | 8: i 6 gestiti dall'ente e altri 2 (vedi [Rischi](#rischi)) |
| POI | 2 | 15 |

Le cifre vengono da una simulazione in sola lettura sui dati locali, il 23/12/2026; per i percorsi
sono state confrontate con l'indice Elasticsearch locale.

Sulle schede non compare niente di nuovo: cambia solo il testo in cui si cerca. Secondo i commenti
del package, anche le app cercano i POI in `pois.geojson`: il cambiamento vale quindi anche per loro.
Il codice delle app non è stato controllato.

## Perché

Il cliente ha cercato «Comune di Esterzili» e ha trovato 1 percorso e 2 POI. Nel ticket confronta
il risultato con la pagina dell'ente, dove «ci sono 6 sentieri gestiti», e aggiunge: «e sicuramente
più di 2 POI (5 associati solo al sentiero 553)».

Le scelte del dev, del 23/12/2026:

- **POI:** si segue la logica del cliente, cioè dall'ente ai percorsi che gestisce, e da questi ai
  loro POI. Si aggiungono i POI collegati direttamente all'ente.
- **Percorsi:** conta solo il ruolo gestore, lo stesso dei «Sentieri gestiti» della pagina
  dell'ente.
- **Dove sta il codice:** tutto in forestas, perché gli enti sono una personalizzazione di questo
  shard.
- **Parole generiche:** si accetta che diano più risultati (vedi [Rischi](#rischi)).
- **Sigle con i punti:** si trovano anche scritte senza punti, perché chi cerca l'Agenzia scrive
  «Forestas» e non «Fo.Re.S.T.A.S.».

Le trascrizioni delle call non sono state consultate, per scelta del dev.

## Punto di partenza

- **La ricerca del sito** confronta le parole digitate con un testo preparato da forestas, il campo
  `searchable`. Nessun `searchable` contiene gli enti.
- **Percorsi:** `searchable` sta nell'indice Elasticsearch. Lo scrive `App\Models\EcTrack::toSearchableArray()`,
  che aggiunge al testo del package il codice del Catasto (oc:9160).
- **POI:** `searchable` sta in `pois.geojson`. Lo calcola il package con la propria classe `EcPoi`,
  quindi un override in `App\Models\EcPoi` non avrebbe effetto. Il file si salva in un punto solo,
  `StorageService::storePois()`, e il package chiede quella classe al container di Laravel: forestas
  può sostituirla.
- **Formato per i POI:** il plugin `wp-package` legge gruppi come `{it:Testo,en:Text}`. Un testo
  semplice in coda non si trova, e fa perdere anche l'ultimo gruppo.
- **Collegamenti:** `enteables` lega gli enti a percorsi e POI, con un ruolo. `ec_poi_ec_track` lega
  i POI ai percorsi, ed è la fonte dei «Punti di interesse correlati» del sito (oc:8959).
- **Aggiornamento:** collegare o staccare un ente in Nova, o cambiargli nome, non aggiorna né
  l'indice dei percorsi né `pois.geojson`.
- **Sul database locale**, il 23/12/2026: 328 percorsi su 777 hanno un ente gestore; 33 POI su 954
  hanno un ente collegato direttamente, 666 sono associati a un percorso con un gestore.

## Requisiti

- <a id="r1"></a>**R1** — Cercando il nome di un ente escono tutti i percorsi di cui è gestore.
- <a id="r2"></a>**R2** — Cercando il nome di un ente escono tutti i POI collegati direttamente a lui
  e tutti i POI associati a un percorso di cui è gestore. Per i POI collegati direttamente il ruolo
  non conta: oggi è sempre `operatore`.
- <a id="r3"></a>**R3** — Gli altri ruoli di un ente su un percorso (manutentore, rilevatore,
  operatore, complesso forestale, custode) non aggiungono il suo nome al testo di ricerca.
- <a id="r4"></a>**R4** — Un ente marcato come sparito da Drupal non entra nel testo di ricerca, come
  già succede nella ricerca degli enti e nella loro API.
- <a id="r5"></a>**R5** — Il nome si trova in tutte le lingue in cui è scritto, anche se contiene
  accenti o apostrofi, e i testi già cercabili continuano a trovarsi.
- <a id="r6"></a>**R6** — La ricerca di percorsi e POI si aggiorna da sola quando in Nova si collega
  o si stacca un gestore, si cambia il ruolo di un collegamento, si rinomina o si cancella un ente.
  Per i POI il sito vede la modifica quando rinnova la propria copia dei dati.
- <a id="r7"></a>**R7** — In `pois.geojson` cambia solo `searchable`. Se il calcolo degli enti
  fallisce, il file si scrive lo stesso, senza i loro nomi, e l'errore finisce nel log.
- <a id="r8"></a>**R8** — Tutto il codice sta in forestas: nessuna modifica a `wm-package`,
  `wp-forestas` e `wp-package`.
- <a id="r9"></a>**R9** — La procedura per riscrivere indice e `pois.geojson` è documentata in
  `docs/howto/`: subito dopo il rilascio, dopo un import e dopo un eventuale ritorno indietro.
  Comprende il rinnovo della copia dei POI sul sito WordPress.
- <a id="r10"></a>**R10** — Se il nome contiene una sigla con i punti, percorsi e POI dell'ente si
  trovano anche scrivendola senza punti: «Agenzia Forestas» trova i POI dell'«Agenzia
  Fo.Re.S.T.A.S.», e «OdV Villaggio Normann» i percorsi dell'«O.d.V. Villaggio Normann».
- <a id="r11"></a>**R11** — Durante il salvataggio in Nova l'aggiornamento di [R6](#r6) si accoda
  soltanto, senza chiamare Elasticsearch né lo storage. Una modifica fatta mentre `pois.geojson` si
  sta già rigenerando non va persa.

## Rischi

- **Qualche risultato in più del dovuto.** La ricerca chiede che ci siano tutte le parole, non che
  siano vicine. Cercando «Comune di Esterzili» escono anche 2 percorsi gestiti dal Comune di Orroli
  («Discesa al Lago» e «Sentiero del lago del basso Flumendosa»), perché nei loro dati compare già
  «Esterzili». Per evitarlo bisognerebbe cambiare la ricerca nel package: si accetta.
- **Le parole generiche danno molti più risultati.** Il caso più grande è l'«Agenzia Fo.Re.S.T.A.S.
  (ex Ente Foreste Sardegna)», che gestisce 138 percorsi a cui sono associati 336 POI. Si accetta:
  chi cerca un ente per nome trova i contenuti giusti, e per evitarlo bisognerebbe cambiare la
  ricerca nel package e nel plugin del sito.

  | Parola cercata | Percorsi oggi → dopo | POI oggi → dopo |
  |---|---|---|
  | foreste | 11 → 164 | 36 → 402 |
  | agenzia | 69 → 204 | 27 → 391 |
  | sardegna | 233 → 364 | 129 → 460 |
  | comune | 48 → 124 | 64 → 163 |
  | forestas | 776 → 776 | 40 → 446 |

- **Dopo il rilascio non cambia niente finché non si rigenera.** Nel frattempo i percorsi salvati in
  Nova hanno già il testo nuovo e gli altri no, quindi la ricerca di un ente ne darebbe solo alcuni.
  Per questo la rigenerazione di [R9](#r9) va lanciata subito dopo il deploy.
- **I POI associati ai percorsi li calcola solo l'import**, che in produzione non si lancia. Un POI o
  un percorso creato in Nova non ha associazioni finché nessuno le ricalcola, quindi non esce per
  quella via. È un limite che c'è già nei «Punti di interesse correlati» del sito.
- **Un POI può uscire cercando più enti.** Se è associato a percorsi di gestori diversi prende il
  nome di tutti, fino a 4 sui dati locali. È la conseguenza di [R2](#r2).
- **Se il package cambiasse il modo di salvare `pois.geojson`**, gli enti sparirebbero dalla ricerca
  dei POI senza errori. Lo copre un test che genera il file dal metodo del package,
  `App::BuildPoisGeojson()`.

## Out of scope

- Collegare gli enti ai POI da Nova: oggi quei collegamenti li scrive solo l'import.
- Cambiare il modo o il momento in cui i POI vengono associati ai percorsi.

## Moduli toccati

Previsti, tutti in forestas:

- `app/Models/EcTrack.php`: i nomi dei gestori in `searchable`.
- Una classe nuova che estende `StorageService` del package e aggiunge gli enti ai POI quando si
  salva `pois.geojson` (nome da decidere col dev).
- Uno o più observer su `Enteable` ed `Ente` per l'aggiornamento automatico.
- Uno o più job in coda per l'aggiornamento: quello del package per `pois.geojson` scarta le richieste
  che arrivano mentre sta girando, quindi per [R11](#r11) da solo non basta.
- `app/Providers/AppServiceProvider.php`: registrazione della classe e degli observer.
- `tests/Feature/`: test dei requisiti.
- `docs/howto/` e `docs/knowledge/`: rigenerazione dopo il rilascio e pagina di conoscenza.
