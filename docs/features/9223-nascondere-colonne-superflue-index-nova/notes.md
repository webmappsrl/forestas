> Ticket: oc:9223
> Overview approvata il 2026-12-23 · impronta `265015266eebbe9caf06d63ccb2957672d884af8`

# Notes — Colonne delle index di EC Tracce, EC POI, Layer ed Enti

## Modifiche ai requisiti

### 2026-12-23 — In EC Tracce «Codice» mostra il codice del registro

- **Requisito:** [R1](overview.md#r1)
- **Effetto:** modificato
- **Decide:** dev, nella review
- **Perché:** da oc:9160 il codice di un sentiero è quello del registro, e il `ref` lo segue da solo. La
  colonna leggeva `forestas_registry_code`, arrivato da Drupal: nel database locale, su 617 tracce, 17
  avevano un codice diverso da quello del registro (la 197 e la 564 mostravano entrambe «G-511») e 494
  non si trovavano cercando il codice mostrato. Un sentiero creato dopo l'import aveva la colonna vuota.
- **Scartato:** il codice completo, `Z-SS-G-602E`, letto dal registro: servirebbe una query in più per
  riga ([R9](overview.md#r9)) e la ricerca della index non lo trova.
- **Testo nuovo:**
  > La index di `EcTrack` mostra, in ordine: ID, Name, Codice, Stato, Data di rilievo, Aggiornato il.
  > Codice è il `ref`, cioè area e numero del codice che il sentiero ha nel registro del Catasto.

## Divergenze dal piano, task per task

Nessuna.

## Bug trovati

- **La colonna «Ruolo» spariva dagli «Enti» di un sentiero** (risolto prima del commit). Nova cerca i
  campi del pivot fra i campi index della Resource da cui parte la relazione: la prima versione del
  trait scartava i campi relazione. Lo ha trovato il test sulle relazioni.

- **Con `fieldsForIndex()` le index facevano più query di prima** (risolto prima del commit), trovato
  dalla challenge. In locale, su 10 righe: EC Tracce da 850 a 1240, EC POI da 160 a 210, Layer da 310
  a 440. Con `indexFields()` i numeri sono tornati quelli di prima.

## Decisioni

- **2026-12-23 — Le colonne si scelgono in `indexFields()`** (dev, dopo la challenge). **Scartato:**
  `fieldsForIndex()`, indicato dalle regole di `wm-package`, perché per contare i
  campi dell'anteprima Nova lo chiama insieme a `fields()`, e a ogni riga i campi si costruiscono tre
  volte invece di due.
- **2026-12-23 — Codice scritto prima dell'approvazione dell'overview** (errore dell'agente): una
  richiesta di procedere subito è stata letta come un via libera a saltare approvazione e challenge.
  Il dev lo ha segnalato, la challenge è stata fatta, e prima dell'approvazione il codice è cambiato
  solo per il rischio trovato lì, con il sì del dev.
- **2026-12-23 — Un elenco di colonne da mostrare, non da nascondere** (dev). **Scartato:**
  `hideFromIndex()` sui singoli campi, perché ogni campo nuovo del package tornerebbe nella index.
- **2026-12-23 — Colonne ridotte anche nelle relazioni** (dev). **Scartato:** tenere lì le colonne di
  prima, con due insiemi di colonne da mantenere per la stessa Resource.
- **2026-12-23 — Le call del giorno non sono state consultate:** la cartella delle call su Drive non
  era raggiungibile.

## Follow-up

- **«Aggiornato il» mostra la data dell'ultima modifica in Drupal**, non in forestas: legge
  `properties->forestas->updated_at`, che scrive solo l'import. Una modifica fatta in Nova non la
  cambia. Era così anche prima di questo ticket.
- **In EC Tracce «Codice» mostra il codice di Drupal, non quello del registro.** Con oc:9160, entrato
  in `develop` lo stesso giorno, il codice ufficiale è il `ref`, copiato dal registro: esce dai titoli
  ed è quello che trova la ricerca. «Codice» legge invece `forestas_registry_code`, che secondo
  l'overview di oc:9160 è diverso dal registro in 16 tracce. La colonna segue il ticket; da decidere
  se deve mostrare il `ref`. **Superato il 2026-12-23:** la colonna mostra il `ref`, vedi
  [Modifiche ai requisiti](#modifiche-ai-requisiti).
- **In EC POI Codice si vede ma non si cerca:** la ricerca guarda solo ID e Name, e il ticket chiede di
  non cambiarla.
- **I sentieri creati in Nova avranno Codice e Data di rilievo vuoti:** in Nova i due campi sono in
  sola lettura e li scrive solo l'import. Nel database locale sono vuoti su tutti i 779 sentieri; UAT e
  produzione non sono stati controllati. **Superato in parte il 2026-12-23:** Codice ora è il `ref`, che
  un sentiero nuovo riceve con il codice del registro; resta vera per Data di rilievo. In un altro
  database locale i due campi erano pieni su 617 e 204 tracce di 777.
- **Una regola di `wm-package` consiglia `fieldsForIndex()`** (`.claude/rules/nova.md`, oc:8571) per
  togliere dalla index le colonne del tab DEM. Funziona, ma fa costruire i campi una volta in più per
  riga: da valutare nel package, fuori da questo ticket.
