> Ticket: oc:9080
> Overview approvata il 2026-12-02 · impronta `1fc52b1864c91b7fe8f5842be667ba599f7cbfc2`

# Notes — Immagini delle tassonomie da Drupal

## Modifiche ai requisiti

### 2026-12-02 — Non `route-type`, ma le attività
- **Requisito:** [R2](overview.md#r2)
- **Effetto:** modificato
- **Decide:** dev (2026-12-02, sui dati: «hiking prende hiking, trekking prende trekking»)
- **Perché:** avevo scritto che il comando copre `itinerary-type` e `route-type`. I dati dicono
  altro: i nostri `route-type` sono tre — `trail`, `itinerary`, `walk` — non hanno `drupal_tid` e
  non corrispondono a nessun vocabolario di Drupal. Il vocabolario `tipologia_sentieri`, che sul
  sito fa il carosello del Catasto, contiene invece **le attività**: nove termini che confluiscono
  nelle nostre sette `TaxonomyActivity` tramite `field_geohub_identifier`.
- **Scartato:** lasciare fuori le attività. Avrebbe tenuto manuale la messa in opera del Task 6 di
  oc:9080 — caricare sette foto in Nova su ogni ambiente, a ogni azzeramento — mentre quelle stesse
  foto sono già alla fonte.
- **Testo nuovo:**
  > Il comando copre le tipologie di itinerario (`itinerary-type`, da `tipologia_itinerari`) e le
  > sette attività dei caroselli della home (da `tipologia_sentieri`). Le altre famiglie di Drupal
  > con immagini restano fuori, e aggiungerne una è una riga di configurazione, non codice nuovo.

### 2026-12-02 — Quando i candidati sono due, vince il nome
- **Requisito:** [R6](overview.md#r6)
- **Effetto:** aggiunto
- **Decide:** dev (2026-12-02): «hiking prende hiking, trekking prende trekking»
- **Perché:** su `tipologia_sentieri` nove termini Drupal confluiscono in sette attività: `hiking`
  ha due candidati (4825 «Alte vie» e 4833 «Hiking»), `trekking` pure (4827 «Trekking» e 4831
  «Dorsali escursionistiche a tappe»), e ogni candidato ha la sua foto. Serve una regola, perché
  l'attività di immagini ne tiene una sola.
- **Scartato:** il `source_id` registrato sull'attività, che è deterministico ma darebbe a
  `trekking` la foto di «Dorsali escursionistiche» invece di `Trekking.png`; e una mappa scritta a
  mano dei due casi, che andrebbe mantenuta a ogni termine nuovo.
- **Testo nuovo:**
  > Quando più termini di Drupal confluiscono nella stessa tassonomia nostra, l'immagine è quella
  > del termine il cui **nome** coincide con l'identifier della tassonomia — «Hiking» per `hiking`,
  > «Trekking» per `trekking`. Se nessun nome coincide vale il primo per term id.

### 2026-12-02 — Le icone delle attività, da una mappa concordata
- **Requisito:** [R5](overview.md#r5)
- **Effetto:** modificato
- **Decide:** dev (2026-12-02): «per hiking voglio associare anche le icone e penso che dobbiamo
  hardcodarle»
- **Perché:** il requisito diceva solo che le icone non si importano. Resta vero — su Drupal
  `taxonomy_term__field_icona_termine` è vuota — ma le attività un'icona ce l'hanno nel catalogo
  dell'`IconSelect`, 589 voci, e lasciarle senza significa un altro giro di lavoro a mano.
- **Scartato:** ricavare il nome con la regola `txn-{identifier}`. Funziona per `hiking`,
  `trekking`, `mtb` e `nordic-walking`, ma non per `educational-trails`
  (`txn-environmental-education`) né per `accessible-trails` (`txn-wheelchair`): una regola più due
  deroghe si legge peggio di sette righe esplicite.
- **Testo nuovo:**
  > Le icone non si importano da Drupal, dove non sono collegate ai termini. Il comando assegna
  > alle sette attività l'icona concordata, presa dal catalogo dell'`IconSelect`, e non
  > sostituisce un'icona già scelta in Nova.

## Divergenze dal piano, task per task

### Task 1: Leggere da Drupal i termini con immagine
Il piano diceva «un metodo in `SardegnaSentieriDatabaseSource` (o un reader accanto)», e io ho
scelto il reader accanto: `DrupalTaxonomyImageReader`, con una query propria. Era la scelta
sbagliata, e il motivo è in «Bug trovati»: fuori dall'astrazione i test non possono fingere la
fonte. Rifatto come prima opzione del piano — `getTaxonomy()` espone `image_url`, preso dal record
che il reader di Drupal ha già caricato — e il reader cancellato.

## Bug trovati

### 2026-12-02 — Il mio passo faceva scaricare i test dalla rete
I test `ImportSardegnaSentieriEntiCommandTest` fallivano con «The following jobs were dispatched
unexpectedly: PerformConversionsJob». Non era un caso: avevo scritto una classe mia
(`DrupalTaxonomyImageReader`) che interrogava `DB::connection('sardegnasentieri')` **fuori**
dall'astrazione `SardegnaSentieriSource`. I test fingono la fonte con
`fakeSardegnaSentieriSource()`, ma il mio passo la scavalcava e andava a leggere la copia vera,
scaricando le immagini dal sito di Sardegna Sentieri a ogni test dell'import.

Due difetti in uno: una regressione sui test degli enti, e richieste di rete dentro la suite —
che forestas vieta (`Http::preventStrayRequests()`), ma `addMediaFromUrl()` di Spatie non passa
dalla facade `Http` e quindi aggirava la protezione.

Il repo lo aveva già scritto: «Un dato di Drupal che l'import non usa ancora si prende dal record
completo, non con una query nuova: `DrupalRecordReader` legge già tutti i campi del tipo e le
entità richiamate». Infatti il record del termine conteneva già l'URL pubblico dell'immagine,
pronto.

Risolto esponendo `image_url` da `SardegnaSentieriDatabaseSource::getTaxonomy()` e cancellando
`DrupalTaxonomyImageReader` e il suo test. Ora i test degli enti passano, e in 5 secondi invece
di oltre un minuto, perché non scaricano più niente.

### 2026-12-02 — `import()` rifiutava le attività
Trovato lanciando il comando davvero, non dai test: la firma dichiarava `TaxonomyTerm` e riceveva
una `TaxonomyActivity`, così al primo giro sono entrate le 8 immagini dei termini e nessuna delle
7 attività. I test coprivano la **scelta** dell'immagine (`pending()`, `pendingActivities()`) e
mai il **caricamento** su un'attività. Corretto con l'unione dei due tipi e un test sulla firma.

## Decisioni

### 2026-12-02 — Le icone stanno nel comando di configurazione, non in quello di import
Erano finite in `sardegnasentieri:import-taxonomy-images`, e il dev l'ha colto subito: «perché si
chiama images se setta anche le icon». Il nome mentiva perché il posto era sbagliato. Le icone non
vengono da Drupal: sono una scelta nostra, della stessa natura di `ACTIVITY_NAMES`, che vive già in
`ConfigureTaxonomyTermsCommand` — quel comando configura anche le attività, non solo i termini.
Spostate lì, come `ACTIVITY_ICONS` e `alignActivityIcons()`. Nel comando di import resta ciò che
viene da Drupal, in quello di configurazione ciò che decidiamo noi.

A differenza di `alignActivityNames()`, l'assegnazione delle icone **ha la guardia**: i nomi devono
restare allineati fra `taxonomy_activities`, i termini `primary-activity` e la pagina delle API,
quindi li decide il codice e si riscrivono a ogni import; un'icona non ha quel vincolo, e una
scelta fatta in Nova non va sovrascritta. In locale si vede: `accessible-trails` aveva già
`txn-mobility-disability` e se l'è tenuta invece di prendere `txn-wheelchair` dalla mappa.

### 2026-12-02 — Perché un comando a sé e non un passo interno dell'import
L'import chiama già `sardegnasentieri:configure-taxonomy-terms` e
`sardegnasentieri:configure-layers`: comandi autonomi che orchestra. Il nostro sta nella stessa
catena. Da metodo privato sarebbe l'unico pezzo non rilanciabile da solo, e per riprendere una
foto cambiata su Drupal servirebbe un import intero.

### 2026-12-02 — Il comando aggiunge, non specchia
Un'immagine tolta su Drupal non cancella quella già caricata di qua. L'import specchia la sorgente
per gli enti, ma lì il dato è interamente di Drupal; un'immagine di tassonomia può essere stata
caricata a mano in Nova, e cancellarla perché la sorgente non ce l'ha più sarebbe una perdita
silenziosa. Approvato dal dev con l'overview.

## Follow-up
