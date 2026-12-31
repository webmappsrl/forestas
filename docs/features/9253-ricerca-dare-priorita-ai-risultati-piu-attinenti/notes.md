> Ticket: oc:9253
> Overview approvata il 2026-12-30 · impronta `722b3c995fdd5e201c9987568d8b269f3ca43236`

# Notes — Ricerca: dare priorità ai risultati più attinenti

## Modifiche ai requisiti

Nessuna dopo l'approvazione. La versione approvata è quella del commit `4221133`: il commit `bd6337b`
contiene la bozza portata in review, con un'altra soluzione. Il controllo di chiusura va quindi lanciato
passando `4221133` come terzo argomento.

## Divergenze dal piano, task per task

Nessuna.

## Bug trovati

### 2026-12-30 — Un nome solo in italiano può mancare da `searchable`, ma si trova lo stesso
`EcTrack::getSearchableString()` di `wm-package` aggiunge il nome solo se `$this->name` non è vuoto, e quel
valore dipende dalla lingua di ripiego: con `en`, come nei test, un nome solo italiano manca. La ricerca
guarda però tutti i campi, e il nome italiano è sempre in `name`: nessun controllo da fare al rilascio.

### 2026-12-30 — Un numero trova anche il percorso con quell'id interno
Il campo `id` dell'indice è cercabile: in produzione «100» trova anche F-311 (id 100) e «486» D-117
(id 486). C'era già prima; si corregge in `wm-package`, fuori da questo ticket ([R5](overview.md#r5)).

## Decisioni

### 2026-12-30 — Niente ordine per attinenza in questo ticket
- **Decide:** reviewer, nel commento alla PR #160
- **Perché:** sul sito l'ordine lo dà già oc:9262; per app e web app serve un ticket a parte.
- **Scartato:** quattro gruppi (codice identico, codice che contiene il testo, nome, altro) calcolati da un controller di forestas sui risultati di `parent::index()`; ordinare per `ref` e poi per nome, perché con «100» G-100 finirebbe fra gli ultimi.

### 2026-12-30 — Prova in locale
Sulle 779 tracce locali, con «Track Search In» impostato e indice ricostruito: «100» da 26 a 8 risultati,
«D100» da 0 a 1 (D-100), «ginepro» da 15 a 0, «foresta» da 77 a 12, «Comune di Esterzili» da 1 a 6. Senza
testo la risposta è identica. I `ref` locali scritti per intero («Z-NU-G-624») non hanno varianti; su dev,
UAT e produzione non ce ne sono.

## Follow-up

- Prova su dev, dopo il deploy, con G-100: sull'API, sul sito e nella web app.
- Ordine per attinenza in app e web app: il ticket lo apre il reviewer.
- Togliere l'id interno dai campi cercati, in `wm-package`: da valutare insieme all'ordine per attinenza.
