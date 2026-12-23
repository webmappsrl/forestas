# Colonne delle index di EC Tracce, EC POI, Layer ed Enti

## Come funziona oggi

Le index Nova di `EcTrack`, `EcPoi`, `Layer` ed `Ente` mostrano solo le colonne elencate in
`indexColumns()` della Resource, in quell'ordine. Le sceglie il trait
[HasIndexColumns.php](../../app/Nova/Concerns/HasIndexColumns.php).

- **Un campo nuovo non compare nella index da solo**, nemmeno se arriva da `wm-package`: va aggiunto a
  `indexColumns()`.
- **Non si usa `fieldsForIndex()`**, nemmeno in `EcTrack`: la regola oc:8571 di `wm-package`, che lo
  chiede a chi ha il tab DEM, qui non serve perché le colonne le decide `indexColumns()`.
- **Una colonna si indica con l'attribute del campo**, per esempio `properties->forestas->codice`. Un
  campo traducibile si indica con l'attribute che contiene, come `name`. Una classe, come
  `LayerFeatures::class`, prende tutti i campi di quella classe.
- **In EC Tracce «Codice» è il `ref`**, la copia del codice del registro ([catasto-sentieri.md](catasto-sentieri.md)):
  è lo stesso che trova la ricerca della index. Il codice arrivato da Drupal,
  `forestas_registry_code`, si vede nella detail view.
- **`hideFromIndex()` vince sull'elenco**: un campo che Nova esclude dalla index non compare anche se è
  elencato.
- **Le stesse colonne valgono nelle relazioni**, per esempio i sentieri dentro un ente. In più restano
  i campi del pivot, come «Ruolo» negli «Enti» di un sentiero.
- **Eccezione nei layer:** un nuovo campo calcolato o un nuovo `LayerFeatures` del package comparirebbe
  da solo, perché «In Home», «tracce» e «pois» si riconoscono dal tipo.

Quando si cambia l'elenco va cambiato anche
[IndexColumnsTest.php](../../tests/Feature/Nova/IndexColumnsTest.php), che confronta tutte le colonne:
è lui a segnalare un attribute rinominato, che altrimenti farebbe sparire la colonna senza errori.

## Perché così

- **Un elenco di colonne da mostrare, non da nascondere** (oc:9223): Nova porta sulla index ogni campo
  che non sia escluso, anche quelli dentro i tab. Così EC Tracce ed EC POI erano arrivate a 17 colonne,
  molte vuote o uguali su ogni riga.
- **Le colonne si scelgono in `indexFields()`** (oc:9223), fra quelle che Nova ha già preparato: il
  numero di query resta quello di prima.
- **Il `ref` e non il codice completo del registro** (oc:9223): non costa una query per riga, e il
  codice che si legge nella lista è quello che si può cercare.
- **Le stesse colonne anche nelle relazioni** (oc:9223): anche lì serve riconoscere l'elemento, e due
  elenchi per la stessa Resource andrebbero mantenuti separati.

## Come ci siamo arrivati

- **`fieldsForIndex()`** (oc:9223, scartato), il metodo di Nova per scegliere le colonne. Per
  contare i campi dell'anteprima, a ogni riga, Nova chiama sia `fields()` sia `fieldsForIndex()`: i
  campi si costruiscono tre volte invece di due, e su 10 righe EC Tracce passava da 850 a 1240 query
  (database locale, 23/12/2026). In più faceva sparire
  «Ruolo» dagli «Enti» di un sentiero, se dall'elenco mancavano le relazioni.
- **«Codice» da `forestas_registry_code`** (oc:9223, superato nella review): 17 tracce mostravano un
  codice diverso da quello del registro, e un sentiero creato dopo l'import lo aveva vuoto.
- **`hideFromIndex()` sui singoli campi** (oc:9223, scartato): ogni campo aggiunto dal package sarebbe
  tornato nella index.
