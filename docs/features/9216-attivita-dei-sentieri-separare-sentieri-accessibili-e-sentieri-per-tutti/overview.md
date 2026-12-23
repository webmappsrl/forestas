> Ticket: oc:9216
> Stato: chiusa il 2026-12-23 · approvata il 2026-12-22

# Attività dei sentieri: separare «Sentieri accessibili» e «Sentieri per tutti»

## Cosa cambia

Le attività dei sentieri legate all'inclusività diventano due:

- **«Sentieri accessibili»** è l'attività `accessible-trails`, rinominata. La hanno i sentieri con
  almeno una disabilità accolta o con un grado di difficoltà di accessibilità.
- **«Sentieri per tutti»** è nuova. La hanno i sentieri con la classe di inclusività, cioè quelli
  che nel dettaglio mostrano il blocco «Sentiero per tutti».

Tutte e due seguono i dati di inclusività: si accendono e si spengono da sole quando si salva la
traccia in Nova. Un command, da lanciare su ogni ambiente, prepara le due attività, allinea le
tracce che hanno già i dati e aggiorna le card della HOME.

## Perché

Nella call di formazione del 21/12/2026 Alessio Saba, della redazione di Forestas, ha fatto notare
che il blocco «Sentieri per tutti» della home filtra i sentieri accessibili. Per Forestas i
«Sentieri per tutti» sono invece quelli con il punteggio di inclusività. Le sue parole sono
riportate nel ticket e nel tag della call; la trascrizione non è stata riletta.

Allo scrum del 22/12/2026 (08:30) il team ha confermato lo scambio dei nomi: quelli di oggi
diventano «Sentieri accessibili» e si aggiunge la voce nuova.

Le scelte del dev, del 22/12/2026:

- l'import da Sardegna Sentieri non si modifica: è deprecato (oc:9182);
- l'automatismo al salvataggio e il command applicano la stessa regola, in accensione e in
  spegnimento;
- il command aggiorna anche le card della HOME, e alla fine riscrive sempre il `config.json`;
- entrambe le attività hanno un'icona su ogni ambiente (scelta del 23/12/2026);
- conta come accessibile anche un sentiero con il solo grado, per non togliere l'attività ai
  sentieri approvati così nel Catasto.

## Punto di partenza

- **Il nome** «Sentieri per tutti» di `accessible-trails` è scritto in
  `ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES`. Il comando lo riscrive a ogni lancio, quindi un
  nome cambiato solo in Nova torna indietro.
- **Chi assegna `accessible-trails`:** l'import, dal termine Drupal; un redattore, dal campo delle
  attività della Resource `EcTrack`; l'approvazione di un'istanza del Catasto
  (`TrailRegistryService`), che scrive l'attività e il grado ma non le disabilità accolte.
  `taxonomy_activityables` non registra da quale dei tre arriva.
- **La classe di inclusività** la calcola `InclusivityScore::for()` dai tre punteggi
  `forestas_inclusivity_physical`, `_aids` e `_digital`. È vuota se ne manca anche uno solo.
- **Disabilità accolte e grado** sono i termini delle tassonomie `inclusivity-disabilities` e
  `inclusivity-difficulty`.
- **Il layer «Sentieri Accessibili»** raccoglie i sentieri con un grado `AT`, `AE` o `AEE`
  (`ConfigureSardegnaSentieriLayersCommand::LAYER_TERMS`).
- **In Nova le relazioni si scrivono dopo il salvataggio del modello**, e un cambio di attività non
  aggiorna da solo né l'indice Elasticsearch né il GeoJSON della traccia.
- **Le card della HOME** stanno in `apps.config_home`, con una copia del titolo e l'identifier
  dell'attività in `res`. Rinominare l'attività non cambia il titolo della card.
- **`forestas:assign-high-routes`** (oc:9182) è il precedente: crea un'attività, la assegna e
  ripubblica le tracce toccate. Aggiunge soltanto, non toglie.
- **Sul database locale**, il 22/12/2026, su 776 tracce: 2 hanno `accessible-trails` (296 e 389),
  entrambe con una disabilità accolta; 1 ha la classe (389). La produzione non è stata controllata.

## Requisiti

- <a id="r1"></a>**R1** — L'attività `accessible-trails` si chiama «Sentieri accessibili» in
  italiano e «Accessible trails» in inglese, anche dove il nome è una copia: nel termine dell'attività
  primaria (`primary-activity-accessible-trails`) e nei dati pubblicati delle tracce. Nessun comando
  dello shard le ridà il nome di prima.
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `rinomina accessible-trails, anche nel termine dell'attività primaria`
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `col rinomino ripubblica anche le tracce che non cambiano attività`
  - Verifica: [ConfigureTaxonomyTermsCommandTest.php](../../../tests/Feature/Taxonomy/ConfigureTaxonomyTermsCommandTest.php) › `dà alle due attività di Forestas i nomi concordati, con l'inglese di prima`
- <a id="r2"></a>**R2** — Esiste l'attività `trails-for-everyone`, «Sentieri per tutti» in italiano e «Trails for everyone» in
  inglese, con l'icona `txn-trails-for-everyone`. Un'icona scelta dopo in Nova non viene cambiata. Non
  entra fra le attività delle istanze del Catasto né fra i termini dell'attività primaria.
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `crea trails-for-everyone con la sua icona e senza termine di attività primaria`
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `non tocca l'icona scelta in Nova`
- <a id="r3"></a>**R3** — Una traccia ha «Sentieri per tutti» se e solo se ha la classe di
  inclusività.
  - Verifica: [InclusivityActivitiesTest.php](../../../tests/Feature/Inclusivity/InclusivityActivitiesTest.php) › `dà «Sentieri per tutti» solo con tutti e tre i punteggi`
- <a id="r4"></a>**R4** — Una traccia ha «Sentieri accessibili» se e solo se ha almeno una
  disabilità accolta oppure un grado di difficoltà di accessibilità.
  - Verifica: [InclusivityActivitiesTest.php](../../../tests/Feature/Inclusivity/InclusivityActivitiesTest.php) › `dà «Sentieri accessibili» con una disabilità accolta o con un grado`
- <a id="r5"></a>**R5** — Quando si crea o si modifica una traccia in Nova, le due attività si
  allineano a [R3](#r3) e [R4](#r4) nello stesso salvataggio, qualunque sia la scelta fatta nel
  campo delle attività. Le altre attività restano come le ha scelte il redattore.
  - Verifica: [InclusivityActivitiesSaveTest.php](../../../tests/Feature/Nova/InclusivityActivitiesSaveTest.php) › `accende «Sentieri per tutti» cambiando solo i punteggi`
  - Verifica: [InclusivityActivitiesSaveTest.php](../../../tests/Feature/Nova/InclusivityActivitiesSaveTest.php) › `«Sentieri accessibili» segue disabilità e grado cambiati dal form`
  - Verifica: [InclusivityActivitiesSaveTest.php](../../../tests/Feature/Nova/InclusivityActivitiesSaveTest.php) › `rimette «Sentieri accessibili» deselezionata se i dati ci sono`
  - Verifica: [InclusivityActivitiesSaveTest.php](../../../tests/Feature/Nova/InclusivityActivitiesSaveTest.php) › `allinea anche una traccia appena creata`
- <a id="r6"></a>**R6** — Se il salvataggio cambia una delle due attività, lista, dettaglio, mappa
  e filtro «Attività» si aggiornano senza altri interventi. Se non cambia nulla, non parte nessuna
  pubblicazione in più.
  - Verifica: [InclusivityActivitiesSaveTest.php](../../../tests/Feature/Nova/InclusivityActivitiesSaveTest.php) › `pubblica solo se cambia una delle due attività`
  - Verifica: [InclusivityActivitiesServiceTest.php](../../../tests/Feature/Inclusivity/InclusivityActivitiesServiceTest.php) › `pubblica le tracce: job AWS per traccia, tile e config.json una volta per app`
- <a id="r7"></a>**R7** — Nel form della traccia, sotto il campo delle attività, un testo di aiuto
  in italiano e in inglese spiega che le due attività si assegnano da sole dai dati di inclusività.
  - Verifica: [InclusivityActivitiesSaveTest.php](../../../tests/Feature/Nova/InclusivityActivitiesSaveTest.php) › `spiega sotto il campo che le due attività si assegnano da sole`
- <a id="r8"></a>**R8** — Un command porta un ambiente allo stato di [R1](#r1), [R2](#r2),
  [R3](#r3) e [R4](#r4). Ripubblica le tracce che hanno ricevuto o perso un'attività e, quando
  rinomina `accessible-trails`, tutte quelle che la hanno. Rilanciato subito dopo, non cambia
  nessuna attività, nessuna traccia e nessuna card. Con `--dry-run` elenca le tracce che
  riceverebbero o perderebbero ciascuna attività, e non scrive niente. Con `--republish` ripubblica
  tutte le tracce che hanno una delle due attività, per riparare una pubblicazione interrotta.
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `allinea le tracce ai dati di inclusività`
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `rilanciato non cambia e non ripubblica nessuna traccia`
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `con --dry-run elenca e non scrive niente`
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `con --republish ripubblica le tracce con una delle due attività e non allinea`
  - Verifica: a mano — dev, 2026-12-23: lanciato in locale; la 389 ha ricevuto «Sentieri per tutti», nessuna traccia ha perso un'attività, ripubblicate la 296 e la 389
- <a id="r9"></a>**R9** — Nella HOME il command rinomina la card di `accessible-trails` in «Sentieri accessibili» se ha ancora
  il titolo vecchio, e le aggiunge accanto la card «Sentieri per tutti» se manca. Il logo «Sardegna
  Sentieri per tutti» passa dalla prima alla seconda, e la prima mostra la foto della sua attività; se
  quella foto non c'è, il logo resta su tutte e due. Un titolo o un'immagine già scelti dalla redazione
  e le altre card non si toccano.
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `aggiorna le card della HOME di ogni app`
  - Verifica: [InclusivityHomeCardsTest.php](../../../tests/Unit/InclusivityHomeCardsTest.php) › `non tocca un titolo già cambiato dalla redazione`
  - Verifica: [InclusivityHomeCardsTest.php](../../../tests/Unit/InclusivityHomeCardsTest.php) › `sposta il logo «per tutti» sulla card nuova e lascia all\'altra la foto della sua attività`
- <a id="r10"></a>**R10** — Alla fine il command riscrive sempre il `config.json` e l'`icons.json` di ogni app, anche quando non
  ha trovato niente da cambiare.
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `riscrive il config.json di ogni app una volta, anche senza cambiamenti`
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `aggiunge le icone al set e porta quella usata nell'icons.json di ogni app`
- <a id="r11"></a>**R11** — Il codice di `sardegnasentieri:import` e di
  `SardegnaSentieriImportService` resta identico.
  - Verifica: a mano — agente, 2026-12-23: `git diff` fra `develop` e il branch non contiene né il comando né il service dell'import
- <a id="r12"></a>**R12** — Il command aggiunge al set di icone dell'ambiente quelle delle due attività che mancano, più una
  versione alternativa per «Sentieri per tutti», senza cambiare le altre icone e dopo aver salvato una
  copia del file. Se il set manca o non si legge, non lo tocca, lascia «Sentieri per tutti» senza icona,
  completa il resto ed esce con errore.
  - Verifica: [InclusivityIconSetTest.php](../../../tests/Feature/Inclusivity/InclusivityIconSetTest.php) › `aggiunge le icone che mancano, leggibili dal package, senza cambiare quelle che ci sono`
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `se il set manca fa il resto, lascia l'attività senza icona ed esce con errore`
  - Verifica: a mano — agente, 2026-12-23: nel set locale, dopo il lancio, 595 icone invece di 592, e le due attività con la loro icona nel `config.json`
- <a id="r13"></a>**R13** — Prima di scrivere, il command registra nel log quanto serve a tornare
  indietro: gli id delle tracce che ricevono e che perdono ciascuna attività, le durate delle
  assegnazioni tolte, il `config_home` precedente.
  - Verifica: [AlignInclusivityActivitiesCommandTest.php](../../../tests/Feature/Taxonomy/AlignInclusivityActivitiesCommandTest.php) › `registra nel log quanto serve a tornare indietro`
- <a id="r14"></a>**R14** — Fra il deploy e il lancio del command, quando «Sentieri per tutti» non
  esiste ancora, una traccia si salva in Nova senza errori. La riceve dal command.
  - Verifica: [InclusivityActivitiesSaveTest.php](../../../tests/Feature/Nova/InclusivityActivitiesSaveTest.php) › `salva senza errori se l'attività nuova non esiste ancora`

## Rischi

Restano aperti. Come riconoscerli e rimediare sta in
[classificazioni-e-inclusivita.md](../../knowledge/classificazioni-e-inclusivita.md); ciò che va
chiesto o detto al cliente sta nei [follow-up](notes.md#follow-up).

- **Un'attività messa a mano senza dati si perde.** Succede al primo salvataggio o al lancio del
  command. Prima di lanciarlo su un ambiente si legge l'elenco di `--dry-run`, e in produzione lo si
  controlla con il dev: lì non sappiamo quante tracce siano.
- **Un'istanza del Catasto approvata senza grado perde «Sentieri accessibili»** al primo salvataggio:
  il grado è facoltativo. In locale non ce ne sono; si corregge compilando il grado o una disabilità.
- **La card «Sentieri per tutti» può aprire una lista vuota** su un ambiente dove nessuna traccia ha
  la classe. In produzione la redazione ha già compilato dei punteggi.
- **Il layer «Sentieri Accessibili» guarda solo il grado**, la card omonima anche le disabilità: un
  sentiero con la sola disabilità accolta sta nella card e non nel layer.
- **Tornare al codice di prima non ripristina i dati**: attività, card e pubblicazioni si riportano
  indietro a mano, dal log di [R13](#r13).
- **Il criterio di «accessibile» è più largo di quello concordato con Forestas**, che parla solo di
  disabilità accolte. Va comunicato ad Alessio Saba.
- **Un import toglie «Sentieri per tutti».** L'import sostituisce le attività di ogni traccia e non
  si adatta. Dopo un import su dev o UAT si rilancia il command.
- **Un set di icone caricato da `/icons-upload` sostituisce tutto il file**: se non ha le icone delle
  due attività, spariscono finché non si rilancia il command.
- **Come app e sito mostrano la nuova icona non è verificato**: si controlla su dev prima di UAT.
- **Le card trovano le immagini per nome e per attività**: se un ambiente non ha il logo
  `sentieri-per-tutti-card.png` sulla card, quella nuova nasce senza immagine e si carica in Nova.

## Out of scope

- La voce «Sentieri per tutti» del menu del sito, che porta a
  `/sentieri/?activity=accessible-trails`. Cosa metterci va deciso: il dev lo fa presente a Rubens
  Garofalo. Finché non cambia, dopo il command la voce apre la lista di «Sentieri accessibili».
- L'approvazione dell'icona da parte di Forestas, da chiedere prima della produzione.
- Il layer «Sentieri Accessibili» e il suo filtro.
- Le soglie delle classi A3-A6 e il calcolo del punteggio.

## Moduli toccati

Tutti nel repo principale `forestas`; niente in `wm-package` e in `wp-forestas`:

- `app/Console/Commands/AlignInclusivityActivitiesCommand.php`, `ConfigureTaxonomyTermsCommand.php`
- `app/Services/InclusivityActivitiesService.php`, `InclusivityIconSet.php`
- `app/Support/InclusivityActivities.php`, `InclusivityHomeCards.php`
- `app/Nova/EcTrack.php`
- `config/scramble.php`, `lang/it.json`, `lang/en.json`
- `resources/icons/`: i disegni delle tre icone
- `tests/Pest.php`, `tests/Unit/InclusivityHomeCardsTest.php`, `tests/Feature/Inclusivity/`,
  `tests/Feature/Nova/InclusivityActivitiesSaveTest.php`, `tests/Feature/Taxonomy/`
- `docs/knowledge/classificazioni-e-inclusivita.md`, `docs/knowledge/8806-filtro-ec-tracce.md`,
  `docs/howto/import-sardegna-sentieri-a-mano.md`, `CLAUDE.md`
