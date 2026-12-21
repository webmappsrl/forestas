> Ticket: oc:9158
> Stato: approvato il 2026-12-17

# Piano — forestas

Il meccanismo sta nel package: vedi
[wm-package/docs/features/9158-utenti-nominali-e-tracciabilita/plan.md](../../../wm-package/docs/features/9158-utenti-nominali-e-tracciabilita/plan.md).
Qui c'è solo ciò che è di questo shard. Tutti i file sono in **`forestas`**.

**Ordine vincolante**: prima si merge il package, poi lo shard bumpa il
puntatore del submodule e applica la propria parte nello stesso commit. Al
contrario, un `canSee()` che chiama un metodo non ancora presente nel package
toglie il menu a tutti gli utenti di un ruolo — è già successo.

## 1 — Le due Resource scoperte

- Registrare in `AppServiceProvider` le policy di `User` e di `App`, accanto
  alle sei già presenti. Se la policy standard del package basta, si registra
  quella; si estende in override solo dove forestas chiede qualcosa di diverso.
- Verificare che l'owner dell'app — `forestas@webmapp.it`, che è un `Editor`,
  non un `Administrator` — continui ad aprire e salvare la propria app.
- Il `canSee` del menu resta dov'è: nasconde la voce, e ora la policy chiude
  anche l'indirizzo.
- Copre [R7](overview.md#r7).

## 2 — L'Ente come ambito

- `Ente` dichiara il contratto `Assignable` del package e si registra fra i tipi
  ammessi, con il trait di pulizia.
- `EntePolicy`, nuova: modifica un ente chi ha il permesso **oppure** chi vi è
  assegnato. `indexQuery` della Resource filtra allo stesso modo. Il ramo del
  permesso non è un di più: oggi l'`Ente` non ha policy e tutti passano, quindi
  senza di esso l'assegnazione toglierebbe diritti invece di aggiungerne.
- Migrazione del permesso sugli enti, assegnato ai ruoli che oggi entrano in
  Nova, con la cache di spatie svuotata.
- Il campo per assegnare gli utenti va sulla detail view dell'ente, dove già
  stanno i campi per collegare e scollegare i sentieri. Quelle due azioni
  rientrano nel diritto sull'ente e non toccano le tracce.
- Copre [R5](overview.md#r5) e [R6](overview.md#r6).

## 3 — Il log ristretto

- `config/nova.php`, voce `actions.resource`: la Resource del log diventa
  quella ristretta del package. Se il default del package basta, qui si
  verifica soltanto.
- Copre [R3](overview.md#r3) e [R4](overview.md#r4).

## 4 — Il ruolo dei tecnici

**Da decidere prima di scrivere codice**, perché cambia il resto.

- Se i sette restano `Editor`, entrano anche nel Catasto Sentieri, a meno di
  togliere il permesso al ruolo — e allora non lo vede più nessun `Editor`.
- Se nasce un ruolo nuovo, vanno guardati uno per uno i **dodici** controlli
  `hasRole('Editor')` delle policy del package: dieci **concedono** — media, UGC
  e le tassonomie Target e When — e due **negano**, quelli di `LayerPolicy`. Un
  ruolo diverso perderebbe i primi e guadagnerebbe la creazione e la
  cancellazione dei layer.
- La domanda su chi deve vedere il Catasto è stata girata a Forestas e non
  blocca il resto del lavoro, ma blocca questo punto.

## 5 — I sette utenti

- Sono un dato, non codice: vanno creati con il ruolo deciso al punto 4 e
  assegnati all'app Sardegna Sentieri.
- Chi li crea e come arrivano le credenziali va concordato con Forestas: è la
  condizione perché parta la formazione, e non è stato deciso in call.

## 6 — Prove sullo shard

- Le `Verifica` dei sette requisiti, provate su questo shard e non solo nei test
  del package.
- In particolare: una traccia creata da un tecnico deve comparire nel
  `config.json` rigenerato e nelle API pubbliche. È il punto in cui un errore
  non dà errore, svuota il sito.
