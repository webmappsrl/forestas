> Ticket: oc:9234
> Stato: chiusa il 2026-12-29 · approvata il 2026-12-29

# Gestione media library su Laravel

## Cosa cambia

In Nova compare una nuova voce di menu, «Media» nella sezione «EC», per Administrator ed Editor. Elenca le foto di
tracce, POI, enti e layer con l'anteprima e il contenuto a cui appartengono. Da lì si aggiungono foto,
si assegnano ad altri contenuti e si cancellano. Ritaglio, didascalia, autore e crediti di una foto già caricata si modificano
dalla Resource del contenuto, che la pagina apre con un link.

La voce «Media» della sezione «Admin» resta com'è, per i soli Administrator.

## Perché

Forestas (Alessio Saba, 24/12/2026) vede la library solo mentre inserisce una foto in una scheda, e
non ha modo di averne una visione completa. Chiede un link per accedere al gestore delle foto.

Nello scrum del 29/12/2026 si era deciso di rendere visibile agli admin la voce «Media» esistente. Il
codice mostra che quella voce c'è già ed è visibile agli Administrator, ma non ha anteprime. Il dev
ha quindi scelto una voce nuova, strutturata in modo diverso e solo in forestas.

## Punto di partenza

- `app/Providers/NovaServiceProvider.php`: `MenuItem::resource(NovaMedia::class)` sta nella sezione
  «Admin», visibile solo ad `Administrator`.
- `app/Nova/Media.php` estende senza modifiche `Wm\WmPackage\Nova\Media`: campi tecnici del file,
  didascalia, autore e crediti; nessuna anteprima e nessun filtro.
- `Wm\WmPackage\Policies\MediaPolicy`: Administrator e Validator possono tutto; l'Editor può solo
  vedere, e solo con `dashboard_show` attivo su una sua app.
- Ogni riga di `media` appartiene a un solo contenuto: `model_type` e `model_id` sono obbligatorie.
- «Add Existing Media» copia il file scelto. Fra originale e copia non resta un collegamento.
- Ritaglio, didascalia, autore e crediti si modificano dal campo immagini del contenuto
  (`Wm\WmPackage\Nova\Fields\Images`).
- La prima foto di un contenuto è la sua copertina. `Media::copy()` di Spatie conserva la posizione
  dell'originale.
- DB locale: 51 foto puntano a un contenuto che non esiste più (48 di POI, 3 di tracce).
- DB locale: 5.383 foto nella collection `default` di tracce (3.392), POI (1.710), enti (233) e layer
  (48). 3.078 immagini hanno nome e dimensione uguali a quelle di un altro contenuto (1.132 gruppi).

## Requisiti

- <a id="r1"></a>**R1** — Nel menu di Nova, sezione «EC», subito dopo i layer, c'è la voce «Media», visibile ad
  Administrator ed Editor. Gli altri ruoli non vedono la voce e non aprono la pagina nemmeno dall'indirizzo.
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `la voce si chiama «Media» e sta in «EC», subito dopo i layer`
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `la voce del menu segue la stessa regola`
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `gli altri ruoli non la aprono`
- <a id="r2"></a>**R2** — La pagina elenca solo le immagini della collection `default` di tracce, POI, enti e
  layer. Restano fuori immagini di app, tassonomie e istanze del catasto, documenti, video, loghi dei layer e
  le foto il cui contenuto non esiste più.
  - Verifica: [PhotoLibraryServiceTest.php](../../../tests/Feature/Media/PhotoLibraryServiceTest.php) › `elenca le foto di tracce, POI, enti e layer`
  - Verifica: [PhotoLibraryServiceTest.php](../../../tests/Feature/Media/PhotoLibraryServiceTest.php) › `lascia fuori documenti, loghi, icone e foto senza contenuto`
- <a id="r3"></a>**R3** — La index mostra per ogni foto l'anteprima, il nome, la didascalia e il link al contenuto a
  cui appartiene, dalla più recente.
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `la index mostra anteprima, didascalia, contenuto e copertina`
- <a id="r4"></a>**R4** — La index si cerca per parole in nome, nome del file e didascalia, e si filtra per tipo di
  contenuto.
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `si cerca per didascalia e si filtra per tipo di contenuto`
- <a id="r5"></a>**R5** — La detail view mostra la foto in grande, didascalia, autore, crediti e il link al
  contenuto a cui appartiene.
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `la detail view elenca gli altri contenuti con la stessa foto`
- <a id="r6"></a>**R6** — La detail view elenca, con i link, gli altri contenuti che hanno la stessa foto,
  riconosciuta da nome del file e dimensione uguali.
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `la detail view elenca gli altri contenuti con la stessa foto`
  - Verifica: [PhotoLibraryServiceTest.php](../../../tests/Feature/Media/PhotoLibraryServiceTest.php) › `trova la stessa foto sugli altri contenuti`
- <a id="r7"></a>**R7** — Dal pulsante «Crea Media» si aggiungono una o più foto, al massimo 19 per volta e 20
  MB ciascuna, scegliendo il contenuto a cui legarle: una traccia, un POI, un ente o un layer. Senza contenuto
  non si salva. Nel form si possono scrivere didascalia, autore e crediti, che valgono per tutte le foto
  caricate insieme.
  - Verifica: [EcMediaCreateTest.php](../../../tests/Feature/Nova/EcMediaCreateTest.php) › `senza contenuto o senza foto non salva`
  - Verifica: [EcMediaCreateTest.php](../../../tests/Feature/Nova/EcMediaCreateTest.php) › `scrive didascalia, autore e crediti su tutte le foto caricate`
  - Verifica: [EcMediaCreateTest.php](../../../tests/Feature/Nova/EcMediaCreateTest.php) › `rifiuta un invio che PHP può aver tagliato`
  - Verifica: [EcMediaCreateTest.php](../../../tests/Feature/Nova/EcMediaCreateTest.php) › `dice che la foto è troppo grande, senza salvare le altre`
- <a id="r10"></a>**R10** — La action «Assegna a…» crea una copia della foto su un altro contenuto, con
  didascalia, autore e crediti e senza le chiavi dell'import. La copia è indipendente dall'originale. Se il file
  manca o supera i 20 MB, non crea la copia e dice perché.
  - Verifica: [AssignPhotoTest.php](../../../tests/Feature/Nova/AssignPhotoTest.php) › `copia la foto con didascalia, autore e crediti, senza le chiavi`
  - Verifica: [AssignPhotoTest.php](../../../tests/Feature/Nova/AssignPhotoTest.php) › `non assegna una foto senza file`
  - Verifica: [AssignPhotoTest.php](../../../tests/Feature/Nova/AssignPhotoTest.php) › `dice che la foto è troppo grande per essere copiata`
- <a id="r11"></a>**R11** — Se il contenuto scelto ha già la stessa foto, «Assegna a…» lo segnala e non crea la copia.
  - Verifica: [AssignPhotoTest.php](../../../tests/Feature/Nova/AssignPhotoTest.php) › `non crea un doppione`
- <a id="r12"></a>**R12** — Si cancella una foto alla volta, dopo una conferma. Le copie sugli altri contenuti restano.
  La cancellazione multipla non è disponibile.
  - Verifica: [EcMediaDeleteTest.php](../../../tests/Feature/Nova/EcMediaDeleteTest.php) › `cancella una foto con il suo file e lascia le copie`
  - Verifica: [EcMediaDeleteTest.php](../../../tests/Feature/Nova/EcMediaDeleteTest.php) › `non cancella più foto insieme`
- <a id="r13"></a>**R13** — L'Editor aggiunge, assegna e cancella foto solo sui contenuti che può già modificare dalla
  loro Resource.
  - Verifica: [EcMediaCreateTest.php](../../../tests/Feature/Nova/EcMediaCreateTest.php) › `l'Editor non aggiunge foto a un'altra app`
  - Verifica: [AssignPhotoTest.php](../../../tests/Feature/Nova/AssignPhotoTest.php) › `l'Editor non assegna a un'altra app`
  - Verifica: [EcMediaDeleteTest.php](../../../tests/Feature/Nova/EcMediaDeleteTest.php) › `l'Editor non cancella le foto di un'altra app`
- <a id="r14"></a>**R14** — Dopo ogni modifica fatta da questa pagina, app e sito ricevono i dati aggiornati del
  contenuto, come dopo un salvataggio dalla sua Resource.
  - Verifica: [PhotoPublishTest.php](../../../tests/Feature/Media/PhotoPublishTest.php) › `riscrive il file della traccia e la aggiorna nella ricerca`
  - Verifica: [PhotoPublishTest.php](../../../tests/Feature/Media/PhotoPublishTest.php) › `riscrive i POI dell`
  - Verifica: [PhotoPublishTest.php](../../../tests/Feature/Media/PhotoPublishTest.php) › `per un layer accoda la configurazione solo dopo il commit`
  - Verifica: [PhotoPublishTest.php](../../../tests/Feature/Media/PhotoPublishTest.php) › `che così torna nell`
  - Verifica: [EcMediaCreateTest.php](../../../tests/Feature/Nova/EcMediaCreateTest.php) › `pubblica il contenuto una volta sola`
  - Verifica: [AssignPhotoTest.php](../../../tests/Feature/Nova/AssignPhotoTest.php) › `pubblica il contenuto di arrivo`
- <a id="r15"></a>**R15** — Il codice sta solo in forestas: `wm-package` non cambia, e la voce «Media» e i suoi permessi
  restano come prima.
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `la voce «Media» di «Admin» e i suoi permessi non cambiano`
- <a id="r16"></a>**R16** — I testi nuovi sono tradotti in italiano e in inglese.
  - Verifica: a mano — agente, 2026-12-29: ogni chiave nuova di Resource, action, campo e filtro ha una voce in `lang/it.json` e `lang/en.json`, o nel package
- <a id="r17"></a>**R17** — Dalla nuova pagina non si modificano ritaglio, didascalia, autore e crediti di una
  foto già caricata: la detail view ha un link che apre in modifica il contenuto della foto.
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `non si modifica da qui, ma dal contenuto`
- <a id="r18"></a>**R18** — Una foto aggiunta o assegnata va in fondo alle foto del contenuto: se il contenuto ha già
  una copertina, resta quella.
  - Verifica: [EcMediaCreateTest.php](../../../tests/Feature/Nova/EcMediaCreateTest.php) › `aggiunge due foto in fondo e la copertina resta la stessa`
  - Verifica: [AssignPhotoTest.php](../../../tests/Feature/Nova/AssignPhotoTest.php) › `la copia va in fondo e la copertina del contenuto resta`
- <a id="r19"></a>**R19** — Index e detail view segnano le foto che sono copertina. Prima della cancellazione di
  una copertina, la detail view avvisa che la foto successiva prende il suo posto oppure, se è l'unica, che il
  contenuto resta senza foto.
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `la index mostra anteprima, didascalia, contenuto e copertina`
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `avvisa nella detail view della copertina, e solo lì`
  - Verifica: [EcMediaResourceTest.php](../../../tests/Feature/Nova/EcMediaResourceTest.php) › `unica avvisa che il contenuto resta senza foto`

## Rischi

- **La stessa foto si riconosce per approssimazione.** Due foto diverse con nome e dimensione uguali
  risulterebbero la stessa, e una copia ritagliata non viene riconosciuta: [R11](#r11) può quindi lasciar
  creare un doppione. L'elenco di [R6](#r6) è solo informativo e nessuna operazione agisce su più copie.
- **La cancellazione non si annulla.** La mitigano la conferma, l'avviso sulla copertina e l'assenza
  della cancellazione multipla.
- **Aggiunte e cancellazioni non compaiono nel log della traccia o del POI**, e con lo storage spento una
  cancellazione risulta riuscita ma lascia il file: sono fra i follow-up di [notes.md](notes.md#follow-up).

## Out of scope

- Unire o eliminare i doppioni già presenti.
- Gestione di documenti e video.
- Accesso dei ruoli `EcEditor` e `Validator` alla nuova pagina.
- Modifiche a «Add Existing Media» nelle Resource dei contenuti.
- Recupero o pulizia delle foto il cui contenuto non esiste più.

## Moduli toccati

Tutti nel repository forestas:

- `app/Nova/Actions/AssignPhoto.php`
- `app/Nova/Concerns/HasPhotoContentFields.php`
- `app/Nova/EcMedia.php`
- `app/Nova/Fields/PhotoUpload.php`
- `app/Nova/Filters/EcMediaContentTypeFilter.php`
- `app/Policies/EcMediaPolicy.php`
- `app/Providers/NovaServiceProvider.php`
- `app/Services/PhotoLibraryService.php`
- `lang/en.json`
- `lang/it.json`
- `tests/Feature/Media/PhotoLibraryServiceTest.php`
- `tests/Feature/Media/PhotoPublishTest.php`
- `tests/Feature/Nova/AssignPhotoTest.php`
- `tests/Feature/Nova/EcMediaCreateTest.php`
- `tests/Feature/Nova/EcMediaDeleteTest.php`
- `tests/Feature/Nova/EcMediaResourceTest.php`
- `tests/Pest.php`
- `docs/knowledge/9234-gestione-foto-in-nova.md`, `CLAUDE.md`
