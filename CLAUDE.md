# Forestas — CLAUDE.md

Backend Laravel per FoReSTAS (Sardegna). Stack: Laravel 12, PHP 8.4 (`composer.json` richiede
`^8.4`, imposto da `spatie/image` 3.9.10+), PostgreSQL + PostGIS, Nova 5.7.6, Elasticsearch 8,
Redis, Horizon.

## Regole che precedono tutte le altre

**Nessun commit senza richiesta del dev.** Unica eccezione: la chiusura di `wm-plan`, dopo il
primo commit del dev. I subagent non committano mai.

**Il DB reale contiene dati importati da processi lunghi: distruggerli è inaccettabile.** Prima di
lanciare la suite va verificato l'isolamento; se non è verificabile, non si lancia e si chiede
consenso. Le condizioni da controllare sono in [.claude/rules/test.md](.claude/rules/test.md), e
valgono anche per i subagent.

**Non ruotare mai `JWT_SECRET` per revocare un token.** Sembra la soluzione ovvia, ma invalida i
token di *tutti* gli utenti della piattaforma, non solo del client SUS. Un singolo token si revoca
con `JWTAuth::invalidate()` (snippet qui sotto).

## Comandi

```bash
composer format                                  # formattazione codice
docker exec php-forestas composer check          # prima di ogni push: stile, PHPStan, migration, test
composer dev                                     # ambiente locale (serve + horizon + pail + vite)
vendor/bin/pest                                  # test — leggi prima .claude/rules/test.md
vendor/bin/pest --filter=<nome-test>
vendor/bin/phpstan analyse                       # livello 5, baseline in phpstan-baseline.neon

# i container sono <servizio>-forestas: il suffisso viene da APP_NAME nel .env
docker exec -it php-forestas bash
docker exec -it php-forestas php artisan <comando>

php artisan vendor:publish --tag=wm-package-migrations   # migrazioni del package

# Revocare il token del client SUS — NON ruotare JWT_SECRET
docker exec -it php-forestas php artisan tinker --execute="
\Tymon\JWTAuth\Facades\JWTAuth::setToken('<token-da-revocare>')->invalidate(true);
"
```

## Regole del repo

- **Documentazione, commenti e messaggi di commit in italiano.** I termini tecnici restano in
  inglese.
- **Prima di ogni push la sequenza di `scripts/check.sh` deve passare in locale**: è la stessa delle
  Actions e si ferma al primo errore. Un errore si corregge e si riprova in locale, rilanciando solo
  il controllo fallito (`check.sh phpstan`), non con un commit per vedere cosa dice la CI. I test
  partono solo se stile e PHPStan passano. Stile e PHPStan li controlla comunque l'hook `pre-push`
  (`.githooks/`), attivato da `composer install`; chi ha già hook propri lo attiva a mano.
  `--no-verify` solo in emergenza.
- **Le Resource Nova del progetto estendono quelle del package**, non le duplicano.
- **Quando modifichi il `wm-package`, ricorda che è condiviso fra progetti**: è un submodule
  (`wm-package/`), ha un repo e un `CLAUDE.md` propri. Un fatto che vale per chiunque monti il
  package si documenta lì, non qui.
- **La `create` di una tabella si modifica solo finché la migration vive nel branch della feature.**
  Dopo il merge in `develop` lo schema si cambia con una migration nuova: la produzione ha dati
  permanenti e `migrate` non riesegue ciò che ha già eseguito.
- **Il codice avanza `develop` → `uat` → `main` in fast-forward**, con un push da terminale e mai con
  uno squash, che impedirebbe il fast-forward successivo; un push su `main` avvia il deploy in produzione. Come si rilascia:
  [docs/howto/deploy-automatico.md](docs/howto/deploy-automatico.md).
- **Non rilasciare in produzione finché `wp-forestas` non ha il filtro previsto per «Scheda completa»**
  (oc:9240): [docs/howto/link-alla-scheda-sul-sito.md](docs/howto/link-alla-scheda-sul-sito.md).
- **`sardegnasentieri:import` è deprecato in tutto e per tutto: il suo codice non si modifica, per
  nessun motivo, e `SardegnaSentieriImportService` non si usa per sviluppo nuovo** (oc:9182). Drupal viene dismesso e la sorgente del dato è forestas; una funzionalità nuova va in un
  command a sé. Nemmeno il flusso GeoHub del package è usato qui — vedi le trappole sull'import.
- **Non usare `scripts/wordpress-reset.sh` in produzione**: cancella database e file di WordPress,
  che lì sono permanenti. Su UAT si lancia a mano: il ciclo giornaliero non è ancora attivo (oc:8711,
  oc:8717).
- **Il deploy automatico lancia `scripts/wordpress-up.sh` quando cambia il puntatore di
  `wp-forestas`.** Se il puntatore arriva sull'host in un altro modo, va lanciato a mano: altrimenti i
  container WordPress restano vecchi e un compose rotto emerge solo al primo riavvio della macchina,
  bloccando l'intero shard (oc:8711).

## Trappole

Regole path-scoped, si caricano quando tocchi i file corrispondenti:

| Soggetto | Dove |
|---|---|
| Import da Sardegna Sentieri, `--reset`, nessuno scheduling | [.claude/rules/import-sardegna-sentieri.md](.claude/rules/import-sardegna-sentieri.md) |
| Nova: gate, menu, trait, policy | [.claude/rules/nova.md](.claude/rules/nova.md) |
| Test e isolamento del database | [.claude/rules/test.md](.claude/rules/test.md) |
| Deploy, `.env` e cache della configurazione, CI, licenza Nova | [.claude/rules/deploy-e-configurazione.md](.claude/rules/deploy-e-configurazione.md) |

Le trappole del dominio Catasto Sentieri stanno nel package: sezione «Trappole» di
`wm-package/docs/resources/TrailRegistry.md`.

## Conoscenza

| Argomento | Cosa copre | Pagina |
|---|---|---|
| Catasto Sentieri su Forestas | il registro come fonte del codice e il `ref` che lo segue, le 8 tracce con i cartelli sbagliati, valori di configurazione di questo shard, cifre di go-live | [docs/knowledge/catasto-sentieri.md](docs/knowledge/catasto-sentieri.md) |
| Gate di pubblicazione migrazioni | `publish-missing-migrations` in CI, stub dei domini opzionali | [docs/knowledge/gate-pubblicazione-migrazioni.md](docs/knowledge/gate-pubblicazione-migrazioni.md) |
| Il client SUS | cosa può raggiungere, creazione e rotazione, revoca dei token | [docs/knowledge/client-sus.md](docs/knowledge/client-sus.md) |
| Identifier di `TaxonomyWhere` | da dove deriva, dove vivono i suoi test | [docs/knowledge/import-taxonomy-where.md](docs/knowledge/import-taxonomy-where.md) |
| L'import è asincrono | il comando accoda e ritorna, quando parte il ricalcolo delle anomalie, cosa succede con i job falliti, il `config.json` da rigenerare a mano dopo un import | [docs/knowledge/import-asincrono-e-anomalie.md](docs/knowledge/import-asincrono-e-anomalie.md) |
| Valori tecnici dei sentieri | l'import non scrive `manual_data` né calcola il DEM, e perché; l'eccezione del DEM scritto da `forestas:assign-high-routes` | [docs/knowledge/8641-import-sardegna-sentieri-non-scrive-manual-data.md](docs/knowledge/8641-import-sardegna-sentieri-non-scrive-manual-data.md) |
| Registro catastale | come si legge il foglio Google, come le righe si agganciano ai codici, quali anomalie produce, i fogli che non si scaricano saltati con un ERROR, il reindex dei percorsi a cui scrive i km | [docs/knowledge/registro-catastale.md](docs/knowledge/registro-catastale.md) |
| Messa in sicurezza PHP2Shell | Dockerfile sorgente dell'immagine PHP dello shard e cosa è specifico di forestas rispetto alla procedura del package | [docs/knowledge/8833-messa-in-sicurezza-php2shell.md](docs/knowledge/8833-messa-in-sicurezza-php2shell.md) |
| Ambienti e import | locale, dev, UAT e produzione (dal 15/12/2026), dati permanenti ovunque, nessun import automatico, perché l'import non si lancia in produzione, perché c'è un branch per ambiente e nessuna approvazione prima del deploy in produzione | [docs/knowledge/ambienti-e-import.md](docs/knowledge/ambienti-e-import.md) |
| Sviluppo, rilascio e deploy | l'intero ciclo da locale a produzione: branch e ambienti, controlli in locale e in CI, hook `pre-push`, PR, versioni con release-please, rilascio in fast-forward, cosa succede sul server, cosa torna indietro da solo quando un deploy fallisce, backup | [docs/knowledge/sviluppo-rilascio-e-deploy.md](docs/knowledge/sviluppo-rilascio-e-deploy.md) |
| Copia del DB Drupal | fonte dell'import; accesa dal compose su UAT, a mano in locale; come si interroga, schema Drupal, il record completo che l'import legge, come replica le API, bozze e traduzioni in bozza escluse, da dove viene ogni campo, dove l'import corregge le API | [docs/knowledge/copia-database-drupal.md](docs/knowledge/copia-database-drupal.md) |
| WordPress nello shard | submodule `wp-forestas`, include nei compose, i due `.env`, aggiornare e azzerare WordPress | [docs/knowledge/wordpress-nello-shard.md](docs/knowledge/wordpress-nello-shard.md) |
| Filtri della lista EC Tracce | layer con le tracce associate (regola a quattro passi), come l'import mette le tracce nei layer, aree catastali come multiselect, `--reset` e `layerables`, il filtro Attività dopo che i tipi di percorso sono passati ai termini | [docs/knowledge/8806-filtro-ec-tracce.md](docs/knowledge/8806-filtro-ec-tracce.md) |
| Colonne delle index di EC Tracce, EC POI, Layer ed Enti | solo le colonne elencate in `indexColumns()` (un campo nuovo non compare finché non lo si aggiunge), perché non `fieldsForIndex()`, «Codice» di EC Tracce che è il `ref` del registro, le stesse colonne nelle relazioni | [docs/knowledge/9223-nascondere-colonne-superflue-index-nova.md](docs/knowledge/9223-nascondere-colonne-superflue-index-nova.md) |
| Dettaglio della traccia: dati di Forestas | `properties.forestas` costruito in uscita (registro, inclusività, allegati, video, enti, sentieri correlati con i dati della card, download), roadbook nei Blocchi Dettaglio, `layer_name`, nid di Drupal in `forestas` e nell'indice, crediti foto con le foto, chiavi tolte, `EC_TRACK_MODEL`, `url_en` per i vecchi link inglesi | [docs/knowledge/dettaglio-della-traccia-dati-forestas.md](docs/knowledge/dettaglio-della-traccia-dati-forestas.md) |
| Dettaglio del POI: dati di Forestas | rotta `api/ec/poi/{id}` sostituita in forestas, `properties.forestas` dei POI (con il nid di Drupal, anche in `pois.geojson`), percorsi del POI calcolati per vicinanza in `ec_poi_ec_track` (anche POI correlati delle tracce), `url_en` | [docs/knowledge/dettaglio-del-poi-dati-forestas.md](docs/knowledge/dettaglio-del-poi-dati-forestas.md) |
| Classificazioni e inclusività | come nascono famiglie e termini, mappatura dei termini Drupal, dati manuali e importati, punteggio e soglie, reindex, i nomi delle attività decisi da `ACTIVITY_NAMES` e non più dall'import, nomi e icone concordati con Forestas (icone `txn-disability-*`) che il comando riscrive a ogni import, «Alte vie» come attività dello shard assegnata da `forestas:assign-high-routes`, «Sentieri accessibili» e «Sentieri per tutti» che seguono i dati di inclusività al salvataggio in Nova e con `forestas:align-inclusivity-activities` | [docs/knowledge/classificazioni-e-inclusivita.md](docs/knowledge/classificazioni-e-inclusivita.md) |
| Ruoli degli enti sui sentieri | i sei ruoli in `enteables`, il custode che resta in Nova, collegare e staccare dalla detail view dell'ente (metodo comune del modello, campi `searchable()`), il campo «Enti» della traccia, modificabile da oc:9158, cosa esce dallo shard | [docs/knowledge/8566-ruoli-degli-enti-sui-sentieri.md](docs/knowledge/8566-ruoli-degli-enti-sui-sentieri.md) |
| API degli enti | rotte `api/v1/entes` e ricerca per il sito WordPress, token `WP_API_TOKEN`, forma del JSON, cache di un'ora, indice `entes` | [docs/knowledge/8965-api-degli-enti-per-il-nuovo-sito-wordpress.md](docs/knowledge/8965-api-degli-enti-per-il-nuovo-sito-wordpress.md) |
| Avvisi dei sentieri | il dato riusato (`not_accessible`), i campi nel tab Status di Nova, l'API pubblica `api/v1/avvisi` per il sito, data = ultimo aggiornamento del testo italiano, avvisi persi solo con `--reset` | [docs/knowledge/8981-avvisi-dei-sentieri.md](docs/knowledge/8981-avvisi-dei-sentieri.md) |
| Stampa delle schede PDF | schede di sentieri e POI con la grafica di SARDEGNA Sentieri, opzione «Print PDF» dell'App, mappa dal servizio di wm-tiles (A4, zoom 18, colore del layer), QR code verso il sito WordPress, data di generazione, cosa serve nel `.env` | [docs/knowledge/8982-stampa-delle-schede-pdf.md](docs/knowledge/8982-stampa-delle-schede-pdf.md) |
| Aree geografiche nell'import | il passo che porta le 39 aree di Geohub come Taxonomy Where, layer vuoti riempiti dal ricalcolo e overlay `generated`, `--only=aree`, ogni import che riscrive le aree, come tornare indietro, la foto originale di Geohub su aree e layer | [docs/knowledge/9001-aree-geografiche-nell-import.md](docs/knowledge/9001-aree-geografiche-nell-import.md) |
| Job del GeoJSON e foto con Exif difettoso | `UniqueUpdateEcTrackAwsJob` al posto del job del package (un solo job in attesa per traccia), cosa resta senza deduplicazione, il revert a coda vuota, `spatie/image` ^3.9.10 e PHP ^8.4 per le miniature | [docs/knowledge/9141-finfo-file-su-certe-foto-fa-fallire-la-scrittura-del-geojson-e-le-miniature.md](docs/knowledge/9141-finfo-file-su-certe-foto-fa-fallire-la-scrittura-del-geojson-e-le-miniature.md) |
| Foto già caricate in Nova | «Add Existing Media» su tracce, POI, enti e immagine dei layer, perché sta in forestas e non nel package, la copia del file con i suoi crediti, nessuna immagine obbligatoria (oc:9183) | [docs/knowledge/9191-foto-gia-caricate-in-nova.md](docs/knowledge/9191-foto-gia-caricate-in-nova.md) |
| Testi guida nei form di Nova | help sotto ogni campo di tracce, POI ed enti da un elenco solo (`ResourceFieldHelp`), test che fallisce se un campo è senza help, regole per scriverli, dove Nova non li mostra | [docs/knowledge/9162-testi-guida-nei-form-di-nova.md](docs/knowledge/9162-testi-guida-nei-form-di-nova.md) |
| Ricerca di percorsi e POI per ente | quali enti entrano nella ricerca (solo i gestori per i percorsi, anche i collegati per i POI), `ForestasStorageService` come punto in cui lo shard aggiunge dati a `pois.geojson`, aggiornamento da Nova, cosa non si trova | [docs/knowledge/9228-info-associate-alla-ricerca-di-un-ente.md](docs/knowledge/9228-info-associate-alla-ricerca-di-un-ente.md) |
| Avvisi puntuali e collegamenti per vicinanza | POI «Avvertenze» come triangolo rosso (`ForestasGeoJsonService`), differenza da avviso e avvertenze della traccia, POI–tracce e tracce vicine ricalcolati al salvataggio (`ProximityObserver`), POI cancellabili uno alla volta anche se collegati | [docs/knowledge/9231-avvisi-puntuali-sulla-mappa.md](docs/knowledge/9231-avvisi-puntuali-sulla-mappa.md) |
| Pagina «Media» dei contenuti | tutte le foto di tracce, POI, enti e layer in una pagina di Nova per Administrator ed Editor (`EcMedia`), diversa dalla voce «Media» di «Admin», aggiungere anche più foto insieme, assegnare e cancellare una foto alla volta, limiti di caricamento, «stessa foto» riconosciuta da nome e dimensione, come app e sito si aggiornano | [docs/knowledge/9234-gestione-foto-in-nova.md](docs/knowledge/9234-gestione-foto-in-nova.md) |

Il dominio del Catasto Sentieri — tabelle, stati, service, comando, interfaccia — è documentato nel
package: `wm-package/docs/resources/TrailRegistry.md`. Le pagine qui coprono solo la
customizzazione di Forestas.

## Procedure

| Cosa devi fare | Procedura |
|---|---|
| Installare il progetto da zero | [docs/howto/setup-progetto.md](docs/howto/setup-progetto.md) |
| Rilasciare su dev, UAT e produzione, fare un hotfix, tornare indietro | [docs/howto/deploy-automatico.md](docs/howto/deploy-automatico.md) |
| Lanciare a mano l'import da Sardegna Sentieri e rigenerare il `config.json` | [docs/howto/import-sardegna-sentieri-a-mano.md](docs/howto/import-sardegna-sentieri-a-mano.md) |
| Togliere il codice dai titoli delle tracce e riallineare il `ref` al registro, o tornare indietro | [docs/howto/pulire-i-titoli-delle-tracce.md](docs/howto/pulire-i-titoli-delle-tracce.md) |
| Rigenerare la ricerca per ente dopo il primo deploy, un ritorno indietro o una modifica agli enti fuori da Nova | [docs/howto/rigenerare-la-ricerca-per-ente.md](docs/howto/rigenerare-la-ricerca-per-ente.md) |
| Recuperare gli avvisi di GeoHub e rifare i collegamenti fra POI e tracce già presenti | [docs/howto/recuperare-gli-avvisi-di-geohub.md](docs/howto/recuperare-gli-avvisi-di-geohub.md) |
| Mettere in opera il link «Scheda completa» della app verso il sito, rigenerare i file delle tracce dopo un ritorno indietro o un cambio di dominio | [docs/howto/link-alla-scheda-sul-sito.md](docs/howto/link-alla-scheda-sul-sito.md) |
| Creare o ruotare il client SUS | [docs/howto/creazione-client-sus.md](docs/howto/creazione-client-sus.md) |
| Accendere, caricare o raggiungere la copia del DB Drupal | [docs/howto/copia-database-drupal.md](docs/howto/copia-database-drupal.md) |
| Sincronizzare o ritrovare la copia di sola lettura del sito Drupal su UAT (drupal.forestas.uat) | [docs/howto/copia-drupal-sardegna-sentieri-uat.md](docs/howto/copia-drupal-sardegna-sentieri-uat.md) |
| Mettere in opera, aggiornare o azzerare WordPress su UAT | [docs/howto/messa-in-opera-wordpress-uat.md](docs/howto/messa-in-opera-wordpress-uat.md) |
| Mettere in opera, aggiornare o azzerare WordPress su dev | [docs/howto/messa-in-opera-wordpress-dev.md](docs/howto/messa-in-opera-wordpress-dev.md) |

## Ruoli

`Administrator` (accesso completo a Nova, gestione utenti e app), `Editor` (contenuti), `Validator`
(validazione UGC), `Contributor`, `Guest` (sola lettura, niente Nova), `Sus` (client programmatico,
niente Nova). Il sistema usa `spatie/laravel-permission` tramite il package.
