> Ticket: oc:9209
> Stato: in approvazione

# Piano — forestas

I requisiti sono in [overview.md](overview.md). Il grosso del lavoro è nel package
([wm-package plan.md](../../../wm-package/docs/features/9209-assegnare-l-app-all-utente-mentre-lo-si-crea/plan.md)),
che si merge prima: qui restano la configurazione, le migration e i test.

I task 1, 2, 3 **e il puntatore del submodule (task 6)** vanno nello stesso commit e arrivano
insieme su dev. Separati, c'è un momento in cui le colonne esistono e la config non le guarda — o
peggio, la config accende i teams su un package che non ha ancora gli override — e i permessi
rispondono male senza errori.

## 0. Ripulire il prototipo

Sul locale resta il prototipo del 21/12/2026, che non fa parte del lavoro:

- `app/Support/AppTeamResolver.php` — il resolver con ripiego, abbandonato: il ripiego sta nelle
  scritture del package, non nella risoluzione del contesto;
- la riga `team_resolver` in `config/permission.php`;
- `database/migrations/2026_12_21_151428_add_teams_fields.php` — lo stub di spatie, con il
  `->default('1')` che [R2](overview.md#r2) esclude, **già applicata sul database locale**;
- i due utenti di prova (`prova-9209@webmapp.it`, `nova-prova@webmapp.it`) e le righe scritte a
  mano su un'app 2 che non esiste.

Il database locale si ripristina dal dump:
`/private/tmp/claude-501/s/712981274277/scratchpad/forestas-pre-teams.dump`. Senza questo passo la
migration del package trova la colonna già lì con il default, e [R2](overview.md#r2) non è
verificabile in locale.

## 1. `config/permission.php`

Pubblicata (`vendor:publish --tag=permission-config`) e versionata, con `teams` acceso e
`team_foreign_key => 'app_id'` ([R1](overview.md#r1)). Nient'altro modificato rispetto alla config
di default del pacchetto, e nessuna riga `team_resolver`.

## 2. La migration dei teams

Quella del package, applicata qui. Su forestas il backfill non ha casi difficili: c'è una sola
app, e nessuna riga resta senza di che derivarla.

Non vanno però tutte sull'app 1. Delle 9 righe, quelle dei ruoli di contenuto — i due `Editor` e
l'`EcEditor` — vanno sull'app 1; quelle dei quattro `Sus` e dell'`Administrator`, che non
restringono, vanno sul valore di [R13](../../../wm-package/docs/features/9209-assegnare-l-app-all-utente-mentre-lo-si-crea/overview.md#r13),
come su qualsiasi altro shard.

**Verifica:** `model_has_roles` e `model_has_permissions` hanno `app_id`, la colonna **non** ha un
valore di default, le righe si dividono per genere come sopra, e l'elenco delle righe non
derivabili è vuoto ([R2](overview.md#r2)).

## 3. Via `assignables`

`database/migrations/2026_12_21_115929_zz_2026_12_17_000001_assignments_roles_and_permissions.php`
perde la create della tabella ([R6](overview.md#r6)).

Non basta: la create è protetta da `if (Schema::hasTable('assignables')) return;`, quindi dove la
tabella esiste già — il locale e dev — toglierla dal file non la toglie dal database. La cancella
il `dropIfExists` dentro la migration del package (task 1 del suo piano), che ogni shard lancia
comunque: così non serve una migration in più.

Su UAT e produzione, che seguono `main`, la tabella non è mai esistita.

## 4. I punti che scrivono ruoli, e il seeder

`app/Nova/Actions/CreateSusClient.php:60` gira fuori da una richiesta web: lo copre il metodo del
package che impone l'app e, dove ce n'è una sola, la deduce — ma va verificato con un test, non
dato per buono.

`database/seeders/SardegnaSentieriSeeder.php` ha un problema suo: scrive i ruoli alle righe 28 e
39 e crea l'app alla 42. L'`Administrator` della riga 39 non restringe, quindi si registra anche
senza app ([R13](overview.md#r13)); l'`Editor` della riga 28 è un ruolo di contenuto, e per quello
la scrittura senza app deve fallire. Va spostato dopo la creazione dell'app.

**Verifica:** su un database vuoto, `migrate:fresh --seed` arriva in fondo e l'utente
`Sardegna Sentieri` risulta `Editor` sull'app 1.

Lo stesso vale per `app/Console/Commands/ImportSardegnaSentieriCommand.php:1172`
(`if (! $user->hasRole('Editor'))`), che è una lettura: deve rispondere come oggi
([R4](overview.md#r4)).

## 5. Test

- I tre test che fanno `attach($user->id, ['role' => …])` —
  `tests/Feature/Nova/AssignedAppsColumnTest.php`, `TrackEntiFieldTest.php`,
  `AppStructureVisibilityTest.php` — riscritti sul nuovo modello
  ([R6](overview.md#r6)).
- Un utente creato con il solo ruolo vede subito tracce e POI ([R3](overview.md#r3)).
- Un `Sus` non vede nessun contenuto ([R5](overview.md#r5)).
- Il menu di Nova, l'impersonation e i sette `canSee` degli amministratori rispondono come prima,
  e il comando di import riconosce ancora `Editor` ([R4](overview.md#r4)).
- `CreateSusClient` e il seeder girano senza errori, e `migrate:fresh --seed` da vuoto arriva in
  fondo.

Prima di lanciare la suite va verificato l'isolamento del database, come in
[.claude/rules/test.md](../../../.claude/rules/test.md).

## 6. Puntatore del submodule

Nello stesso commit dei task 1-3. `develop` di forestas registra `de3d52b7`; il package locale è a
`acc95605` (oc:9184), con il bump ancora in PR aperta qui (#133). Va deciso quale dei due arriva
prima in `develop`, perché il puntatore di questo lavoro lo porta avanti comunque.

## 7. Il ticket

La `description` di oc:9209 descrive ancora la soluzione di partenza — «via il Role
dell'assegnazione» — che è stata superata. Va riscritta sul modello approvato, in testa, senza
cancellare il testo esistente.
