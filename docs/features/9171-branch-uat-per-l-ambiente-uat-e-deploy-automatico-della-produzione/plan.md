> Ticket: oc:9171
> Stato: seguito, con le divergenze annotate in notes.md

# Branch uat e deploy automatico della produzione — piano

> **Per chi esegue:** SUB-SKILL richiesta: `superpowers:subagent-driven-development` o
> `superpowers:executing-plans`, task per task. I passi hanno la casella `- [ ]`.

**Obiettivo:** dev, UAT e produzione si aggiornano ognuno dal suo branch; in produzione solo con commit provati su UAT, approvazione e backup.

**Architettura:** lo script remoto esce da `deploy.yml` e diventa `scripts/deploy-host.sh`, che `ssh-action` legge con `script_path` dal commit in rilascio: così si prova con Pest, con repository git temporanei e un finto `docker`. `deploy.yml` resta l'unico workflow di deploy; `deploy-prod.yml` aggiunge il controllo di provenienza e l'avviso di attesa.

**Strumenti:** GitHub Actions, `appleboy/ssh-action@v1.2.0`, Bash, Pest.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- **Nessun commit, `git add` o push durante l'esecuzione.** Il primo commit lo fa il dev. Messaggi: `feat(oc:9171): …`.
- **Il branch di lavoro nasce da `origin/main`, non da `develop`**: `main` contiene già tutto `develop`, e la PR riporta così in `develop` i suoi 27 commit. Prima si controlla che `git rev-list --count origin/main..origin/develop` dia `0`.
- **La PR verso `develop` si chiude con «Create a merge commit», mai squash** ([R7](overview.md#r7)): è un'eccezione alla regola del team.
- Nessun comando sui server e nessuna modifica alle impostazioni GitHub prima della parte B.
- Identificatori in inglese; commenti, messaggi degli script e documentazione in italiano.
- I test nuovi stanno in `tests/Unit/Deploy/`: non usano `RefreshDatabase` e non toccano il database. Prima di lanciarli si legge `.claude/rules/test.md`.

## Attenzione in review

1. Deploy rilanciato sullo stesso commit, dopo un errore: deve ripartire e finire il lavoro (Task 1).
2. Il backup fallisce: il sito torna online con il codice precedente, nessuna migration (Task 1).
3. La build fallisce dopo l'aggiornamento del codice: si torna al commit precedente e il sito torna online (Task 1).
4. Server con un commit che non è antenato di quello in rilascio: errore prima della manutenzione (Task 1).
5. Hotfix lanciato senza dichiararlo: si ferma prima dell'approvazione (Task 3).
6. Deploy rilanciato dopo una migration fallita: un nuovo errore non deve rimettere online un database migrato a metà (Task 1).

---

# Parte A — nel repo

### Task 1: `scripts/deploy-host.sh`

Realizza [R8](overview.md#r8), [R9](overview.md#r9), [R14](overview.md#r14).

**File:** crea `scripts/deploy-host.sh`; test `tests/Unit/Deploy/DeployHostScriptTest.php`.

**Interfacce — produce:** script eseguito sull'host, che legge dall'ambiente `APP_NAME`, `BRANCH`, `DEPLOY_SHA`, `DEPLOY_BACKUP` (`true` o `false`) e `DEPLOY_DIR` (default `/var/www/html/forestas`). Esce con 0 solo se il deploy è completo.

- [ ] **1. Preparare il banco di prova nel file di test.** Una funzione `deployHostSandbox()` crea in una cartella temporanea: un repo «remoto» con i submodule `wm-package` e `wp-forestas`, un clone che fa da server, una copia di `scripts/compose-args.sh` e uno stub di `scripts/wordpress-up.sh` che scrive nel log. In testa al `PATH` sta un finto `docker` che registra gli argomenti in `docker.log`, risponde a `docker inspect` e fallisce sui comandi che contengono `$FAKE_DOCKER_FAIL`. Per i submodule locali serve `protocol.file.allow=always`, passato con `GIT_CONFIG_COUNT`. `afterEach` cancella la cartella.
- [ ] **2. Scrivere i test**, con questi nomi e queste asserzioni:
  - `deploys the requested commit even if the branch moved on` — `HEAD` del server è `DEPLOY_SHA`, non la punta del branch.
  - `runs again on the commit already deployed` — uscita 0, e `scripts/deploy.sh` compare in `docker.log`.
  - `refuses a commit older than the server` e `refuses a diverged server` — uscita diversa da 0, `HEAD` invariato, nessun `artisan down` nel log.
  - `backs up before changing the code` — con `DEPLOY_BACKUP=true` l'ordine nel log è `artisan down`, `wm:backup-run --only-db --disable-notifications`, `build php horizon`, `up -d php`, `scripts/deploy.sh`, `up -d horizon`. Il finto `docker` registra anche `HEAD`: durante il backup è quello vecchio.
  - `brings the previous version back online when the backup fails` — uscita diversa da 0, `HEAD` invariato, `artisan up` nel log, nessun `scripts/deploy.sh`.
  - `restores the previous commit when the build fails` — `HEAD` e submodule `wm-package` tornano ai commit precedenti; con `DEPLOY_BACKUP=true` c'è `artisan up`.
  - `restores the previous commit when the php container does not start` — come sopra, con il fallimento in `up -d php`; se `artisan up` non risponde, `storage/framework/down` viene cancellato.
  - `brings the previous version back online when interrupted` — `TERM` durante il backup: stesso esito.
  - `keeps maintenance when the previous deploy failed during migrations` — `storage/framework/down` esiste già all'avvio e il backup o la build falliscono: uscita diversa da 0, `HEAD` non torna indietro, nessun `artisan up`.
  - `skips maintenance and backup by default` — con `DEPLOY_BACKUP=false` né `artisan down` né `wm:backup-run`.
  - `updates WordPress after a previous failed deploy` — il primo deploy cambia il puntatore di `wp-forestas` e fallisce in `scripts/deploy.sh`; il secondo, sullo stesso commit, lancia `wordpress-up.sh`.
  - `does not touch WordPress when its pointer is unchanged`.
- [ ] **3. Vederli fallire:** `docker exec php-forestas vendor/bin/pest tests/Unit/Deploy` → FAIL, lo script non esiste.
- [ ] **4. Scrivere lo script**, con `set -euo pipefail` e questa sequenza:
  1. `cd "$DEPLOY_DIR"`, `git fetch origin "$BRANCH"`; se `git merge-base --is-ancestor HEAD "$DEPLOY_SHA"` fallisce, messaggio con i due commit e uscita 1;
  2. `SHARD="php-$APP_NAME"` e `source scripts/compose-args.sh`;
  3. si registra se il sito è già in manutenzione (`storage/framework/down`): vuol dire che un deploy precedente può essersi fermato a metà delle migration. Poi un `trap` su `ERR INT TERM HUP`, attivo fino al `docker exec` di `deploy.sh`, con una regola sola:
     - sito online all'avvio: `git reset --keep` al commit precedente, submodule `wm-package` riallineato, sito online (`artisan up`, o cancellazione di `storage/framework/down`), uscita 1;
     - sito già in manutenzione: non si tocca nulla, messaggio esplicito, uscita 1;
  4. solo con `DEPLOY_BACKUP=true`: `artisan down`, poi il backup;
  5. `git merge --ff-only "$DEPLOY_SHA"`, `git submodule update --init wm-package`, `build php horizon`, `up -d php`;
  6. si toglie il `trap`, poi `docker exec "php-$APP_NAME" bash scripts/deploy.sh` e `up -d horizon`. Da qui il sito lo gestiscono i `trap` di `deploy.sh`, che non cambia;
  7. WordPress: si confronta `HEAD:wp-forestas` con il commit scritto in `$(git rev-parse --git-dir)/deployed-wp-forestas` o, se il file manca, con il checkout attuale di `wp-forestas`. Se sono diversi: `git submodule update --init wp-forestas` e `bash scripts/wordpress-up.sh`. Il file si scrive solo dopo il successo.

  I commenti utili oggi in `deploy.yml` (perché si ricostruisce sempre, perché `php` prima di `horizon`) si spostano qui.
- [ ] **5. Vederli passare:** stesso comando → PASS. `bash -n scripts/deploy-host.sh` → nessun output.

### Task 2: `deploy.yml` sul commit testato

Realizza [R1](overview.md#r1), [R8](overview.md#r8).

**File:** modifica `.github/workflows/deploy.yml`, `deploy-uat.yml`; elimina `.github/workflows/dependabot-auto-merge.yml`. `deploy-dev.yml` non cambia.

**Interfacce — consuma:** lo script del Task 1. **Produce:** `deploy.yml` con input `environment`, `branch` e `backup` (`boolean`, default `false`).

- [ ] **1. Modificare i workflow:** `actions/checkout@v4` prima del passo SSH; `script_path: scripts/deploy-host.sh` al posto di `script`; `DEPLOY_SHA: ${{ github.sha }}`; `envs: APP_NAME,BRANCH,DEPLOY_SHA,DEPLOY_BACKUP`. `deploy-uat.yml` passa a `uat`, nel trigger e in `branch`, e il commento in testa non cita più le colonne da aggiungere a mano.
- [ ] **2. `deploy-uat.yml`:** input `backup` di `workflow_dispatch` (`boolean`, default `false`), passato come `${{ inputs.backup || false }}`: serve a provare su UAT lo stesso percorso della produzione.
- [ ] **3. Togliere `dependabot-auto-merge.yml`:** non c'è una configurazione di Dependabot e la run fallisce all'avvio a ogni PR.
- [ ] **4. Verifica:** `actionlint` (Task 6) senza errori nuovi.

### Task 3: `deploy-prod.yml`

Realizza [R2](overview.md#r2), [R4](overview.md#r4), [R5](overview.md#r5), [R7](overview.md#r7), [R10](overview.md#r10).

**File:** crea `.github/workflows/deploy-prod.yml` e `scripts/check-release-origin.sh`; modifica `notify-slack.yml`; test `tests/Unit/Deploy/CheckReleaseOriginTest.php` e `DeployWorkflowsTest.php`.

**Interfacce — produce:** `check-release-origin.sh <sha> <ref> <hotfix>`: esce con 0 se `<sha>` è contenuto in `<ref>` o se `<hotfix>` è `true`, altrimenti con 1 e un messaggio che spiega come dichiarare l'hotfix.

- [ ] **1. Test dello script** su un repo temporaneo: `accepts a commit already in uat`, `refuses a commit never seen in uat`, `accepts a declared hotfix`, `treats an empty hotfix flag as false`.
- [ ] **2. Test del workflow**, letto con `Symfony\Component\Yaml\Yaml`: `production checks the origin before asking for approval` (`deploy.needs` contiene `tests` e `origin`, `backup` è `true`).
  ⚠️ Nessuna approvazione: vedi [notes.md](notes.md#modifiche-ai-requisiti).
- [ ] **3. Vederli fallire, poi scrivere.** Trigger: push su `main` e `workflow_dispatch` con input `hotfix` (`boolean`, default `false`). `concurrency: deploy-prod`, senza cancellazione. Job: `origin` (checkout con `fetch-depth: 0`, poi lo script contro `origin/uat`, con `${{ inputs.hotfix || false }}`), `tests`, `notify-waiting` (dopo i primi due), `deploy`, `notify`.
- [ ] **4. `notify-slack.yml`:** con `deploy_result: waiting` il messaggio è «⏳ Deploy PRODUZIONE in attesa di approvazione», con il link alla run. Se si è fermato `origin`, il messaggio dice «commit non passato da `uat`: se è un hotfix, rilancia con `hotfix`».
  ⚠️ Nessuna approvazione: vedi [notes.md](notes.md#modifiche-ai-requisiti).
- [ ] **5. Vederli passare.** Un hotfix funziona così: il push su `main` si ferma al job `origin`; si rilancia da «Run workflow» su `main` con `hotfix` acceso.

### Task 4: release-please su `develop`

Realizza [R11](overview.md#r11).

**File:** modifica `.github/workflows/release_please.yml`, `.release-please-manifest.json`, `config/app.php`, `CHANGELOG.md`.

- [ ] **1.** Trigger su `develop`. Versione `1.5.0` nel manifest e in `config/app.php`, lasciando il commento `x-release-please-version`. In `CHANGELOG.md` una voce 1.5.0 con la data 2026-11-19 e il link alla release su GitHub.
- [ ] **2. Verifica:** `grep -rn "1\.5\.0" .release-please-manifest.json config/app.php CHANGELOG.md` → tre file.

### Task 5: documentazione

Realizza [R6](overview.md#r6), [R12](overview.md#r12).

**File:** modifica `docs/howto/deploy-automatico.md`, `docs/knowledge/ambienti-e-import.md`, `docs/knowledge/gate-pubblicazione-migrazioni.md`, `.claude/rules/deploy-e-configurazione.md`, `CLAUDE.md`.

- [ ] **1. `deploy-automatico.md`:** tabella dei tre ambienti; rilascio (`git push origin origin/develop:uat`, poi `git push origin origin/uat:main`); cosa controllare prima di approvare; hotfix passo per passo, che comincia rifiutando i deploy in attesa, prova la correzione con una PR verso `main` (solo per i test: `main` avanza con il push, non con il pulsante) e finisce con `main` → `uat` → `develop` in merge commit; ritorno indietro; migration fallita; `composer install` fallito, che si sana rilanciando; ripristino da backup, che dopo un deploy rilanciato usa il file della **prima** run; versione rilasciata ≠ versione in produzione, e avvio a mano dei test sulla PR di release; configurazione di `prod`. I passi a mano dei vecchi primi deploy restano, segnati come tali.
  ⚠️ Nessuna approvazione: vedi [notes.md](notes.md#modifiche-ai-requisiti).
- [ ] **2. Regola sulle migration**, in `deploy-automatico.md` e nelle «Regole del repo» di `CLAUDE.md`: «La `create` di una tabella si modifica solo finché la migration vive nel branch della feature. Dopo il merge in `develop` lo schema si cambia con una migration nuova.» In `gate-pubblicazione-migrazioni.md` l'`ALTER` a mano diventa il comportamento precedente.
- [ ] **3. `ambienti-e-import.md`:** branch di UAT e produzione. **`deploy-e-configurazione.md`:** non spostare il backup dopo l'aggiornamento del codice; niente squash fra `main`, `uat` e `develop`.
- [ ] **4. Verifica:** `grep -rn "modifica la create" docs/howto docs/knowledge CLAUDE.md` → nessun risultato; i link relativi si aprono.

### Task 6: verifica finale

- [ ] `vendor/bin/pest tests/Unit` → PASS; `vendor/bin/phpstan analyse` → 0 errori; `vendor/bin/pint --test tests/Unit/Deploy config/app.php` → PASS.
- [ ] `actionlint` sui workflow, dall'immagine `rhysd/actionlint`: nessun errore nuovo rispetto a `origin/main`.

---

# Parte B — messa in opera

Ogni passo si fa solo dopo che il precedente è riuscito. **[P]** = serve l'account `webmappsrl`. I comandi sui server si concordano con il dev uno per volta.

- [x] **1. Controllare la produzione, in sola lettura:** commit e `git status` del checkout, `migrate:status`, `git submodule status` di `wm-package` e `wp-forestas`, presenza del cron `schedule:run`, ultimo file sul disco `wmdumps`. Se è indietro rispetto a `main`, la si aggiorna a mano come oggi. Anche `wp-forestas` va allineato prima del passo 10, altrimenti il primo deploy ricrea il WordPress pubblico.
- [x] **2. [P] Creare l'environment `prod`** ([R3](overview.md#r3)): revisori, *prevent self-review* spento, solo branch `main`, `APP_NAME` e `APP_URL`. **Non ancora i segreti SSH.**
  ⚠️ Nessuna approvazione: vedi [notes.md](notes.md#modifiche-ai-requisiti).
- [x] **3. [P] Proteggere:** `dev` accetta solo `develop`, `uat` solo `uat`; ruleset su `uat` e `main` con *block force pushes* e *restrict deletions*, senza PR né check obbligatori, che bloccherebbero il fast-forward.
- [x] **4. [P] Branch di default `develop`** ([R13](overview.md#r13)), prima di aprire la PR. GitHub Pages resta su `main`.
- [x] **5. Mergiare la PR in `develop` con un merge commit.** Si aggiorna solo dev. Verificare che `git rev-list --count origin/develop..origin/main` dia `0`, che la nuova PR di release proponga una versione successiva alla 1.5.0, e chiudere la #77.
- [x] **6. Creare `uat` dal commit di quel merge:** `git push origin <sha del merge>:refs/heads/uat`. Parte il deploy di UAT. Poi, sul server, `git branch -m main uat` e `git branch -u origin/uat`: allineano solo il branch locale.
  ⚠️ `uat` creato prima del merge: vedi [notes.md](notes.md#2026-12-22--messa-in-opera-branch-uat-creato).
- [x] **7. Provare su UAT il percorso della produzione:** «Run workflow» di `deploy-uat.yml` con `backup` acceso. Misurare la manutenzione e la durata totale rispetto ai 30 minuti di `command_timeout`.
- [x] **8. Provare il ripristino** in locale, con un backup della produzione: `wm:download-db-backup --latest --s3`, poi `wm:restore-db`. Annotare durata e passi in `deploy-automatico.md`.
- [x] **9. [P] Inserire i segreti SSH di `prod`**, con una chiave generata apposta.
- [x] **10. Primo rilascio:** `git push origin origin/uat:main`. Controllare l'avviso Slack, approvare, verificare sito, Horizon e file di backup. Annotare la durata della manutenzione.
  ⚠️ Nessuna approvazione: vedi [notes.md](notes.md#modifiche-ai-requisiti).
- [ ] **11. Provare il rifiuto:** «Run workflow» di `deploy-prod.yml` da un branch diverso da `main` non deve arrivare al server.
  ⚠️ Non fatto per scelta: vedi [notes.md](notes.md#2026-12-22--nessuna-prova-del-rifiuto-da-un-altro-branch).
