> Ticket: oc:9158
> Stato: approvata il 2026-12-17

# Utenti nominali per i sette sportelli del sentiero

## Cosa cambia

I tecnici dei sette «sportelli del sentiero» di Forestas entrano nel catasto
con un utente proprio invece dell'account condiviso, e possono modificare le
tracce dell'app Sardegna Sentieri. Di ogni modifica si sa chi l'ha fatta.

In più l'**Ente** diventa un ambito: si può dare a una persona il diritto di
modificare alcuni enti e non tutti.

La struttura che rende possibili entrambe le cose sta nel package: vedi
[wm-package/docs/features/9158-utenti-nominali-e-tracciabilita/overview.md](../../../wm-package/docs/features/9158-utenti-nominali-e-tracciabilita/overview.md).
Qui resta ciò che è di Forestas: quali persone, su quale app, con quale ruolo,
e l'Ente come ambito, perché gli enti esistono solo in questo shard.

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

L'Ente come ambito non l'ha chiesto il cliente e non serve ai sette tecnici.
Entra qui per una ragione tecnica: il meccanismo del package è generico, e un
meccanismo generico provato su un caso solo è un'ipotesi. L'`App` è un
contenitore — si governano i suoi contenuti — mentre l'`Ente` è un oggetto: si
governa il record stesso. Sono le due forme che il package deve reggere, e
farle nascere insieme costa poco adesso e molto dopo.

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
  **Verifica:** Sette utenti con email proprie entrano in Nova con le proprie credenziali, aprono e salvano una traccia dell'app Sardegna Sentieri, e ne creano una nuova che compare nell'app.
- <a id="r2"></a>**R2** — L'account condiviso resta il proprietario dell'app e
  continua a funzionare come oggi: nessuna interruzione durante il passaggio.
  **Verifica:** `forestas@webmapp.it` resta l'owner dell'app e continua a fare tutto quello che faceva prima del rilascio, compresa la cancellazione delle tracce.
- <a id="r3"></a>**R3** — Nella scheda di una traccia si vede chi l'ha
  modificata e cosa è cambiato.
  **Verifica:** Nella detail view di una traccia si legge chi l'ha modificata e quali campi sono cambiati, anche per una modifica registrata prima di questo lavoro.
- <a id="r4"></a>**R4** — Il log delle modifiche è visibile solo agli
  `Administrator`, non ai tecnici fra loro. È il default del package: qui si
  verifica che valga anche su questo shard, senza riscriverlo.
  **Verifica:** Un tecnico apre la detail view di una traccia e non vede il pannello del log; un `Administrator` lo vede.
- <a id="r5"></a>**R5** — L'`Ente` è registrato come ambito. Modifica un ente
  chi ha il **permesso** sugli enti **oppure** chi è associato a quell'ente;
  collegare e scollegare i sentieri dell'ente rientra in quel diritto, perché è
  una modifica dell'ente e non della traccia. Il permesso è assegnato al
  rilascio ai ruoli che oggi entrano in Nova, così nessuno perde niente — e se i
  tecnici nascono con un ruolo nuovo, va detto se quel ruolo lo porta; a chi
  non ce l'ha restano i soli enti associati, e nella lista vede quelli. Il ramo
  del permesso non è un di più: oggi l'`Ente` non ha policy e tutti modificano
  tutti gli enti, quindi mettere in OR l'associazione con «tutti» non
  limiterebbe nessuno e la sola associazione, da sola, toglierebbe diritti
  invece di aggiungerne — il contrario di come funziona l'ambito `App`, dove il
  ramo di base (`ownsApp()`) è già restrittivo.
  **Verifica:** Un utente associato a un ente lo apre e lo salva, vi collega e scollega un sentiero, e nella lista vede solo gli enti a cui è associato; senza il permesso e senza associazioni non ne vede nessuno. Chi ha il permesso continua a vederli tutti, come prima del rilascio.
- <a id="r6"></a>**R6** — Associare un utente a un ente è riservato a chi ha il
  permesso previsto dal package, non al ruolo. Senza i metodi di policy
  dell'ente, Nova autorizzerebbe chiunque.
  **Verifica:** Un utente senza il permesso riceve un diniego quando prova ad associare sé stesso o altri a un ente, da entrambi i lati.
- <a id="r7"></a>**R7** — Le policy di `User` e `App` sono registrate anche in
  forestas. Oggi in `app/Providers/AppServiceProvider.php:145-154` ci sono
  quelle di `Role`, `Permission`, `Tile`, `RegistroCatastaleRow`, `EcPoi` ed
  `EcTrack`, e di `User` non c'è nulla; la Resource `App` non è personalizzata
  (`app/Nova/App.php` è `class App extends WmNovaApp {}`) e il menu nasconde le
  voci con un `canSee` su `hasRole('Administrator')`
  (`app/Providers/NovaServiceProvider.php:75-78`), che non chiude l'indirizzo.
  Chi non è `Administrator` vede e modifica solo sé stesso fra gli utenti, e
  non modifica le app salvo esserne l'owner, e non le cancella. Oggi l'owner
  dell'app Sardegna Sentieri è `forestas@webmapp.it`, che è un `Editor`: la
  regola non deve togliergli la modifica della propria app. I due lati
  dell'associazione e il `detach` seguono [R7 del package](../../../wm-package/docs/features/9158-utenti-nominali-e-tracciabilita/overview.md#r7).

  **Verifica:** Un tecnico apre per indirizzo `resources/users/<id>/edit` di un altro utente e `resources/apps/1/edit` e riceve un diniego; apre la propria scheda utente e la modifica.
## Rischi

- **Le credenziali dei sette tecnici.** Chi crea gli utenti e come arrivano le
  password non è stato deciso in call. Va concordato con Forestas prima del
  rilascio, perché è la condizione perché la formazione parta.
- **Il ruolo dei tecnici, e il Catasto Sentieri.** `TrailRegistryPolicy::allows()`
  autorizza `hasAnyRole(['Administrator', 'Editor'])`: dare `Editor` ai sette
  tecnici li farebbe entrare anche nel Catasto — istanze, codici, anomalie,
  righe del registro — mentre in call si è parlato solo di tracce. La domanda è
  stata girata a Forestas, ma non blocca il lavoro: la policy passa da ruolo a
  **permesso**, come il progetto già fa con `access-nova` e
  `validate source surveys`, e da quel momento il Catasto si accende o si spegne
  per ruolo. Il permesso va assegnato ad `Administrator` ed `Editor` nello stesso rilascio, altrimenti
  chi oggi vede il Catasto smette di vederlo. Se i tecnici non devono vederlo,
  serve per loro un ruolo che non porti quel permesso: con spatie il permesso
  dato a un ruolo non si sottrae al singolo utente. Quel ruolo nuovo però non
  nasce neutro: nelle policy del package il ruolo `Editor` compare **dodici
  volte**, e un ruolo diverso si comporta all'opposto in entrambe le direzioni.
  Dieci di quei controlli **concedono** all'`Editor` — `MediaPolicy:35` e `:47`,
  `UgcPoiPolicy:39` e `:53`, `UgcTrackPolicy:39` e `:53`,
  `TaxonomyTargetPolicy:21` e `:33`, `TaxonomyWhenPolicy:21` e `:33` — quindi un
  tecnico con un ruolo nuovo **perderebbe** le tassonomie Target e When, e
  media e UGC dove sono abilitati (`hasDashboardShow()`, `hasUgcEnabled()`). Due invece
  **negano** — `LayerPolicy:43` e `:67` — quindi **guadagnerebbe** la creazione e
  la cancellazione dei layer, che l'account condiviso oggi non ha. Vanno guardati
  uno per uno prima di introdurre un ruolo.
- **Il log mostra l'operato dei colleghi.** È il motivo per cui [R4](#r4) lo
  restringe: una volta acceso per tutti, spegnerlo è spiacevole.
- **La policy dell'ente è nuova dove prima non c'era niente.** Oggi l'`Ente`
  non ha policy e tutti passano; scriverla significa introdurre un `no` dove
  non ce n'era nessuno. [R5](#r5) la vuole additiva proprio per questo, ma è il
  punto da provare con attenzione: un errore qui toglie gli enti a chi li
  gestisce adesso, e gli enti alimentano anche le API pubbliche per il sito
  WordPress (oc:8965).

## Out of scope

- Limitare un tecnico al proprio territorio o a un insieme di sentieri: il
  cliente non l'ha chiesto, e i sette sportelli sono territoriali ma nessuno ha
  nominato una divisione dei contenuti. Il `Layer` come ambito contenitore
  resta fuori anche nel package.
- Associare i sette tecnici a degli enti: [R5](#r5) costruisce il meccanismo,
  non lo popola. Chi debba gestire quali enti lo decide Forestas.
- La formazione dei tecnici, che è un'attività a sé.

## Moduli toccati

Previsti, in `forestas`:

- `database/seeders/SardegnaSentieriSeeder.php`, se il ruolo dei tecnici
  richiede una voce nuova;
- `app/Models/Ente.php` — la registrazione come ambito e l'hook di pulizia;
- `app/Policies/EntePolicy.php` — nuova, con i metodi di associazione;
- `app/Providers/AppServiceProvider.php` — la registrazione della policy, che
  oggi non c'è;
- `app/Nova/Ente.php` — il filtro della lista e il campo per associare gli
  utenti;
- `config/nova.php` — la voce `actions.resource`, se la Resource del log va
  sostituita con quella ristretta di [R4](#r4);
- `app/Nova/User.php`, se il campo degli ambiti va adattato allo shard;
- `app/Providers/AppServiceProvider.php` — anche per registrare le policy di
  `User` e `App` di [R7](#r7);
- la creazione dei sette utenti, che è un dato e non codice.
