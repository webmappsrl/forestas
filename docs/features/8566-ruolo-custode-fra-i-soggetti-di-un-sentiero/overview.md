> Ticket: oc:8566
> Stato: approvata il 2026-12-02

# Ruolo «custode» fra i soggetti di un sentiero

## Cosa cambia

Ai cinque ruoli con cui un `Ente` è collegato a un sentiero — gestore, manutentore, rilevatore,
operatore, complesso forestale — se ne aggiunge un sesto, **custode**. L'operatore lo collega dalla
detail view della Resource `Ente`, con un campo `MorphToMany` «Track custode» accanto agli altri
cinque, e dalla stessa detail view ritrova i sentieri di cui l'ente è custode.

Con l'occasione «Attach» funziona per tutti e sei i ruoli. Oggi, dai cinque campi esistenti, la
select di «Attach» è vuota, perché il blocco dei collegamenti di oc:8932 scarta ogni sentiero; e
anche senza il blocco il collegamento partirebbe senza ruolo e il database lo rifiuterebbe. Il
blocco si apre per la sola detail view dell'ente, e la select cerca i sentieri invece di caricarli
tutti. Il ruolo si scrive in un punto solo, comune ai sei campi. Nello stesso punto «Detach» smette di staccare il sentiero dagli altri ruoli
dell'ente: oggi, se l'ente ha due ruoli sullo stesso sentiero, «Detach» da un campo li cancella
tutti e due.

Il custode resta un dato di Nova: non esce nel dettaglio della traccia né nell'API degli enti, quindi
il sito WordPress e le app non lo mostrano.

## Perché

Il format FORES_02 prevede il soggetto custode, «un delegato del soggetto manutentore, che su base
volontaria può prendersi carico delle manutenzioni di un singolo sentiero o di più sentieri». Nel
catasto il ruolo non esiste, e un'istanza che dichiara un custode non ha dove portarlo.

Allo scrum del 02/12 Giuseppe ha chiesto di aggiungerlo: «Con l'implementazione delle PIUS è uscito
un nuovo ruolo, che è il ruolo custode. Questo ruolo non è presente perché non è presente su
Druple» · «Devi fare una modifica molto semplice, cioè aggiungere il ruolo custode» · «Che è questo
ruolo custode keeper». (PIUS e Druple sono la trascrizione di SUS e Drupal.)

L'istanza del SUS il custode lo porta già: è `keeping_subjects`, un elenco facoltativo di soggetti
con nome, email e tipo `organization` o `person` (oc:9039). Il collegamento dei soggetti agli enti
del catasto lo fa l'operatore a mano dopo l'approvazione, e per il custode oggi non può farlo.

Il collegamento a mano serve a tutti i ruoli, non solo al custode: in produzione l'import da
Sardegna Sentieri non ci sarà e lo shard sarà la fonte, quindi gestori e manutentori si
collegheranno da Nova come il custode.

## Punto di partenza

- **La tabella.** `enteables` (`database/migrations/2026_04_02_120002_create_enteables_table.php`)
  ha `ente_id`, `enteable_id`, `enteable_type` e `ruolo`, una stringa `NOT NULL` senza vincoli sui
  valori, con l'unicità su `(ente_id, enteable_id, enteable_type, ruolo)`. Il codice usa cinque
  valori: `gestore`, `manutentore`, `rilevatore`, `operatore`, `complesso_forestale`. Nessuna riga
  `custode`: oggi sul dev le righe sono 1366, su UAT 1055.
- **Le relazioni.** In `app/Models/Ente.php` la relazione `ecTracks()` dà tutti i sentieri
  dell'ente con il pivot `ruolo`; `ecTracksGestore()`, `ecTracksManutentore()`,
  `ecTracksRilevatore()`, `ecTracksOperatore()` ed `ecTracksComplessoForestale()` la filtrano con
  `wherePivot('ruolo', …)`.
- **«Attach» non salva.** `wherePivot` filtra in lettura ma non scrive il ruolo quando si collega
  un sentiero: lo scrive solo `withPivotValue`. Una simulazione con `DB::pretend` di
  `ecTracksGestore()->attach()` produce `insert into "enteables" ("enteable_type", "enteable_id",
  "ente_id")`, senza `ruolo`, che il database rifiuta. Finora i collegamenti li scrive solo l'import.
- **«Detach» cancella tutti i ruoli della coppia.** Nova stacca un sentiero cancellando il `pivot`
  caricato dalla relazione del campo (`Laravel\Nova\Jobs\DetachResources`). Il `pivot` non ha
  l'`id` della riga, quindi `MorphPivot::delete()` cancella per ente, sentiero e tipo, senza il
  ruolo. Con l'ente 1 gestore e complesso forestale del sentiero 40, una simulazione della
  cancellazione dal campo «Track gestiti» toglie tutte e due le righe. Le coppie ente-sentiero con
  più di un ruolo sono 324 sul dev e 308 su UAT.
- **Nova.** `app/Nova/Ente.php` ha un `MorphToMany` per ruolo, «Track gestiti», «Track
  manutentore», «Track rilevatore», «Track operatore», «Track complesso forestale», con etichette
  scritte in italiano nel codice. `app/Nova/EcTrack.php` mostra gli enti del sentiero nel campo
  «Enti», con il ruolo in sola lettura. Il filtro per ruolo sui sentieri (`EcTrackRuoloFilter`) non
  esiste più: l'ha tolto oc:8988.
- **Il blocco dei collegamenti.** oc:8932 ha messo in sola lettura i collegamenti fra contenuti,
  enti compresi, perché l'import li riscrive a ogni giro: il trait
  `app/Nova/Concerns/HasMirroredRelations.php`, sulle Resource `EcTrack` ed `EcPoi`. Dal campo
  «Enti» della traccia non ci sono né «Attach» né «Detach». Dalla detail view dell'ente il bottone
  «Attach» c'è, ma Nova chiede il permesso anche a ogni sentiero della select
  (`AttachableController`), e il blocco li scarta tutti: la select è vuota.
- **La select di «Attach».** I sei campi non sono `searchable()`: la select carica tutti i
  sentieri, e per ognuno Nova costruisce tutti i campi della Resource `EcTrack`. In locale 170
  sentieri impiegano 22 secondi; sul dev sono 776, su UAT 778 (query del 2026-12-03).
- **Il dettaglio della traccia.** `ForestasDetailParts::organizations()` raggruppa gli enti in
  `properties.forestas.organizations` con una chiave inglese per ruolo
  (`ForestasDetailParts::ORGANIZATION_ROLES`); un ruolo che non è in quella mappa esce con il valore
  del database.
- **L'API degli enti.** `EnteController::index()` carica `ecTracks` senza filtro sul ruolo, ed
  `EnteResource` mette in `tracks` ogni sentiero dell'ente con i suoi `roles`, i valori grezzi del
  pivot.
- **Il sito.** Il child di `wp-forestas` scrive i nomi dei cinque ruoli in
  `forestas_dettaglio_ruoli()` e mostra un ruolo che non conosce con il valore grezzo, nel riquadro
  degli enti del dettaglio e nel filtro «Ruolo sui sentieri» della ricerca (oc:9018).
- **L'import.** `SardegnaSentieriImportService::syncEnti()` toglie tutte le righe di un sentiero e
  rimette i cinque ruoli di Drupal; su dev e UAT gira solo `sardegnasentieri:import --reset` alle
  06:00, che fa `TRUNCATE TABLE enteables`.

## Requisiti

- <a id="r1"></a>**R1** — Dalla detail view della Resource `Ente` l'operatore collega un sentiero
  come custode, dal campo «Track custode»: il collegamento si salva con il ruolo `custode`, e il
  campo mostra solo i sentieri di cui l'ente è custode.
- <a id="r2"></a>**R2** — «Attach» funziona per tutti e sei i ruoli della detail view dell'ente:
  ogni campo scrive il proprio ruolo, e un sentiero collegato da un campo compare solo in quello.
  Il ruolo si scrive in un punto solo del modello `Ente`, comune alle sei relazioni.
- <a id="r3"></a>**R3** — Nella detail view della Resource `EcTrack` il campo «Enti» mostra anche il
  custode, con il ruolo `custode`.
- <a id="r4"></a>**R4** — Il custode non esce dallo shard: il dettaglio della traccia
  (`properties.forestas.organizations`) e l'API degli enti (`api/v1/entes`) non lo contengono, e un
  sentiero di cui l'ente è solo custode non compare fra i `tracks` di quell'ente.
- <a id="r5"></a>**R5** — Funziona su dev e su UAT con i dati veri: collegamento del custode e di un
  ruolo esistente dal browser, fatto dall'agente e dal dev, e controllo sul server dopo ogni deploy.
- <a id="r6"></a>**R6** — «Detach» da uno dei sei campi della detail view dell'ente stacca solo il
  ruolo di quel campo: gli altri ruoli della stessa coppia ente-sentiero restano.

## Rischi

- **Su dev e UAT i collegamenti fatti a mano durano fino alle 06:00.** Il reset notturno svuota
  `enteables` e la riempie da Drupal, che il custode non ce l'ha. È voluto, e in produzione l'import
  non ci sarà. Mitigazione: la verifica di [R5](#r5) si fa in giornata, sul server subito dopo il
  deploy.
- **Un ruolo nuovo che sfugge al filtro finisce sul sito con il nome grezzo.** Il child mostra i
  ruoli che non conosce con il valore del database. Mitigazione: [R4](#r4) ha un test sul dettaglio
  della traccia e uno sull'API degli enti.

## Out of scope

- Collegare e staccare enti dal campo «Enti» della traccia, che resta in sola lettura come vuole
  oc:8932: voce 28 della pagina «Lacune dello shard».
- Il custode che è una persona: resta nell'istanza, in `keeping_subjects`. Come custode di un
  sentiero si collegano solo enti.
- Il custode sul sito, nelle app e nelle API, e i nomi dei ruoli pubblicati dallo shard: voce 14
  della pagina «Lacune dello shard» e voce 9 della pagina «Lacune WordPress».
- Modifiche all'import da Sardegna Sentieri e al reset notturno.
- Il collegamento automatico dei soggetti dell'istanza agli enti, che resta manuale (oc:9039).
- L'import della colonna «soggetto custode» del registro catastale, che oc:8540 lascia nel mirror.

## Moduli toccati

Tutti in `forestas`; `wm-package` e `wp-forestas` non si toccano.

- `app/Models/Ente.php` — metodo comune che scrive il ruolo e carica l'`id` del `pivot`,
  `ecTracksKeeper()`, le cinque relazioni esistenti riscritte sul metodo comune
- `app/Nova/Ente.php` — campo `MorphToMany` «Track custode»; i sei campi per ruolo cercabili
  (`searchable()`)
- `app/Nova/Concerns/HasMirroredRelations.php` — il blocco di oc:8932 si apre per la detail view
  dell'ente
- `app/Nova/EcTrack.php` — solo il commento del campo «Enti»
- `app/Support/ForestasDetailParts.php` — `organizations()` senza il custode
- `app/Http/Controllers/Api/EnteController.php` — `tracks` senza il custode
- `lang/it.json`, `lang/en.json` — etichetta del campo
- `tests/Feature/` — collegamento per ruolo dal modello e da Nova, select di «Attach», dettaglio
  della traccia, API degli enti
- `docs/knowledge/` e `CLAUDE.md` — pagina dei ruoli degli enti sui sentieri, custode nelle pagine
  del dettaglio della traccia e dell'API degli enti
