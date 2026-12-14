> Ticket: oc:9129

# Segnalazioni nel wm-package — piano di forestas

> **Nessun commit durante l'esecuzione**: le righe «Commit» sono istruzioni per la chiusura.
> Il codice è nel package (`wm-package/docs/features/9129-…/plan.md`); questo piano copre solo
> lo shard, e si esegue dopo i task del package.

> ⚠️ Nel package la segnalazione si chiama `Report` (tabella `reports`, rotta
> `api/app/{app}/reports`), non `UgcReport`: vedi `wm-package/docs/features/9129-…/notes.md`.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- Prima di lanciare la suite di forestas verificare l'isolamento del DB come da
  `.claude/rules/test.md`; se non è verificabile, chiedere al dev.
- Ordine dei merge: prima la PR del package, poi questa con il puntatore in un commit suo.

### Task 1: Puntatore e migrazioni

Realizza [R1](overview.md#r1).

- [ ] **Step 1:** dopo il merge del package, aggiornare il puntatore di `wm-package`.
- [ ] **Step 2:** `docker exec php-forestas php artisan wm-package:publish-missing-migrations --dry-run`:
  deve elencare i due stub del 2026-12-11; poi senza `--dry-run`.
- [ ] **Step 3:** `php artisan migrate` in locale; il `--dry-run` deve risultare allineato.
- [ ] **Step 4:** commit del puntatore da solo (`chore(oc:9129): puntatore di wm-package con le
  segnalazioni`), poi commit delle migrazioni pubblicate.

### Task 2: Token

Realizza [R2](overview.md#r2).

**Files:** `.env-example` (dopo `WP_API_TOKEN`, riga 182), `.env-deploy` (riga 172),
`docs/knowledge/8965-api-degli-enti-per-il-nuovo-sito-wordpress.md` o la pagina che il sito usa
per i suoi valori, `docs/howto/deploy-automatico.md` («cosa resta a mano»).

- [ ] **Step 1:** in entrambi i template `WM_REPORTS_CLIENT_TOKEN="${WP_API_TOKEN}"`.
- [ ] **Step 2:** verificare in locale con `php artisan tinker --execute="echo config('wm-package.reports.client_token') === config('forestas.wp_api_token') ? 'ok' : 'ko';"` → `ok`.
- [ ] **Step 3:** documentare: la variabile va sui server, e dopo averla impostata o ruotata serve
  `php artisan optimize`.
- [ ] **Step 4:** commit `chore(oc:9129): token delle segnalazioni uguale a quello di WordPress`.

### Task 3: Reset notturno

Realizza [R3](overview.md#r3).

**Files:**
- Modify: `app/Console/Commands/ImportSardegnaSentieriCommand.php` (`resetData()`)
- Test: `tests/Feature/Import/ImportSardegnaSentieriCommandTest.php`

Prima del `TRUNCATE TABLE ec_tracks RESTART IDENTITY CASCADE`, cancellare le righe di `media`
con `model_type` della segnalazione (morph di `UgcReport`) e i loro file, poi lasciare che il
`CASCADE` svuoti `ugc_reports`. Commento in italiano che rimanda agli avvisi e a oc:9129.

- [ ] **Step 1:** test: con una segnalazione con un allegato, dopo il reset `ugc_reports` è vuota
  e non resta nessun media della segnalazione; una segnalazione creata dopo il reset non ha media.
- [ ] **Step 2:** lanciarlo, deve fallire (il media resta).
- [ ] **Step 3:** implementare.
- [ ] **Step 4:** test verde.
- [ ] **Step 5:** commit `feat(oc:9129): il reset notturno azzera le segnalazioni e i loro allegati`.

### Task 4: Verifica in forestas

- [ ] **Step 1:** in Nova locale, App di forestas: accendere le segnalazioni, incollare lo schema
  d'esempio del piano del package, salvare; il `config.json` contiene `reports_enabled` e
  `report_form`.
- [ ] **Step 2:** `curl` con `Authorization: Bearer <WP_API_TOKEN>` su
  `api/app/1/ugc-reports` con un sentiero e un'immagine: 201; la segnalazione compare nel menu
  UGC, nella detail view della EcTrack e, con l'email di un utente, nella sua detail view.
- [ ] **Step 3:** riportare l'App allo stato di prima: la configurazione vera la fa il team a mano
  dopo `main`.
