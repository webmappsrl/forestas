> Ticket: oc:9216
> Stato: approvata il 2026-12-22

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
- «Sentieri per tutti» va su dev, UAT e produzione senza icona, finché non se ne approva una;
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
- <a id="r2"></a>**R2** — Esiste l'attività `trails-for-everyone`, «Sentieri per tutti» in italiano
  e «Trails for everyone» in inglese. Nasce senza icona, e un'icona scelta dopo in Nova non viene
  tolta. Non entra fra le attività delle istanze del Catasto né fra i termini dell'attività primaria.
- <a id="r3"></a>**R3** — Una traccia ha «Sentieri per tutti» se e solo se ha la classe di
  inclusività.
- <a id="r4"></a>**R4** — Una traccia ha «Sentieri accessibili» se e solo se ha almeno una
  disabilità accolta oppure un grado di difficoltà di accessibilità.
- <a id="r5"></a>**R5** — Quando si crea o si modifica una traccia in Nova, le due attività si
  allineano a [R3](#r3) e [R4](#r4) nello stesso salvataggio, qualunque sia la scelta fatta nel
  campo delle attività. Le altre attività restano come le ha scelte il redattore.
- <a id="r6"></a>**R6** — Se il salvataggio cambia una delle due attività, lista, dettaglio, mappa
  e filtro «Attività» si aggiornano senza altri interventi. Se non cambia nulla, non parte nessuna
  pubblicazione in più.
- <a id="r7"></a>**R7** — Nel form della traccia, sotto il campo delle attività, un testo di aiuto
  in italiano e in inglese spiega che le due attività si assegnano da sole dai dati di inclusività.
- <a id="r8"></a>**R8** — Un command porta un ambiente allo stato di [R1](#r1), [R2](#r2),
  [R3](#r3) e [R4](#r4). Ripubblica le tracce che hanno ricevuto o perso un'attività e, quando
  rinomina `accessible-trails`, tutte quelle che la hanno. Rilanciato subito dopo, non cambia
  nessuna attività, nessuna traccia e nessuna card. Con `--dry-run` elenca le tracce che
  riceverebbero o perderebbero ciascuna attività, e non scrive niente. Con `--republish` ripubblica
  tutte le tracce che hanno una delle due attività, per riparare una pubblicazione interrotta.
- <a id="r9"></a>**R9** — Nella HOME il command rinomina la card di `accessible-trails` in «Sentieri
  accessibili» se ha ancora il titolo vecchio, e le aggiunge accanto la card «Sentieri per tutti» se
  manca. Un titolo già cambiato dalla redazione e le altre card non si toccano.
- <a id="r10"></a>**R10** — Alla fine il command riscrive sempre il `config.json` dell'app, anche
  quando non ha trovato niente da cambiare.
- <a id="r11"></a>**R11** — Il codice di `sardegnasentieri:import` e di
  `SardegnaSentieriImportService` resta identico.
- <a id="r12"></a>**R12** — Una proposta di icona per «Sentieri per tutti», disegnata da noi, si può
  vedere in locale. Non viene installata su dev, UAT e produzione.
- <a id="r13"></a>**R13** — Prima di scrivere, il command registra nel log quanto serve a tornare
  indietro: gli id delle tracce che ricevono e che perdono ciascuna attività, le durate delle
  assegnazioni tolte, il `config_home` precedente.
- <a id="r14"></a>**R14** — Fra il deploy e il lancio del command, quando «Sentieri per tutti» non
  esiste ancora, una traccia si salva in Nova senza errori. La riceve dal command.

## Rischi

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
- **Senza icona**, il backend omette `icon_name` dal filtro. Come lo mostrano l'app e il sito non è
  verificato: si controlla su dev prima di UAT.
- **L'immagine della card** `sentieri-per-tutti-card.png` resta su «Sentieri accessibili», e la card
  nuova nasce senza immagine finché non se ne carica una sull'attività in Nova.

## Out of scope

- La voce «Sentieri per tutti» del menu del sito, che porta a
  `/sentieri/?activity=accessible-trails`. Cosa metterci va deciso: il dev lo fa presente a Rubens
  Garofalo. Finché non cambia, dopo il command la voce apre la lista di «Sentieri accessibili».
- L'installazione dell'icona definitiva sugli ambienti.
- Il layer «Sentieri Accessibili» e il suo filtro.
- Le soglie delle classi A3-A6 e il calcolo del punteggio.

## Moduli toccati

Previsti, tutti nel repo principale `forestas`; niente in `wm-package` e in `wp-forestas`:

- `app/Console/Commands/ConfigureTaxonomyTermsCommand.php`: i nomi delle due attività
- `app/Console/Commands/`: il command nuovo
- `app/Support/` o `app/Services/`: la regola e la pubblicazione, in comune fra command e Nova
- `app/Nova/EcTrack.php`: l'allineamento al salvataggio e il testo di aiuto
- `lang/`: il testo di aiuto
- `config/scramble.php`: il nome dell'attività nella documentazione delle API
- `tests/Feature/Taxonomy/`: test nuovi, e il nome atteso in `ConfigureTaxonomyTermsCommandTest.php`
- `docs/knowledge/classificazioni-e-inclusivita.md`
- `docs/howto/import-sardegna-sentieri-a-mano.md`: dopo un import si rilancia il command
