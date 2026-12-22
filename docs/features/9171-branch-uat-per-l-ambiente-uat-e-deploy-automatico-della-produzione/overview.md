> Ticket: oc:9171
> Stato: chiusa il 2026-12-22 · approvata il 2026-12-22

# Branch uat per l'ambiente UAT e deploy automatico della produzione

## Cosa cambia

Ogni ambiente ha il suo branch e il suo deploy automatico: `develop` aggiorna dev, `uat` aggiorna
UAT, `main` aggiorna la produzione. In produzione il deploy parte dopo i controlli e fa un
backup del database prima delle migration.

Il codice avanza in una sola direzione, `develop` → `uat` → `main`, in fast-forward: in produzione
arriva lo stesso commit provato su UAT.

I controlli del codice sono una sola sequenza, uguale in locale e nelle Actions, e un hook ferma il
push se stile o PHPStan falliscono.

## Perché

UAT e produzione condividono `main`. Il lavoro arriva su UAT senza un punto in cui fermarsi prima
della produzione, e la produzione resta indietro finché qualcuno non la aggiorna a mano, senza che
nulla lo segnali. Dal 15/12/2026 la produzione è la sorgente del dato: un errore durante un deploy
non si recupera più reimportando da Drupal.

## Punto di partenza

- `.github/workflows/deploy.yml` è riutilizzabile: riceve `environment` e `branch`, e sul server fa
  `git pull --ff-only` della punta del branch. `deploy-dev.yml` lo chiama per `develop`,
  `deploy-uat.yml` per `main`. La produzione non ha un workflow.
- `scripts/deploy.sh` esegue `migrate --force` senza un backup. Il package ne pianifica uno
  giornaliero alle 20:00 (`ScheduleServiceProvider`); che giri in produzione non è verificato.
- `release_please.yml` parte dai push su `main` e apre la PR di release verso `main`. La PR #77
  propone la 1.5.0, già pubblicata a mano; la versione registrata è 1.4.0 su `main` e 1.3.0 su
  `develop`.
- `main` ha 27 commit che `develop` non ha, compreso quello del tag `v1.5.0`; il contenuto differisce solo in
  `.release-please-manifest.json`, `CHANGELOG.md` e `config/app.php`.
- `develop` richiede una PR e il check `laravel-tests`; `main` non ha protezioni. Gli environment
  `dev` e `uat` non hanno regole. `webmappsrl` su GitHub è un account utente, non un'organizzazione:
  non può avere team, e le impostazioni del repo le cambia solo quell'account.
- `compose.yml` monta la cartella del repo nel container PHP: il `git pull` rende attivo il codice
  nuovo prima di manutenzione, `composer install` e migration.
- La manutenzione dura circa 5 secondi (deploy su dev del 21/12/2026). Gli 8 minuti di alcuni deploy
  sono l'attesa dell'arresto di Horizon, con il sito già online.

## Requisiti

- <a id="r1"></a>**R1** — Esiste il branch `uat`, e un push su `uat` aggiorna UAT. Un push su `main` non aggiorna più UAT.
  - Non fatto: [messa in opera, branch uat da creare](notes.md#2026-12-22--messa-in-opera-branch-uat-da-creare)
- <a id="r2"></a>**R2** — Un push su `main` avvia il deploy in produzione, con lo stesso `deploy.yml` degli altri ambienti.
  - Non fatto: [messa in opera, primo rilascio in produzione da fare](notes.md#2026-12-22--messa-in-opera-primo-rilascio-in-produzione-da-fare)
- <a id="r3"></a>**R3** — L'environment `prod` su GitHub ha i segreti SSH del server, `APP_NAME=forestas` e `APP_URL=https://catasto.forestas.maphub.it`. Ogni environment accetta deploy solo dal suo branch: `develop` per dev, `uat` per UAT, `main` per la produzione.
  - Non fatto: [messa in opera, environment prod da impostare](notes.md#2026-12-22--messa-in-opera-environment-prod-da-impostare)
- <a id="r4"></a>**R4** — Il push su `main` è la decisione di andare in produzione: il deploy parte da solo, senza approvazione, dopo i controlli e la verifica che il commit sia già passato da `uat`.
  - Verifica: [DeployWorkflowsTest.php](../../../tests/Unit/Deploy/DeployWorkflowsTest.php) › `production deploys on its own only a commit that passed the checks and came from uat`
- <a id="r5"></a>**R5** — Su ogni ambiente, se i test falliscono il deploy non parte, e l'esito arriva nel canale Slack.
  - Verifica: [DeployWorkflowsTest.php](../../../tests/Unit/Deploy/DeployWorkflowsTest.php) › `production deploys on its own only a commit that passed the checks and came from uat`
- <a id="r6"></a>**R6** — `docs/howto/deploy-automatico.md` descrive i tre ambienti, il rilascio in fast-forward, l'hotfix, il ritorno indietro, il ripristino da backup e ciò che resta a mano, da fare prima del push.
  - Verifica: [deploy-automatico.md](../../../docs/howto/deploy-automatico.md) › `Ripristinare il database da un backup`
- <a id="r7"></a>**R7** — `uat` avanza in fast-forward da `develop` e `main` in fast-forward da `uat`, con un push da terminale. Il deploy in produzione rifiuta un commit che non è passato da `uat`, salvo un hotfix dichiarato ([R10](#r10)). Force push e cancellazione dei due branch sono vietati.
  - Non fatto: [messa in opera, protezioni di uat e main da impostare](notes.md#2026-12-22--messa-in-opera-protezioni-di-uat-e-main-da-impostare)
- <a id="r8"></a>**R8** — Il deploy porta sul server il commit su cui sono girati i test, anche se nel frattempo il branch è avanzato. Se il server è già su un commit più recente, il deploy si ferma con un errore.
  - Verifica: [DeployHostScriptTest.php](../../../tests/Unit/Deploy/DeployHostScriptTest.php) › `deploys the requested commit even if the branch moved on`
- <a id="r9"></a>**R9** — In produzione il deploy mette il sito in manutenzione, fa il backup del database e solo dopo aggiorna il codice. Se il backup fallisce, il deploy si ferma e il sito torna online con la versione precedente. Il ripristino da backup è stato provato una volta, fuori dalla produzione.
  - Non fatto: [messa in opera, ripristino del backup da provare](notes.md#2026-12-22--messa-in-opera-ripristino-del-backup-da-provare)
- <a id="r10"></a>**R10** — Un blocco in produzione si può correggere senza pubblicare il lavoro fermo su `uat`: si crea un branch da `main`, girano i test e `main` avanza su quel commit. Poi si riporta `main` in `uat` e `uat` in `develop`, in quest'ordine e con merge commit, mai squash.
  - Verifica: [CheckReleaseOriginTest.php](../../../tests/Unit/Deploy/CheckReleaseOriginTest.php) › `accepts a declared hotfix`
- <a id="r11"></a>**R11** — release-please lavora su `develop` e riparte dalla 1.5.0. Nessun automatismo committa su `main`.
  - Verifica: [.release-please-manifest.json](../../../.release-please-manifest.json) › `1.5.0`
- <a id="r12"></a>**R12** — `docs/howto/deploy-automatico.md` e `CLAUDE.md` riportano la nuova regola sulle migration, al posto di «si modifica la create della tabella»: la `create` si modifica solo finché vive nel branch della feature; dopo il merge in `develop` si aggiunge una migration nuova.
  - Verifica: [CLAUDE.md](../../../CLAUDE.md) › `si modifica solo finché la migration vive nel branch della feature`
- <a id="r13"></a>**R13** — Il branch di default del repo è `develop`: una PR aperta senza scegliere la base non punta alla produzione.
  - Non fatto: [messa in opera, branch di default da cambiare](notes.md#2026-12-22--messa-in-opera-branch-di-default-da-cambiare)
- <a id="r14"></a>**R14** — Se un deploy fallisce dopo aver aggiornato il codice, quello successivo aggiorna comunque WordPress quando il puntatore di `wp-forestas` è cambiato.
  - Verifica: [DeployHostScriptTest.php](../../../tests/Unit/Deploy/DeployHostScriptTest.php) › `updates WordPress after a previous failed deploy`
- <a id="r15"></a>**R15** — I controlli del codice sono una sola sequenza, `scripts/check.sh`, uguale in locale e nelle Actions: stile, PHPStan, migration, test. Il primo che fallisce ferma gli altri. La CI controlla lo stile e non lo corregge con un commit.
  - Verifica: [CheckScriptTest.php](../../../tests/Unit/Deploy/CheckScriptTest.php) › `stops at the first failed check`
- <a id="r16"></a>**R16** — Un hook `pre-push` versionato nel repo controlla stile e PHPStan e ferma il push se falliscono. Lo attiva `composer install`, senza configurazione, e non spegne gli hook personali già presenti.
  - Verifica: [GitHooksTest.php](../../../tests/Unit/Deploy/GitHooksTest.php) › `stops the push at the first failed check`

## Rischi

- **Il primo push su `main` dopo il merge avvia un deploy in produzione.** L'environment `prod` si
  crea prima, con il branch ammesso; i segreti SSH si inseriscono per ultimi, così un avvio
  per errore fallisce senza toccare il server. Se l'environment manca, GitHub lo crea senza protezioni.
- **Il riallineamento iniziale non può essere uno squash.** La PR di questa feature porta `main` in
  `develop` e si chiude con un merge commit, altrimenti il fast-forward resta impossibile.
- **La produzione può essere indietro.** Dal 15/12/2026 in `main` sono entrate tre migration su ruoli
  e permessi. Si controllano commit, checkout e migration sul server e si aggiorna a mano prima del
  primo deploy automatico.
- **Il fermo in produzione si allunga** del tempo del backup, da misurare, e di qualche minuto quando
  cambia il Dockerfile.
- **Una migration fallita lascia il sito in manutenzione** finché qualcuno non interviene: è voluto.
  La procedura sta in `deploy-automatico.md`.
- **Servono le credenziali dell'account `webmappsrl`** per environment, segreti, protezioni
  e branch di default.
- **Il tag di release nasce su `develop`**: una versione rilasciata non è ancora in produzione. I test
  della PR di release vanno avviati a mano.
- **Un push su `main` per sbaglio va in produzione**, se il commit è già in `uat`: rischio accettato
  dal dev, scritto in `deploy-automatico.md`.

## Out of scope

- L'immagine Docker costruita una volta sola e promossa fra gli ambienti: è il passo successivo, in
  un ticket suo.
- I passi di messa in opera propri di WordPress e il backup del suo database. Il deploy aggiorna però
  anche WordPress in produzione, quando cambia il puntatore di `wp-forestas`.
- La regola sulle migration nel `CLAUDE.md` di `wm-package`, che è condiviso fra gli shard.

## Moduli toccati

Tutti nel repo `forestas`, nessun submodule:

- `.claude/rules/deploy-e-configurazione.md`
- `.githooks/pre-push`
- `.github/workflows/dependabot-auto-merge.yml`
- `.github/workflows/deploy-prod.yml`
- `.github/workflows/deploy-uat.yml`
- `.github/workflows/deploy.yml`
- `.github/workflows/fix-php-code-style-issues.yml`
- `.github/workflows/notify-slack.yml`
- `.github/workflows/phpstan.yml`
- `.github/workflows/release_please.yml`
- `.github/workflows/run-tests.yml`
- `.release-please-manifest.json`
- `CHANGELOG.md`
- `CLAUDE.md`
- `composer.json`
- `config/app.php`
- `docs/howto/deploy-automatico.md`
- `docs/howto/messa-in-opera-wordpress-dev.md`
- `docs/howto/messa-in-opera-wordpress-uat.md`
- `docs/knowledge/ambienti-e-import.md`
- `docs/knowledge/gate-pubblicazione-migrazioni.md`
- `phpstan.neon.dist`
- `pint.json`
- `scripts/check-release-origin.sh`
- `scripts/check.sh`
- `scripts/deploy-host.sh`
- `scripts/deploy.sh`
- `scripts/setup-git-hooks.sh`
- `tests/Unit/Deploy/CheckReleaseOriginTest.php`
- `tests/Unit/Deploy/CheckScriptTest.php`
- `tests/Unit/Deploy/DeployHostScriptTest.php`
- `tests/Unit/Deploy/DeployWorkflowsTest.php`
- `tests/Unit/Deploy/GitHooksTest.php`
