> Ticket: oc:9216
> Overview approvata il 2026-12-22 · impronta `a914543813f0206487e8cd9d5718ae971dc7262b`

# Notes — Attività dei sentieri: separare «Sentieri accessibili» e «Sentieri per tutti»

## Modifiche ai requisiti

- **2026-12-23 — [R2](overview.md#r2) e [R12](overview.md#r12), l'icona si installa ovunque:** «Sentieri
  per tutti» nasce con l'icona `txn-trails-for-everyone`, su ogni ambiente. Prima doveva nascere senza,
  e la proposta restare in locale. Deciso dal dev: entrambe le attività devono avere un'icona.
  Un'icona scelta in Nova continua a non essere toccata.
- **2026-12-23 — [R8](overview.md#r8), il command aggiunge le icone al set:** scrive anche
  `<shard>/json/icons.json` e l'`icons.json` di ogni app. Deciso dal dev, al posto del caricamento a
  mano da `/icons-upload`.

## Divergenze dal piano, task per task

### Task 1, la regola accetta il modello dello shard

`expectedFor()` riceve `App\Models\EcTrack` e non il modello del package: lo richiede già
`InclusivityScore::for()`, da cui la regola dipende.

### Task 2 e 5, due parametri in più nel service

`changesFor()` ha il parametro `$onlyExisting` e `publish()` il parametro `$withConfig`. Il command
deve sapere chi riceverà «Sentieri per tutti» prima di crearla, e il `config.json` lo accoda lui per
ogni app: senza il secondo parametro partirebbe due volte.

### Task 3, il confronto parte da prima del salvataggio

La Resource legge le attività in `beforeUpdate()` e le confronta dopo l'allineamento. Il perché è in
«Bug trovati», prima voce.

### Task 4, la card nuova si cerca in tutta la HOME

La card di `trails-for-everyone` si cerca in ogni carosello di attività, non solo in quello di
`accessible-trails`, e del titolo vecchio cambia solo l'italiano. Il perché è in «Bug trovati».

### Task 6, l'icona sta nel codice e non fra i documenti

I disegni sono in `resources/icons/`, perché il command li legge da lì. Il perché è in «Modifiche ai
requisiti».

### Task 5, il command crea anche accessible-trails

Se `accessible-trails` manca, il command la crea. Su un ambiente senza quell'attività la regola non
avrebbe a cosa applicarsi.

## Bug trovati

Trovati dalla review finale prima del primo commit, e corretti con un test ciascuno.

- **2026-12-22 — Scelta a mano già giusta, traccia non pubblicata:** Nova scrive il campo delle
  attività prima di `afterUpdate()`. Chi compilava i punteggi e selezionava anche «Sentieri per tutti»
  non lasciava niente da allineare, e indice, tile e `config.json` restavano vecchi. Ora si confronta
  con le attività di prima del salvataggio, lette in `beforeUpdate()`.
- **2026-12-22 — `--republish` non trovava chi aveva perso l'attività:** cerca le tracce che ne hanno
  una. Aggiunta l'opzione `--tracks`; gli id pubblicati vanno nel log e, se qualcosa fallisce, il
  command stampa la riga pronta.
- **2026-12-22 — Card della HOME:** la card nuova si raddoppiava se la redazione la spostava in un
  altro carosello, e il titolo inglese scelto dalla redazione veniva sovrascritto.
- **2026-12-22 — Nome di «Sentieri per tutti» corretto dal command** senza ripubblicare le tracce.

Trovato dalla review del ticket, prima del primo commit.

- **2026-12-22 — HOME sovrascritta da un form aperto prima del lancio:** il command scriveva
  `config_home` senza `updated_at`, il dato con cui Nova si accorge che il form è vecchio.

## Decisioni

- **2026-12-23 — Icona di «Sentieri per tutti»:** tre persone sopra due mani aperte, in
  `resources/icons/`. Nel set vanno due versioni: `txn-trails-for-everyone`, in uso perché più vicina a
  ciò che ha chiesto il cliente, e `txn-trails-for-everyone-alt`, con le mani più stilizzate, che il
  dev preferisce. Si cambia dal campo icona dell'attività in Nova. Il disegno riprende l'idea
  dell'immagine indicata nel ticket ma è nostro: quella è un'immagine Pro di Vecteezy.
  **Scartato:** ricalcarla senza licenza; `txn-groups`, già nel set.
- **2026-12-23 — «Sentieri accessibili» tiene `txn-disability-motor`:** è l'icona di oc:9105, il ticket
  non ne chiede un'altra. Il command la aggiunge al set dove manca, perché su dev e UAT era stata
  caricata a mano e in locale non c'era. In produzione non è stato verificato.
- **2026-12-23 — Il command aggiunge e non aggiorna:** un'icona che nel set c'è già non viene
  riscritta, così un ritocco fatto in IcoMoon resta. Prima di scrivere salva una copia,
  `icons-backup-<data>.json`, accanto al set.

- **2026-12-22 — `--tracks` invece di ripubblicare tutto:** [R8](overview.md#r8) resta com'è,
  l'opzione si aggiunge. **Scartato:** ripubblicare ogni traccia dell'app, che accoderebbe un job AWS
  anche per quelle mai toccate.

- **2026-12-22 — `--skip-home` per i rilanci:** una card tolta dalla redazione non si distingue da una
  mai creata, quindi senza l'opzione ricompare. Senza opzioni il command fa ciò che chiede
  [R9](overview.md#r9). **Scartato:** ricordare nel database che la card è già stata creata.

## Follow-up

- **2026-12-22 — Voce «Sentieri per tutti» del menu del sito:** porta ancora a
  `?activity=accessible-trails`. Il dev ne parla con Rubens Garofalo.
- **2026-12-22 — Criterio di «accessibile» più largo** di quello concordato, perché conta anche il
  grado: da comunicare ad Alessio Saba.
- **2026-12-23 — Icona da far vedere ad Alessio Saba** prima della produzione.
- **2026-12-23 — Le icone di `resources/icons/` vanno importate anche nel progetto IcoMoon** del team: un set esportato
  da lì e caricato da `/icons-upload` sostituisce tutto il file, e senza di loro le farebbe sparire.
  Si rimettono rilanciando il command.
- **2026-12-22 — Prima del lancio in produzione** va controllato che `LOG_LEVEL` non sia più alto di
  `info`: con `warning` il log per tornare indietro ([R13](overview.md#r13)) non viene scritto.
