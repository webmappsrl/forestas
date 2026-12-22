> Ticket: oc:9182
> Overview approvata il 2026-12-21 · impronta `55de758b283329d365428f50f19a130174de8c49`

# Notes — Alte vie: non vengono filtrate

## Modifiche ai requisiti

Nate dalla review finale del 21/12/2026, prima del primo commit: l'overview resta quella
approvata.

- [R1](overview.md#r1) — L'attività nasce solo se c'è almeno un sentiero a cui darla: un'attività
  senza tracce sarebbe un'opzione vuota nel filtro «Attività» di Nova.
- [R5](overview.md#r5) — Si ripubblicano anche le tracce a cui il command calcola il DEM, non solo
  quelle che ricevono «Alte vie»: le tile dell'app, rigenerate per intero, portano già quei valori.
  Prima della pubblicazione il command aggiorna `updated_at`, con cui app ed export incrementali
  scelgono le tracce da riscaricare. Una pubblicazione fallita si ripara con `--republish`.
- **Moduli toccati** — in più `docs/knowledge/8641-import-sardegna-sentieri-non-scrive-manual-data.md`:
  la catena DEM che non riparte all'apertura in Nova sui sentieri a cui il command calcola il DEM.

- **Perché, [rischi](overview.md#rischi) e out of scope** — il link della home non passa più da un
  ticket gemello: lo cambia oc:9201 (vedi «Decisioni»).

### 2026-12-22 — l'import non si tocca

- **Requisito:** [R6](overview.md#r6)
- **Effetto:** tolto
- **Decide:** dev
- **Perché:** l'import da Sardegna Sentieri è codice deprecato e non si modifica. Tolti dal branch la
  modifica a `syncTrackActivities()` e i suoi due test. Un import lanciato a mano toglie «Alte vie»:
  dopo si rilancia il command. Nel codice dell'import, in `CLAUDE.md`, nelle regole e nelle pagine
  sull'import è ora scritto che è deprecato: prima non lo diceva nessun punto del repo.

### 2026-12-22 — nessun legame con Drupal

- **Requisito:** [R1](overview.md#r1)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** la feature non dipende da Drupal; l'unico riferimento che resta è il numero, 95. Tolti dal
  command il filtro sui sentieri marcati `deleted_from_source` e il suo test, aggiunti dopo
  l'approvazione dell'overview.
- **Testo nuovo:**
  > Esiste l'attività `high-routes`, con nome «Alte vie» in italiano e
  > «High routes» in inglese e icona `txn-mountain`. Non diventa
  > un termine dell'attività primaria.

## Divergenze dal piano, task per task

- **Task 1 — annullato** nella review del 22/12/2026, vedi «l'import non si tocca». La voce che segue resta
  come storia.
- **Task 1 — setup del test «fix P1».** Il test esistente creava l'attività senza
  `properties.source_id`, e con la regola nuova l'import non la toglieva più. Nel flusso reale
  `importAll()` scrive la provenienza su ogni attività di Drupal prima delle tracce: su prod e dev
  ce l'hanno tutte e sette. Il test ora la crea così (`drupalActivity()`), invece di cambiare la
  regola.
- **Task 3 — `properties` vuote.** Una traccia con le `properties` vuote le ha salvate come array
  JSON (`[]`), e `jsonb_set` non può aggiungervi `dem_data` («path element is not an integer»).
  L'ha trovato il test «un DEM fallito non ferma gli altri». La query parte da un oggetto vuoto se
  `properties` è NULL o `[]`.
- **Task 3 — un test già verde.** «non ricalcola il DEM che c'è già» passava prima
  dell'implementazione: è una guardia, che fallisce se il calcolo tocca itinerari o DEM presenti.
- **Task 4 — `Bus::fake` al posto di `Queue::fake`.** `tests/TestCase.php` fa già un `Bus::fake`
  dei job verso AWS e del `config.json`, quindi i dispatch finiscono lì. I test ripetono quella
  lista più `DispatcherAppPbfsDebouncedJob`. Controprova: senza la chiamata a `publish()` il test
  fallisce.
- **Task 5 — `CLAUDE.md`.** Aggiornate anche le righe di 8806 («otto voci») e delle
  classificazioni nella tabella «Conoscenza». Dopo la verifica di `wm-context-guard` la sezione
  della pagina rimanda al docblock del command per DEM e pubblicazione, e il `--reset` sta solo
  nelle trappole dell'import. Corretto anche il commento «le sette di Forestas» nel service.

## Bug trovati

- **Review finale del 21/12/2026** (reviewer con plan e spec), nessun bloccante. Corretti:
  - **`updated_at` non aggiornato**: il pivot senza eventi e `jsonb_set` non lo toccano, e app
    ed export incrementali (`AppExportController`, `updated_after`) non riscaricavano le tracce.
    Ora `publish()` lo aggiorna sulle tracce toccate.
  - **Pubblicazione non riparabile rilanciando**: un errore di Elasticsearch o S3 fermava il
    command, e un rilancio non ripubblicava nulla perché le tracce avevano già l'attività. Ora
    ogni passo che fallisce viene elencato senza fermare gli altri, e `--republish` ripubblica
    tutte le tracce con «Alte vie».
  - **DEM scritto e non pubblicato su dev e UAT**: le tile dell'app, rigenerate per intero,
    portavano il DEM di circa 600 sentieri, mentre indice e file AWS lo avevano solo per quelli con
    «Alte vie». Ora si ripubblicano anche le tracce a cui il command calcola il DEM. Resta, ed è
    scritto nel docblock e in 8641, che su dev e UAT aprire quei sentieri in Nova non lancia più
    la catena DEM se le quote del GPX sono diverse da zero.
  - Minori: `--isolated` contro due
    lanci insieme, avviso a non rilanciare dopo le correzioni di Forestas, procedura per tornare
    indietro completata.

## Decisioni

- **Prova in locale del 21/12/2026**, chiesta dal dev: comando lanciato sullo shard locale con la
  coda sincrona, WordPress locale collegato allo shard locale. 166 DEM da calcolare: 4 chiamate
  a `dem.maphub.it` sono andate in timeout di connessione, il comando è uscito con errore come
  previsto, e il secondo lancio ha ricalcolato solo quelle 4. Risultato: «Alte vie» a 43 sentieri,
  «Escursionismo» resta a 150, due voci distinte nel filtro della pagina Sentieri. Il database
  locale aveva ancora i nomi vecchi delle attività (`hiking` = «Alte vie»): rinominata solo
  quella riga, come in produzione, dove `hiking` è già «Escursionismo» (verificato in sola lettura).

- **Niente ticket gemello su wp-forestas** (21/12/2026, dopo il primo commit): il link del pulsante
  «Scopri le alte vie» lo cambia il lavoro di oc:9201, che tocca già le slide. Gli è stato
  passato con un messaggio: link nuovo, ordine (prima il command su quell'ambiente, poi il link),
  produzione dal pannello con `DRUPAL_SYNC=off` verificato, dev e UAT riscritti dal cron
  `allinea`, codice per dev e UAT ancora da decidere.

- **Review a ciclo senza contesto**, chiesta dal dev il 21/12/2026: un agente con effort medium
  che non conosceva la sessione ha rivisto il working tree finché non sono rimasti bloccanti. Tre
  giri, mai bloccanti; i cleanup sono tutti risolti tranne uno, motivato: l'`instanceof` nel
  `reject()` dell'import resta, perché con la closure tipata PHPStan dà errore (la relazione
  `taxonomyActivities()` del package non è generica).

- **Challenge del 21/12/2026**, prima del primo commit. Il dev ha approvato tre modifiche
  all'overview: [R4](overview.md#r4) (il `--dry-run` non chiama il DEM),
  [R5](overview.md#r5) (tile PBF, `icons.json` dell'app, copia delle tracce del sito) e
  [R6](overview.md#r6), poi tolto (l'import toglie solo le attività che vengono da Drupal).
- **Esecuzione nella sessione di lavoro**, con una review indipendente finale sul branch: scelta
  del dev, 21/12/2026.

## Info per altri ticket

- **Una traccia con le `properties` vuote le ha in tabella come array JSON (`[]`), non come
  oggetto**: `jsonb_set` su `'{chiave}'` fallisce con «path element is not an integer». Una query
  che scrive una chiave in `properties` deve partire da `'{}'::jsonb` quando trova `[]`.
- **`tests/TestCase.php` fa un `Bus::fake` dei job verso AWS e del `config.json`**: un test che
  vuole verificarli con `Queue::fake()` non li vede. Si ripete la lista con `Bus::fake`.
- **Le relazioni del package non hanno il tipo generico**: una closure tipata sul modello in un
  `reject()` o `map()` della collection fa fallire PHPStan, e serve un `instanceof`.
- **PHPStan su tutto forestas segnala 11 errori in `tests/Feature/Sus/*`**
  (`JWTAuth::fromUser()`), file che questo ticket non tocca: c'erano già prima.

## Follow-up

- **Dev e UAT diversi dalla produzione sulla catena DEM.** Sui sentieri a cui il command calcola
  il DEM non girano la geometria 3D dal DEM né le pendenze, che in produzione sono girate per
  intero: con `dem_data` pieno e le quote del GPX diverse da zero, aprirli in Nova non lancia più la
  catena. Da ricordare alla messa in opera; si rimedia solo lanciando la catena del package su
  quei sentieri, che chiama di nuovo il servizio DEM.
