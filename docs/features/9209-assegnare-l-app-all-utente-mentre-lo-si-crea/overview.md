> Ticket: oc:9209
> Stato: fatto

# Il ruolo si registra su un'app — parte di forestas

Il modello e il codice vivono nel package:
[wm-package docs/features/9209-assegnare-l-app-all-utente-mentre-lo-si-crea/overview.md](../../../wm-package/docs/features/9209-assegnare-l-app-all-utente-mentre-lo-si-crea/overview.md).

Qui sta ciò che forestas deve fare: accendere i `teams` di spatie legandoli all'App, applicare la
migration, togliere `assignables` e aggiornare i test.

## Cosa cambia

Per chi usa Nova su forestas cambia una cosa sola, ed è quella che il ticket chiedeva: creando un
utente e dandogli il ruolo, l'utente vede subito le tracce e i POI. Non c'è nessuna app da
scegliere — ce n'è una — e non c'è più nessun «Attach App» né nessun «Role» da compilare.

Tutto il resto risponde come prima: chi è `Administrator` lo è ancora, il menu è quello, l'import
riconosce ancora il ruolo `Editor`.

## Perché

forestas ha una sola app, `Sardegna Sentieri`. È quindi lo shard in cui il passaggio costa meno —
le righe esistenti si allineano da sole — ed è lo shard in cui il difetto è stato misurato il
21/12/2026: utente `EcEditor`, permessi corretti, nessuna riga in `assignables`, liste vuote.

## Punto di partenza

Verificato sul locale il 21/12/2026.

- 1 app (`Sardegna Sentieri`, id 1), 8 utenti (4 `Sus`, 1 `Administrator`, 2 `Editor`, 1
  `EcEditor`), 9 righe in `model_has_roles`, 2 in `assignables`.
- Tutte e 7 le righe di `roles` hanno `app_id` nullo: le definizioni dei ruoli sono condivise.
- `config/permission.php` non era pubblicata: valeva la config di default del pacchetto, con
  `teams` spento.
- `database/migrations/2026_12_21_115929_zz_2026_12_17_000001_assignments_roles_and_permissions.php`
  — la migration pubblicata da oc:9158 che crea `assignables` (con la guardia
  `if (Schema::hasTable('assignables')) return;`), semina il ruolo `EcEditor` e i permessi per
  modello. Già applicata sul locale e su dev, che segue `develop` con `migrate --force`.
- `app/Console/Commands/ImportSardegnaSentieriCommand.php:1172` —
  `if (! $user->hasRole('Editor'))`, un controllo di ruolo in un comando artisan.
- `app/Nova/Actions/CreateSusClient.php:60` e `database/seeders/SardegnaSentieriSeeder.php:28,39`
  — punti che **scrivono** un ruolo fuori da una richiesta web.
- `app/Providers/NovaServiceProvider.php` — sette `hasRole('Administrator')` sui `canSee` del menu.
- `tests/Feature/Nova/AssignedAppsColumnTest.php`, `TrackEntiFieldTest.php`,
  `AppStructureVisibilityTest.php` — tre test che fanno `attach($user->id, ['role' => …])`.
- Prototipo montato e funzionante sul locale: `teams` acceso con `team_foreign_key => 'app_id'`,
  migration applicata, `roles()` sovrascritto. Il prototipo lascia nel repo
  `app/Support/AppTeamResolver.php`, la riga `team_resolver` in `config/permission.php` e la
  migration `database/migrations/2026_12_21_151428_add_teams_fields.php` — lo stub di spatie, con
  il `->default('1')` che [R2](#r2) esclude, **già applicata sul DB locale**. Vanno tolti tutti e
  tre, e il locale ripristinato dal dump, altrimenti la migration del package trova la colonna già
  lì con il default. Dump pre-prototipo in
  `/private/tmp/claude-501/s/712981274277/scratchpad/forestas-pre-teams.dump`.

## Requisiti

- <a id="r1"></a>**R1** — `config/permission.php` è pubblicata e versionata, con i `teams` accesi
  e la chiave dell'ambito chiamata `app_id`.

  **Verifica**: `config/permission.php` è versionata con `'teams' => true` e
  `column_names.team_foreign_key` = `app_id`.

- <a id="r2"></a>**R2** — `model_has_roles` e `model_has_permissions` portano `app_id`, e la
  colonna non ha un valore di default. Le righe esistenti si dividono per genere: quelle dei ruoli
  di contenuto — i due `Editor` e l'`EcEditor` — risultano sull'app 1; quelle dei ruoli che non
  restringono — i quattro `Sus` e l'`Administrator` — sul valore che significa «non dato per
  un'app». Nessuna riga resta senza app, quindi nessun elenco da guardare.

  **Verifica**: migration lanciata sul database reale — `app_id` è `NOT NULL` senza default, la
  chiave primaria è `(app_id, role_id, model_id, model_type)`, e le righe si dividono come
  previsto: `Editor` ed `EcEditor` sull'app 1, `Administrator` e i quattro `Sus` su `App::ANY`.
  Nessuna riga nulla.

- <a id="r3"></a>**R3** — Creando in Nova un utente e dandogli un ruolo che lavora sui contenuti,
  l'utente vede subito le tracce e i POI di `Sardegna Sentieri`, senza riaprire la scheda e senza
  scegliere nessuna app.

  **Verifica**: il percorso di Nova provato per intero — `syncRoles` sul modello non ancora
  salvato, come fa il `fillUsing`, poi `save()` — dà `EcEditor (Sardegna Sentieri)`,
  `can('manage-ec-tracks')` vero e `editableAppIds` `[1]`. Il campo per scegliere l'app non
  compare, perché l'app è una sola.

- <a id="r4"></a>**R4** — Niente è cambiato per chi usa forestas: il menu di Nova,
  l'impersonation e i sette `canSee` degli amministratori rispondono come prima, e il comando di
  import continua a riconoscere il ruolo `Editor`. Chi è owner di un'app continua ad accedervi.

  **Verifica**: in una richiesta il contesto d'app è nullo, quindi le letture rispondono come
  prima — `hasRole('Administrator')` vero per l'admin e falso per l'`Editor`, che resta `Editor`:
  i sette `canSee` del menu non cambiano risposta. Le policy su una traccia danno gli stessi esiti
  di prima per tutti e quattro i ruoli. La suite di forestas è verde, 1047 test.

- <a id="r5"></a>**R5** — Un utente `Sus` non vede nessun contenuto in Nova.

  **Verifica**: il `Sus` non ha `access-nova`, `canEditApp` è falso su ogni app e
  `editableAppIds` è vuoto: sulle 757 tracce ne vede **0**.

- <a id="r6"></a>**R6** — La tabella `assignables` non esiste più nel database di forestas, e
  nessun test la nomina.

  **Verifica**: `assignables` non esiste più nel database dopo la migration, e nessun test la
  nomina: i tre che la usavano ora assegnano il ruolo per l'app.

- <a id="r7"></a>**R7** — forestas non scrive logica propria di autorizzazione: la differenza
  rispetto a prima sta nella config, nelle migration e nel puntatore di `wm-package`. Del prototipo
  non resta niente in repo.

  **Verifica**: i file modificati in forestas sono la config, la migration pubblicata, il seeder,
  i test e il puntatore del submodule. Del prototipo non resta niente: il database è stato
  ripristinato dal dump prima di rilanciare la migration vera.

## Rischi

- **La migration di `assignables` è già girata su dev.** La create è protetta da
  `Schema::hasTable()`, quindi toglierla dal file non toglie la tabella dal database: la cancella
  il `dropIfExists` dentro la migration del package, che ogni shard lancia comunque. Su UAT e
  produzione, che seguono `main`, la tabella non è mai esistita.
- **L'ordine fra config e migration.** Accendere i `teams` senza applicare la migration rompe ogni
  controllo di permesso; applicarla senza accenderli non fa nulla. Sul deploy automatico di dev i
  due passi devono arrivare insieme, e il controllo all'avvio del package deve accorgersene.
- **Il puntatore del submodule.** `develop` di forestas registra `de3d52b7`, il package è a
  `acc95605` (oc:9184) con il bump ancora in PR aperta qui (#133). Va deciso quale dei due arriva
  prima in `develop`.
- **I punti che scrivono ruoli.** `CreateSusClient.php:60` e il seeder girano fuori da una
  richiesta web: con i teams accesi e nessun contesto, `assignRole` è un errore SQL. Li copre il
  metodo del package che impone l'app e, dove ce n'è una sola, la deduce — ma è una dipendenza da
  verificare con un test, non da dare per buona.
- **Una sola app nasconde il caso generale.** Tutto quello che su forestas funziona perché l'app è
  la 1 va provato nel package con due app: qui il verde non dice che il modello regge altrove.

## Out of scope

- Il Catasto Sentieri, gli enti e i ruoli dei sette sportelli non cambiano: cambia dove è scritto
  che un ruolo è stato assegnato per un'app, non quali ruoli esistono.
- Il seeder dei ruoli di forestas
  (`2026_12_17_160000_seed_forestas_roles_and_permissions.php`) resta.

## Moduli toccati

Previsti:

- `config/permission.php` (nuovo, pubblicato, senza la riga `team_resolver` del prototipo)
- `app/Support/AppTeamResolver.php` e `database/migrations/2026_12_21_151428_add_teams_fields.php`
  — da togliere: erano del prototipo
- `database/migrations/…_add_teams_fields.php` (nuovo, dal package)
- `database/migrations/2026_12_21_115929_zz_2026_12_17_000001_assignments_roles_and_permissions.php`
- `app/Nova/Actions/CreateSusClient.php` e `database/seeders/SardegnaSentieriSeeder.php`, se il
  ripiego del package non basta
- `tests/Feature/Nova/AssignedAppsColumnTest.php`
- `tests/Feature/Nova/TrackEntiFieldTest.php`
- `tests/Feature/Nova/AppStructureVisibilityTest.php`
- il puntatore del submodule `wm-package`
