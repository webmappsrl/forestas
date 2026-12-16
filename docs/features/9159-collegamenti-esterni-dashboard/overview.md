> Ticket: oc:9159
> Stato: chiusa il 16/12/2026

# Catasto: collegamenti a legacy Drupal, web app e sito WordPress

## Cosa cambia

La dashboard del catasto porta in testa una card con i collegamenti agli altri pezzi della
piattaforma Sardegna Sentieri: il sito Drupal dismesso, tenuto in sola lettura, il sito WordPress e
la webapp, in quest'ordine. Si aprono in una scheda nuova, e gli indirizzi vengono dalla
configurazione dell'ambiente. Dalla stessa dashboard sono state tolte le incongruenze catastali,
che al cliente non servono più.

## Perché

Dopo la migrazione del 15/12/2026 il cliente ha quattro indirizzi da ricordare e nessun punto da
cui partire. Alla call si è deciso di farli partire tutti dal catasto, che è il posto dove entra
per lavorare: «ora dal backend Laravel poi farò una sezione con tutti gli URL, quindi avrete quello
del legacy, quello della web app e quello di WordPress, così concettualmente loggate all'inizio
sempre solo su catasto» (Giuseppe Bonfanti, call del 15/12/2026, 00:22:33).

## Punto di partenza

- Il menu di Nova è `Nova::mainMenu()` in [NovaServiceProvider.php](../../../app/Providers/NovaServiceProvider.php):49,
  e due collegamenti esterni ci sono già: `SUS API documentation` dentro la sezione `Trail registry`
  e `Icons` dentro `Files`. Il ticket prevedeva di aggiungerne lì altri tre; il dev ha scelto la
  dashboard, per non appesantire ancora il menu.
- La dashboard è [Main.php](../../../app/Nova/Dashboards/Main.php), con tre card del package e
  nessun `canSee` per ruolo.
- Degli indirizzi dei tre sistemi, in configurazione ce n'è uno solo: `forestas.website_url`
  ← `FORESTAS_WEBSITE_URL` ([config/forestas.php](../../../config/forestas.php):46), nata per il QR
  code delle schede PDF (oc:8982) e vuota nel `.env` locale. Per la web app e per il legacy non
  esiste nessuna chiave.
- Il legacy risponde oggi su `https://legacy.forestas.maphub.it/`, protetto da autenticazione HTTP
  di base.

## Requisiti

- <a id="r1"></a>**R1** — Dalla dashboard del catasto si raggiungono il legacy Drupal, la web app e
  il sito WordPress, ciascuno in una scheda nuova del browser. La card deve comparire davvero sulla
  dashboard: Nova vi mostra solo le card con `onlyOnDetail` a `false`, e la card del package ce
  l'ha a `true`.
  - Verifica: [MainDashboardTest.php](../../../tests/Feature/Nova/MainDashboardTest.php) › `monta la card dei collegamenti esterni`, `compare sulla dashboard e non solo nelle detail view`
- <a id="r2"></a>**R2** — Ogni indirizzo viene dalla configurazione dell'ambiente: nessuno è scritto
  nel codice, perché locale, dev, UAT e produzione puntano a sistemi diversi.
  - Verifica: [MainDashboardTest.php](../../../tests/Feature/Nova/MainDashboardTest.php) › `mostra i tre collegamenti configurati`
- <a id="r3"></a>**R3** — Un indirizzo non configurato non produce un collegamento, invece di
  mostrarne uno che non porta da nessuna parte; se non ne è configurato nessuno dei tre, la card non
  compare affatto.
  - Verifica: [MainDashboardTest.php](../../../tests/Feature/Nova/MainDashboardTest.php) › `salta il collegamento il cui indirizzo non è configurato`, `non si autorizza quando non ha nessun collegamento da mostrare`
- <a id="r4"></a>**R4** — La card è visibile a chiunque entri in Nova, senza distinzione di ruolo,
  come le altre card della dashboard.
  - Verifica: [MainDashboardTest.php](../../../tests/Feature/Nova/MainDashboardTest.php) › `si costruisce senza errori per ogni ruolo che entra in Nova`
- <a id="r5"></a>**R5** — Le etichette dei tre collegamenti esistono in italiano e in inglese. La
  card non ha titolo.
  - Verifica: [TranslationKeysTest.php](../../../tests/Unit/TranslationKeysTest.php) › `ha in en e it ogni chiave convertita, con il testo italiano di oggi`
- <a id="r6"></a>**R6** — La dashboard non mostra più le incongruenze catastali.
  - Verifica: [MainDashboardTest.php](../../../tests/Feature/Nova/MainDashboardTest.php) › `non mostra più le incongruenze catastali`

## Rischi

- **La card non compare e non lo dice.** `availableCards()` di Nova
  ([ResolvesCards.php](../../../vendor/laravel/nova/src/ResolvesCards.php):17) tiene solo le card con
  `onlyOnDetail === false`; la card del package ce l'ha a `true`. Senza sovrascriverlo, la dashboard
  resta identica a prima, senza errori né log. Mitigato da [R1](#r1), che lo richiede, e dalla sua
  verifica.
- **Rilascio senza configurazione.** `.env-deploy` è la configurazione congelata e `php artisan
  optimize` la cristallizza: se le tre variabili non sono valorizzate sulla macchina prima di quel
  comando, [R3](#r3) fa sparire la card e il rilascio sembra riuscito mentre il cliente non vede
  niente. Mitigato da un passo esplicito nel piano.
- **Valore vuoto contro valore assente.** `FORESTAS_WEBSITE_URL=` esiste già vuota in `.env-example`
  e `.env-deploy`: `config()` restituisce `''`, non `null`. Il controllo di [R3](#r3) va fatto sulla
  stringa ripulita, altrimenti nasce un collegamento con indirizzo vuoto che ricarica la pagina.
- **Il basic auth del legacy davanti a chi non ha le credenziali.** Con [R4](#r4) la card la vedono
  anche Editor, Validator e Contributor: chi non ha le credenziali del legacy riceve la richiesta di
  autenticazione del browser e non sa perché. Resta così per decisione del dev — il basic auth non si
  tocca in questo ticket — e si mitiga con l'etichetta del collegamento, che dice che è il sito
  dismesso.

## Out of scope

- Far passare l'autenticazione del legacy dal catasto: resta il basic auth, con le credenziali date
  alle persone che devono consultarlo. La strada del token validato dal proxy del legacy è stata
  discussa e scartata per ora — è configurazione di un'altra macchina e vorrebbe un ticket suo.
- Le voci di menu: la richiesta iniziale del ticket parlava di menu *oppure* dashboard, e il dev ha
  scelto la dashboard.

## Moduli toccati

Previsti, in questo repo:

- `config/forestas.php` — il gruppo `links` con le tre chiavi `legacy`, `webapp` e `website`
- `.env-example` e `.env-deploy` — le tre variabili, con
  `FORESTAS_LINKS_WEBSITE="${FORESTAS_WEBSITE_URL}"` subito dopo la variabile del QR code:
  l'interpolazione la risolve phpdotenv, leggendo dall'alto
- `app/Nova/Cards/PlatformLinksCard.php` — la sottoclasse della card generica del package, con
  `onlyOnDetail` a `false`, larghezza `1/3` e nessun titolo
- `app/Nova/Dashboards/Main.php` — il montaggio della card in testa, e la rimozione delle
  incongruenze catastali
- `lang/it.json`, `lang/en.json` — le tre etichette
- `tests/Feature/Nova/MainDashboardTest.php` — i test della card

Nel submodule `wm-package`: la card generica e il titolo opzionale, descritti nella sua overview.
Il puntatore del submodule si bumpa dopo il merge di quel branch.
