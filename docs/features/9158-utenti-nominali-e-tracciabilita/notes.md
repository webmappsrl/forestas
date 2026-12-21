> Ticket: oc:9158

# Note di lavorazione — forestas

## Impronta dell'overview approvata

Approvata il 2026-12-17, 7 requisiti ([R1](overview.md#r1)–[R7](overview.md#r7)).
Finché il dev non fa il primo commit la versione approvata non ha un commit a cui ancorarsi: da
lì in poi il confronto si fa con
`git log --diff-filter=A --format=%H -1 -- docs/features/9158-utenti-nominali-e-tracciabilita/overview.md`.

## Modifiche ai requisiti

### 2026-12-18 — l'anagrafica degli enti la scrive chi ha il permesso, e l'assegnazione utente↔ente non esiste

- **Requisito:** [R5](overview.md#r5)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > L'anagrafica degli enti la scrive chi ha `manage-entes`, cioè `Administrator` ed `Editor`; a
  > chiunque entri in Nova resta la lettura, perché chi collega un ente a un sentiero deve
  > sapere chi è quell'ente. Nella stessa scheda dell'ente si collegano e si scollegano i
  > sentieri, e anche quello chiede `manage-entes`: sono campi `MorphToMany`, che Nova autorizza
  > con ability a sé e non con `update()`. Il requisito approvato metteva in OR il permesso e
  > l'associazione dell'utente all'ente: quella associazione non esiste, e la ragione sta in
  > [notes.md](notes.md).

- **[R5](overview.md#r5) e [R6](overview.md#r6) — l'assegnazione di un utente a un ente non
  esiste.** È la decisione che ha superato tutte le altre su questo punto, parole del dev: *«non
  esiste e non è mai esistita l'assegnazione utente ente, esiste solo traccia ente»*. Tolti il
  campo «Assigned entes» della scheda utente, il campo «Assigned users» della scheda dell'ente,
  l'`Ente` dal registro dei modelli assegnabili, `User::assignedEntes()` con il filtro della
  lista enti che ne dipendeva, e la `UserPolicy` di forestas, che esisteva solo per autorizzare
  quell'aggancio. Resta la tabella `assignables` del package con le sole app: è quella che dice
  su quali app lavora un tecnico, e regge tutto il resto. L'unico collegamento verso l'ente è
  `enteables`, fra sentiero ed ente.

  La lista degli enti resta leggibile a chi entra in Nova, e scrivibile a chi ha `manage-entes`:
  senza assegnazione non c'è più un sottoinsieme da mostrare, e chi collega un ente a un sentiero
  deve sapere chi è quell'ente.

- **[R5](overview.md#r5) — l'anagrafica degli enti la scrive solo chi ha il permesso** (passo
  intermedio della stessa giornata, superato dalla voce qui sopra per la parte sull'assegnato). Il requisito approvato metteva permesso e associazione **in OR** anche in
  scrittura: «modifica un ente chi ha il permesso **oppure** chi è associato a quell'ente». Il
  dev ha deciso diversamente, due volte di seguito: *«la gestione degli enti va solo agli admin e
  agli editor (appowner)»*, e poi *«a conti fatti solo admin e editor appowner possono manipolare
  gli enti»*. Oggi `EntePolicy::update()` chiede `manage-entes` e basta; all'assegnato resta la
  sola `view`, che gli serve a vedere il proprio ente nella lista.

  **Vale anche per i sentieri dell'ente**, ma per un'altra strada: avevo detto al dev che
  collegarli ricade in `update()`, e non è vero — sono campi `MorphToMany` e Nova li autorizza
  con ability a sé. Osservazione sua: *«ma non è un attach detach?»*. Ora i tre metodi ci sono e
  chiedono `manage-entes`, quindi gli sportelli del sentiero non agganciano più un sentiero al
  proprio ente: lo fa Forestas.

### 2026-12-18 — il tecnico collega gli enti dalla scheda del sentiero

- **Requisito:** [R6](overview.md#r6)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > Il tecnico collega e scollega gli enti dalla scheda del **sentiero**, scegliendo il ruolo
  > dell'ente fra i sei di `Ente::TRACK_ROLES`. Il campo era in sola lettura da oc:8932, quando
  > gli enti erano uno specchio di Drupal; non lo sono più, e l'import non riparte da solo su
  > nessun ambiente (oc:9139). Lo autorizza `App\Policies\EcTrackPolicy`, con le stesse
  > condizioni che valgono per modificare la traccia. Il requisito approvato diceva un'altra
  > cosa — chi può assegnare un utente a un ente — ed è decaduto con l'assegnazione stessa.

Il numero era di un altro requisito — chi può assegnare un utente a un ente — decaduto insieme a
quell'assegnazione: resta qui perché è la stessa decisione, vista dall'altro capo del legame.

- **[R5](overview.md#r5) — gli enti di un sentiero si collegano anche dalla scheda del
  sentiero, e lo fa il tecnico.** Richiesta del dev: *«l'utente tecnico deve poter fare attach
  detach di ognuno»*, riferito ai sei ruoli. Il campo «Enti» della detail view del sentiero era
  in sola lettura dal 2026-11 (oc:8932), perché gli enti erano uno specchio di Drupal e l'import
  riscriveva `enteables` a ogni giro. Non vale più: l'import non riparte da solo su nessun
  ambiente (oc:9139, con un test che lo verifica) e in produzione non si lancia, perché la
  sorgente del dato è forestas. A riscrivere un collegamento fatto a mano resta solo un
  `sardegnasentieri:import` lanciato da una persona, che su dev e UAT capita quando si rifà la
  base dati.

  Cosa è cambiato: l'`Ente` è uscito dallo specchio di `HasMirroredRelations` (POI correlati,
  percorsi correlati e percorsi vicini restano chiusi), il campo pivot `ruolo` da testo in sola
  lettura è diventato una select sui sei ruoli (`Ente::TRACK_ROLES`), `EcTrack::enti()` porta
  anche l'`id` del pivot — senza, «Detach» di un ruolo cancellava anche l'altro ruolo dello
  stesso ente sullo stesso sentiero — e `App\Policies\EcTrackPolicy` estende quella del package
  con `attachAnyEnte`, `attachEnte` e `detachEnte` legati a `canEditApp()`.

- **[R6](overview.md#r6) — il permesso per assegnare utenti a un ente era di forestas, non del
  package** — voce superata: quell'assegnazione non esiste più (prima voce di questa sezione).
  Resta valida la regola che l'aveva decisa, parole del dev: *«il permesso vive dove vive il
  modello che vuole gestire»*. L'`Ente` è di forestas, quindi `manage-entes` è di forestas, e
  `manage-assignments` del package resta per le assegnazioni del package, cioè le app.

### 2026-12-19 — il log delle modifiche si apre con un permesso, e lo ha anche l'Editor

- **Requisito:** [R4](overview.md#r4)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > Il log delle modifiche non è visibile ai tecnici fra loro. Lo apre il permesso
  > `view-action-log` del package, che hanno `Administrator` ed `Editor`: su ogni shard
  > l'`Editor` è chi possiede l'app e i suoi contenuti, e «chi ha toccato questa traccia» è una
  > domanda che si fa lui per primo. Fuori restano `Validator` ed `EcEditor`, che lavorano sui
  > contenuti senza possederli.

Parole del dev: *«l'admin e l'editor in qualsiasi shard devono vedere i log di tracciabilità»*, e
*«in più il permesso vive nel package come i ruoli»*. L'overview approvata lo riservava ai soli
`Administrator` descrivendolo come «il default del package»: quel default non esisteva, la
Resource del log elencava dei ruoli a mano.

### 2026-12-19 — la UserPolicy di forestas non serve più

- **Requisito:** [R7](overview.md#r7)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > Le policy di `User` e `App` valgono anche in forestas. Quella dell'utente è del package e
  > basta così: la `UserPolicy` di forestas è stata cancellata, perché esisteva solo per
  > autorizzare l'assegnazione agli enti. Oggi in `app/Providers/AppServiceProvider.php:145-154`
  > ci sono quelle di `Role`, `Permission`, `Tile`, `RegistroCatastaleRow`, `EcPoi` ed
  > `EcTrack`, e di `User` non c'è nulla; la Resource `App` non è personalizzata
  > (`app/Nova/App.php` è `class App extends WmNovaApp {}`) e il menu nasconde le voci con un
  > `canSee` su `hasRole('Administrator')` (`app/Providers/NovaServiceProvider.php:75-78`), che
  > non chiude l'indirizzo. Chi non è `Administrator` vede e modifica solo sé stesso fra gli
  > utenti, e non modifica le app salvo esserne l'owner, e non le cancella. Oggi l'owner
  > dell'app Sardegna Sentieri è `forestas@webmapp.it`, che è un `Editor`: la regola non deve
  > togliergli la modifica della propria app. I due lati dell'associazione e il `detach` seguono
  > [R7](../../../wm-package/docs/features/9158-utenti-nominali-e-tracciabilita/overview.md#r7)
  > del package.

Esisteva solo per autorizzare l'assegnazione di un utente a un ente: caduta quella, cade anche
lei, e resta la policy del package.

### 2026-12-21 — il tecnico vede in Nova solo ciò su cui lavora

- **Requisito:** [R8](overview.md#r8)
- **Effetto:** aggiunto
- **Decide:** dev
- **Testo nuovo:**
  > Il tecnico vede in Nova le cose su cui lavora e non le altre. I permessi sono uno per
  > modello — `manage-ec-tracks`, `manage-ec-pois`, `manage-layers`,
  > `manage-feature-collections`, `view-taxonomies` — e l'`EcEditor` ha i primi due. Layer,
  > feature collection e tassonomie restano a chi possiede l'app, perché sono la struttura e la
  > classificazione, non il contenuto: un layer decide quali sentieri l'app mostra. Le voci di
  > menu seguono le policy, così l'indirizzo diretto non apre quello che il menu nasconde. Il
  > requisito nasce dopo l'approvazione, dalla richiesta del dev riportata in
  > [notes.md](notes.md).

Richiesta del dev a lavoro avviato: *«al momento togliere layer e featurecollection dalla
visibilità di un ecEditor»* e, con lo screenshot del menu, *«anche la sezione tassonomie non deve
essere visibile»*. Da lì la forma dei permessi, uno per modello, raccontata per esteso in
«Decisioni».

### 2026-12-21 — la verifica degli utenti nominali punta al test, e i sette utenti restano da creare

- **Requisito:** [R1](overview.md#r1)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > Esistono sette utenti nominali, uno per sportello, che entrano in Nova con credenziali
  > proprie e possono creare e modificare le tracce dell'app Sardegna Sentieri. Cancellarle no:
  > quella resta all'account proprietario dell'app.

Il requisito non cambia: alla chiusura la sua riga `Verifica` passa dalla descrizione a mano al
test che lo dimostra.

### 2026-12-21 — i sette utenti nominali non esistono ancora

- **Requisito:** [R1](overview.md#r1)
- **Effetto:** non fatto
- **Decide:** dev

Il meccanismo c'è e il ruolo pure, ma gli utenti sono un dato: chi li crea e come arrivano le
credenziali va concordato con Forestas, ed è la condizione perché parta la formazione dei
tecnici.

### 2026-12-21 — la verifica dell'account proprietario punta al suo test

- **Requisito:** [R2](overview.md#r2)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > L'account condiviso resta il proprietario dell'app e continua a funzionare come oggi:
  > nessuna interruzione durante il passaggio.

Il requisito non cambia: alla chiusura la sua riga `Verifica` passa dalla descrizione a mano al
test che lo dimostra.

### 2026-12-21 — la verifica del «chi ha modificato cosa» punta al test del campo del log

- **Requisito:** [R3](overview.md#r3)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > Nella scheda di una traccia si vede chi l'ha modificata e cosa è cambiato.

Il requisito non cambia: alla chiusura la sua riga `Verifica` passa dalla descrizione a mano al
test che lo dimostra.

## Decisioni

- **Un permesso per modello: quattro al posto di due.** Si parte dalla richiesta del dev —
  *«al momento togliere layer e featurecollection dalla visibilità di un ecEditor»* — e si
  arriva alla forma dei permessi, passando per tre sue correzioni: la prima stesura guardava il
  ruolo `Administrator` e l'ownership invece di un permesso; la seconda metteva la policy in
  forestas, mentre *«il ruolo ecEditor vive nel package e per me questa decisione vale per tutti
  gli shard»*; la terza aveva un nome solo, `manage-app-structure`, per due modelli — *«se il
  ruolo è un contenitore di permessi i permessi devono essere capillari se no non concludiamo
  nulla»*.

  Un consulente esterno interrogato sulle best practice e sulla documentazione di spatie ha
  confermato quella linea, con la frase della pagina «Roles vs Permissions»: *«The more
  granular/detailed your permission-names … the easier it is to control access in your
  application»*. Il criterio che ne è uscito, e che resta valido per i prossimi: **un permesso
  si spezza quando esiste, o viene chiesto, un ruolo che ne vuole solo metà** — qui l'`EcEditor`.
  Scendere fino all'operazione (`view-layers`, `update-layers`) porterebbe a ~100 permessi con
  24 Resource per shard, e oggi nessun ruolo chiede «vede ma non modifica»: quella resta la
  regola per quando servirà. Lo stesso consulente ha corretto una premessa sbagliata che avevo
  dato per buona: spatie **non** mette i permessi in cache per utente, ma in un'unica voce con
  tutti i ruoli e permessi, quindi la granularità non ha un costo di performance.

  I quattro permessi, tutti nel package perché i modelli sono suoi:
  `manage-ec-tracks` e `manage-ec-pois` (Administrator, Editor, Validator, EcEditor),
  `manage-layers` e `manage-feature-collections` (Administrator, Editor). `manage-ec-content` e
  `manage-app-structure` non esistono più; nati in questo stesso ticket e mai arrivati in
  develop, nessuno shard li ha, e la migration li cancella dai DB di sviluppo dove sono rimasti.
  `User::canEditApp()` prende ora il permesso come secondo argomento: il permesso dice cosa,
  l'app dice dove, ed è la policy a sapere quale dei quattro serve. Anche quel metodo è nato in
  questo ticket, quindi la firma nuova non rompe nessuno shard.

  Le policy stanno nel package: `AppStructurePolicy`, astratta, con `LayerPolicy` e
  `FeatureCollectionPolicy` che dichiarano il proprio permesso, registrate dal provider; in
  forestas resta il `canSee` delle due voci di menu, che interroga la policy. Per gli altri
  shard il passaggio è da «tutti» a «chi ha il permesso e possiede l'app», perché per quei due
  modelli nessuna policy era registrata e Nova apriva a chiunque entrasse: su uno shard dove i
  layer li gestisce un altro ruolo, quel ruolo va aggiunto. Camminiditalia non è toccata, perché
  registra una `LayerPolicy` propria che vince su quella del package.

  Misurato in locale dopo la migration: `Administrator` ed `Editor` 13 permessi ciascuno,
  `Validator` ed `EcEditor` tre (`access-nova`, `manage-ec-tracks`, `manage-ec-pois`); il
  tecnico modifica tracce e POI della sua app e non vede i layer.

- **La tabella `assignables` resta com'è, polimorfica e con il campo `role`.** Alla ripresa del
  lavoro, prima della PR, il dev ha rimesso in discussione la tabella: *«non mi torna la reale
  utilità della tabella se usiamo i permessi spatie e i ruoli spatie non bastano le loro
  tabelle?»*. Non bastano: `model_has_roles` e `model_has_permissions` legano due cose, utente e
  ruolo, e non hanno il terzo termine, l'app. Senza, un tecnico con `manage-ec-tracks` lavorerebbe
  sulle tracce di ogni app dello shard. `apps.user_id` regge «un utente, N app» e non «N utenti,
  una app», che è la richiesta del ticket; i teams di spatie restano scartati per le ragioni già
  annotate. Due punti di forma restano aperti e sono stati portati al dev: la tabella è
  polimorfica con un solo tipo registrato (`App`, da quando l'ente è uscito) e il campo `role`
  del pivot ha un valore solo (`editor`). Il dev ha deciso di lasciare entrambi: cambiarli ora
  vuol dire rifare migration, modello, relazioni, due campi Nova e i test di entrambi i repo a
  PR aperta, per un guadagno di leggibilità e non di comportamento.

- **Anche la sezione Taxonomies fuori dalla vista dello sportello del sentiero.** Richiesta del
  dev, con lo screenshot del menu: *«anche la sezione tassonomie non deve essere visibile»*. Le
  classificazioni non hanno un `app_id` — un tipo di POI o un'attività valgono per l'intero
  shard — quindi qui manca il «dove» che le altre policy chiedono insieme al permesso: le apre
  chi non lavora su una sola app. Nuovo permesso `view-taxonomies` nel package, ad
  `Administrator` ed `Editor`, e `TaxonomyPolicy` da cui discendono le sette policy di famiglia
  già presenti (attività, tipi di POI, temi, zone, target, periodi, termini), registrate dal
  provider: anche queste esistevano senza che nessuno le registrasse, quindi Nova le apriva a
  chiunque entrasse. In forestas il `canSee` sta sulla `MenuSection`, e chiede il permesso
  invece della policy perché la sezione raggruppa modelli diversi.

  **Un permesso di sola lettura, e il nome lo dice.** La prima stesura lo chiamava
  `manage-taxonomies` e dava la scrittura anche all'`Editor`: un test del package,
  `TaxonomyTermPolicyTest`, è diventato rosso dicendo che l'`Editor` vede ma non crea, modifica
  né cancella i termini. Quella regola non era in discussione in questo ticket, quindi la
  policy la conserva — scrivere resta dell'`Administrator` — e il permesso si chiama
  `view-taxonomies`. Il giorno che la scrittura dovrà passare a un altro ruolo servirà un
  secondo permesso, non un `hasRole()` in più.

  Misurato in locale: `Administrator` legge e scrive, `Editor` legge e non scrive, `EcEditor`
  non vede la sezione né raggiunge le pagine.

- **Un test del package era rimasto indietro sui permessi diretti.** `AbstractUserResourceRoleGuardTest`
  verificava che un super-admin potesse assegnare un permesso diretto dal campo di Nova: non è
  più vero da quando i permessi si danno solo tramite i ruoli, e il campo è in sola lettura. Il
  test ora verifica il contrario, cioè che nemmeno lui scriva.

- **Il log delle modifiche si apre con un permesso, `view-action-log`, e lo hanno
  `Administrator` ed `Editor` su ogni shard.** Era un elenco di ruoli dentro
  `ActionResource::readerRoles()`, con il solo `Administrator`: il dev, davanti a un `EcEditor`
  che non vedeva la propria modifica, ha proposto la forma giusta — *«si può creare un permesso
  legato alla visibilità di questi log e assegnarlo al ruolo admin e editor»* — e poi ha deciso
  l'ambito: *«l'admin e l'editor in qualsiasi shard devono vedere i log di tracciabilità»*.
  Costante, permesso e assegnazione stanno nel package, dove vivono `action_events` e la
  Resource che li mostra; `readerRoles()` e la sottoclasse che lo shard avrebbe dovuto scrivere
  non servono più. Restano fuori `Validator` ed `EcEditor`: lavorano sui contenuti senza
  possederli, e il log è anche il registro di cosa ha fatto ciascuno. Uno shard che voglia
  allargarlo dà il permesso, senza toccare il codice del package — c'è un test che lo verifica.

- **Il seeder di forestas crea il permesso che assegna, anche quando è del package.** Bug trovato
  mettendo in opera il permesso nuovo: la migration del package porta un timestamp generato alla
  pubblicazione, quindi gira **dopo** `2026_12_17_160000_seed_forestas_roles_and_permissions`.
  Il seeder cercava `view-action-log`, non lo trovava ancora e non lo agganciava a nessuno, in
  silenzio. Ora `ForestasRolesService::give()` fa `ensurePermission()` prima di assegnare:
  `insertOrIgnore`, stesso nome e stesso guard. Sarebbe successo identico su UAT e in produzione,
  dove quelle migration girano per la prima volta.


- **Niente descrizione dei ruoli, per ora.** In Nova le caselle del campo «Ruoli» mostrano i soli
  nomi, e `EcEditor` non dice nulla a chi non ha letto il ticket. `spatie/laravel-permission`
  7.2.3 non prevede un campo per descriverli — la tabella `roles` ha `id`, `name`, `guard_name` e
  i timestamp — quindi servirebbe un testo scritto da noi sotto le caselle, oppure una colonna
  `description` con un modello `Role` dello shard. Il dev: *«per ora omettiamolo»*. Se si
  riprende, la strada consigliata è il testo nel codice, accanto all'elenco dei ruoli di
  `ForestasRolesService`: i ruoli li crea una migration con i loro permessi, e la loro
  descrizione è documentazione di una decisione nostra, non un campo da compilare.


- **Le assegnazioni si vedono solo da chi assegna, e da un elenco suo.** Il campo «Assigned apps»
  della scheda utente e «Assigned users» della scheda dell'app erano visibili a chiunque aprisse
  quelle schede — l'attach era chiuso dalle policy, ma l'elenco si leggeva. Ora entrambi hanno un
  `canSee` sul permesso `manage-assignments`, raccolto nella costante
  `RolesAndPermissionsService::MANAGE_ASSIGNMENTS`. Si guarda il permesso e non il ruolo, così
  ogni shard decide a chi darlo: è dell'`Administrator` ovunque, e su forestas anche dell'`Editor`,
  che crea i propri tecnici e li assegna.

- **Niente Resource per le assegnazioni: una colonna nella lista degli utenti.** La Resource
  `Assignment` di sola lettura era stata scritta e provata (quattro test verdi), poi tolta su
  domanda del dev — *«è una vista utile o possiamo integrare l'informazione nella vista
  utente?»*. Con un'app sola e otto utenti «chi lavora su cosa» coincide con «chi è assegnato», e
  ha già due risposte buone: «Assigned users» nella scheda dell'app e «Assigned apps» in quella
  dell'utente. Quello che mancava davvero era la **lista** utenti, dove un `MorphToMany` non si
  mostra e per sapere chi è assegnato si aprivano le schede una per una: ora c'è una colonna
  «Assigned apps» (`Text` calcolato, `onlyOnIndex`, un trattino per chi non ne ha), con lo stesso
  `canSee` sul permesso. `AbstractUserResource::$with` carica la relazione in una query sola,
  invece di una per riga. Sono spariti con la Resource: la sua policy, la voce di menu, i suoi
  test e le relazioni `user()`/`assignable()` aggiunte al modello, che non usava più nessuno.

- **Le migration della feature ridotte a una per repo**, dopo che il dev ha fatto notare che nulla
  è ancora stato mergiato in develop: i sette stub del package sono diventati
  `zz_2026_12_17_000001_assignments_roles_and_permissions.php.stub`, che crea la tabella
  `assignables`, il ruolo `EcEditor` e gli otto permessi con i ruoli che li ricevono. Stanno
  insieme perché è un cambiamento solo e va applicato tutto o niente: un ruolo senza i suoi
  permessi non fa nulla, e `manage-ec-content` senza i tre ruoli che già lavoravano sugli EC
  toglierebbe l'accesso a utenti che oggi ce l'hanno su ogni shard. In forestas resta in più la
  sola `2026_12_17_160000_seed_forestas_roles_and_permissions`, che semina `manage-entes`: vive in
  un altro repo e non si può accorpare. Il `down()` droppa la tabella e lascia ruoli e permessi,
  come le altre migration che li creano.


- **I tre ruoli del catasto**, come li ha definiti il dev: `Administrator` (noi, può tutto),
  `Editor` (Forestas, il committente: il «quasi admin» — gestisce contenuti ed enti, crea i
  tecnici e li assegna, non tocca ruoli e permessi), `EcEditor` (i sette sportelli del sentiero).

  Il terzo era nato qui come `Technician`, poi il dev ha osservato che il caso non è di forestas:
  *«quello che abbiamo fatto come custom in realtà è un caso d'uso che possiamo avere da altre
  parti»*. È vero anche per il nome — `Technician` è il mestiere presso un cliente, mentre il
  ruolo dice cosa fa nel sistema. Sta ora nel package come `EcEditor`, e nasce nudo: *«EcEditor
  permette di editare tutto ciò che classifichiamo ec, se poi allo stesso utente vogliamo dare
  l'opportunità di modificare i registri aggiungeremo anche il ruolo consono»*. Il Catasto quindi
  non passa di lì: sarà un ruolo a sé, quando servirà.

  Che il ruolo possa nascere nudo lo rende possibile un fatto misurato: le policy EC guardano
  l'assegnazione e non il ruolo, quindi `Technician`, `Contributor` e `Validator` assegnati a
  un'app modificavano tutti e tre la stessa traccia (`prima=false`, `dopo l'assegnazione=true`).
  Il ruolo dice soltanto che quell'utente non ha poteri globali.

  Da ricordare: i ruoli di spatie **sommano** i permessi, non restringono. Un utente con
  `EcEditor` più `Editor` avrebbe tutto di `Editor`: perché il limite valga, i sette devono avere
  quel ruolo e basta.

- **`manage-entes` solo ad `Administrator` ed `Editor`.** Nella prima stesura l'avevano anche
  `Validator` e `Contributor`, per non togliere niente a nessuno nel passaggio: erano i ruoli che
  già entravano in Nova quando l'`Ente` non aveva policy. Leggendo la mappa dei ruoli è saltato
  fuori che il `Contributor` — il ruolo degli autori dei contenuti importati — cancellava
  qualsiasi ente, e il `Validator` valida gli UGC e di anagrafiche non si occupa. Di utenti con
  quei due ruoli in locale non ce n'è nessuno. Tolti su decisione del dev.

- **Il permesso `manage-ec-content`, nel package.** Avevo fatto nascere `EcEditor` senza permessi,
  perché l'assegnazione da sola bastava a far modificare le tracce. Il dev: *«insieme abbiamo
  deciso che il ruolo ecEditor può operare sugli ec»*. Da lì il permesso: il ruolo dice **cosa**
  una persona può toccare, l'assegnazione **dove**, e `User::canEditApp()` ora chiede entrambi. Lo
  hanno `Administrator`, `Editor`, `Validator` ed `EcEditor` — i primi tre perché lavoravano sugli
  EC prima che il permesso esistesse, e senza di loro nella stessa migration ogni shard perderebbe
  l'accesso ai contenuti al deploy. Il `Contributor` non ce l'ha: non editava EC e non lo fa più.

- **I permessi si danno con i ruoli, mai alla singola persona.** Regola del team, richiamata dal
  dev guardando la lista utenti: *«abbiamo deciso che non si possono mettere permessi diretti ma
  solo tramite ruoli»*. Il campo «Permissions» di `AbstractUserResource` è un
  `PermissionBooleanGroup` sui permessi **diretti** (`model_has_permissions`), non su quelli del
  ruolo: per questo un `EcEditor` — e anche un `Administrator` — li mostra tutti a ✗, e nella
  lista la colonna era una fila di crocette rosse che diceva il falso a chi la leggeva. Ora il
  campo è di sola lettura, non scrive più nulla al salvataggio, e si mostra solo dove righe
  dirette esistono già: un residuo da togliere, non un modo per aggiungerne. Su forestas non ce
  ne sono (0 righe), quindi la colonna sparisce da lista e scheda. Sono spariti con lui il
  `fillUsing` che faceva `syncPermissions()` e il `dependsOn('roles')` che proponeva i permessi
  del ruolo scelto — era proprio la strada che trasformava un permesso di ruolo in uno diretto al
  primo salvataggio.

- **Su `EntePolicy` ciò che non è nominato è negato.** Proposta del dev davanti al buco
  dell'attach: *«a me piacerebbe magari il contrario, se manca la policy non autorizza»*. Si fa
  con un `__call` che restituisce `false`, perché Nova e `Gate` scelgono con `is_callable` e non
  con `method_exists`: il magic method basta a far credere a entrambi che l'ability esista. Vale
  solo qui — l'inversione sulle policy del package chiuderebbe in un colpo, su ogni shard, tutte
  le ability che quelle policy non nominano (`addX`, `runAction`, `replicate`, gli `attach` di
  ogni relazione), ed è un ticket a sé.

- **L'`Editor` cancella gli enti.** Prima gliel'avevo negato per coerenza con l'`App`; il dev:
  *«gli editor sono forestas il nostro committente penso che debba avere la facoltà di
  cancellare»*. Resta il legame da ricordare: se un giorno i tecnici diventassero `Editor`,
  erediterebbero anche la cancellazione.

- **`ForestasRolesService` è il punto unico di ruoli e permessi di forestas**, l'equivalente di
  `RolesAndPermissionsService::seedDatabase()` del package. Esiste perché serve in due momenti
  che devono dire la stessa cosa: la migration, che allinea un database esistente, e i test,
  dove il database parte vuoto e le migration girano **prima** che i ruoli esistano — li crea il
  seeder del package, non una migration, quindi una migration che cerca «il ruolo Editor» non
  trova niente e non aggancia nulla. È il motivo per cui `manage-entes` risultava assente in
  test pur esistendo in tabella.

- **Una migration sola, non due.** `Technician` e `manage-entes` erano nate separate; quando il
  contenuto è passato nel service si sono ridotte alla stessa riga, e il dev l'ha fatto notare.
  Il `down()` è vuoto come in `add_editor_role` e `add_contributor_role`: togliere un ruolo già
  assegnato farebbe saltare i vincoli su `model_has_roles`.

- **Ruoli e permessi si creano con una migration**, come già `add_editor_role`,
  `add_contributor_role` e `add_access_nova_permission`. Sono righe di tabella, non schema, ma la
  migration è l'unico meccanismo che gira da solo al deploy su tutti e quattro gli ambienti; un
  seeder andrebbe ricordato a mano, e in produzione è una scrittura manuale sul database.

## Bug trovati

- **L'`Ente` non aveva policy, quindi Nova autorizzava chiunque.** Misurato prima di scrivere la
  policy, sull'ente «CAI sezione di Nuoro»: ogni utente risultava `update=true` e `delete=true`,
  compreso il client programmatico `Sus`. Che oggi lo modifichino in due non era una regola, era
  che in due soli entravano in Nova.

- **Nova chiede alla policy dell'ente il permesso di assegnare**, non a quella dell'utente:
  senza `attachAnyUser`, `attachUser` e `detachUser` su `EntePolicy` un assegnato avrebbe potuto
  assegnare altri al proprio ente.

- **I sentieri dell'ente si attaccavano e si staccavano senza alcun controllo.** Misurato sul
  tecnico `EcEditor` assegnato, dopo aver chiuso `update()`: `update=false` ma
  `attachAny=true, attach=true, detach=true`. Nova per le relazioni chiede `attachAnyEcTrack`,
  `attachEcTrack` e `detachEcTrack` alla policy dell'ente, e quando il metodo manca **autorizza**
  (`vendor/laravel/nova/src/Authorizable.php:277`). È lo stesso buco dell'ente senza policy, un
  piano più sotto.

- **L'`EcEditor` entrava in Nova senza il permesso che dice che ci sta.** Trovato dal dev
  provando a impersonare l'utente 13: *«perché non posso più impersonare?»*. Il ruolo nasceva con
  il solo `manage-ec-content`, e in Nova entrava perché il gate di forestas blocca per nome
  (`Guest`, `Sus`) e non guarda il permesso; ma `User::canBeImpersonated()` del package richiede
  `access-nova`, e con esso ogni altro controllo che lo legge. Aggiunto al ruolo nel seeder del
  package e con la migration `zz_2026_12_17_000007`.

- **Il ruolo `Sus` non lo crea né una migration né un seeder**: in produzione è stato inserito a
  mano insieme al client, e nel database di test non esiste. Il test che lo riguarda lo crea.
  È esattamente il caso che le migration evitano.

## Follow-up

- **Invertire il default delle autorizzazioni nel package**: oggi, quando una policy non ha il
  metodo dell'ability, Nova autorizza, e le ability che una policy non nomina sono molte più di
  quelle che scriviamo. Qui è stato chiuso con un `__call` sulla sola `EntePolicy`; farlo sulle
  policy del package tocca quattro shard e va valutato policy per policy, in un ticket suo.
- **Tre pagine da correggere alla chiusura**, perché dicono che il campo «Enti» del sentiero è in
  sola lettura: `docs/knowledge/8566-ruoli-degli-enti-sui-sentieri.md`, la riga corrispondente
  nella tabella «Conoscenza» del `CLAUDE.md`, e la voce su `HasMirroredRelations` in
  `.claude/rules/nova.md`.
- **I sette utenti**: chi li crea e come arrivano le credenziali resta da concordare.
- **I 96 test del package che usano `Tests\TestCase` non girano in nessuna CI**: sono esclusi da
  quella del package (userebbero una classe che lì non esiste) e fuori dalle testsuite di
  forestas. È così che un test è rimasto rosso un mese. Si chiude con una testsuite dedicata nel
  `phpunit.xml` di forestas, da fare in un ticket suo.
