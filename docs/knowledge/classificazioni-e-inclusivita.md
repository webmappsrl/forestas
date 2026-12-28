# Classificazioni e inclusività su Forestas

Il modello unico delle tassonomie e dei termini sta nel package (`wm-package/docs/features/8910-modello-dati-unico-classificazioni-accessibilita/overview.md`).
Qui resta ciò che serve sapendo di stare su Forestas: da dove nascono tassonomie e termini, come li
scrive l'import, quali dati sono manuali e quali importati, come si calcola l'inclusività. (oc:8910)

## Come nascono tassonomie e termini

- **Una tassonomia è una riga di `taxonomy_terms` senza padre; un termine è una riga con
  `parent_id` che punta alla tassonomia.** Si distinguono per `identifier`: quello della tassonomia è
  in inglese (`hiking-difficulty`, `inclusivity-difficulty`), quello di un termine che viene da
  Drupal è `sardegnasentieri:tid:<tid>`.
- **La fonte dell'elenco di sistema è il comando `sardegnasentieri:configure-taxonomy-terms`**
  (`app/Console/Commands/ConfigureTaxonomyTermsCommand.php`, metodo `taxonomies()`): nomi, icone,
  ordine e `single_choice` di ogni tassonomia stanno lì e in nessun altro posto. Il seeder
  `TaxonomyTermSeeder` lo invoca soltanto.
- **Senza opzioni allinea**: per ogni riga dell'elenco cerca per `identifier`, aggiunge ciò che
  manca, riallinea nome e icona, non cambia gli id e non tocca le tassonomie create a mano da Nova.
  **Con `--fresh` riparte da vuoto** (svuota `taxonomy_terms` e ricrea). **Con `--dry-run`** stampa
  cosa farebbe senza scrivere.
- **Lo lancia l'import**, nessuno deve ricordarsene: con `--reset` lo chiama con `--fresh`,
  senza `--reset` allinea soltanto (`ImportSardegnaSentieriCommand.php:150`). Sul ramo orario
  azzerare i termini romperebbe le relazioni dei sentieri non reimportati.
- **Nomi e icone concordati con Forestas stanno nel comando, non in Nova** (oc:9105). A ogni
  import il comando riscrive i nomi delle attività da `ACTIVITY_NAMES` (`accessible-trails`
  «Sentieri accessibili», `trails-for-everyone` «Sentieri per tutti», `educational-trails` «Sentieri
  didattici»; in inglese «Accessible trails», «Trails for everyone» ed «Educational trail») e le icone dei termini da `taxonomies()` (`inclusivity-disabilities-physical`,
  `-sensory`, `-cognitive`: `txn-disability-motor`, `txn-disability-sensory`,
  `txn-disability-cognitive`, le stesse del sito). Una modifica fatta in Nova a questi valori dura
  fino all'import dopo. L'icona di un'attività invece si scrive solo se manca: da `ACTIVITY_ICONS`
  nel comando e, quando l'import crea l'attività, dalla mappa di riserva `ICON_FALLBACK_MAP` del
  service. Le tre icone `txn-disability-*` devono essere nel set di icone dell'ambiente, lo stesso
  che usano Nova e l'App: su dev e UAT ci sono (09/12), su un ambiente nuovo arrivano con la messa
  in opera di oc:8969. `txn-disability-motor` la aggiunge anche
  `forestas:align-inclusivity-activities`, se manca (oc:9216).
- Il reset (`resetData()`) cancella anche le relazioni di tracce e POI in `taxonomy_termables`, ma
  non la tassonomia: il pivot polimorfo non ha chiave esterna, e con `RESTART IDENTITY` le righe
  vecchie si attaccherebbero ai sentieri nuovi.

## Le avvertenze sono una tassonomia come le altre

Fino a oc:8910 le avvertenze erano una tassonomia a sé: `taxonomy_warnings`, il suo pivot
`taxonomy_warningables`, due modelli e una Resource Nova. Oggi sono la tassonomia `warnings`, e le
due tabelle non esistono più — la migration che le toglie è
`2026_11_03_120000_drop_taxonomy_warnings_tables.php`.

- la **tassonomia** la crea `sardegnasentieri:configure-taxonomy-terms`, vuota, con l'icona
  `txn-alert` e a scelta multipla;
- i **termini** li porta l'import da Drupal (`field_avvertenze_e_pericoli`) e tengono
  l'`identifier` che avevano prima, `sardegnasentieri:warning:<tid>`: rinominare un'avvertenza in
  Drupal non rompe il collegamento;
- i **relazioni** seguono la stessa regola di sostituzione delle scale di difficoltà, perché
  `warnings` è fra le `IMPORT_OWNED_TAXONOMIES`: dopo un reimport restano quelli che Drupal dice
  adesso, mai la somma.

**I dati non sono stati migrati:** li riscrive l'import, e il conto torna con la sorgente —
794 relazioni su 219 sentieri, quanti sono i riferimenti distinti in Drupal. Le 818 righe che
c'erano nella vecchia tabella ne contenevano una ventina di orfane, rimaste indietro perché il
pivot vecchio non veniva svuotato dal reset.

**La vista Nova è rimasta dov'era**, `/nova/resources/taxonomy-warnings` e la stessa voce di
menu: `App\Nova\TaxonomyWarning` ora estende `AbstractTaxonomyTermsResource` del package, dichiara
la tassonomia e tiene l'`uriKey` di prima. Sulla scheda del sentiero, invece, le avvertenze non
sono più un campo a sé: stanno nel tab «Classifications» con le altre tassonomie.

## Come l'import mappa i termini di Drupal

- **L'identifier `sardegnasentieri:tid:<tid>` è l'aggancio**: l'import cerca il termine per quello
  e non per nome, quindi rinominare un termine da Nova non rompe niente.
- **Le tre scale di accessibilità di Drupal collassano in una**, più la categoria di disabilità.
  «Accessibile dis. Sensoriali → AE» produce due relazioni: il grado `AE` in `inclusivity-difficulty`
  e «sensoriale» in `inclusivity-disabilities`. Il perché: la call del 29/10 ha stabilito che il
  grado è **uno solo per sentiero** (Saba: «la scala di difficoltà è unica per il sentiero»); la
  categoria dice per quali disabilità vale. La mappa è `ACCESSIBILITY_TIDS` nel service.
- **Le righe di `field_frubilita` che puntano a una radice** (Trekking, Mountain Bike, ...) **si
  ignorano**: non hanno un grado da scrivere, e le attività di un sentiero vengono da
  `field_tipologia_sentiero`, che l'import legge già. Dedurle dalla difficoltà ne attribuirebbe
  di inesistenti.
- Un tid sconosciuto, o due gradi diversi nella stesso tassonomia a scelta singola, non sollevano
  eccezioni: l'import tiene il primo e segna il caso in
  `properties->forestas->classificazioni_anomale`, oltre che nel log `import`.

## «Alte vie» è un'attività (oc:9182)

Il cliente la chiede come filtro, «tutti i percorsi che oltrepassano i 1000 m». Allo scrum del 21/12
si è deciso di assegnarla con un command.

- **L'attività è `high-routes`**, «Alte vie» / «High routes», con l'icona `txn-mountain`: nomi e
  icona stanno in `ACTIVITY_NAMES` e `ACTIVITY_ICONS`, come quelli delle altre attività. L'icona del
  comando vale solo se manca: su dev, UAT e produzione dal 28/12/2026 ha `txn-activity-high-routes`,
  scelta in Nova come per altre sei attività, con i disegni del vecchio sito (oc:9237).
- **La assegna una volta `forestas:assign-high-routes`**, con una regola fissa: tipo di percorso
  Sentiero e `properties.dem_data.ele_max` maggiore di 1000. Itinerari e cammini restano fuori.
  Aggiunge e non toglie: non tocca le altre
  attività né una «Alte vie» messa a mano. Il 21/12, in produzione, la regola dava 114 sentieri;
  su Drupal erano 95.
- **Due voci «Alte vie» nel filtro vogliono dire nomi vecchi**: su un database fermo a prima di
  oc:9105 `hiking` si chiama ancora «Alte vie». Si
  riallinea con `sardegnasentieri:configure-taxonomy-terms` (prima con `--dry-run`), che le dà
  «Escursionismo». In produzione il 21/12 era già così.
- **Poi la gestisce Forestas a mano**, dalla sezione «Tassonomie» della Resource `EcTrack`. Un
  sentiero nuovo sopra i 1000 m non la riceve da solo. **Dopo le correzioni il command non si
  rilancia**: ridarebbe «Alte vie» ai sentieri da cui Forestas l'ha tolta.
- **L'import da Sardegna Sentieri la toglie**: è codice deprecato e non è stato adattato, quindi
  sostituisce le attività di ogni traccia. Se lo si lancia ancora su dev o UAT,
  dopo si rilancia `forestas:assign-high-routes`; le correzioni fatte a mano sono perse.
- **Il command calcola da sé il DEM che manca e pubblica le tracce toccate**: come e perché sta
  nel docblock di `AssignHighRoutesCommand`. Il servizio DEM è quello della produzione, quindi i
  lanci su dev, UAT e produzione vanno uno dopo l'altro, con `--isolated`. Il sito mostra i
  sentieri dal rinnovo successivo della sua copia delle tracce, o subito con «Aggiorna ora». Se la
  pubblicazione fallisce, si ripara con `--republish`.
- **Per tornare indietro** si cancellano da `taxonomy_activityables` le righe dell'attività e da
  `taxonomy_activities` la riga `high-routes`, che altrimenti resterebbe un'opzione vuota nel
  filtro di Nova. Poi si ripubblicano quelle tracce, con gli id presi dal log (voce
  `forestas:assign-high-routes`) e non con `--republish`, che cerca le tracce con l'attività, e
  infine le tile PBF dell'app, il `config.json` e l'`icons.json`.

## «Sentieri accessibili» e «Sentieri per tutti» seguono i dati (oc:9216)

Fino a oc:9216 c'era una sola attività, `accessible-trails`, che si chiamava «Sentieri per tutti» e
filtrava i sentieri accessibili.

| Attività | Identifier | Una traccia ce l'ha se e solo se |
|---|---|---|
| «Sentieri accessibili» | `accessible-trails` | ha almeno una disabilità accolta **oppure** un grado di difficoltà di accessibilità |
| «Sentieri per tutti» | `trails-for-everyone` | ha la classe di inclusività, cioè tutti e tre i punteggi; vale una classe qualsiasi, anche A6 |

- **Il grado conta** perché è l'unico dato di accessibilità che l'approvazione di un'istanza del
  Catasto scrive sulla traccia. Un'istanza approvata con `accessible-trails` ma senza grado perde
  l'attività al primo salvataggio.
- **La regola sta in un punto solo**, `App\Support\InclusivityActivities`. La applicano la Resource
  `EcTrack` a ogni salvataggio e il command `forestas:align-inclusivity-activities`. Una scelta
  fatta a mano nel campo delle attività dura fino al salvataggio: lo dice il testo sotto il campo.
- **Le altre strade non la applicano**: import, approvazione nel Catasto, tinker, cambio delle classi
  in `config/forestas.php`, e in Nova collegare o staccare una traccia dalla pagina di un termine o
  di un'attività. La traccia si allinea al suo salvataggio successivo, o rilanciando il command.
- **Quando usare `--skip-home` e `--republish`** dopo un import:
  [import-sardegna-sentieri-a-mano.md](../howto/import-sardegna-sentieri-a-mano.md).
- **Il command toglie anche le attività messe a mano** sulle tracce senza i dati: prima si legge
  l'elenco del `--dry-run`. Rinomina `accessible-trails`, crea `trails-for-everyone`, sistema le card
  della HOME (`config_home` ha una copia dei titoli) e riscrive il `config.json`. Se la pubblicazione
  si interrompe si ripara con `--republish --tracks=<id>`: gli id sono nel log, alla voce `published`.
- **Le icone delle due attività le aggiunge il command**, se mancano, al set dello shard
  (`<shard>/json/icons.json`, l'export di IcoMoon di `/icons-upload`), dai disegni in
  `resources/icons/`: `txn-trails-for-everyone`, in uso, `txn-trails-for-everyone-alt`, che si può
  scegliere in Nova, e `txn-disability-motor` di «Sentieri accessibili». Non cambia le icone che ci sono e salva prima una copia `icons-backup-<data>.json`.
  Poi riscrive l'`icons.json` di ogni app, che contiene solo le icone in uso ed è quello che legge il
  frontend. Un set caricato dopo da `/icons-upload` sostituisce tutto: se non ha queste icone, si
  rilancia il command. I worker di Horizon tengono il set in memoria: dopo si lancia
  `horizon:terminate` nel container `horizon-<app>`, perché da quello PHP non li trova.
- **Le immagini delle card della HOME**: il command sposta il logo `sentieri-per-tutti-card.png` dalla card
  di «Sentieri accessibili» a quella nuova, e la prima mostra la foto della sua attività. Un'immagine
  scelta dalla redazione, sulla card o sull'attività, non si tocca.
- **Per tornare indietro** non basta il revert del codice. Il command scrive nel log, alla voce
  `forestas:align-inclusivity-activities`, gli id delle tracce che hanno ricevuto e perso ciascuna
  attività, le durate delle righe tolte e il `config_home` di prima. I salvataggi in Nova invece non
  lasciano traccia. Il log è di livello `info`: con `LOG_LEVEL` più alto, com'è su dev e in
  produzione, si lancia con `docker exec -e LOG_LEVEL=info`, altrimenti non viene scritto.

## Quali dati sono manuali e quali importati

| Dato | Come si compila | Cosa fa l'import |
|---|---|---|
| Tre interi dell'inclusività (`forestas_inclusivity_physical`, `_aids`, `_digital`) | A mano, in Nova | Non li tocca |
| Due testi (`properties->forestas->inclusivity_independent_use`, `..._assistance`) | A mano, in Nova | Non li tocca |
| Grado di accessibilità e disabilità accolte | A mano, in Nova | Li sostituisce **solo se** Drupal ha almeno un termine di accessibilità per quel sentiero (oggi 2 sentieri su 614) |
| Le cinque scale di difficoltà (escursionistica, mtb, equitazione, nordic walking, mobilità dolce) | Da Drupal | Le **sostituisce a ogni import**: ciò che si compila a mano in queste tassonomie si perde al reimport del sentiero. Fa eccezione il **nome** delle attività e della scala: lo decide `ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES` (es. «Difficoltà equitazione», già «ippovia»), non Drupal, e l'import non lo sovrascrive (oc:9086) |

Le tassonomie create da Nova (tematismi, tipo percorso) non sono toccate dall'import.

**I dati compilati a mano si perdono solo con un `sardegnasentieri:import --reset` lanciato a
mano**: `ec_tracks` viene troncata (`resetData()`). Fino a oc:9139 succedeva su UAT ogni mattina
alle 06:00, ed era accettato finché non c'era una produzione; oggi nessun ambiente importa da solo
([ambienti-e-import.md](ambienti-e-import.md)). Le strade che erano state pensate per
proteggerli sono in `docs/features/8910-modello-dati-unico-classificazioni-accessibilita/notes.md`.

## «Accessibile» non è un campo, è una conseguenza

Decisione presa con il cliente nella call del 2 novembre 2026 e confermata il 3 (oc:8910): niente
interruttore sì/no. Da oc:9216 la conseguenza è un'attività che si accende e si spegne da sé: vedi
[«Sentieri accessibili» e «Sentieri per tutti»](#sentieri-accessibili-e-sentieri-per-tutti-seguono-i-dati-oc9216).

- **Il tab resta visibile anche quando è tutto spento**, perché si veda che la classificazione è
  in corso: oggi sono due sentieri su trecento ad averla.

### Nova e sito pubblico si comportano diversamente, e va bene così

- **In Nova i campi dell'inclusività si compilano su qualunque tipo di percorso**, itinerari
  compresi: Alessio Piccioli, il 3 novembre, «non deve esserci niente di legato». Infatti i due
  tassonomie `inclusivity-*` dichiarano solo `'tab' => 'Inclusivity'` e **nessun** `depends_on`,
  a differenza delle scale di difficoltà, che dipendono dalle attività
  (`ConfigureTaxonomyTermsCommand`).
- **Sulla scheda pubblica invece, per un contenuto di tipo itinerario, la sezione accessibilità
  non si mostra**: «l'itinerario non è classificato nel catasto» (Alessio Saba, 2 novembre).
  Quella regola vive nel sito, non in questo repository.
- Le due cose sembrano contraddirsi lette fuori contesto, ma parlano di due schermate diverse:
  **una dipendenza che nasconda l'inclusività agli itinerari non va aggiunta in Nova.**

## Il punteggio di inclusività

- **Derivato, mai memorizzato**: `App\Support\InclusivityScore::for()` somma i tre interi
  (12-100) e ne ricava la classe A1-A6; si deposita nell'indice Elasticsearch e in Nova si vede in
  sola lettura sul dettaglio.
- **`null` se manca anche uno solo dei tre valori**: un sentiero con il solo AF compilato non è
  in classe bassa, è non misurato.
- **Le soglie stanno in `config/forestas.php` (`inclusivity_classes`) e quelle di A3-A6 sono
  provvisorie.** La call ha fissato solo A1 (da 80 in su) e A2 (57-79): le altre vanno chieste a
  Forestas e sostituite con quelle del regolamento regionale.
- **Cambiando le soglie, le classi già nell'indice non si aggiornano**: serve un reindex. Basta
  quello normale e non `scout:import`, perché cambia il valore e non il mapping (a differenza di
  un mapping cambiato: oc:8681).
- Gli intervalli dei tre interi (11-55, 1-23, 0-22) sono validati in Nova, non nel database,
  perché possono cambiare ogni anno per determinazione del Tavolo Tecnico Regionale.

## Colonne di Forestas su `ec_tracks`

Le colonne che Forestas aggiunge a una tabella del package portano il prefisso `forestas_`
(`forestas_registry_code`, `forestas_survey_date`, `forestas_geographic_area`,
`forestas_inclusivity_*`): se il package aggiungesse una colonna omonima, il suo `ALTER TABLE`
fallirebbe al deploy. Nel dettaglio pubblico della traccia escono dentro `properties.forestas`
(`registry_code`, `survey_date`, `inclusivity`), non piatte: vedi
[dettaglio-della-traccia-dati-forestas.md](dettaglio-della-traccia-dati-forestas.md). Fa eccezione
`registry_code`, che viene dal registro dei codici e non più da `forestas_registry_code` (oc:9160).

## Lo stato di validazione è la famiglia `validation-status`

Era la colonna `ec_tracks.stato_validazione` con l'enum `StatoValidazione`; con oc:8932 è una
famiglia a scelta singola del modello unico. Enum e colonna non esistono più.

Da oc:9074 i suoi termini sono i **sette stati del §5.1.1 dell'Allegato I alla Delib.G.R. n. 40/40
del 29.7.2026** (Linee guida regionali per la R.E.S.), e l'identifier è il nome della famiglia più
il valore-indicatore: `validation-status-0` «Non ancora catalogato», `-1` «In fase di
accreditamento», `-2` «In fase di controllo, prima validazione o revisione», `-3` «Accreditamento
parziale (verifiche documentali parziali)», `-4` «Iter di accatastamento completato (inserito nel
catasto regionale)», `-5` «Tracciato validato tappa per tappa», `-6` «Tracciato completo e
gestito». Il `sort_order` del termine *è* quel numero, e
`tests/Feature/Taxonomy/StatusScalesTest.php` verifica che i due non divergano. Gli identifier
parlanti di prima (`-unverified`, `-under-review`, `-validated`, `-certified`) sono rinominati da
`RENAMED`; `-pre-registration` è invece ritirato, perché il 3 vuol dire un'altra cosa.

**Le etichette dei valori 2, 3 e 4 non sono quelle della delibera** ma quelle che l'Agenzia
Forestas ha fissato il 30 novembre 2026 rileggendo il documento (oc:9077): sul 3 la parola
percorribilità sparisce dall'accatastamento, che parla solo di documentazione. Dove le due fonti
divergono vale Forestas.

## La percorribilità è la famiglia `walkability-status`

Sei termini, `walkability-status-0`…`-5`, dichiarati da forestas e non dal package (oc:9074). **I
due estremi sono invertiti rispetto al testo della delibera**, per la stessa risposta del 30
novembre 2026: lo `0` è «Non percorribile» e l'`1` è «Non verificato (percorribilità sconosciuta o
non attestabile)»; seguono `-2` «Verifiche necessarie o in corso», `-3` «Parzialmente percorribile
/ in manutenzione», `-4` «Tracciato percorribile», `-5` «Tracciato controllato».

Ne discende una trappola: **lo 0 non è l'assenza del dato**, è un giudizio negativo dichiarato.
Chi cerca «non si sa» deve puntare all'1 — è quello che fa `WalkabilityInconsistencyService` per
l'anomalia «percorribilità mancante» — e la scheda PDF colora lo 0 di rosso come gli altri stati,
non di grigio.

- **Come si legge**: `$track->term('validation-status')` (identifier e nome del termine), oppure
  `terms['validation-status']` nell'indice Elasticsearch del percorso; nell'indice compare solo
  se la famiglia è accesa nell'app, e lo fa `configure-taxonomy-terms`; nel dettaglio della
  traccia è in `properties.taxonomies['validation-status']` (oc:8959).
- **Chi li legge sul sito WordPress**: il child di `wp-forestas` dichiara il proprio registro degli
  stati in `themes/forestas-child/inc/statuses.php` e `inc/search.php`, **con gli identifier scritti
  a mano**, e da lì costruisce le faccette «Validazione catastale» e «Percorribilità», che
  interrogano Elasticsearch su quei valori. Rinominare un identifier qui svuota quelle faccette, e
  lo stesso vale per i badge colorati di `style.css`. Dopo oc:9074 il registro del child è rimasto
  sugli identifier vecchi: finché non viene allineato, i due filtri del sito non trovano nulla.
- **Import**: i tid Drupal (4871, 4870, 4869, 4868, 4187, 4188, 4189) restano il contratto con la
  sorgente e stanno in `SardegnaSentieriImportService::VALIDATION_STATUS_TERMS`, con la
  corrispondenza che Forestas ha fissato il 30 novembre 2026 (oc:9077): ogni tid porta anche una
  percorribilità (`WALKABILITY_STATUS_TERMS`), e sull'accatastamento solo «Certificato» (4189)
  arriva al 6 — il criterio dichiarato è non attribuire d'ufficio i valori più alti della scala. La famiglia non
  è fra quelle sostituite sempre: se Drupal non dice nessuno stato, quello già scritto resta; un
  tid fuori mappa svuota la famiglia e finisce fra le anomalie come `missing_term`.
- **Nova**: campo `Select` in cima alla scheda e colonna in lista (`EcTrack::validationStatusField()`,
  con gli stati di `App\Models\EcTrack::validationStatusTerms()`); il filtro della lista è il
  `TaxonomyTermFilter` del package sulla famiglia, che propone anche i termini ritirati (vedi
  [8806-filtro-ec-tracce.md](8806-filtro-ec-tracce.md), oc:8988). Il campo generico del package per
  questa famiglia è tolto, altrimenti ci sarebbero due campi per lo stesso dato.
- **Database esistenti** (UAT, dev, locale vecchio) hanno ancora la colonna: dopo
  `sardegnasentieri:configure-taxonomy-terms` si lancia una volta `sardegnasentieri:move-validation-status`
  (`--dry-run` per provare), che sposta i valori e toglie la colonna, e si fa un reindex. Quando
  nessun database ha più la colonna, il comando si cancella.

## Le tassonomie di Forestas valgono sulle EC Track, non sui POI

`ConfigureTaxonomyTermsCommand` le accende sull'app con
`App::syncTaxonomiesForModel('EcTrack', …)`, quindi il pivot `app_taxonomy_term` porta
`models = ["EcTrack"]` per tutte e undici. Senza, una tassonomia accesa comparirebbe su ogni
contenuto dell'app, POI compresi: l'accensione dice dove esiste, non a cosa si applica. Su
Forestas l'app è una sola, quindi le due select dell'inclusività sarebbero finite sulla scheda di
ogni POI.

Il meccanismo è del package e si cambia dalla scheda dell'App, tab «Tassonomie», che ha due
elenchi: «Tassonomie EC Track» e «Tassonomie EC Poi». Una modifica fatta lì **sopravvive** agli
allineamenti: il comando usa `enableTaxonomiesForModel()`, che accende solo ciò che manca e non
tocca l'ambito di ciò che c'è già. Non sopravvive invece a un `--reset`, che ricrea tutto da
zero: una scelta che deve durare va messa nel comando. Sui Layer l'ambito non si
applica, perché lì le tassonomie sono filtri che scelgono i contenuti (oc:8910).
