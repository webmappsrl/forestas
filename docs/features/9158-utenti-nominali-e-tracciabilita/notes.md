> Ticket: oc:9158

# Note di lavorazione — forestas

## Impronta dell'overview approvata

Approvata il 2026-12-17, 7 requisiti ([R1](overview.md#r1)–[R7](overview.md#r7)).
Finché il dev non fa il primo commit la versione approvata non ha un commit a cui ancorarsi: da
lì in poi il confronto si fa con
`git log --diff-filter=A --format=%H -1 -- docs/features/9158-utenti-nominali-e-tracciabilita/overview.md`.

## Modifiche ai requisiti

- **[R6](overview.md#r6) — il permesso per assegnare utenti a un ente è di forestas, non del
  package.** Il requisito approvato diceva «il permesso previsto dal package»; vale invece
  `manage-entes`, che è di forestas. La regola, parole del dev: *«il permesso vive dove vive il
  modello che vuole gestire»*. L'`Ente` è di forestas, quindi anche il permesso che lo governa;
  `manage-assignments` del package resta per gli ambiti del package. L'effetto non cambia —
  `Administrator` ed `Editor` assegnano, il `Technician` no — ma forestas non dipende da un
  permesso del package per una cosa sua.

## Decisioni

- **I tre ruoli del catasto**, come li ha definiti il dev: `Administrator` (noi, può tutto),
  `Editor` (Forestas, il committente: il «quasi admin» — gestisce contenuti ed enti, crea i
  tecnici e li assegna, non tocca ruoli e permessi), `EcEditor` (i sette sportelli del sentiero).

  Il terzo era nato qui come `Technician`, poi il dev ha osservato che il caso non è di forestas:
  *«quello che abbiamo fatto come custom in realtà è un caso d'uso che possiamo avere da altre
  parti»*. È vero anche per il nome — `Technician` è il mestiere presso un cliente, mentre il
  ruolo dice cosa fa nel sistema. Sta ora nel package come `EcEditor`, e nasce nudo: *«EcEditor
  permette di editare tutto ciò che classifichiamo ec, se poi allo stesso utente vogliamo dare
  l'opportunità di modificare i registri aggiungeremo anche il ruolo consono»*. Il Catasto quindi
  non passa di lì: sarà un ruolo a sé, quando servirà.

  Che il ruolo possa nascere nudo lo rende possibile un fatto misurato: le policy EC guardano
  l'assegnazione e non il ruolo, quindi `Technician`, `Contributor` e `Validator` assegnati a
  un'app modificavano tutti e tre la stessa traccia (`prima=false`, `dopo l'assegnazione=true`).
  Il ruolo dice soltanto che quell'utente non ha poteri globali.

  Da ricordare: i ruoli di spatie **sommano** i permessi, non restringono. Un utente con
  `EcEditor` più `Editor` avrebbe tutto di `Editor`: perché il limite valga, i sette devono avere
  quel ruolo e basta.

- **L'`Editor` cancella gli enti.** Prima gliel'avevo negato per coerenza con l'`App`; il dev:
  *«gli editor sono forestas il nostro committente penso che debba avere la facoltà di
  cancellare»*. Resta il legame da ricordare: se un giorno i tecnici diventassero `Editor`,
  erediterebbero anche la cancellazione.

- **`ForestasRolesService` è il punto unico di ruoli e permessi di forestas**, l'equivalente di
  `RolesAndPermissionsService::seedDatabase()` del package. Esiste perché serve in due momenti
  che devono dire la stessa cosa: la migration, che allinea un database esistente, e i test,
  dove il database parte vuoto e le migration girano **prima** che i ruoli esistano — li crea il
  seeder del package, non una migration, quindi una migration che cerca «il ruolo Editor» non
  trova niente e non aggancia nulla. È il motivo per cui `manage-entes` risultava assente in
  test pur esistendo in tabella.

- **Una migration sola, non due.** `Technician` e `manage-entes` erano nate separate; quando il
  contenuto è passato nel service si sono ridotte alla stessa riga, e il dev l'ha fatto notare.
  Il `down()` è vuoto come in `add_editor_role` e `add_contributor_role`: togliere un ruolo già
  assegnato farebbe saltare i vincoli su `model_has_roles`.

- **Ruoli e permessi si creano con una migration**, come già `add_editor_role`,
  `add_contributor_role` e `add_access_nova_permission`. Sono righe di tabella, non schema, ma la
  migration è l'unico meccanismo che gira da solo al deploy su tutti e quattro gli ambienti; un
  seeder andrebbe ricordato a mano, e in produzione è una scrittura manuale sul database.

## Bug trovati

- **L'`Ente` non aveva policy, quindi Nova autorizzava chiunque.** Misurato prima di scrivere la
  policy, sull'ente «CAI sezione di Nuoro»: ogni utente risultava `update=true` e `delete=true`,
  compreso il client programmatico `Sus`. Che oggi lo modifichino in due non era una regola, era
  che in due soli entravano in Nova.

- **Nova chiede alla policy dell'ente il permesso di assegnare**, non a quella dell'utente:
  senza `attachAnyUser`, `attachUser` e `detachUser` su `EntePolicy` un assegnato avrebbe potuto
  assegnare altri al proprio ente.

- **Il ruolo `Sus` non lo crea né una migration né un seeder**: in produzione è stato inserito a
  mano insieme al client, e nel database di test non esiste. Il test che lo riguarda lo crea.
  È esattamente il caso che le migration evitano.

## Follow-up

- **I sette utenti**: chi li crea e come arrivano le credenziali resta da concordare.
- **I 96 test del package che usano `Tests\TestCase` non girano in nessuna CI**: sono esclusi da
  quella del package (userebbero una classe che lì non esiste) e fuori dalle testsuite di
  forestas. È così che un test è rimasto rosso un mese. Si chiude con una testsuite dedicata nel
  `phpunit.xml` di forestas, da fare in un ticket suo.
