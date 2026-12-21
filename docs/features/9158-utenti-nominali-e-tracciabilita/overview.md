> Ticket: oc:9158
> Stato: approvata il 2026-12-17
> Stato: chiusa il 2026-12-21
>
> Le differenze fra questo testo e la versione approvata sono spiegate una per una in
> [notes.md](notes.md), sezione «Modifiche ai requisiti».

# Utenti nominali per i sette sportelli del sentiero

## Cosa cambia

I tecnici dei sette «sportelli del sentiero» di Forestas entrano nel catasto
con un utente proprio invece dell'account condiviso, e possono modificare le
tracce dell'app Sardegna Sentieri. Di ogni modifica si sa chi l'ha fatta.

In più il campo «Enti» della scheda del sentiero torna modificabile: il tecnico
collega e scollega gli enti del sentiero con il loro ruolo, cosa che prima si
poteva fare solo dalla scheda dell'ente. L'anagrafica degli enti, invece, la
scrive solo chi ha `manage-entes`, cioè Webmapp e Forestas.

L'assegnazione di un utente a un **ente** non esiste e non è mai esistita: gli
ambiti sono le app, e il legame con l'ente è quello del sentiero.

La struttura che rende possibili entrambe le cose sta nel package: vedi
[wm-package/docs/features/9158-utenti-nominali-e-tracciabilita/overview.md](../../../wm-package/docs/features/9158-utenti-nominali-e-tracciabilita/overview.md).
Qui resta ciò che è di Forestas: quali persone, su quale app, con quale ruolo,
e gli enti, che esistono solo in questo shard.

## Perché

Oggi si entra con un unico account condiviso, `forestas@webmapp.it`, e non si
sa chi abbia modificato cosa. Alessio Saba, alla call del 15/12/2026: «noi
abbiamo sette sportelli del sentiero con un tecnico in ogni sportello del
sentiero che dovrebbe caricare, modificare o aggiornare le tracce». La
formazione dei tecnici è subordinata a questo lavoro: finché non c'è, Saba e
Gianluca Schirru fanno le modifiche al posto dei colleghi.

La tracciabilità non l'ha chiesta il cliente — alla call Saba ha detto «non è
una priorità, diciamo» — ma serve a Webmapp: con sette interlocutori al posto
di uno, una segnalazione del tipo «è stato modificato questo e quello» non ha
risposta se non si sa chi ha toccato cosa. Per questo le due parti si
rilasciano insieme.

L'Ente come secondo ambito era entrato qui per una ragione tecnica — provare il
meccanismo del package su due forme diverse — ed è uscito in corso d'opera:
quell'assegnazione non esiste. Resta il lavoro sugli enti che serve davvero ai
sette tecnici, cioè collegarli al sentiero.

## Punto di partenza

- Un solo utente usa il catasto per conto del cliente: `forestas@webmapp.it`,
  ruolo `Editor`, id 2. È anche il proprietario dell'unica app
  (`apps.user_id = 2`, app «Sardegna Sentieri», id 1) e l'autore di tutte le
  757 tracce e dei 43 layer.
- Gli altri utenti sono `team@webmapp.it` (`Administrator`, Webmapp) e quattro
  client `Sus`.
- Il Catasto in Nova è aperto a `Administrator` ed `Editor`
  (`TrailRegistryPolicy::ROLES`, nel package).
- I ruoli dello shard nascono da `database/seeders/SardegnaSentieriSeeder.php:17`:
  `Administrator`, `Editor`, `Validator`, `Guest`.
- Nessun import gira da solo: «Nessun ambiente importa da solo […] Il comando
  si lancia a mano, mai in produzione» (`.claude/rules/import-sardegna-sentieri.md`,
  oc:9139). Quindi in produzione le tracce cambiano solo dal backoffice.
- L'`Ente` non ha oggi **nessuna policy registrata**
  (`app/Providers/AppServiceProvider.php:145-154`): chiunque entri in Nova vede
  e modifica tutti gli enti.
- Collegare e scollegare un sentiero da un ente si fa solo dalla detail view
  dell'ente (`app/Nova/Ente.php:124-142`); sulla traccia il campo «Enti» è in
  sola lettura (`app/Nova/EcTrack.php:108-114`, oc:8932). Quindi governare
  l'ente governa anche quelle associazioni, e non tocca le tracce.
- Il DB locale ha 1346 righe in `enteables`, con sei ruoli dell'ente sul
  sentiero e il ruolo dentro la chiave unica (oc:8566).

## Requisiti

- <a id="r1"></a>**R1** — Esistono sette utenti nominali, uno per sportello,
  che entrano in Nova con credenziali proprie e possono creare e modificare le
  tracce dell'app Sardegna Sentieri. Cancellarle no: quella resta all'account
  proprietario dell'app.
  - **Verifica:** wm-package tests/Feature/AssignmentTest.php › `test_l_assegnato_vede_e_modifica_ma_non_cancella`
  - **Non fatto:** i sette utenti non esistono ancora — chi li crea e come arrivano le credenziali resta da concordare con Forestas.
- <a id="r2"></a>**R2** — L'account condiviso resta il proprietario dell'app e
  continua a funzionare come oggi: nessuna interruzione durante il passaggio.
  - **Verifica:** wm-package tests/Feature/AssignmentTest.php › `test_l_owner_resta_come_prima`
- <a id="r3"></a>**R3** — Nella scheda di una traccia si vede chi l'ha
  modificata e cosa è cambiato.
  - **Verifica:** wm-package tests/Feature/UserAndAppPolicyTest.php › `test_il_campo_del_log_mostra_le_sole_chiavi_cambiate`
- <a id="r4"></a>**R4** — Il log delle modifiche non è visibile ai tecnici fra
  loro. Lo apre il permesso `view-action-log` del package, che hanno
  `Administrator` ed `Editor`: su ogni shard l'`Editor` è chi possiede l'app e i
  suoi contenuti, e «chi ha toccato questa traccia» è una domanda che si fa lui
  per primo. Fuori restano `Validator` ed `EcEditor`, che lavorano sui contenuti
  senza possederli.
  - **Verifica:** wm-package tests/Feature/UserAndAppPolicyTest.php › `test_il_log_e_riservato_a_chi_ha_il_permesso`
- <a id="r5"></a>**R5** — L'anagrafica degli enti la scrive chi ha
  `manage-entes`, cioè `Administrator` ed `Editor`; a chiunque entri in Nova
  resta la lettura, perché chi collega un ente a un sentiero deve sapere chi è
  quell'ente. Nella stessa scheda dell'ente si collegano e si scollegano i
  sentieri, e anche quello chiede `manage-entes`: sono campi `MorphToMany`, che
  Nova autorizza con ability a sé e non con `update()`. Il requisito approvato
  metteva in OR il permesso e l'associazione dell'utente all'ente: quella
  associazione non esiste, e la ragione sta in [notes.md](notes.md).
  - **Verifica:** [tests/Feature/Ente/EntePolicyTest.php](../../../tests/Feature/Ente/EntePolicyTest.php) › `chi ha il permesso collega e scollega i sentieri di un ente`
- <a id="r6"></a>**R6** — Il tecnico collega e scollega gli enti dalla scheda
  del **sentiero**, scegliendo il ruolo dell'ente fra i sei di
  `Ente::TRACK_ROLES`. Il campo era in sola lettura da oc:8932, quando gli enti
  erano uno specchio di Drupal; non lo sono più, e l'import non riparte da solo
  su nessun ambiente (oc:9139). Lo autorizza `App\Policies\EcTrackPolicy`, con
  le stesse condizioni che valgono per modificare la traccia. Il requisito
  approvato diceva un'altra cosa — chi può assegnare un utente a un ente — ed è
  decaduto con l'assegnazione stessa.
  - **Verifica:** [tests/Feature/Nova/TrackEntiFieldTest.php](../../../tests/Feature/Nova/TrackEntiFieldTest.php) › `il tecnico collega e scollega gli enti dei sentieri del suo ambito`
- <a id="r7"></a>**R7** — Le policy di `User` e `App` valgono anche in
  forestas. Quella dell'utente è del package e basta così: la `UserPolicy` di
  forestas è stata cancellata, perché esisteva solo per autorizzare
  l'assegnazione agli enti. Oggi in `app/Providers/AppServiceProvider.php:145-154` ci sono
  quelle di `Role`, `Permission`, `Tile`, `RegistroCatastaleRow`, `EcPoi` ed
  `EcTrack`, e di `User` non c'è nulla; la Resource `App` non è personalizzata
  (`app/Nova/App.php` è `class App extends WmNovaApp {}`) e il menu nasconde le
  voci con un `canSee` su `hasRole('Administrator')`
  (`app/Providers/NovaServiceProvider.php:75-78`), che non chiude l'indirizzo.
  Chi non è `Administrator` vede e modifica solo sé stesso fra gli utenti, e
  non modifica le app salvo esserne l'owner, e non le cancella. Oggi l'owner
  dell'app Sardegna Sentieri è `forestas@webmapp.it`, che è un `Editor`: la
  regola non deve togliergli la modifica della propria app. I due lati
  dell'associazione e il `detach` seguono [R7](../../../wm-package/docs/features/9158-utenti-nominali-e-tracciabilita/overview.md#r7) del package.
  - **Verifica:** wm-package tests/Feature/UserAndAppPolicyTest.php › `test_senza_permesso_non_si_tocca_la_scheda_di_un_altro`
- <a id="r8"></a>**R8** — Il tecnico vede in Nova le cose su cui lavora e non
  le altre. I permessi sono uno per modello — `manage-ec-tracks`,
  `manage-ec-pois`, `manage-layers`, `manage-feature-collections`,
  `view-taxonomies` — e l'`EcEditor` ha i primi due. Layer, feature collection
  e tassonomie restano a chi possiede l'app, perché sono la struttura e la
  classificazione, non il contenuto: un layer decide quali sentieri l'app
  mostra. Le voci di menu seguono le policy, così l'indirizzo diretto non apre
  quello che il menu nasconde. Il requisito nasce dopo l'approvazione, dalla
  richiesta del dev riportata in [notes.md](notes.md).
  - **Verifica:** [tests/Feature/Nova/AppStructureVisibilityTest.php](../../../tests/Feature/Nova/AppStructureVisibilityTest.php) › `il tecnico non vede e non tocca i layer, nemmeno della sua app`

## Rischi

- **Le credenziali dei sette tecnici.** Chi crea gli utenti e come arrivano le
  password non è stato deciso in call. Va concordato con Forestas prima del
  rilascio, perché è la condizione perché la formazione parta.
- **Il ruolo dei tecnici, e il Catasto Sentieri.** Rischio chiuso: i tecnici
  hanno un ruolo nuovo del package, `EcEditor`, che nasce senza poteri globali,
  e il Catasto è passato da ruolo a permesso (`access-trail-registry`,
  assegnato ad `Administrator` ed `Editor` nella stessa migration, così nessuno
  perde l'accesso). Il rischio vero era un altro, e si è verificato: le policy
  del package nominano `Editor` dodici volte, dieci per concedere e due per
  negare, quindi un ruolo diverso non è neutro. Per questo i permessi sono
  diventati uno per modello: `EcEditor` riceve esattamente quelli che gli
  servono, invece di ereditare per somiglianza con un altro ruolo. Resta da
  ricordare che i ruoli di spatie **sommano**: `EcEditor` più `Editor` dà tutto
  di `Editor`, quindi i sette devono avere quel ruolo e basta.
- **Il log mostra l'operato dei colleghi.** È il motivo per cui [R4](#r4) lo
  restringe: una volta acceso per tutti, spegnerlo è spiacevole.
- **Le policy nuove dove prima non c'era niente.** Scrivere una policy dove
  non ce n'era nessuna introduce un `no` dove tutti passavano. Vale per
  l'`Ente`, e durante il lavoro si è scoperto che valeva anche per layer,
  feature collection e tassonomie: le policy del package esistevano, ma non le
  registrava nessuno. Sono i punti da provare con attenzione, perché un errore
  qui toglie qualcosa a chi oggi lavora — e gli enti alimentano anche le API
  pubbliche per il sito WordPress (oc:8965).

## Out of scope

- Limitare un tecnico al proprio territorio o a un insieme di sentieri: il
  cliente non l'ha chiesto, e i sette sportelli sono territoriali ma nessuno ha
  nominato una divisione dei contenuti. Il `Layer` come ambito contenitore
  resta fuori anche nel package.
- Associare i sette tecnici a degli enti: [R5](#r5) costruisce il meccanismo,
  non lo popola. Chi debba gestire quali enti lo decide Forestas.
- La formazione dei tecnici, che è un'attività a sé.

## Moduli toccati

In `forestas`:

- `database/migrations/2026_12_21_…_zz_…_assignments_roles_and_permissions.php`
  — la migration del package, pubblicata qui;
- `database/migrations/2026_12_17_160000_seed_forestas_roles_and_permissions.php`
  — `manage-entes`, che è di forestas;
- `app/Services/ForestasRolesService.php` — il punto unico di ruoli e permessi
  dello shard;
- `app/Policies/EntePolicy.php` — nuova, con le ability di `attach` e `detach`
  dei sentieri;
- `app/Policies/EcTrackPolicy.php` — nuova, estende quella del package con le
  ability verso l'ente;
- `app/Policies/UserPolicy.php` — **cancellata**: basta quella del package;
- `app/Providers/AppServiceProvider.php` — la registrazione delle policy;
- `app/Providers/NovaServiceProvider.php` — il `canSee` delle voci «Layer»,
  «Feature Collection» e della sezione «Taxonomies»;
- `app/Nova/EcTrack.php` e `app/Models/EcTrack.php` — il campo «Enti»
  scrivibile, con la select del ruolo e l'`id` del pivot;
- `app/Nova/Ente.php`, `app/Models/Ente.php` — i sei ruoli e la pulizia di ciò
  che riguardava l'assegnazione;
- `app/Nova/Concerns/HasMirroredRelations.php` — gli enti escono dallo specchio;
- `app/Nova/User.php`, `app/Models/User.php` — ciò che resta dopo la rimozione
  dell'assegnazione agli enti;
- `docs/knowledge/8566-ruoli-degli-enti-sui-sentieri.md`, `CLAUDE.md` e
  `.claude/rules/nova.md` — dicevano che il campo «Enti» è in sola lettura;
- la creazione dei sette utenti, che è un dato e non codice, e resta da fare.
