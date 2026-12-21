> Ticket: oc:9182
> Stato: approvata il 2026-12-21

# Alte vie: non vengono filtrate

## Cosa cambia

Le tracce hanno una nuova attività, «Alte vie» (`high-routes`). Si aggiunge alle attività che la
traccia ha già: un'alta via resta anche «Escursionismo». Un command, lanciato una volta per
ambiente, la assegna ai sentieri la cui quota massima supera i 1000 m. Dopo il lancio, sul sito
il filtro «Attività» della pagina Sentieri ha la voce «Alte vie», e il dettaglio della traccia la
mostra fra le attività. Da quel momento Forestas la aggiunge o la toglie a mano in Nova, e l'import
da Sardegna Sentieri non la cancella.

## Perché

Su Drupal «Alte vie» era una tipologia dei sentieri. Allo scrum del 30/11/2026 il team l'ha unita
all'attività `hiking` («Escursionismo»): sui dati, 85 delle 95 alte vie erano anche «Hiking», e i
due termini Drupal avevano lo stesso identifier. Da allora il pulsante «Scopri le alte vie» in
home apre la lista filtrata su «Escursionismo».

Il 18/12/2026 il referente di Forestas ha chiesto di mantenere «Alta via» come filtro, con un
criterio: «tutti i percorsi che oltrepassano i 1000 m». Allo scrum del 21/12/2026 il team ha
deciso così:

- è una voce in più della tassonomia attività, multipla: non toglie le altre attività;
- la popola un command con la regola della quota, non la lettura della classificazione di Drupal,
  che era stata fatta a mano. Il numero di Drupal è solo un riferimento;
- il command si lancia una volta: poi Forestas corregge a mano;
- l'icona è una montagna con la vetta evidenziata.

Le scelte del dev nel dialogo del 21/12/2026: solo i sentieri, perché su Drupal «Alte vie»
esisteva solo per il tipo `sentiero`; soglia «oltre i 1000 m», la parola del cliente; il DEM
mancante calcolato dal command; l'import che non tocca «Alte vie»; il link della home nel lavoro
su wp-forestas di oc:9201, che tocca già le slide, senza un ticket a parte (21/12/2026).

Simulazione sulla produzione del 21/12/2026, in sola lettura:

- **114** sentieri su 617 hanno la quota massima del DEM oltre i 1000 m (115 contando quello che
  arriva esattamente a 1000). Il più alto arriva a 1818 m.
- Dei 114, **65** erano «Alte vie» su Drupal e **49** no.
- Delle 95 «Alte vie» di Drupal, **30** restano fuori: 19 fra 900 e 1000 m, 5 fra 800 e 900, 6
  sotto gli 800 m (la più bassa a 481 m).

## Punto di partenza

- **Le attività** stanno in `taxonomy_activities`. In produzione sono sette: `hiking`, `trekking`,
  `mtb`, `horse`, `nordic-walking`, `accessible-trails`, `educational-trails`. Nomi e icone li
  decide il codice, in `ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES` e `ACTIVITY_ICONS` (oc:9086).
- **L'import** scrive le attività di una traccia con un `sync()` senza eventi
  (`SardegnaSentieriImportService`): le sostituisce tutte con quelle che vengono da Drupal.
  Nessun ambiente importa più da solo (oc:9139), ma il comando resta e si lancia a mano.
- **La quota massima** è `properties.dem_data.ele_max`, calcolata da
  `EcTrackService::updateDemData()` del package con il servizio `dem.maphub.it`. L'import non la
  calcola (oc:8641): il package la calcola quando si apre la detail view della traccia in Nova.
  Il 21/12/2026 ce l'hanno 777 tracce su 777 in produzione, 3 su 777 su dev, 2 su 776 su UAT.
- **Il tipo di percorso** è il termine `route-type-trail` (Sentiero), `route-type-itinerary` o
  `route-type-walk` della famiglia `route-type`.
- **Il filtro «Attività» del sito** prende le opzioni da `MAP.filters.activities` del
  `config.json`, che il package costruisce dalle attività delle tracce dell'app, e filtra sul
  campo `taxonomyActivities` dei risultati della ricerca.
- **In Nova** le attività di una traccia si modificano dalla sezione «Tassonomie» della Resource
  `EcTrack`.
- **L'attività primaria** (famiglia `primary-activity`) ha un termine per ogni attività dello
  schema del Catasto (`ApplicationSchema::activities()`), non per ogni riga di
  `taxonomy_activities`.
- **Il pulsante «Scopri le alte vie»** della slide della home ha il link
  `/sentieri/?activity=hiking`, su dev, UAT e produzione. Su dev e UAT il cron `allinea` di
  wp-forestas lo riscrive ogni giorno dalla copia Drupal.

## Requisiti

- <a id="r1"></a>**R1** — Esiste l'attività `high-routes`, con nome «Alte vie» in italiano e
  «High routes» in inglese (i nomi del termine Drupal 4825) e icona `txn-mountain`. Non diventa
  un termine dell'attività primaria.
- <a id="r2"></a>**R2** — Un command dà `high-routes` a ogni traccia con tipo di percorso Sentiero
  la cui quota massima del DEM è maggiore di 1000 m. Non la dà a itinerari e cammini, e non
  toglie né cambia le altre attività della traccia. Sulla produzione del 21/12/2026 sono 114
  sentieri.
- <a id="r3"></a>**R3** — Prima di applicare la regola, il command calcola il DEM dei sentieri che
  non ce l'hanno, una traccia alla volta, aspettando ogni risposta del servizio DEM. Un sentiero
  per cui il calcolo fallisce non ferma gli altri e compare nel riepilogo del command.
- <a id="r4"></a>**R4** — Il command ha `--dry-run`, che non scrive nulla e non chiama il servizio
  DEM: elenca i sentieri che riceverebbero «Alte vie» fra quelli che hanno già il DEM, e conta
  quelli senza DEM che calcolerebbe. Il command è idempotente: rilanciato non cambia nulla e non
  ricalcola il DEM che c'è già. Non toglie «Alte vie» a una traccia che l'ha ricevuta a mano.
- <a id="r5"></a>**R5** — Dopo il command, senza altri passi a mano nello shard: la traccia
  nell'indice Elastic, il suo file su AWS e le sue tile PBF portano «Alte vie»; il `config.json`
  dell'app ha l'opzione «Alte vie» nel filtro attività, e l'`icons.json` dell'app ha la sua icona.
  Sul sito, `/sentieri/?activity=high-routes` elenca quei sentieri dal primo rinnovo della copia
  delle tracce di WordPress, o subito con «Aggiorna ora».
- <a id="r6"></a>**R6** — L'import da Sardegna Sentieri senza `--reset` toglie a una traccia solo
  le attività che vengono da Drupal: non toglie `high-routes`, né quella data dal command né
  quella aggiunta a mano in Nova, né un'altra attività creata nello shard.
- <a id="r7"></a>**R7** — Forestas aggiunge e toglie «Alte vie» a una traccia dalla sezione
  «Tassonomie» della Resource `EcTrack` in Nova.

## Rischi

- **Il servizio DEM è lo stesso della produzione**, che lo usa anche per le istanze in modo
  sincrono. Un calcolo in parallelo di circa 615 sentieri su dev e su UAT potrebbe rallentarlo: in
  un import di oc:9141, 12 catene sono fallite per timeout verso `dem.maphub.it`. Mitigato in due
  modi: [R3](#r3), una chiamata alla volta dentro il command; e i lanci uno dopo l'altro, mai
  insieme. Prima dev; UAT solo quando il command su dev è finito; la produzione per ultima, dove
  il DEM c'è già e non parte nessuna chiamata (decisione del dev, 21/12/2026).
- **L'elenco non coincide con quello di Drupal**: 30 alte vie della redazione restano fuori e ne
  entrano 49 nuove. È la conseguenza della regola che il cliente ha dato. Mitigato nella risposta
  al cliente, che riporta i due elenchi, e da [R7](#r7).
- **Un import con `--reset` tronca le tracce**: si perdono «Alte vie» e il DEM calcolato su dev e
  UAT. Dopo un reset il command va rilanciato. Va scritto nelle trappole dell'import.
- **Il link della home cambiato prima del command** porterebbe a un valore che il filtro
  «Attività» non conosce. L'ordine (prima il command, poi il link) è stato passato a oc:9201.
- **Un sentiero nuovo o modificato sopra i 1000 m non riceve «Alte vie» da solo**: è voluto, il
  command si lancia una volta e poi corregge Forestas.

## Out of scope

- Il link del pulsante «Scopri le alte vie» in home, su tutti gli ambienti: lo cambia il lavoro di
  oc:9201 su wp-forestas. In produzione basta il pannello, perché la sincronizzazione da Drupal è
  spenta; su dev e UAT il cron `allinea` lo riscriverebbe, e se servirà codice lo decide oc:9201.
- L'assegnazione automatica di «Alte vie» ai sentieri creati o modificati dopo il lancio.
- Itinerari e cammini.
- Le altre voci unite il 30/11/2026, come «Dorsali escursionistiche a tappe» confluita in «Trekking».
- «Alte vie» come attività primaria o nel modulo delle istanze del Catasto.

## Moduli toccati

Previsti, tutti in forestas:

- `app/Console/Commands/AssignHighRoutesCommand.php` (nuovo, `forestas:assign-high-routes`)
- `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` (`ACTIVITY_NAMES`, `ACTIVITY_ICONS`)
- `app/Services/Import/SardegnaSentieriImportService.php` (scrittura delle attività)
- `tests/Feature/` (test del command e dell'import)
- `docs/knowledge/8806-filtro-ec-tracce.md`, `docs/knowledge/classificazioni-e-inclusivita.md`
- `.claude/rules/import-sardegna-sentieri.md` (il command da rilanciare dopo un `--reset`)
- `docs/features/9182-alte-vie-non-vengono-filtrate/`
