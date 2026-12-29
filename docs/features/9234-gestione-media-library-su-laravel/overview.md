> Ticket: oc:9234
> Stato: approvata il 2026-12-29

# Gestione media library su Laravel

## Cosa cambia

In Nova compare una nuova voce di menu, «Foto», per Administrator ed Editor. Elenca le foto di
tracce, POI, enti e layer con l'anteprima e il contenuto a cui appartengono. Da lì si aggiungono foto,
si assegnano ad altri contenuti e si cancellano. Ritaglio, didascalia, autore e crediti si modificano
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

- <a id="r1"></a>**R1** — Nel menu di Nova c'è la voce «Foto», visibile ad Administrator ed Editor. Gli
  altri ruoli non vedono la voce e non aprono la pagina nemmeno dall'indirizzo.
- <a id="r2"></a>**R2** — La pagina elenca solo le immagini della collection `default` di tracce, POI, enti e
  layer. Restano fuori immagini di app, tassonomie e istanze del catasto, documenti, video, loghi dei layer e
  le foto il cui contenuto non esiste più.
- <a id="r3"></a>**R3** — La index mostra per ogni foto l'anteprima, il nome, la didascalia e il link al contenuto a
  cui appartiene, dalla più recente.
- <a id="r4"></a>**R4** — La index si cerca per parole in nome, nome del file e didascalia, e si filtra per tipo di
  contenuto.
- <a id="r5"></a>**R5** — La detail view mostra la foto in grande, didascalia, autore, crediti e il link al
  contenuto a cui appartiene.
- <a id="r6"></a>**R6** — La detail view elenca, con i link, gli altri contenuti che hanno la stessa foto,
  riconosciuta da nome del file e dimensione uguali.
- <a id="r7"></a>**R7** — Si aggiungono una o più foto scegliendo il contenuto a cui legarle: una traccia, un POI, un
  ente o un layer. Senza contenuto non si salva.
- <a id="r10"></a>**R10** — La action «Assegna a…» crea una copia della foto su un altro contenuto, con didascalia,
  autore e crediti e senza le chiavi dell'import. La copia è indipendente dall'originale.
- <a id="r11"></a>**R11** — Se il contenuto scelto ha già la stessa foto, «Assegna a…» lo segnala e non crea la copia.
- <a id="r12"></a>**R12** — Si cancella una foto alla volta, dopo una conferma. Le copie sugli altri contenuti restano.
  La cancellazione multipla non è disponibile.
- <a id="r13"></a>**R13** — L'Editor aggiunge, assegna e cancella foto solo sui contenuti che può già modificare dalla
  loro Resource.
- <a id="r14"></a>**R14** — Dopo ogni modifica fatta da questa pagina, app e sito ricevono i dati aggiornati del
  contenuto, come dopo un salvataggio dalla sua Resource.
- <a id="r15"></a>**R15** — Il codice sta solo in forestas: `wm-package` non cambia, e la voce «Media» e i suoi permessi
  restano come prima.
- <a id="r16"></a>**R16** — I testi nuovi sono tradotti in italiano e in inglese.
- <a id="r17"></a>**R17** — Dalla nuova pagina non si modificano ritaglio, didascalia, autore e crediti: la detail view
  ha un link che apre in modifica il contenuto della foto.
- <a id="r18"></a>**R18** — Una foto aggiunta o assegnata va in fondo alle foto del contenuto: se il contenuto ha già
  una copertina, resta quella.
- <a id="r19"></a>**R19** — Index e detail view segnano le foto che sono copertina. Prima della cancellazione di una
  copertina, la detail view avvisa che la foto successiva prende il suo posto.

## Rischi

- **La stessa foto si riconosce per approssimazione.** Due foto diverse con nome e dimensione uguali
  risulterebbero la stessa, e una copia ritagliata non viene riconosciuta: [R11](#r11) può quindi lasciar
  creare un doppione. L'elenco di [R6](#r6) è solo informativo e nessuna operazione agisce su più copie.
- **La cancellazione non si annulla.** La mitigano la conferma, l'avviso sulla copertina e l'assenza
  della cancellazione multipla.
- **Due Resource sullo stesso modello.** `MediaPolicy` darebbe accesso al Validator e negherebbe la
  scrittura all'Editor. La nuova Resource ha una policy propria (`$policy` di Nova), così i permessi
  della voce «Media» non cambiano.
- **Dati pubblicati non aggiornati.** Gli observer dei media coprono i layer e la prima foto delle
  tracce, non tutti i casi. [R14](#r14) va provato per ognuno dei quattro tipi di contenuto, anche su
  una foto che non è la prima. Per gli enti il sito tiene l'elenco in cache per un'ora.
- **Chiavi dell'import sulla copia.** `Media::copy()` copia tutte le proprietà: le chiavi
  dell'import vanno tolte, o un import scambierebbe la copia per l'originale.

## Out of scope

- Unire o eliminare i doppioni già presenti.
- Gestione di documenti e video.
- Accesso dei ruoli `EcEditor` e `Validator` alla nuova pagina.
- Modifiche a «Add Existing Media» nelle Resource dei contenuti.
- Recupero o pulizia delle foto il cui contenuto non esiste più.

## Moduli toccati

Previsti, tutti nel repository forestas:

- `app/Policies/`: policy della nuova Resource
- `app/Nova/`: nuova Resource delle foto, filtro per tipo di contenuto, action «Assegna a…»
- `app/Providers/NovaServiceProvider.php`: voce di menu
- `app/Support/` o `app/Observers/`: aggiornamento dei dati pubblicati
- `lang/it.json`, `lang/en.json`
- `tests/Feature/Nova/`
- `docs/knowledge/`
