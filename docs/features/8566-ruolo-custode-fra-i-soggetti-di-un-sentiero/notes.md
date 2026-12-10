> Ticket: oc:8566
> Overview approvata il 2026-12-02 · impronta `39977a1d76425a52e35aa6c4515a308626c68868`

# Notes — Ruolo «custode» fra i soggetti di un sentiero

## Modifiche ai requisiti

Nessuna modifica ai requisiti dopo l'approvazione. [R6](overview.md#r6) è nato nella challenge,
prima dell'approvazione del piano, ed è già nell'overview approvata.

Il 2026-12-03 l'overview è stata corretta nei fatti, non nei requisiti. «Cosa cambia» e «Punto di
partenza» dicono perché la select di «Attach» era vuota (il blocco di oc:8932) e quanti sono i
sentieri. «Out of scope» non dice più che dalla traccia «Attach» fallisce: lì non c'è, per il
blocco di oc:8932. I «Moduli toccati» aggiungono il trait di quel blocco. Vedi «Bug trovati»,
2026-12-03.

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
- Due modifiche non previste, emerse dalla prova del dev in Nova locale il 2026-12-03 (vedi «Bug
  trovati»): l'eccezione per la detail view dell'ente in `app/Nova/Concerns/HasMirroredRelations.php`,
  file che il piano non toccava, e `searchable()` sui sei campi di `app/Nova/Ente.php`. Test nuovi
  in `EnteTrackRolesFieldsTest`: la select propone i sentieri, i sei campi sono cercabili, dal
  campo «Enti» del sentiero l'«Attach» resta rifiutato.
- Review interna del 2026-12-03 su `32c1668`: nessun bloccante. Corretto il cleanup sul commento
  del campo «Enti» in `app/Nova/EcTrack.php`, che dava l'eccezione al solo custode: dalla detail
  view dell'ente si collegano tutti e sei i ruoli. Stesso difetto, trovato dopo, nel commento del
  campo «Track custode» in `app/Nova/Ente.php` («si collega solo da qui»): riscritto anche quello.

## Bug trovati

### 2026-12-02 — «Detach» in Nova cancella tutti i ruoli della coppia ente-sentiero
Trovato nella challenge. Nova stacca un sentiero cancellando il `pivot` caricato dalla relazione del
campo (`Laravel\Nova\Jobs\DetachResources`). Senza l'`id` della riga, `MorphPivot::delete()`
cancella per ente, sentiero e tipo, quindi tutti i ruoli della coppia. Il frontend non manda
nemmeno `pivots[]`, perché `pivotValue` dell'ID è `null`. Coppie con più di un ruolo: 324 sul dev,
308 su UAT. Si corregge in questo ticket per i sei campi dell'ente ([R6](overview.md#r6)). Il campo
«Enti» della traccia non ha «Detach», perché il blocco di oc:8932 lo toglie (verificato il
2026-12-03 in Nova locale sul sentiero 40); se un giorno si apre, ha lo stesso difetto (voce 28
della pagina «Lacune dello shard»).

### 2026-12-03 — La select di «Attach» dei sei campi dell'ente è vuota
Trovato dal dev nella prova in Nova locale (ente 93, campo «Track custode»), dopo il rebase su
`develop`. Vale per tutti e sei i campi. Nova costruisce la select con una query corretta, ma poi
scarta ogni traccia con `authorizedToAttach()` della Resource `EcTrack`
(`AttachableController`). Il trait `HasMirroredRelations` di oc:8932 nega quel permesso verso
`Ente`, `EcTrack` ed `EcPoi`, perché quei collegamenti li riscrive l'import. I test passavano
perché mandano direttamente l'«Attach» (`attach-morphed`), che non rifà quel controllo su ogni
traccia. «Detach» invece è disponibile. Il test «propone i sentieri nella select di «Attach»»
riproduce il bug in tutti e sei i campi.
Corretto in `HasMirroredRelations`: il permesso si concede quando la richiesta parte dalla Resource
`Ente` (decisione del 2026-12-03 qui sotto). Il test «non collega un ente dal campo «Enti» del
sentiero» controlla che il lato della traccia resti bloccato: risponde 422, con l'errore di
validazione di Nova sul campo `entes`.

### 2026-12-03 — La select di «Attach» carica tutti i sentieri e impiega minuti
Trovato dopo la correzione precedente, provando in Nova locale. Per ogni sentiero della select
Nova costruisce tutti i campi della Resource `EcTrack` (`resolveAvatarUrl()` e `ID::forResource()`
in `AttachableRelation::formatAttachableResource()`). In locale 170 sentieri impiegano 22 secondi;
su dev sono 776 e su UAT 778 (query del 2026-12-03). Corretto con `searchable()` sui sei campi
della detail view dell'ente, come il campo dei POI della traccia: la select carica solo i sentieri
che corrispondono a ciò che si scrive. Con «Tonara» risponde in poco più di un secondo. Test
«cerca i sentieri nella select di «Attach» invece di caricarli tutti».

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

### 2026-12-03 — Dalla detail view dell'ente si collegano tutti e sei i ruoli
Il blocco dei collegamenti di oc:8932 (`HasMirroredRelations`) si apre solo per i sei campi della
detail view dell'ente, come dicono [R1](overview.md#r1) e [R2](overview.md#r2). Il campo «Enti»
del sentiero e i collegamenti fra sentieri e POI restano in sola lettura. Su dev e UAT un
collegamento fatto a mano sparisce al reset delle 06:00, come già il custode (rischio
dell'overview).
- **Scartato:** aprire solo il campo «Track custode». I cinque ruoli di Drupal sarebbero rimasti
  bloccati, e in produzione, dove l'import non ci sarà, nessuno potrebbe collegare un gestore.
- Tocca un file che l'overview non prevedeva fra i moduli: `app/Nova/Concerns/HasMirroredRelations.php`.

### 2026-12-02 — Esecuzione nella sessione, senza agenti
Pochi file e task che dipendono l'uno dall'altro (il Task 2 usa la relazione del Task 1).

## Follow-up

- **Lacune dello shard, voce 28:** dal campo «Enti» della traccia gli enti non si collegano né si
  staccano, per il blocco di oc:8932. Resta da decidere se in produzione, senza import, serve farlo
  anche dal sentiero; in quel caso il ruolo va scelto nel form e «Detach» deve togliere una riga
  sola. Riscritta il 2026-12-03: prima diceva che «Attach» fallisce e «Detach»
  cancella tutti i ruoli della coppia.
- **Lacune dello shard, voce 14:** lo shard non pubblica i nomi dei ruoli degli enti.
- **Lacune WordPress, voce 9:** i nomi dei ruoli degli enti sono scritti nel child.
- **Identificatori italiani esistenti:** `ecTracksGestore()`, `ecTracksManutentore()`,
  `ecTracksRilevatore()`, `ecTracksOperatore()`, `ecTracksComplessoForestale()` ed `enti()`
  restano con il nome italiano.
