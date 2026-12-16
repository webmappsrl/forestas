# Ruoli degli enti sui sentieri

Come un ente si collega a un sentiero con un ruolo, da dove si fa in Nova e cosa esce dallo shard.

## Come funziona oggi

### Il dato

- Un collegamento è una riga di `enteables`: `ente_id`, `enteable_id`, `enteable_type` (traccia o
  POI) e `ruolo`, stringa `NOT NULL`, con l'unicità su `(ente_id, enteable_id, enteable_type,
  ruolo)`. Lo stesso ente ha una riga per ogni ruolo che ha sullo stesso sentiero.
- I ruoli sono sei: i cinque di Drupal (`gestore`, `manutentore`, `rilevatore`, `operatore`,
  `complesso_forestale`) e `custode` (oc:8566), che Drupal non ha. Il custode è il soggetto del
  format FORES_02 che si prende cura di uno o più sentieri; nell'istanza del SUS è
  `keeping_subjects`, e l'operatore lo collega a mano a un ente dopo l'approvazione.
- `sardegnasentieri:import --reset` svuota `enteables` e la riempie da Drupal: i collegamenti
  fatti a mano, custode compreso, spariscono. Fino a oc:9139 succedeva su dev e UAT ogni giorno
  alle 06:00; oggi nessun ambiente importa da solo, e in produzione l'import non si lancia
  ([ambienti-e-import.md](ambienti-e-import.md)).

### In Nova

- Dalla detail view della Resource `Ente` si collega e si stacca, con un campo `MorphToMany` per
  ruolo: «Track gestiti», «Track manutentore», «Track rilevatore», «Track operatore», «Track
  complesso forestale», «Track custode».
- Le sei relazioni del modello passano da `Ente::ecTracksWithRole()`. `withPivotValue('ruolo', …)`
  filtra sul ruolo e lo scrive all'«Attach»: `wherePivot()` filtrerebbe soltanto, e il collegamento
  partirebbe senza ruolo. `withPivot('id')` carica l'`id` della riga: senza, «Detach»
  (`Laravel\Nova\Jobs\DetachResources`, `MorphPivot::delete()`) cancella per ente, sentiero e tipo,
  cioè tutti i ruoli della coppia.
- I sei campi sono `searchable()`: la select di «Attach» cerca i sentieri per nome o id. Senza, Nova
  carica tutti i sentieri e costruisce tutti i campi della Resource `EcTrack` per ognuno: in locale
  170 sentieri impiegano 22 secondi, e su dev e UAT sono più di 770.
- Il campo «Enti» della detail view della traccia è in sola lettura, senza «Attach» né «Detach».
  Lo vuole il blocco dei collegamenti di oc:8932 (`App\Nova\Concerns\HasMirroredRelations`, sulle
  Resource `EcTrack` ed `EcPoi`), che vale anche per i collegamenti fra sentieri e POI.

### Cosa esce dallo shard

- Il custode resta in Nova. Non esce nel dettaglio della traccia
  (`ForestasDetailParts::organizations()` lo salta) né nell'API degli enti (`EnteController` lo
  filtra in `ecTracks`): un sentiero di cui l'ente è solo custode non è fra i suoi `tracks`.
- Gli altri cinque ruoli escono come prima: con la chiave inglese in `organizations`, con il valore
  del database in `roles` dell'API degli enti.

## Trappole

- **Nova chiede il permesso anche alla Resource collegata, per ogni voce della select di
  «Attach»** (`AttachableController`, `authorizedToAttach()`). Il blocco di oc:8932 sta sulla
  Resource `EcTrack`, ma svuotava la select anche partendo dall'ente, dove il bottone c'era.
  `HasMirroredRelations::isAttachedFromEnte()` concede il permesso quando la richiesta parte dalla
  Resource `Ente`. Un test che manda l'«Attach» direttamente (`attach-morphed`) non se ne accorge:
  la select va provata con la sua richiesta (`attachable`).
- **Il bus finto di `Bus::fake()` blocca «Detach»**: Nova lo esegue con il job `DetachResources`
  lanciato da `dispatchSync`. Nei test si usa `Bus::fake()->except(DetachResources::class)`.
- **Un ruolo che il sito non conosce esce con il valore del database**: per un ruolo nuovo va deciso
  se pubblicarlo o filtrarlo, come il custode.

## Test

`tests/Feature/Ente/EnteTrackRolesTest.php` (modello),
`tests/Feature/Nova/EnteTrackRolesFieldsTest.php` (richieste di Nova: «Attach», select, «Detach»,
campo «Enti» del sentiero), `tests/Feature/EcTrack/TrackDetailForestasTest.php` e
`tests/Feature/Entes/EnteIndexTest.php` (il custode non esce).
