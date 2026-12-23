> Ticket: oc:9216
> Overview approvata il 2026-12-22 · impronta `a914543813f0206487e8cd9d5718ae971dc7262b`

# Notes — Attività dei sentieri: separare «Sentieri accessibili» e «Sentieri per tutti»

## Modifiche ai requisiti

### 2026-12-23 — «Sentieri per tutti» nasce con la sua icona
- **Requisito:** [R2](overview.md#r2)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** entrambe le attività devono avere un'icona, su ogni ambiente.
- **Scartato:** farla nascere senza icona finché il cliente non ne approva una.
- **Testo nuovo:**
  > Esiste l'attività `trails-for-everyone`, «Sentieri per tutti» in italiano e «Trails for everyone» in
  > inglese, con l'icona `txn-trails-for-everyone`. Un'icona scelta dopo in Nova non viene cambiata. Non
  > entra fra le attività delle istanze del Catasto né fra i termini dell'attività primaria.

### 2026-12-23 — Il command riscrive anche l'icons.json delle app
- **Requisito:** [R10](overview.md#r10)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** il frontend legge le icone da lì: senza, la nuova non si vedrebbe.
- **Scartato:** rigenerarlo a mano dall'action di Nova dopo il lancio.
- **Testo nuovo:**
  > Alla fine il command riscrive sempre il `config.json` e l'`icons.json` di ogni app, anche quando non
  > ha trovato niente da cambiare.

### 2026-12-23 — Le icone le aggiunge il command, su ogni ambiente
- **Requisito:** [R12](overview.md#r12)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** il dev ha chiesto di aggiungerle da script, nello stesso formato delle altre, invece di una
  proposta visibile solo in locale.
- **Scartato:** caricare a mano da `/icons-upload` un set esportato da IcoMoon, ambiente per ambiente.
- **Testo nuovo:**
  > Il command aggiunge al set di icone dell'ambiente quelle delle due attività che mancano, più una
  > versione alternativa per «Sentieri per tutti», senza cambiare le altre icone e dopo aver salvato una
  > copia del file. Se il set manca o non si legge, non lo tocca, lascia «Sentieri per tutti» senza icona,
  > completa il resto ed esce con errore.

### 2026-12-23 — Il command mette l'immagine sulla card nuova
- **Requisito:** [R9](overview.md#r9)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** provata su dev, la card senza immagine è un riquadro grigio e sembra un errore; il logo
  «per tutti» restava sulla card degli accessibili.
- **Scartato:** caricarla a mano in Nova dopo il lancio; aggiungere un file nuovo al repo, perché le due
  immagini sono già in tutti gli ambienti.
- **Testo nuovo:**
  > Nella HOME il command rinomina la card di `accessible-trails` in «Sentieri accessibili» se ha ancora
  > il titolo vecchio, e le aggiunge accanto la card «Sentieri per tutti» se manca. Il logo «Sardegna
  > Sentieri per tutti» passa dalla prima alla seconda, e la prima mostra la foto della sua attività; se
  > quella foto non c'è, il logo resta su tutte e due. Un titolo o un'immagine già scelti dalla redazione
  > e le altre card non si toccano.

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

Trovato lanciando il command su dev, dopo la prima PR.

- **2026-12-23 — `horizon:terminate` dal container PHP non fa niente:** Horizon gira in un container suo,
  e da fuori risponde «No processes to terminate». Corretti messaggio del command e documenti.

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
