> Ticket: oc:9171
> Overview approvata il 2026-12-22 · impronta `79905dc16279e2a546ee399062d004542c8ff46f`

# Notes — Branch uat e deploy automatico della produzione

## Modifiche ai requisiti

### 2026-12-22 — Una sola sequenza di controlli, in locale e nelle Actions
- **Requisito:** [R15](overview.md#r15)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** «un ordine propedeutico locale uguale a quello delle action se non passa php stan non lancio neanche i test e così via». Un job solo nelle Actions, perché GitHub conta come superato un check obbligatorio saltato. Eliminati `phpstan.yml` e `fix-php-code-style-issues.yml`.
- **Testo nuovo:**
  > I controlli del codice sono una sola sequenza, `scripts/check.sh`, uguale in locale e nelle Actions: stile, PHPStan, migration, test. Il primo che fallisce ferma gli altri. La CI controlla lo stile e non lo corregge con un commit.

### 2026-12-22 — Hook `pre-push` per tutto il team
- **Requisito:** [R16](overview.md#r16)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** «deve essere allineato per tutti non solo per me». I 6 commit automatici «Fix styling» esaminati erano identici a ciò che produce il Pint del repo: il formatter non era stato lanciato prima del push.
- **Testo nuovo:**
  > Un hook `pre-push` versionato nel repo controlla stile e PHPStan e ferma il push se falliscono. Lo attiva `composer install`, senza configurazione, e non spegne gli hook personali già presenti.

### 2026-12-22 — Nessuna approvazione prima del deploy in produzione
- **Requisito:** [R4](overview.md#r4)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** «le pr sono gia state controllate» e il push è già il momento in cui «la persona che ha la responsabilita» decide di andare in produzione. Rischio accettato: un push su `main` fatto per sbaglio, con un commit già in `uat`, va in produzione.
- **Testo nuovo:**
  > Il push su `main` è la decisione di andare in produzione: il deploy parte da solo, senza approvazione, dopo i controlli e la verifica che il commit sia già passato da `uat`.

### 2026-12-22 — Slack non annuncia più un'attesa
- **Requisito:** [R5](overview.md#r5)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** conseguenza di [R4](overview.md#r4): non c'è più un'approvazione.
- **Testo nuovo:**
  > Su ogni ambiente, se i test falliscono il deploy non parte, e l'esito arriva nel canale Slack.

### 2026-12-22 — I passi a mano si fanno prima del push
- **Requisito:** [R6](overview.md#r6)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** conseguenza di [R4](overview.md#r4): non c'è più un'approvazione.
- **Testo nuovo:**
  > `docs/howto/deploy-automatico.md` descrive i tre ambienti, il rilascio in fast-forward, l'hotfix, il ritorno indietro, il ripristino da backup e ciò che resta a mano, da fare prima del push.

### 2026-12-22 — Si pubblica il commit testato
- **Requisito:** [R8](overview.md#r8)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** conseguenza di [R4](overview.md#r4): non c'è più un'approvazione.
- **Testo nuovo:**
  > Il deploy porta sul server il commit su cui sono girati i test, anche se nel frattempo il branch è avanzato. Se il server è già su un commit più recente, il deploy si ferma con un errore.

### 2026-12-22 — Hotfix senza deploy in attesa da rifiutare
- **Requisito:** [R10](overview.md#r10)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** conseguenza di [R4](overview.md#r4): non c'è più un'approvazione.
- **Testo nuovo:**
  > Un blocco in produzione si può correggere senza pubblicare il lavoro fermo su `uat`: si crea un branch da `main`, girano i test e `main` avanza su quel commit. Poi si riporta `main` in `uat` e `uat` in `develop`, in quest'ordine e con merge commit, mai squash.

### 2026-12-22 — Messa in opera: branch uat da creare
- **Requisito:** [R1](overview.md#r1)
- **Effetto:** non fatto
- **Decide:** dev
- **Perché:** il branch `uat` si crea dopo il merge della PR (parte B, passo 6). I workflow sono pronti.

### 2026-12-22 — Messa in opera: primo rilascio in produzione da fare
- **Requisito:** [R2](overview.md#r2)
- **Effetto:** non fatto
- **Decide:** dev
- **Perché:** il workflow c'è; il primo push su `main` che lo avvia è il passo 10 della parte B.

### 2026-12-22 — Messa in opera: environment prod da impostare
- **Requisito:** [R3](overview.md#r3)
- **Effetto:** non fatto
- **Decide:** dev
- **Perché:** l'environment `prod`, i segreti e i branch ammessi si impostano con l'account `webmappsrl` (parte B, passi 2, 3 e 9).

### 2026-12-22 — Messa in opera: protezioni di uat e main da impostare
- **Requisito:** [R7](overview.md#r7)
- **Effetto:** non fatto
- **Decide:** dev
- **Perché:** il controllo di provenienza c'è; force push e cancellazione si vietano con i ruleset (parte B, passo 3).

### 2026-12-22 — Messa in opera: ripristino del backup da provare
- **Requisito:** [R9](overview.md#r9)
- **Effetto:** non fatto
- **Decide:** dev
- **Perché:** manutenzione, backup e ritorno alla versione precedente ci sono, con i test; manca la prova di ripristino (parte B, passo 8).

### 2026-12-22 — Messa in opera: branch di default da cambiare
- **Requisito:** [R13](overview.md#r13)
- **Effetto:** non fatto
- **Decide:** dev
- **Perché:** il branch di default si cambia con l'account `webmappsrl` (parte B, passo 4).

### 2026-12-22 — Messa in opera: branch uat creato
- **Requisito:** [R1](overview.md#r1)
- **Effetto:** fatto
- **Decide:** dev
- **Perché:** creato prima del merge della PR, dal commit di `main`, invece che dopo: era già contenuto nella PR, quindi il fast-forward è rimasto possibile.

### 2026-12-22 — Messa in opera: primo rilascio in produzione fatto
- **Requisito:** [R2](overview.md#r2)
- **Effetto:** fatto
- **Decide:** dev
- **Perché:** la 1.6.0, senza migration: sito fermo circa 10 secondi.

### 2026-12-22 — Messa in opera: environment prod impostato
- **Requisito:** [R3](overview.md#r3)
- **Effetto:** fatto
- **Decide:** dev
- **Perché:** chiave SSH generata apposta, che può solo eseguire comandi (`restrict` in `authorized_keys`).

### 2026-12-22 — Messa in opera: uat e main protetti
- **Requisito:** [R7](overview.md#r7)
- **Effetto:** fatto
- **Decide:** dev
- **Perché:** ruleset «uat e main» su GitHub.

### 2026-12-22 — Messa in opera: ripristino del backup provato
- **Requisito:** [R9](overview.md#r9)
- **Effetto:** fatto
- **Decide:** dev
- **Perché:** in locale, 82 secondi, nessun errore SQL. Il dump era più vecchio del codice: è servito `migrate`.

### 2026-12-22 — Messa in opera: branch di default cambiato
- **Requisito:** [R13](overview.md#r13)
- **Effetto:** fatto
- **Decide:** dev
- **Perché:** `develop`.

## Divergenze dal piano, task per task

- **Task 6:** PHPStan segnalava 7 errori in `DeployHostScriptTest.php` (`->not` concatenato dopo `toContain`): asserzioni separate.

## Bug trovati

- **`deploy-host.sh`: con la connessione SSH caduta il ripristino si interrompeva** e il sito restava in manutenzione (trovato dalla revisione finale). Il ripristino ora ignora i segnali; test con l'output chiuso, fallito prima della correzione.
- **Dalla stessa revisione, minori:** messaggio proprio per un commit fuori dal branch dell'ambiente; hook che da un worktree avvisa invece di controllare il codice sbagliato.

- **Pint impiegava 106 secondi in locale**: attraversava `docker/`, 216.000 file di dati dei container senza alcun PHP versionato. Esclusa in `pint.json`: 1 secondo, stessi 315 file controllati.

- **PHPStan falliva a caso in locale** («Unable to create file» sulla cache): `tmpDir` stava nella cartella condivisa fra Mac e container. Riprodotto 2 volte su 3 a cache vuota, 0 su 3 con la cache in `/tmp`. Tolto `tmpDir` da `phpstan.neon.dist`.

## Decisioni

### 2026-12-22 — Branch per ambiente ora, immagine Docker unica dopo
- **Perché:** rifare registry, compose e deploy sui tre server, con la produzione in esercizio da una settimana, è un lavoro molto più ampio. Il fast-forward toglie il difetto principale dei branch per ambiente.
- **Scartato:** passare subito al modello con un branch solo e un'immagine costruita una volta e promossa.

### 2026-12-22 — Autoapprovazione permessa in produzione (superata: [R4](overview.md#r4) modificato, nessuna approvazione)
- **Perché:** il team è piccolo e un'urgenza non deve dipendere da chi è disponibile.
- **Scartato:** *prevent self-review*. Un team GitHub come revisore: `webmappsrl` è un account utente e non può averne.

### 2026-12-22 — release-please su `develop`
- **Perché:** su `main` la PR di release creerebbe un commit che `uat` non ha, e romperebbe il fast-forward.
- **Scartato:** toglierlo e creare le release a mano.

### 2026-12-22 — Nessuna prova del rifiuto da un altro branch
- **Perché:** il passo 11 del piano proverebbe GitHub, non il nostro codice. L'environment `prod` accetta solo `main`, riletto dalle impostazioni.

### 2026-12-22 — Percorso con backup provato su UAT insieme alla 1.6.0
- **Perché:** un giro solo prova il backup e il cambio di commit in manutenzione.

## Follow-up

- **oc:9222** raccoglie ciò che è emerso nella messa in opera: test saltati quando il codice li ha già superati, fasi del deploy visibili nella run, backup di dev e UAT su MinIO, versioni delle actions, backup dei file che fallisce, attesa di Horizon, `wm:restore-db` che non si ferma sugli errori SQL, orologi dei server.

- Immagine Docker costruita una volta sola e promossa fra gli ambienti.
- La stessa regola sulle migration nel `CLAUDE.md` di `wm-package`, e in `wm-package/docs/resources/TrailRegistry.md`, che indica ancora l'`ALTER` a mano.
