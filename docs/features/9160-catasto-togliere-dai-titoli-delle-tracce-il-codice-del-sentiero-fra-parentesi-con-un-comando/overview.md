> Ticket: oc:9160
> Stato: chiusa il 2026-12-23 · approvata il 2026-12-23

# Catasto: togliere dai titoli delle tracce il codice del sentiero fra parentesi, con un comando

## Cosa cambia

Il codice del sentiero sparisce dal titolo e si legge nel `ref`, che diventa una copia del registro
del Catasto (`trail_registry_codes`) ridotta ad area e numero: `G-602E`.

| Traccia 4 | Prima | Dopo |
|---|---|---|
| Titolo | Sos Nibberos - Monte Rasu (G 602E) | Sos Nibberos - Monte Rasu |
| `ref`, cioè l'etichetta accanto al titolo | `602E` | `G-602E` |
| «Codice catastale», più in basso nella pagina | `Z-SS-G-602E` | `Z-SS-G-602E` |

Un command, lanciato a mano una volta per ambiente, sistema le tracce che ci sono già. Da quel
momento, quando una traccia riceve un codice nel registro, il suo `ref` si aggiorna da solo.

## Perché

Nella call del 15/12/2026 Forestas e il team hanno concordato di togliere il codice dai titoli. Il
codice accanto al titolo, però, non è uniforme: «dobbiamo uniformare tutti i ref perché in alcuni
prende anche l'area, in altri punti prende solo il numero» (Schirru, 15/12/2026).

Le scelte del dev, 23/12/2026:

- la fonte del codice è sempre `trail_registry_codes`: se cambia il registro, cambia il `ref`;
- nel `ref` vanno area e numero. È la forma che i redattori scrivevano nel titolo (613 titoli
  italiani su 616), ed è la più corta che non si ripete: con il solo numero, 258 sentieri su 610
  avrebbero lo stesso codice di un altro. Nella call il formato non era stato deciso;
- il codice si toglie dal titolo solo se numero e variante sono quelli del registro; gli altri
  titoli finiscono in un elenco;
- 8 sentieri hanno sui cartelli un codice che contraddice la geometria. È un errore del passato e
  resta così finché Forestas non rifà la segnaletica: il registro lo accetta come eccezione. Non
  sono previsti altri casi, perché i codici nuovi li genera il registro. In Nova un messaggio dice
  che è un'eccezione;
- in Nova il `ref` è in sola lettura per tutte le tracce.

## Punto di partenza

Numeri della copia di produzione del 23/12/2026: 777 tracce, 610 con un codice nel registro.

- **I titoli** (`ec_tracks.name`, traducibile) hanno spesso il codice in fondo, di solito fra
  parentesi tonde: «(G 602E)», «(D-207)», «(Trail E 303)». Alcuni non hanno le parentesi:
  «Frontigheddu G-611B».
- **Il `ref`** (`properties.ref`) è il «Codice CAI» di Drupal, che non seguiva una regola: codice
  completo, area e numero, o solo numero. Rispetto ad area e numero del registro 59 sono già
  uguali, 545 diversi e 6 vuoti. In Drupal la testata mostrava solo il titolo; la bandierina con il
  `ref` è del sito nuovo.
- **Chi legge il `ref`:** l'etichetta accanto al titolo sul sito, la mappa, le card dei sentieri
  correlati, gli avvisi, le pagine degli enti, il PDF e il campo `searchable` della ricerca.
- **«Codice catastale»**, sul sito e nel PDF, legge invece `forestas_registry_code`, il codice
  arrivato da Drupal (`ForestasTrackDetail::build()`). In 16 tracce ha una provincia o un'area
  diverse dal registro.
- **La ricerca** trova il codice completo solo se è nel `ref`, come in 433 tracce del registro.
- **Il registro** si scrive solo da `TrailRegistryService` del package, con il modello
  `TrailRegistryCode`. Quando si approva un'istanza la traccia nuova riceve il codice, ma il `ref`
  resta vuoto: è il caso della traccia 777.
- **8 tracce** (9, 213, 262, 274, 290, 556, 557, 559) hanno un codice di Drupal ma nessuno nel
  registro: sono anomalie «settore discordante», perché il codice contraddice la geometria. Sono le
  uniche su 612 controllate. Il registro considera liberi i loro codici: `Z-SU-D-132`, che sta sui
  cartelli della 213, si potrebbe assegnare a un sentiero nuovo.
- **In Nova** il `ref` si può scrivere a mano, nel pannello «Properties» della Resource `EcTrack`.
- **Gli indirizzi del sito** non sono un ostacolo: con oc:9161 i vecchi indirizzi continuano a
  funzionare con un redirect 301 anche se il titolo cambia.

## Requisiti

- <a id="r1"></a>**R1** — Un command toglie il codice dal titolo, in ogni lingua, quando sta in
  fondo e ha numero e variante uguali a quelli che la traccia ha nel registro. Riconosce il codice
  fra parentesi tonde, anche preceduto da «Trail»; senza parentesi lo riconosce solo se ha la
  lettera dell'area. Con il codice toglie anche gli spazi e il trattino che lo precedono; il resto
  del titolo non cambia. Sulla copia di produzione sono 924 titoli, su 615 tracce.
  - Verifica: [TrackTitleCodeTest.php](../../../tests/Unit/TrackTitleCodeTest.php) › `toglie il codice in fondo se è quello del registro`
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `pulisce i titoli in ogni lingua e scrive il ref`
- <a id="r2"></a>**R2** — Un titolo che finisce con un codice ma non rispetta [R1](#r1), o che senza
  il codice resterebbe vuoto, non si tocca: il command lo elenca con id, lingua, titolo e codice del
  registro. Sulla copia di produzione sono 5: 29, 30, 408 e 592 in inglese, 777 in italiano.
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `elenca i titoli che non può pulire e non li tocca`
  - Verifica: [TrackTitleCodeTest.php](../../../tests/Unit/TrackTitleCodeTest.php) › `non tocca un titolo quando il codice non è sicuro`
- <a id="r3"></a>**R3** — Lo stesso command scrive nel `ref` di ogni traccia con un codice nel
  registro area e numero, nella forma `G-602E`: 558 tracce sulla copia di produzione. Il `ref` delle
  tracce senza codice nel registro resta com'è.
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `pulisce i titoli in ogni lingua e scrive il ref`
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `non tocca le tracce senza codice nel registro`
- <a id="r4"></a>**R4** — Quando il codice di una traccia cambia nel registro, il suo `ref` cambia di
  conseguenza e la traccia si ripubblica, senza passi a mano. Vale anche per la traccia che nasce
  dall'approvazione di un'istanza. Se il codice viene liberato, il `ref` si svuota.
  - Verifica: [TrailRegistryCodeObserverTest.php](../../../tests/Feature/TrailRegistry/TrailRegistryCodeObserverTest.php) › `aggiorna il ref e ripubblica la traccia quando riceve un codice`
  - Verifica: [TrailRegistryCodeObserverTest.php](../../../tests/Feature/TrailRegistry/TrailRegistryCodeObserverTest.php) › `istanza approvata`
  - Verifica: [TrailRegistryCodeObserverTest.php](../../../tests/Feature/TrailRegistry/TrailRegistryCodeObserverTest.php) › `toglie il ref quando il codice è liberato o cancellato`
  - Verifica: [TrailRegistryCodeObserverTest.php](../../../tests/Feature/TrailRegistry/TrailRegistryCodeObserverTest.php) › `ripubblica anche se cambia il codice ma non il ref`
- <a id="r5"></a>**R5** — «Codice catastale», sul sito e nel PDF, mostra il codice completo del
  registro, nella forma `Z-SS-G-602E`.
  - Verifica: [TrackRegistryCodeTest.php](../../../tests/Feature/TrailRegistry/TrackRegistryCodeTest.php) › `mostra in «Codice catastale» il codice del registro e non quello di Drupal`
- <a id="r6"></a>**R6** — In Nova il campo «Ref» della Resource `EcTrack` è in sola lettura per tutte
  le tracce.
  - Verifica: [SignageCodeExceptionTest.php](../../../tests/Feature/Nova/SignageCodeExceptionTest.php) › `tiene il ref in sola lettura e non lo cambia salvando un altro campo`
- <a id="r7"></a>**R7** — Il command ha `--dry-run`, che non scrive nulla e mostra cosa cambierebbe.
  Rilanciato, non cambia più nulla. Prima di scrivere salva in un file, con data e ora nel nome, il
  titolo in tutte le lingue e il `ref` di prima di ogni traccia che modifica. Se la pubblicazione si
  interrompe, un'opzione la ripete senza bisogno di altre modifiche.
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `non scrive nulla con --dry-run`
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `rilanciato non cambia nulla e non ripubblica`
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `salva titoli e ref di prima in un file con data e ora`
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `esce con errore se la pubblicazione fallisce, e si ripara con --republish`
- <a id="r8"></a>**R8** — Dopo il command, titolo e `ref` nuovi sono nell'indice di ricerca, nei file
  su AWS, nelle tile PBF e nelle card delle altre schede che mostrano quella traccia. Per le card si
  riscrivono anche i file delle tracce senza codice che hanno fra i sentieri correlati una traccia
  modificata, al massimo 115; le schede dei POI si calcolano a ogni richiesta e sono già a posto. Sul sito si vedono
  dal primo rinnovo della copia delle tracce di WordPress, o subito con «Aggiorna ora».
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `ripubblica tutte le tracce con un codice, anche quelle già a posto`
  - Verifica: [TrailRegistryCodeObserverTest.php](../../../tests/Feature/TrailRegistry/TrailRegistryCodeObserverTest.php) › `riscrive anche il file delle tracce che mostrano quella modificata fra i correlati`
- <a id="r9"></a>**R9** — La ricerca trova una traccia sia con area e numero sia con il codice
  completo, anche in minuscolo: la traccia 4 si trova con «602E», «G 602E», «G-602E», «g-602e»,
  «Z-SS-G-602E» e «z-ss-g-602e».
  - Verifica: [TrackRegistryCodeTest.php](../../../tests/Feature/TrailRegistry/TrackRegistryCodeTest.php) › `indice di ricerca, anche in minuscolo`
  - Verifica: a mano — agente, 2026-12-23: sulla ricerca locale le sei forme trovano la traccia 4
- <a id="r10"></a>**R10** — Il command scrive nel registro il codice dei cartelli per le 8 tracce con
  il settore discordante, da un elenco fisso: provincia dalla geometria, area e numero dal codice
  scritto nel titolo. Da quel momento valgono per loro gli altri requisiti e quei codici non
  risultano più liberi. L'anomalia resta visibile in Nova. L'elenco riconosce la traccia dal nid di
  Drupal, perché l'id cambia fra gli ambienti.

  È un caso particolare di forestas, senza modifiche a `wm-package`, alle tabelle o alle regole del
  registro: `TrailRegistryService` rifiuta un codice con il settore discordante, quindi il command
  scrive queste 8 righe direttamente con il modello `TrailRegistryCode`. Il settore di riferimento è
  quello del codice, e la mappa in Nova lo evidenzia anche se il sentiero passa altrove.

  | Traccia in produzione | Nid di Drupal | Codice nel registro | Settore in cui si trova |
  |---|---|---|---|
  | 9 | 2576 | `Z-SS-G-602C` | `Z-SS-G-5` |
  | 213 | 2246 | `Z-SU-D-132` | `Z-SU-D-3` |
  | 262 | 690 | `Z-OR-T-611` | `Z-OR-T-5` |
  | 274 | 2256 | `Z-SU-D-131` | `Z-SU-D-3` |
  | 290 | 4081 | `Z-SS-E-207` | `Z-SS-E-3` |
  | 556 | 674 | `Z-OR-G-611` | `Z-OR-T-5` |
  | 557 | 683 | `Z-OR-G-611B` | `Z-OR-T-5` |
  | 559 | 685 | `Z-OR-G-611C` | `Z-OR-T-5` |
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `aggiunge al registro le eccezioni e pulisce anche i loro titoli`
  - Verifica: [CleanTrackTitlesCommandTest.php](../../../tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php) › `continua se una traccia dell`
  - Verifica: [SignageCodeExceptionTest.php](../../../tests/Feature/Nova/SignageCodeExceptionTest.php) › `elenca le 8 eccezioni con codici scritti nella forma completa`
- <a id="r11"></a>**R11** — Per le 8 tracce di [R10](#r10), in Nova la detail view del codice
  (Resource `TrailRegistryCode`) e quella della traccia (Resource `EcTrack`) mostrano in alto un
  messaggio che spiega l'eccezione. Per la 213: «Eccezione: il codice Z-SU-D-132 è quello scritto
  sui cartelli, ma il sentiero si trova nel settore Z-SU-D-3. Resta così finché non viene rifatta la
  segnaletica.» Le altre tracce non hanno il messaggio, e se una delle 8 cambia codice il messaggio
  sparisce.
  - Verifica: [SignageCodeExceptionTest.php](../../../tests/Feature/Nova/SignageCodeExceptionTest.php) › `eccezione in testa alla detail view della traccia e del codice`
  - Verifica: [SignageCodeExceptionTest.php](../../../tests/Feature/Nova/SignageCodeExceptionTest.php) › `non mostra il messaggio sulle altre tracce`
  - Verifica: [SignageCodeExceptionTest.php](../../../tests/Feature/Nova/SignageCodeExceptionTest.php) › `toglie il messaggio quando la traccia cambia codice`
- <a id="r12"></a>**R12** — In Nova l'elenco delle tracce, e i campi che ne fanno scegliere una, trovano una traccia cercando
  il suo `ref`: «602E», «G-602E», «g-602e» e «G 602E».
  - Verifica: [SignageCodeExceptionTest.php](../../../tests/Feature/Nova/SignageCodeExceptionTest.php) › `trova la traccia cercando il codice, che non è più nel titolo`

## Rischi

Quelli ancora aperti riguardano il lancio, che si fa a mano dopo il deploy, e sono seguiti in
[pulire-i-titoli-delle-tracce.md](../../howto/pulire-i-titoli-delle-tracce.md):

- le 618 tracce ripubblicate insieme possono occupare a lungo le code;
- due coppie di tracce, 130 e 406, 1 e 197, hanno lo stesso titolo italiano;
- un import da Sardegna Sentieri riporta titoli e `ref` di Drupal: dopo, il command si rilancia;
- tornare indietro richiede uno script, che è in quella pagina ed è provato sulla copia di
  produzione.

## Out of scope

- WordPress: legge già il `ref` e `registry_code`, quindi non serve cambiarlo.
- I 5 titoli dell'elenco di [R2](#r2): li corregge Forestas.
- Sostituire il codice delle 8 tracce di [R10](#r10) quando Forestas rifarà la segnaletica: nessuna
  action cambia un codice già assegnato, servirà un altro ticket.
- I titoli con il codice all'inizio o in mezzo, come «C100T - Via …» o «Sentiero 311, …»: sono 11.
- Impedire che qualcuno riscriva un codice nel titolo da Nova.
- Il campo «Codice» del tab «Forestas» in Nova: resta il codice arrivato da Drupal.
- Qualsiasi modifica all'import da Sardegna Sentieri, deprecato.

## Moduli toccati

Tutti in forestas:

- `app/Console/Commands/CleanTrackTitlesCommand.php`
- `app/Models/EcTrack.php`
- `app/Nova/Concerns/ShowsSignageCodeException.php`
- `app/Nova/EcTrack.php`
- `app/Nova/TrailRegistryCode.php`
- `app/Observers/TrailRegistryCodeObserver.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/InclusivityActivitiesService.php`
- `app/Support/ForestasTrackDetail.php`
- `app/Support/SignageCodeExceptions.php`
- `app/Support/TrackPublisher.php`
- `app/Support/TrackRegistryCode.php`
- `app/Support/TrackTitleCode.php`
- `lang/en.json`
- `lang/it.json`
- `tests/Feature/EcTrack/TrackDetailForestasTest.php`
- `tests/Feature/Import/ForestasColumnsTest.php`
- `tests/Feature/Nova/SignageCodeExceptionTest.php`
- `tests/Feature/Print/ForestasPrintOverrideTest.php`
- `tests/Feature/TrailRegistry/CleanTrackTitlesCommandTest.php`
- `tests/Feature/TrailRegistry/TrackRegistryCodeTest.php`
- `tests/Feature/TrailRegistry/TrailRegistryCodeObserverTest.php`
- `tests/Pest.php`
- `tests/TestCase.php`
- `tests/Unit/TrackTitleCodeTest.php`
- `docs/howto/import-sardegna-sentieri-a-mano.md`
- `docs/knowledge/catasto-sentieri.md`
- `docs/knowledge/classificazioni-e-inclusivita.md`
- `docs/knowledge/dettaglio-della-traccia-dati-forestas.md`
- `.claude/rules/import-sardegna-sentieri.md`
- `CLAUDE.md`
- `docs/howto/pulire-i-titoli-delle-tracce.md`
