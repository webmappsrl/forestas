> Ticket: oc:9223
> Stato: chiusa il 2026-12-23 · approvata il 2026-12-23

# Nascondere le colonne superflue dalle index di EC Tracce, EC POI, Layer ed Enti

## Cosa cambia

Le index Nova di `EcTrack`, `EcPoi`, `Layer` ed `Ente` mostrano solo le colonne che servono a trovare
e riconoscere un elemento, con Codice subito dopo Name. I campi tolti restano nella detail view e nei
form.

## Perché

Molte colonne sono vuote o hanno lo stesso valore su ogni riga: App e User sono uguali ovunque, perché
forestas ha una sola app, e i contatti dei POI sono vuoti. Con 17 colonne trovare un sentiero è
difficile.

## Punto di partenza

Oggi nessuna delle quattro Resource definisce `fieldsForIndex()`: Nova porta sulla index ogni campo di
`fields()` che non sia escluso, compresi quelli dentro i tab e quelli definiti in `wm-package`.

## Requisiti

- <a id="r1"></a>**R1** — La index di `EcTrack` mostra, in ordine: ID, Name, Codice, Stato, Data di rilievo, Aggiornato il.
  Codice è il `ref`, cioè area e numero del codice che il sentiero ha nel registro del Catasto.
  - Verifica: [IndexColumnsTest.php](../../../tests/Feature/Nova/IndexColumnsTest.php) › `shows only the chosen columns, in the chosen order`
  - Verifica: [IndexColumnsTest.php](../../../tests/Feature/Nova/IndexColumnsTest.php) › `shows the code of the registry and not the one from Drupal`
- <a id="r2"></a>**R2** — La index di `EcPoi` mostra, in ordine: ID, Name, Codice, Aggiornato il.
  - Verifica: [IndexColumnsTest.php](../../../tests/Feature/Nova/IndexColumnsTest.php) › `shows only the chosen columns, in the chosen order`
- <a id="r3"></a>**R3** — La index di `Layer` mostra, in ordine: ID, In Home, Name, Rank, Immagine, tracce, pois.
  - Verifica: [IndexColumnsTest.php](../../../tests/Feature/Nova/IndexColumnsTest.php) › `shows only the chosen columns, in the chosen order`
- <a id="r4"></a>**R4** — La index di `Ente` mostra, in ordine: ID, Nome, Tipo Ente.
  - Verifica: [IndexColumnsTest.php](../../../tests/Feature/Nova/IndexColumnsTest.php) › `shows only the chosen columns, in the chosen order`
- <a id="r5"></a>**R5** — I campi tolti dalle index restano nella detail view, App resta nel form di creazione, filtri e ricerca non cambiano.
  - Verifica: [IndexColumnsTest.php](../../../tests/Feature/Nova/IndexColumnsTest.php) › `keeps the hidden fields in the detail view`
- <a id="r6"></a>**R6** — Le stesse colonne valgono dove la Resource compare come relazione in un'altra detail view; le colonne del pivot, come «Ruolo» negli «Enti» di un sentiero, restano.
  - Verifica: [IndexColumnsTest.php](../../../tests/Feature/Nova/IndexColumnsTest.php) › `shows the same columns in the relations, plus the role of the ente`
- <a id="r7"></a>**R7** — Un campo aggiunto in futuro alla Resource non compare nella index finché non lo si aggiunge all'elenco delle colonne.
  - Verifica: [HasIndexColumns.php](../../../app/Nova/Concerns/HasIndexColumns.php) › `indexColumns`
- <a id="r8"></a>**R8** — Il codice sta solo in forestas: `wm-package` non cambia.
  - Verifica: [HasIndexColumns.php](../../../app/Nova/Concerns/HasIndexColumns.php) › `indexFields`
- <a id="r9"></a>**R9** — Le quattro index non fanno più query di prima.
  - Verifica: [IndexColumnsTest.php](../../../tests/Feature/Nova/IndexColumnsTest.php) › `builds the fields of a row as many times as Nova does on its own`

## Rischi

- **Un attribute rinominato nel package fa sparire la colonna senza errori.** Lo segnala il test, che
  confronta l'elenco intero delle colonne.
- **Il trait dipende da come Nova prepara le colonne**, e un aggiornamento di Nova può cambiarlo. Lo
  segnalano gli stessi test, che passano dalle rotte usate dal browser.
- **Nei layer due tipi di campo nuovi del package comparirebbero da soli**, in deroga a [R7](#r7): un
  campo calcolato, come «In Home», e un `LayerFeatures`, come «tracce» e «pois», perché l'elenco li
  riconosce dal tipo. Anche qui lo segnala il test.

## Out of scope

- Le index delle altre Resource (tassonomie, UGC, Feature Collection).
- La ricerca per Codice in EC POI, dove si vede nella index ma non si può cercare.
- Il valore mostrato da «Aggiornato il»: vedi i follow-up in [notes.md](notes.md#follow-up).

## Moduli toccati

- `app/Nova/Concerns/HasIndexColumns.php` (nuovo)
- `app/Nova/EcTrack.php`, `app/Nova/EcPoi.php`, `app/Nova/Layer.php`, `app/Nova/Ente.php`
- `tests/Feature/Nova/IndexColumnsTest.php` (nuovo)
