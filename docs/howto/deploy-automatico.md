# Deploy automatico su dev, UAT e produzione

Ogni ambiente ha il suo branch e si aggiorna da solo con GitHub Actions:

| Ambiente | Server | Parte con |
|---|---|---|
| dev | `dev.forestas` | ogni push su `develop` (`deploy-dev.yml`) |
| UAT | `uat.forestas` | ogni push su `uat` (`deploy-uat.yml`) |
| produzione | `prod.forestas` | ogni push su `main` (`deploy-prod.yml`) |

I tre deploy si lanciano anche a mano: GitHub, Actions, il workflow, «Run workflow», scegliendo il
branch dell'ambiente.

Prima del deploy girano i controlli (`run-tests.yml`): se uno fallisce il deploy non parte. Quali sono,
come si lanciano in locale e cosa controlla l'hook `pre-push`:
[sviluppo-rilascio-e-deploy.md](../knowledge/sviluppo-rilascio-e-deploy.md), che descrive tutto il ciclo.

## Rilasciare

Il codice avanza in una sola direzione, `develop` → `uat` → `main`, e in **fast-forward**: in
produzione va lo stesso commit provato su UAT. Il pulsante di merge di GitHub non fa fast-forward,
quindi si usa un push da terminale:

```bash
git fetch origin
git push origin origin/develop:uat     # aggiorna UAT
# si prova su UAT, poi:
git push origin origin/uat:main        # aggiorna la produzione
```

Se git rifiuta il push, il branch di arrivo ha un commit che l'altro non ha: di solito manca il
ritorno di un hotfix. **Non si forza**: si completa il ritorno (vedi [Hotfix](#hotfix)).

**Il push su `main` è la decisione di andare in produzione**: non c'è un'altra conferma. Il deploy
parte da solo appena passano i controlli e la verifica che il commit sia già in `uat`. Quindi
**prima del push**:

1. fare i passi a mano che il rilascio richiede, a partire dalle variabili nuove nel `.env`
   ([elenco](#cosa-non-fa-e-va-fatto-a-mano));
2. guardare quali migration contiene: `git diff --stat origin/main origin/uat -- database/migrations`.

Ogni deploy in produzione fa il suo backup e la sua breve manutenzione. Due non girano mai insieme:
con più push ravvicinati ne aspetta uno solo, il più recente.

**Una versione rilasciata non è ancora in produzione.** release-please lavora su `develop`: il tag
nasce al merge della sua PR lì. I test di quella PR non partono da soli: vanno avviati dalla sua
pagina, altrimenti non si può mergiare.

## Cosa fa

Il workflow riutilizzabile `deploy.yml` si collega al server via SSH ed esegue
`scripts/deploy-host.sh`, letto dal commit in rilascio:

1. controlla che il server non sia più avanti del commit da pubblicare: in quel caso si ferma;
2. **solo in produzione**, mette il sito in manutenzione e fa il backup del database
   (`wm:backup-run --only-db`, sul disco `wmdumps`);
3. porta il codice al commit testato, non alla punta del branch, e aggiorna `wm-package`;
4. `docker compose build php horizon` (sempre: con la cache è quasi istantanea) e `up -d php`;
5. `scripts/deploy.sh` nel container `php-<APP_NAME>`: dipendenze, svuotamento delle cache, `migrate --force`,
   riavvio di Horizon, con il sito in manutenzione durante quei passi (oc:9142); poi `up -d horizon`;
6. `scripts/wordpress-up.sh`, solo se il puntatore di `wp-forestas` è diverso dall'ultimo
   aggiornato con successo;
7. uno smoke test: `/up` e `/docs/api/sus` devono rispondere.

Alla fine, riuscito o no, l'esito arriva nel canale Slack (`notify-slack.yml`, come su maphub):
test, deploy, commit, autore e link alla run. Si spegne con la variabile di repo
`SLACK_NOTIFICATIONS_ENABLED=false`.

Lo stesso percorso della produzione si prova su UAT con «Run workflow» di `deploy-uat.yml` e
`backup` acceso. Il push su `uat` avvia sempre una run senza backup: la si annulla mentre è ancora ai
controlli e si lancia quella a mano.

**Quanto dura** (misurato il 22/12/2026, rilascio senza migration):

| | Durata |
|---|---|
| controlli | da 8 a 13 minuti |
| sito fermo, con backup | 17 secondi su UAT, circa 10 in produzione |
| sostituzione di Horizon | fino a 8 minuti in più, a sito già online |

Per sapere se il sito è in manutenzione si guarda `/docs/api/sus`: `/up` risponde 200 comunque.

## Se un deploy fallisce

| Dove | Cosa trovi | Cosa fare |
|---|---|---|
| backup, build o avvio di `php` | sito online con la versione precedente | correggere e rilanciare |
| `composer install` | sito online, codice nuovo e dipendenze vecchie | rilanciare subito |
| una migration | sito in manutenzione, Horizon in pausa | correggere la causa, poi rilanciare o fare un [hotfix](#hotfix) |
| smoke test | sito aggiornato ma non risponde | leggere i log del container `php-<APP_NAME>` |

Dopo una migration fallita il sito **resta** in manutenzione anche se il deploy successivo fallisce
prima di arrivarci: rimetterlo online servirebbe il codice nuovo su uno schema a metà. Si rimette
online a mano, con `php artisan up`, solo dopo aver controllato `migrate:status`.

## Hotfix

Solo per un blocco in produzione, quando su `uat` c'è lavoro che non si può ancora pubblicare.

1. Creare il branch da `main` e fare la correzione:
   `git checkout -b hotfix/<nome> origin/main`. Se riguarda `wm-package`, il branch del package
   parte dal commit puntato da `main`, non dalla punta del package.
2. Aprire una PR verso `main`, **solo per far girare i test**: non si usa il pulsante di merge.
3. Portare `main` sulla correzione: `git push origin hotfix/<nome>:main`. La run si ferma al
   controllo di provenienza, e Slack lo segnala come errore: è previsto.
4. Actions, «Deploy produzione», «Run workflow» da `main` con `hotfix` acceso: il deploy parte
   appena passano i test.
5. **Riportare subito la correzione indietro**, in quest'ordine e con merge commit, **mai squash**:
   ```bash
   git fetch origin
   git checkout -B uat origin/uat && git merge --no-ff origin/main && git push origin uat
   ```
   poi una PR da `uat` a `develop`, chiusa con «Create a merge commit». Con uno squash il
   fast-forward successivo verrebbe rifiutato.

## Cosa non fa, e va fatto a mano

Vale per ogni ambiente, produzione compresa, e va fatto **prima** del push, salvo dove il passo
dice dopo il deploy.

- **Le variabili nuove nei `.env`** dei server.
- **I rilasci di WordPress con passi propri**, come `applica --conferma` e `pagine --conferma` di
  `wp-forestas/bin/wordpress-config.sh`: vedi [messa-in-opera-wordpress-uat.md](messa-in-opera-wordpress-uat.md).
- **Il primo deploy che esclude le bozze di Drupal (oc:8999)**, su dev e su UAT: import a mano,
  controllo dello shard e `forget` degli indirizzi puliti delle bozze sul sito, in
  [messa-in-opera-wordpress-uat.md](messa-in-opera-wordpress-uat.md#bozze-fuori-dallimport-oc8999).
- **Il primo deploy delle versioni del JSON della traccia (oc:8997)**, su ogni server:
  **prima del deploy**, scrivere nel `.env` del server `WMFE_TRACK_VERSIONS=legacy,v1`. La
  configurazione non è in cache, ma i worker di Horizon rileggono il `.env` solo quando ripartono,
  cioè al deploy: senza la variabile lo shard continua a scrivere il solo file senza versione,
  senza nessun segnale. Da oc:9139 nessun import parte da solo, quindi i file della `v1` non
  nascono senza un intervento: dopo ogni deploy che introduce una versione nuova si lancia una
  volta l'Action Nova «Update Tracks on AWS» sulla lista delle EC Tracce.
- **Il primo deploy della ricerca per ente (oc:9228)**, su ogni server, **subito dopo il deploy**:
  reindicizzare i percorsi, riscrivere `pois.geojson` e rinnovare la copia dei POI sul sito, in
  [rigenerare-la-ricerca-per-ente.md](rigenerare-la-ricerca-per-ente.md). Senza, la ricerca di un ente
  dà solo i percorsi salvati in Nova dopo il deploy.
- **Il primo deploy del link alla scheda sul sito (oc:9240)**, su ogni server: prima del deploy controllare
  `FORESTAS_WEBSITE_URL`, **in produzione anche il filtro del sito**, e dopo il deploy riscrivere i file delle
  tracce, in [link-alla-scheda-sul-sito.md](link-alla-scheda-sul-sito.md). Senza, la app mostra il link
  solo sulle tracce salvate dopo il deploy.
- **Il primo deploy dell'API degli enti (oc:8965)**, su ogni server, in quest'ordine:
  1. scrivere nel `.env` del server `WP_API_TOKEN` con un valore generato da
     `openssl rand -hex 32`, e passarlo a chi configura il sito WordPress. Lo legge ogni
     richiesta, quindi vale subito; senza token le rotte `api/v1/entes` rispondono 403;
  2. **subito dopo il deploy, prima del prossimo import o salvataggio da Nova**, creare l'indice
     della ricerca degli enti, altrimenti `api/v1/entes/search` risponde 503:
     `docker exec php-forestas php artisan scout:import "App\Models\Ente"`.
     Se un import o un salvataggio da Nova arriva prima, Elasticsearch crea da solo un indice vero
     chiamato `entes`, senza il mapping degli enti, e `scout:import` fallisce perché non può creare
     l'alias con lo stesso nome. Il rimedio è cancellarlo e rilanciare:
     `docker exec php-forestas php artisan scout:delete-index entes`, poi di nuovo `scout:import`;
  3. generare le miniature delle immagini degli enti già importate, che prima di oc:8965 non
     avevano conversioni:
     `docker exec php-forestas php artisan media-library:regenerate "App\Models\Ente" --only-missing --force`
     (`--force` perché il comando chiede conferma in produzione, e UAT gira come `production`);
  4. riscrivere le descrizioni con la loro formattazione, che l'import prima toglieva:
     `docker exec php-forestas php artisan sardegnasentieri:import --only=enti --force`.

## Le migration

**La `create` di una tabella si modifica solo finché la migration vive nel branch della feature.
Dopo il merge in `develop` lo schema si cambia con una migration nuova.** `migrate` non riesegue una
migration già eseguita: una colonna aggiunta alla `create` non arriverebbe sui server, e i test non
se ne accorgerebbero, perché il loro database nasce da zero.

## Il primo deploy della stampa PDF (oc:8982)

- **Prima del deploy**, nel `.env` del server: `WM_PRINT_QUEUE=print` (è anche il default). Il supervisor
  `print` di Horizon c'è sempre; `WM_PRINT_ENABLED` non esiste più e, se è rimasta nel `.env`, si può togliere.
- **Il primo deploy ricostruisce l'immagine** (TeX Live): qualche minuto, entro il `command_timeout`
  di 30m del workflow. Dai deploy successivi la build usa la cache.
- Sull'host servono Docker Compose >= 2.17 (`additional_contexts`) e `bash` (lo script remoto usa
  `source` e array).
- Se la build fallisce il deploy si ferma, e rilanciarlo ricostruisce di nuovo. A mano, sull'host:
  `source scripts/compose-args.sh` (con `SHARD=php-<APP_NAME>`), poi
  `docker compose "${ARGS[@]}" build php horizon`, `up -d php` e `up -d horizon`.
- **Prima del deploy**, nel `.env` del server, la mappa delle schede (oc:9011): `WM_PRINT_MAP_DRIVER=http`,
  `WM_PRINT_MAP_SERVICE_URL=https://origine.tiles.maphub.it/v1/print/map` e il token di Forestas in
  `WM_PRINT_MAP_SERVICE_TOKEN` (sta nel ticket oc:9011 e in `/etc/wm-tiles/print-tokens.json` sull'host di
  wm-tiles). Senza, la mappa è il segnaposto.
- **Prima del deploy**, nel `.env` del server: `FORESTAS_WEBSITE_URL` con il dominio del sito WordPress
  (`https://wp.forestas.dev.maphub.it` su dev, `https://www.sardegnasentieri.it` in produzione). Vuoto: le schede
  escono senza QR code e le tracce senza il link «Scheda completa» nella app (oc:9240).
- **Dopo il deploy**, in Nova: accendere «Print PDF» nel tab `frontend` dell'App (`properties.ec_pdf_enabled`). Nasce
  spenta e nessuna migration la accende: finché resta spenta il pulsante non compare, `/print/...` risponde 404 e l'action non si
  esegue.

## Configurazione una tantum

La fa chi ha l'account `webmappsrl`, proprietario del repo, su GitHub, Settings.

**Environments**, uno per ambiente:

| | `dev` | `uat` | `prod` |
|---|---|---|---|
| Deployment branches | `develop` | `uat` | `main` |
| `APP_NAME` | `forestasdev` | `forestasuat` | `forestas` |
| `APP_URL` | `https://forestas.dev.maphub.it` | `https://forestas.uat.maphub.it` | `https://catasto.forestas.maphub.it` |

Ognuno ha poi i **secret** `SSH_HOST` (l'indirizzo del server), `SSH_USER` (`root`, lo stesso utente
con cui si fa il deploy a mano) e `SSH_KEY` (la chiave privata di deploy). Per `prod` i segreti si
inseriscono **per ultimi**, quando il branch ammesso è già impostato.

**Rules, Rulesets**, su `uat` e `main`: *Restrict deletions* e *Block force pushes*, e nient'altro.
Una PR o un check obbligatorio bloccherebbero il push in fast-forward.

**General**: il branch di default è `develop`, così una PR aperta senza scegliere la base non punta
alla produzione.

**Actions, General**: acceso «Allow GitHub Actions to create and approve pull requests». Senza,
release-please prepara la release ma non riesce ad aprire la sua PR.

**Secrets and variables, Actions**, a livello di repo: il secret `SLACK_WEBHOOK_URL`, il webhook
dell'app Slack che notifica i deploy, lo stesso di maphub se il canale è lo stesso.

La chiave di deploy è una coppia generata apposta, senza passphrase, una per ambiente: la
pubblica va in `/root/.ssh/authorized_keys` del server, preceduta da `restrict` (può solo eseguire
comandi), la privata nel secret `SSH_KEY`. Non si riusa una chiave personale.

## Tornare indietro

Un server non torna a un commit precedente: si pubblica un commit nuovo che annulla la modifica.

- **Su dev e UAT**: revert su `develop`, poi il percorso normale.
- **In produzione, con urgenza**: il revert segue la strada dell'[hotfix](#hotfix). Il ritorno in
  `develop` toglie la modifica anche lì: per ripubblicarla serve il revert del revert.

Il revert non tocca lo schema. `migrate:rollback` annulla l'intero ultimo batch, che può contenere
le migration di più lavori: prima si controlla cosa toglie. Per questo conviene **aggiungere in un
rilascio e togliere in quello successivo**: con le colonne vecchie ancora presenti, il codice
precedente continua a funzionare.

## Ripristinare il database da un backup

È l'ultima risorsa: si perde ciò che è stato scritto dopo il backup, e l'indice di Elasticsearch e i
JSON su AWS non tornano indietro con il database. Dopo un deploy rilanciato vale il backup della
**prima** run: i successivi fotografano lo schema a metà.

```bash
docker exec -it php-<APP_NAME> php artisan down
docker exec -it php-<APP_NAME> php artisan wm:download-db-backup --file=<percorso su wmdumps>
docker exec php-<APP_NAME> php artisan wm:restore-db > /tmp/restore.log 2>&1  # cancella il database, poi importa
grep -E 'ERROR:|FATAL:' /tmp/restore.log                         # non deve trovare nulla
docker exec -it php-<APP_NAME> php artisan migrate --force        # se il dump è più vecchio del codice
docker exec -it php-<APP_NAME> php artisan up
```

- **`wm:restore-db` può dire «completato» anche con errori SQL**: `psql` non si ferma al primo. Per
  questo si controlla l'output.
- **Con un dump più vecchio del codice l'applicazione può non partire** finché non si lancia `migrate`.
  Se la causa del ripristino è una migration, prima si riporta indietro il codice: `migrate` la
  rieseguirebbe.
- **Su dev e UAT `wm:download-db-backup --latest` scarica il dump della produzione**, non il proprio:
  per ripristinare quello dell'ambiente serve `--file`.

Provato in locale il 22/12/2026 con un dump di produzione da 21 MB: 82 secondi.
