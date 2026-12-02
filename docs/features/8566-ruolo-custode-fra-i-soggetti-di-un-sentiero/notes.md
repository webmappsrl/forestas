> Ticket: oc:8566
> Overview approvata il 2026-12-02 · impronta `39977a1d76425a52e35aa6c4515a308626c68868`

# Notes — Ruolo «custode» fra i soggetti di un sentiero

## Modifiche ai requisiti

Nessuna modifica dopo l'approvazione. [R6](overview.md#r6) è nato nella challenge, prima
dell'approvazione del piano, ed è già nell'overview approvata.

## Divergenze dal piano, task per task

### Task 2: il campo «Track custode» e «Attach» e «Detach» da Nova
- Il `beforeEach` non usa `Bus::fake()` come `EcTrackFiltersTest` ma
  `Bus::fake()->except(DetachResources::class)`. Nova esegue «Detach» con il job
  `DetachResources` lanciato da `dispatchSync`, e con il bus finto non cancellava niente pur
  rispondendo 200.
- Prima del campo, l'attach su `ecTracksKeeper` dà 500 (`Undefined array key "ecTracksKeeper"` nelle
  regole di validazione di Nova), non 404. I test di «Detach» del custode passano già: Nova accetta
  anche una relazione del modello senza campo.
- Prova in più, non prevista dal piano: tolto `withPivot('id')` dal metodo comune, i tre test di
  «Detach» falliscono; rimesso, passano.

## Bug trovati

### 2026-12-02 — «Detach» in Nova cancella tutti i ruoli della coppia ente-sentiero
Trovato nella challenge. Nova stacca un sentiero cancellando il `pivot` caricato dalla relazione del
campo (`Laravel\Nova\Jobs\DetachResources`). Senza l'`id` della riga, `MorphPivot::delete()`
cancella per ente, sentiero e tipo, quindi tutti i ruoli della coppia. Il frontend non manda
nemmeno `pivots[]`, perché `pivotValue` dell'ID è `null`. Coppie con più di un ruolo: 324 sul dev,
308 su UAT. Si corregge in questo ticket per i sei campi dell'ente ([R6](overview.md#r6)); il campo
«Enti» della traccia ha lo stesso difetto e resta fuori (voce 26 della pagina «Lacune dello shard»).

## Decisioni

### 2026-12-02 — Il custode si esclude per nome, non con l'elenco dei ruoli pubblici
`organizations()` e l'API degli enti saltano il solo ruolo `custode`. Un ruolo non previsto
continua a uscire con il nome del database, come prova il test «porta con il nome salvato nel DB
un ruolo di ente non previsto» (oc:8959).
- **Scartato:** pubblicare solo i ruoli della mappa `ORGANIZATION_ROLES`. Cambierebbe un
  comportamento deciso in oc:8959 senza che il dev l'abbia chiesto. Oggi su dev e UAT ci sono solo
  i cinque ruoli della mappa (query del 2026-12-02).

### 2026-12-02 — Nomi nuovi in inglese accanto a quelli italiani
La relazione nuova è `ecTracksKeeper()` e il metodo comune `ecTracksWithRole()`. Restano accanto a
`ecTracksGestore()` e alle altre quattro, che non si rinominano. Il valore nel database è
`custode`, come gli altri cinque ruoli. L'etichetta del campo passa da `__('Keeper tracks')`.

### 2026-12-02 — Esecuzione nella sessione, senza agenti
Pochi file e task che dipendono l'uno dall'altro (il Task 2 usa la relazione del Task 1).

## Follow-up

- **Lacune dello shard, voce 26:** dal campo «Enti» della traccia «Attach» fallisce e «Detach»
  cancella tutti i ruoli della coppia.
- **Lacune dello shard, voce 14:** lo shard non pubblica i nomi dei ruoli degli enti.
- **Lacune WordPress, voce 9:** i nomi dei ruoli degli enti sono scritti nel child.
- **Identificatori italiani esistenti:** `ecTracksGestore()`, `ecTracksManutentore()`,
  `ecTracksRilevatore()`, `ecTracksOperatore()`, `ecTracksComplessoForestale()` ed `enti()`
  restano con il nome italiano.
