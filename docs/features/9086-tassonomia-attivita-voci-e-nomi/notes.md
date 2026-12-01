> Ticket: oc:9086
> Overview approvata il 2026-12-01 · impronta `2e2ead8fb5fe751401b1a3284343d97f70ce58f2`

# Notes — Tassonomia Attività: l'import detta voci e nomi

## Modifiche ai requisiti

### 2026-12-01 — [R5](overview.md#r5) copre anche la scheda PDF
- **Requisito:** [R5](overview.md#r5)
- **Effetto:** modificato
- **Decide:** agente, dopo la review finale
- **Perché:** la review finale ha trovato un quinto posto dove l'etichetta vive: `lang/it.json`,
  la chiave `Horse riding` che `ForestasPrintSheet::ACTIVITY_TAXONOMIES` usa per la riga
  «Difficoltà» della scheda PDF stampata per il pubblico. Senza quella correzione il database e le
  API avrebbero detto «Equitazione» e il PDF «Ippovia», cioè proprio l'incoerenza che il ticket
  esiste per chiudere, spostata di un posto.
- **Scartato:** lasciarla com'era, sostenendo che quell'etichetta rispecchia di proposito il sito
  WordPress (out of scope). Scartato perché le chiavi vicine erano già allineate ai nomi nuovi —
  `"Hiking": "Escursionismo"` — quindi non c'era nessuna coerenza da difendere: era solo rimasta
  indietro.
- **Testo nuovo:**
  > `horse` si chiama «Equitazione» in italiano e «Horse riding» in inglese, ovunque: in Nova, nei
  > termini `primary-activity`, nella pagina delle API, nella scheda PDF e nel nome della sua scala
  > di difficoltà, che diventa «Difficoltà equitazione».

### 2026-12-01 — [R9](overview.md#r9) senza il numero di riga
- **Requisito:** [R9](overview.md#r9)
- **Effetto:** modificato
- **Decide:** agente, alla chiusura
- **Perché:** il requisito citava `ApproveTrailApplication.php:263`, e un numero di riga invecchia
  al primo commit che tocca il file sopra. I verbi passano al passato, perché alla chiusura quei
  commenti non dicono più lo stato superato: lo dicono come storia.
- **Testo nuovo:**
  > I commenti e le fixture che descrivono lo stato superato sono corretti:
  > `EcTrack::legacyTaxonomies()` e `RENAMED_ACTIVITIES` in forestas, che dichiaravano che i layer
  > dipendono da quelle attività; `ApproveTrailApplication` nel package, che diceva che in forestas
  > `hiking` è «Alte vie»; le fixture di `EcTrackFiltersTest.php`.

## Divergenze dal piano, task per task

### Task 4: l'import non sovrascrive più i nomi delle sette

Il piano diceva che `applyTaxonomyNames()` non scrive **nessuna** lingua per le sette attività
dichiarate. All'atto pratico non bastava: se la riga dell'attività non esiste ancora, l'INSERT
fallisce con violazione del vincolo `NOT NULL` su `name`. Succede quando l'import gira prima del
comando di configurazione, cioè su un ambiente nuovo.

La regola implementata è quindi più precisa: su una riga **già esistente** l'import non tocca il
nome, su una riga **nuova** gli scrive i nomi di `ACTIVITY_NAMES` — mai quelli di Drupal. Il
requisito [R4](overview.md#r4) resta soddisfatto, perché in nessun caso il nome arriva dalla
sorgente; e una riga nuova nasce già col nome giusto invece che senza nome.

Conseguenza sulla superficie pubblica: `ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES` è passata da
`private const` a `public const`, perché l'import deve leggerla.

## Bug trovati

Nessuno nel codice.

### 2026-12-01 — un avviso di messa in opera che non serviva
Per tutto il ticket ho portato «dopo il deploy va riavviato Horizon» come passo a carico di chi
mette in opera, e l'ho scritto nei rischi dell'overview, nel piano e sul ticket. Il dev ha chiesto
di verificarlo e aveva ragione: **il deploy automatico lo fa già**, in due passi —
`scripts/deploy.sh` riga 32 esegue `horizon:terminate`, e `.github/workflows/deploy.yml` riga 71
ricrea il container con `up -d horizon`, dopo `php`, «così non riparte con vendor vecchio e
database non migrato». Corretto in overview, piano e ticket dopo il merge.
Il rischio in sé era reale — i worker con le classi vecchie ricreerebbero le tre attività — ma era
già coperto per costruzione, e l'avviso faceva sembrare necessario un intervento che non lo è.

## Decisioni

### 2026-12-01 — i nomi delle attività li decide il codice, non Nova
`alignActivityNames()` perde la guardia «un nome scritto a mano resta» e riallinea a ogni import,
che gira ogni ora. Una correzione fatta in Nova non sopravvive.
- **Decide:** dev
- **Perché:** i nomi devono restare uguali fra `taxonomy_activities`, i termini `primary-activity`
  e la pagina delle API; una modifica fatta in Nova spezzerebbe l'allineamento in silenzio.
  Parole del dev: «lo decide il codice al momento» — quindi è una scelta per ora, non per sempre.
- **Scartato:** rendere il campo nome di quelle sette in sola lettura in Nova, così la modifica non
  si può nemmeno tentare. Non fatto: è un lavoro su Nova che esce dal ticket.

### 2026-12-01 — `configure-layers` gira anche nell'import orario
Fino a oggi era chiamato solo con `--reset`, con questa motivazione nel codice: «un `sync()` a ogni
ora sovrascriverebbe ogni modifica fatta in Nova (oc:8910)».
- **Decide:** dev — «e i layer sono create dall'import quindi basta che controlli nell'import»
- **Perché:** le attività del tipo di percorso non esistono più, e un layer rimasto agganciato a
  loro resterebbe vuoto senza che nessuno se ne accorga. Sui filtri di questi layer comanda il
  codice, per la stessa ragione dei nomi.
- **Scartato:** fermare la cancellazione quando un layer è ancora agganciato, con un avviso nel log
  come fa `removeRetired()`. Scartato dal dev: «non è che si cancella, viene sostituita dal route
  type quindi non deve più esistere» — il layer agganciato non è un ostacolo, è un altro oggetto
  da spostare sul termine.

### 2026-12-01 — niente migration
- **Decide:** dev — «migrazioni non ce ne siamo, in fase UAT si sistema con l'import o command»
- **Perché:** su UAT il reset gira ogni notte, quindi il comando chiamato dall'import allinea ogni
  ambiente da sé. Una migration girerebbe una volta sola e lascerebbe il sistema senza difesa.

### 2026-12-01 — `realignNames()` invece di `install()`
Il task 8 chiama un metodo nuovo del package invece di `PrimaryActivityTaxonomyInstaller::install()`.
- **Decide:** agente, nel piano
- **Perché:** `install()` chiama anche `enableForExistingApps()`, che riscrive i legami
  tassonomia-app di ogni app — una trappola documentata nel package — e girerebbe a ogni import.
- **Scartato:** chiamare `install()` così com'è. Più semplice, ma paga ventiquattro sync al giorno
  per cambiare sette stringhe.

### 2026-12-01 — il lavoro tocca anche `wm-package`
L'overview nasceva dicendo «nessuna modifica a wm-package». La challenge ha trovato che la tabella
delle etichette con «Ippovia» è duplicata in
`wm-package/src/Http/Controllers/Api/TrailRegistry/PatchApplicationController.php:166,168`.
- **Decide:** dev
- **Perché:** senza quella riga la pagina delle API resterebbe contraddittoria con sé stessa, e
  [R7](overview.md#r7) non sarebbe soddisfatto.
- **Scartato:** riportare le descrizioni dei campi SUS dal package allo shard, com'era stato
  deciso. È il lavoro giusto ma è un ticket suo; qui si cambia una sola etichetta dove si trova
  oggi.

### 2026-12-01 — il cammino smette di essere anche un itinerario
Oggi una traccia che è un cammino ha entrambe le attività `itinerary` e `walk`; fra i termini ha
solo `route-type-walk`. Dopo il lavoro quell'informazione doppia sparisce.
- **Decide:** già deciso in oc:8910, qui solo applicato — «Il cammino esce dall'itinerario, non si
  somma»
- **Perché:** è la semantica dei termini, e le attività erano il duplicato meno corretto. Fissata
  da un test nel task 5 perché non torni di nascosto.

### 2026-12-01 — in locale il riallineamento dei layer è un cambiamento di natura, non di finestra
Quando ho valutato l'effetto di far girare `configure-layers` a ogni import, ho concluso che su UAT
cambiava solo la frequenza, perché lì il reset notturno lo chiamava già una volta al giorno. Per
l'ambiente locale non è così: lì il reset è spento, quindi `configure-layers` non girava affatto.
Da ora, in locale, rinominare un layer in Nova non solo si perde, ma fa **nascere un secondo
layer** al primo import, perché `createLayer()` non trova più il nome italiano canonico.
- **Decide:** agente, dopo la review finale
- **Perché:** la decisione non cambia — resta quella del dev — ma la conseguenza va scritta, perché
  non è la stessa in tutti gli ambienti.

## Follow-up

- **Le descrizioni dei campi SUS stanno nei `BodyParameter` del package** invece che nello shard,
  contro la divisione decisa. Questo ticket ne tocca una riga senza sistemare il debito.
- **`ApplicationSchema::ACTIVITIES` resta scritta a mano**, con la motivazione «non si validano
  contro `taxonomy_activities`, che contiene anche identifier che attività non sono». Dopo questo
  lavoro quella ragione cade.
- **Due attività su sette nominano un tipo di sentiero, non un'attività** — `accessible-trails` e
  `educational-trails` — ma hanno famiglie di termini che dipendono da loro.
- **`SardegnaSentieriImportService` dipende da una costante di un Command.** `ACTIVITY_NAMES` è
  dichiarativa e il docblock lo spiega, ma l'accoppiamento punta nel verso sbagliato: un servizio
  che importa da `App\Console\Commands\…`. Spostare la costante in un posto neutro è un refactor da
  decidere a parte.
- **`renameActivityIdentifiers()` è diventato lavoro a vuoto.** Rinomina
  `sardegnasentieri:*` → `trail`/`itinerary`/`walk`, e la riga dopo `removeRetiredActivities()`
  cancella entrambe le forme — `RETIRED_ACTIVITIES` contiene i vecchi identifier proprio per non
  dipendere da quella rinomina. Non è un difetto, ma su un ambiente che ha entrambe le righe
  stampa un avviso fuorviante.
- **`realignNames()` può sovrascrivere un nome buono con l'identifier.** Se la `TaxonomyActivity`
  non esiste, `activityName()` ricade su `['it' => $suffix, 'en' => $suffix]`. Prima girava solo
  dalla migration, ora a ogni import: su uno shard dove un'attività dello schema non esiste a
  database, il termine `primary-activity-*` corretto a mano tornerebbe all'identifier entro
  un'ora. Difesa più sana: un `continue` quando l'attività manca.
- **Il log della cancellazione non distingue un layer da una traccia.** «Tolgo l'attività trail e i
  suoi 610 collegamenti» non dice quanti di quei collegamenti erano di layer, che è l'unico caso
  in cui la riga conta davvero.
