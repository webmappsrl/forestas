# Il gate `publish-missing-migrations` in CI

## Stato attuale

`scripts/check.sh migrations`, lanciato in locale e da `.github/workflows/run-tests.yml`, esegue
`php artisan wm-package:publish-missing-migrations --with=trail_registry --dry-run`: fallisce se
uno stub del package non ha corrispondenza nello schema del database, con l'eccezione descritta
nell'ultimo punto qui sotto.

Forestas è il **secondo** repo ad averlo, dopo maphub (che lo ha da oc:8218): non è la coda del
ticket del package, è il primo passo per farne uno standard. (oc:8492)

- `--with=trail_registry` non è strettamente necessario — il flag in `.env-deploy` basterebbe — ma
  rende leggibile cosa quello step controlla. `--with` può solo **aggiungere** domini alla
  verifica, mai toglierne.
- **Se un giorno il dominio Catasto va spento**, va tolto anche `--with=trail_registry`: continua a
  pretendere gli stub di un dominio disattivato, e lascia la pipeline rossa senza una via d'uscita
  evidente.
- Gli stub di un dominio opzionale **non** si pubblicano con `vendor:publish`: la scoperta delle
  migration di Spatie non è ricorsiva, serve
  `php artisan wm-package:publish-migration trail_registry/<stub>`. Il dettaglio è nel package,
  sezione «Migration» di `wm-package/docs/resources/TrailRegistry.md`.
- **Una colonna aggiunta a uno stub già eseguito sfugge al gate.** Se il file pubblicato è
  identico allo stub, il gate dà «allineati» anche quando sul database la colonna manca. In CI non
  succede, perché il database parte vuoto. Per questo, dopo il merge in `develop`, lo schema si
  cambia con una migration nuova e non modificando la `create` (oc:9171): l'`ALTER` a mano, come
  per `rejection_reason`, era la strada di prima che esistesse la produzione. Il dettaglio è nel package,
  sezione «Migration» di `wm-package/docs/resources/TrailRegistry.md`. (oc:8567)
- **Con una colonna rinominata o un `CHECK` allargato il prezzo è più alto, e due posti in più
  vanno allineati a mano.** Vale finché si modifica la `create`, cioè nel branch della feature: dopo
  il merge in `develop` si aggiunge una migration nuova (oc:9171). Una colonna che manca lascia a `null` un campo; una colonna rinominata
  fa fallire **ogni scrittura** che la nomina, quindi rompe anche ciò che prima funzionava. E non
  basta modificare lo stub nel package: va riallineata la **copia pubblicata** in
  `database/migrations/`, perché è da quella che `RefreshDatabase` rimigra — senza, i test
  ricreano lo schema vecchio e falliscono — e va eseguito l'`ALTER` anche su **`forestas_testing`**,
  che la tabella ce l'ha come gli altri database. I `CHECK` poi sfuggono al gate del tutto: estrae
  le colonne dichiarate con `Schema::create`/`Schema::table` e non legge i `DB::statement` che
  aggiungono i vincoli. (oc:9062)

## Cosa ha richiesto accenderlo

Due disallineamenti pregressi, **estranei al catasto**: `create_users_table` (colonne `balance`,
`fiscal_code`, `app_id`) e `zz_2026_07_27_000001_add_surname_to_users_table`. Erano un bug latente,
non solo igiene: `User::$fillable` del package dichiara `surname` e `app_id`, e la rotta
`POST /wallet/buy` (`wm-package/routes/api.php`) legge `users.balance` — colonne che nel database
non esistevano. (oc:8492)

Lo stub `create_users_table` fa `Schema::table`, non `Schema::create`: il nome inganna,
pubblicarlo su una tabella esistente è sicuro.
