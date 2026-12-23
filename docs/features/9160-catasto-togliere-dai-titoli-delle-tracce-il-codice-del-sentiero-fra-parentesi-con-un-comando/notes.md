> Ticket: oc:9160
> Overview approvata il 2026-12-23 · impronta `12157048e9f47848fbe33fa106e47ced79e4a3a9`

## Modifiche ai requisiti

### 2026-12-23 — In Nova una traccia si trova cercando il codice

- **Requisito:** [R12](overview.md#r12)
- **Effetto:** aggiunto
- **Decide:** agente, dalla review finale
- **Perché:** l'elenco delle tracce in Nova cercava solo in id e titolo. Il codice si trovava perché era
  nel titolo: una volta tolto, «602E» non trovava più niente.
- **Scartato:** lasciare la ricerca al registro dei codici, che cerca per prefisso da `ZSSG…`.
- **Testo nuovo:**
  > In Nova l'elenco delle tracce, e i campi che ne fanno scegliere una, trovano una traccia cercando
  > il suo `ref`: «602E», «G-602E», «g-602e» e «G 602E».

## Divergenze dal piano, task per task

### Task 1: codice del registro, «Codice catastale» e ricerca

- Il test non prova una traccia con le `properties` nulle: la colonna è `NOT NULL`, il caso non
  esiste. Resta quello con le `properties` salvate come array vuoto.
- Il piano non elencava `tests/Feature/Import/ForestasColumnsTest.php`, che si aspettava il «Codice
  catastale» dalla colonna dell'import: adeguato al registro, come chiede [R5](overview.md#r5).

### Task 2: il ref segue il registro

- `TrackPublisher` non ricopia `AssignHighRoutesCommand::publish()`: usa
  `InclusivityActivitiesService::publish()`, arrivato in `develop` con oc:9216 il giorno stesso, e
  aggiunge solo le tracce che mostrano quella modificata fra i correlati. **Effetto:** le tile si
  rigenerano 5 minuti dopo, una volta sola per più modifiche vicine. **Scartato:** una terza copia
  dello stesso codice.

### Task 5: prova sui dati veri e controlli finali

- Il lancio in locale è stato fatto con l'indice acceso e le code spente: 618 file e le tile di tutta
  l'app avrebbero occupato a lungo il computer. In locale i file delle tracce su minio e le tile
  restano quindi quelli di prima. Quella parte è coperta dai test.

## Bug trovati

Dalla review finale del 2026-12-23, tutti corretti con un test:

- L'observer ripubblicava la traccia solo se cambiava il `ref`. Se cambiava solo la provincia, o se la
  traccia riceveva un codice con il `ref` già scritto, «Codice catastale» e ricerca restavano vecchi,
  contro [R4](overview.md#r4).
- `--dry-run` insieme a `--republish` ripubblicava davvero, contro [R7](overview.md#r7).
- Dopo un lancio interrotto fra le modifiche e la pubblicazione, il rilancio diceva «niente da cambiare»
  senza nominare `--republish`.

## Decisioni

- Il messaggio delle 8 eccezioni compare solo in Nova, mai sul sito né nelle API (dev, 2026-12-23,
  approvando il piano).
- 2026-12-23 — Le due Resource mostrano il messaggio con lo stesso trait, `ShowsSignageCodeException`, che il piano
  non nominava.
- 2026-12-23 — Un titolo si scrive solo se è ancora quello letto all'inizio del lancio. Se qualcuno lo cambia in
  Nova nel frattempo il command si ferma senza modificare nulla, e si rilancia. **Scartato:** scrivere
  comunque, perdendo la modifica.

- 2026-12-23 — Gli indirizzi delle tracce sul sito seguono il titolo: con il titolo pulito perdono il
  codice, e quelli di prima rimandano ai nuovi con un redirect 301 (dev). Lo fa già il plugin
  `wp-package`, che tiene lo storico degli indirizzi per nid di Drupal (oc:8983; l'overview cita
  oc:9161). Riguarda 615 tracce. **Scartato:** tenere identico l'indirizzo di oggi. Serviva una modifica
  a WordPress, le tracce nuove sarebbero state diverse dalle vecchie, e alle 8 eccezioni sarebbe
  rimasto un codice superato dopo la nuova segnaletica.

## Follow-up

- Prima del lancio su dev serve una pagina in `docs/howto/` con i passi e il ritorno indietro
  (seconda review, 2026-12-23): `--dry-run`, lancio con `--isolated` (senza, due lanci insieme non si
  escludono: il secondo si ferma con un errore e non scrive nulla), controllo dell'elenco,
  `--republish` se la pubblicazione non riesce.
- Il ritorno indietro è provato sulla copia di produzione, in una transazione poi annullata: tolte le 8
  righe dal registro e rimessi `name` e `ref` di prima, le differenze sono 0 e i codici tornano 610.
  Prima si tolgono le righe, poi si rimette il `ref`. Togliere una riga cancella anche le righe del
  registro catastale agganciate a quel codice, che si ricreano rileggendo il foglio: oggi per le 8 sono 0.
- L'elenco dei titoli da controllare vale al primo lancio. Dal secondo contiene anche le tracce 348 e
  753, i cui titoli finiscono con il codice di un altro sentiero.

- Dopo il lancio su dev, controllare che un indirizzo vecchio dia 301 al nuovo: il plugin è stato
  provato rinominando una traccia, non 615 insieme.
- Una traccia nata da un'istanza entra nell'indice di ricerca prima che siano calcolati lunghezza,
  durata e luoghi, e li riceve al primo reindex successivo. Prima di questo ticket non entrava
  affatto finché qualcosa non la reindicizzava.
- `TrackTitleCode`, senza parentesi, accetta come lettera dell'area anche una minuscola: «Bivio 601 e
  602» con codice 602 diventerebbe «Bivio 601». Fra i 924 titoli puliti non succede.
- Le tracce 130 e 406 hanno ora lo stesso titolo, e nei campi di Nova che fanno scegliere una traccia
  non si distinguono.
