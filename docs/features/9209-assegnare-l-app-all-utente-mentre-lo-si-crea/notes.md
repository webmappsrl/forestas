> Ticket: oc:9209

# Note di lavorazione — forestas

## Modifiche ai requisiti

Nessuna: i sette requisiti di forestas sono stati soddisfatti come scritti. La decisione sul caso
«zero app» riguarda il package e sta nelle sue note.

## Divergenze dal piano

- **Il seeder non è solo riordinato: l'`Editor` si assegna per l'app.** Il piano diceva di
  spostare `syncRoles([Editor])` dopo la creazione dell'app. Spostarlo basta perché l'app venga
  dedotta, ma lascia il risultato all'unicità dell'app: ora l'id si passa, così resta corretto
  anche se un giorno forestas ne avrà due.

- **Un test in più corretto e poi restituito a chi lo possedeva.** `LayerExistingMediaTest` si
  aspettava tre proprietà sulle foto del layer, e portando `wm-package` a `develop` ne trovava
  quattro: `source_media_id`, che il ritaglio usa per ricollegare la foto a quella che
  sostituisce. L'avevo corretto escludendo quella proprietà dal conto, perché il test misura
  cosa resta scritto sulla foto. Al merge è emerso che oc:9184 (PR #133) aveva già risolto lo
  stesso punto in modo diverso, aspettandosi tutte e quattro le voci: ha vinto la sua, che è di
  chi ha scritto quella feature. Git aveva fuso le due correzioni tenendole entrambe — il test
  toglieva la proprietà e poi pretendeva di trovarla, quindi sarebbe stato sempre rosso: il file
  è stato ripreso da `develop` così com'è.

## Decisioni

- La create di `assignables` resta nella migration di oc:9158, che è già girata: la tabella la
  toglie `dropIfExists` nella migration nuova. Non si modifica una migration già applicata.
