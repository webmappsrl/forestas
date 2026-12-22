> Ticket: oc:9182
> Stato: chiusa il 2026-12-22 · approvata il 2026-12-21

# Alte vie: non vengono filtrate

## Cosa cambia

Le tracce hanno una nuova attività, «Alte vie» (`high-routes`). Si aggiunge alle attività che la
traccia ha già: un'alta via resta anche «Escursionismo». Un command, lanciato una volta per
ambiente, la assegna ai sentieri la cui quota massima supera i 1000 m. Dopo il lancio, sul sito
il filtro «Attività» della pagina Sentieri ha la voce «Alte vie», e il dettaglio della traccia la
mostra fra le attività. Da quel momento Forestas la aggiunge o la toglie a mano in Nova.

## Perché

Allo scrum del 30/11/2026 il team ha unito «Alte vie» all'attività `hiking` («Escursionismo»). Da
allora il pulsante «Scopri le alte vie» in home apre la lista filtrata su «Escursionismo».

Il 18/12/2026 il referente di Forestas ha chiesto di mantenere «Alta via» come filtro, con un
criterio: «tutti i percorsi che oltrepassano i 1000 m». Allo scrum del 21/12/2026 il team ha
deciso così:

- è una voce in più della tassonomia attività, multipla: non toglie le altre attività;
- la popola un command con la regola della quota. Su Drupal erano 95: è solo un riferimento, il
  numero deve essere simile;
- il command si lancia una volta: poi Forestas corregge a mano;
- l'icona è una montagna con la vetta evidenziata.

Le scelte del dev: solo i sentieri; soglia «oltre i 1000 m», la parola del cliente, sulla quota
massima e non sulla media (confermato il 22/12/2026: con la media sarebbero 61); il DEM mancante
calcolato dal command; il link della home nel lavoro su wp-forestas di oc:9201, che tocca già le
slide, senza un ticket a parte.

Simulazione sulla produzione del 21/12/2026, in sola lettura:

- **114** sentieri su 617 hanno la quota massima del DEM oltre i 1000 m (115 contando quello che
  arriva esattamente a 1000). Il più alto arriva a 1818 m.
- Su Drupal erano 95.

## Punto di partenza

- **Le attività** stanno in `taxonomy_activities`. In produzione sono sette: `hiking`, `trekking`,
  `mtb`, `horse`, `nordic-walking`, `accessible-trails`, `educational-trails`. Nomi e icone li
  decide il codice, in `ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES` e `ACTIVITY_ICONS` (oc:9086).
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
  «High routes» in inglese e icona `txn-mountain`. Non diventa
  un termine dell'attività primaria.
    - Verifica: [AssignHighRoutesCommandTest.php](../../../tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php) › `crea l'attività con nomi e icona`
- <a id="r2"></a>**R2** — Un command dà `high-routes` a ogni traccia con tipo di percorso Sentiero
  la cui quota massima del DEM è maggiore di 1000 m. Non la dà a itinerari e cammini, e non
  toglie né cambia le altre attività della traccia. Sulla produzione del 21/12/2026 sono 114
  sentieri.
    - Verifica: [AssignHighRoutesCommandTest.php](../../../tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php) › `dà high-routes ai soli sentieri oltre i 1000 m`
    - Verifica: [AssignHighRoutesCommandTest.php](../../../tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php) › `non toglie né cambia le altre attività della traccia`
    - Verifica: a mano — agente, 2026-12-22: lanciato in locale, 114 sentieri fra 1003 e 1818 m; le altre sette attività hanno gli stessi conteggi di prima
- <a id="r3"></a>**R3** — Prima di applicare la regola, il command calcola il DEM dei sentieri che
  non ce l'hanno, una traccia alla volta, aspettando ogni risposta del servizio DEM. Un sentiero
  per cui il calcolo fallisce non ferma gli altri e compare nel riepilogo del command.
    - Verifica: [AssignHighRoutesCommandTest.php](../../../tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php) › `calcola il DEM che manca e poi applica la regola`
    - Verifica: [AssignHighRoutesCommandTest.php](../../../tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php) › `un DEM fallito non ferma gli altri`
- <a id="r4"></a>**R4** — Il command ha `--dry-run`, che non scrive nulla e non chiama il servizio
  DEM: elenca i sentieri che riceverebbero «Alte vie» fra quelli che hanno già il DEM, e conta
  quelli senza DEM che calcolerebbe. Il command è idempotente: rilanciato non cambia nulla e non
  ricalcola il DEM che c'è già. Non toglie «Alte vie» a una traccia che l'ha ricevuta a mano.
    - Verifica: [AssignHighRoutesCommandTest.php](../../../tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php) › `--dry-run non scrive e non chiama il DEM`
    - Verifica: [AssignHighRoutesCommandTest.php](../../../tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php) › `è idempotente e non toglie le assegnazioni`
    - Verifica: [AssignHighRoutesCommandTest.php](../../../tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php) › `non ricalcola il DEM che c'è già`
- <a id="r5"></a>**R5** — Dopo il command, senza altri passi a mano nello shard: la traccia
  nell'indice Elastic, il suo file su AWS e le sue tile PBF portano «Alte vie»; il `config.json`
  dell'app ha l'opzione «Alte vie» nel filtro attività, e l'`icons.json` dell'app ha la sua icona.
  Sul sito, `/sentieri/?activity=high-routes` elenca quei sentieri dal primo rinnovo della copia
  delle tracce di WordPress, o subito con «Aggiorna ora».
    - Verifica: a mano — agente, 2026-12-22: in locale, dopo il lancio, 114 documenti nell'indice e 114 tracce nei file portano `high-routes`; tile rigenerate con `high-routes`; `config.json` con l'opzione e `icons.json` con l'icona. La pagina del sito non è stata provata in questa verifica: si controlla alla messa in opera su dev
    - Verifica: [AssignHighRoutesCommandTest.php](../../../tests/Feature/Taxonomy/AssignHighRoutesCommandTest.php) › `pubblica solo le tracce che ricevono Alte vie`
- <a id="r7"></a>**R7** — Forestas aggiunge e toglie «Alte vie» a una traccia dalla sezione
  «Tassonomie» della Resource `EcTrack` in Nova.
    - Verifica: forestas wm-package/src/Nova/EcTrack.php › `taxonomyActivities`, sezione «Tassonomie»: c'era già e la PR non la tocca

## Rischi

- **Il servizio DEM è lo stesso della produzione**, che lo usa anche per le istanze in modo
  sincrono. Un calcolo in parallelo di circa 615 sentieri su dev e su UAT potrebbe rallentarlo: in
  un import di oc:9141, 12 catene sono fallite per timeout verso `dem.maphub.it`. Mitigato in due
  modi: [R3](#r3), una chiamata alla volta dentro il command; e i lanci uno dopo l'altro, mai
  insieme. Prima dev; UAT solo quando il command su dev è finito; la produzione per ultima, dove
  il DEM c'è già e non parte nessuna chiamata (decisione del dev, 21/12/2026).
- **Il numero non è identico**: 114 contro le 95 di Drupal. È la conseguenza della regola che il
  cliente ha dato; le correzioni si fanno a mano, con [R7](#r7).
- **L'import da Sardegna Sentieri, se lanciato ancora a mano, toglie «Alte vie»**; con `--reset` si
  perde anche il DEM. È codice deprecato e non si modifica: dopo un import su dev o UAT si rilancia
  il command. In produzione l'import non si lancia.
- **Il link della home cambiato prima del command** porterebbe a un valore che il filtro
  «Attività» non conosce. L'ordine (prima il command, poi il link) è stato passato a oc:9201.
- **Un sentiero nuovo o modificato sopra i 1000 m non riceve «Alte vie» da solo**: è voluto, il
  command si lancia una volta e poi corregge Forestas.

## Out of scope

- Il link del pulsante «Scopri le alte vie» in home, su tutti gli ambienti: lo cambia il lavoro di
  oc:9201 su wp-forestas. In produzione basta il pannello, perché la sincronizzazione da Drupal è
  spenta; su dev e UAT il cron `allinea` lo riscriverebbe, e se servirà codice lo decide oc:9201.
- Qualsiasi modifica all'import da Sardegna Sentieri, deprecato (decisione del dev, 22/12/2026).
- L'assegnazione automatica di «Alte vie» ai sentieri creati o modificati dopo il lancio.
- Itinerari e cammini.
- Le altre voci unite il 30/11/2026, come «Dorsali escursionistiche a tappe» confluita in «Trekking».
- «Alte vie» come attività primaria o nel modulo delle istanze del Catasto.

## Moduli toccati

Previsti, tutti in forestas:

- `app/Console/Commands/AssignHighRoutesCommand.php` (nuovo, `forestas:assign-high-routes`)
- `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` (`ACTIVITY_NAMES`, `ACTIVITY_ICONS`)
- `tests/Feature/` (test del command)
- `docs/knowledge/8806-filtro-ec-tracce.md`, `docs/knowledge/classificazioni-e-inclusivita.md`
- `docs/features/9182-alte-vie-non-vengono-filtrate/`
