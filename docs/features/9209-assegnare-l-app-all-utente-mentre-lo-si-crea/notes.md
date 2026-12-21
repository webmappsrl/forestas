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

- **Un test in più da riscrivere, fuori da quelli previsti.** `LayerExistingMediaTest` si aspetta
  tre proprietà sulle foto del layer. Non è rosso oggi su `main`, perché a quel puntatore del
  submodule `src/Nova/Fields/Images.php` non esiste: lo diventa portando `wm-package` a `develop`,
  cosa che fa questa branch. La quarta proprietà, `source_media_id`, serve al ritaglio per
  ricollegare la foto a quella che sostituisce e dopo il salvataggio non resta su nessun media;
  il test misura cosa resta scritto sulla foto, quindi non la conta.

## Decisioni

- La create di `assignables` resta nella migration di oc:9158, che è già girata: la tabella la
  toglie `dropIfExists` nella migration nuova. Non si modifica una migration già applicata.
