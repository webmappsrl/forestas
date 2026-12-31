# Catasto Sentieri su Forestas

**Fonte di verità per il dominio:** [`wm-package/docs/resources/TrailRegistry.md`](../../wm-package/docs/resources/TrailRegistry.md)
— le tre tabelle, gli stati, la provenienza, il service, il comando di normalizzazione e
l'interfaccia Nova valgono per chiunque monti il dominio e si documentano lì.

Questa pagina copre **solo ciò che è di Forestas**: da dove arrivano i dati, quali valori di
configurazione usa questo shard, cosa è stato deciso di non fare.

## Come funziona oggi

### Il registro è la fonte del codice, il `ref` lo segue

Il codice di un sentiero è quello di `trail_registry_codes`. Da lì derivano:

| Dove | Cosa mostra | Da dove |
|---|---|---|
| `properties.ref` della traccia, cioè l'etichetta accanto al titolo e la colonna «Codice» della index di EC Tracce | area e numero, `G-602E` | scritto da `TrailRegistryCodeObserver` a ogni cambio del codice; in Nova è in sola lettura |
| «Codice catastale», sul sito e nel PDF | il codice completo, `Z-SS-G-602E` | `ForestasTrackDetail::build()` legge il registro a ogni costruzione |
| ricerca | tutte e due le forme, anche in minuscolo, e le varianti di quella breve: `G602E`, `G602`, `602E`, `602` | `EcTrack::toSearchableArray()`: quella completa in `registry_code`, letta dal registro; quella breve in `searchable`, dal `ref`, con le varianti di `TrackRegistryCode::searchVariants()` (oc:9253) |

Quando un codice si assegna, si sposta, si libera o cambia, la traccia si ripubblica da sola; se la
pubblicazione fallisce l'assegnazione resta valida e l'errore va nel log. Il titolo non contiene più
il codice: lo ha tolto `forestas:clean-track-titles`, che si lancia una volta per ambiente
([pulire-i-titoli-delle-tracce.md](../howto/pulire-i-titoli-delle-tracce.md)). (oc:9160)

**Un import fa il giro inverso.** `SardegnaSentieriImportService`, deprecato, scrive in
`properties['ref']` il codice di Drupal, e `wm-package:trail-registry-normalize` lo legge da lì per
dare un codice alle tracce che non ce l'hanno. Le tracce già nel registro tengono il loro. Dopo un
import si rilancia `forestas:clean-track-titles`, che rimette `ref` e titoli in linea con il registro.
Il nome di quella chiave sta in `WM_TRAIL_LEGACY_CODE_PROPERTY`: se cambia va aggiornata, altrimenti il
comando cerca la chiave vecchia e non trova più nulla. (oc:8489)

### Le 8 tracce con i cartelli sbagliati

Otto sentieri hanno sui cartelli un codice di un settore in cui non passano: la traccia 213 porta
`Z-SU-D-132` ma sta in `Z-SU-D-3`. Il registro ha il codice dei cartelli come eccezione, finché
Forestas non rifà la segnaletica. L'elenco fisso è in `App\Support\SignageCodeExceptions`, per nid di
Drupal perché l'id cambia fra gli ambienti; non sono previsti altri casi, perché i codici nuovi li
genera il registro.

- Le righe le scrive il command, direttamente con il modello: `TrailRegistryService` rifiuta un codice
  con il settore discordante.
- L'anomalia `settore_discordante` resta, e la detail view del codice e della traccia in Nova spiegano
  l'eccezione. Il messaggio non esce mai dallo shard. (oc:9160)

### I valori di questo shard

| Chiave | Valore su Forestas | Perché |
|---|---|---|
| `WM_TRAIL_REGISTRY_ENABLED` | `true` | adesione al dominio opzionale |
| `WM_TRAIL_SOURCE_URL_PROPERTY` | `forestas.url` | dove l'import scrive l'indirizzo della scheda su Drupal |
| `WM_TRAIL_SOURCE_LABEL` | `Drupal` | il nome che compare nel collegamento |
| `REGISTRO_CATASTALE_URL` | URL del foglio Google (`config('forestas.registro_catastale.url')`) | sorgente del mirror del registro catastale — [docs/knowledge/registro-catastale.md](registro-catastale.md) (oc:8539) |

Nel package le ultime due sono vuote di default. Senza di esse la lista delle anomalie perde i
collegamenti alla fonte, cioè il modo con cui il gestore raggiunge la scheda da correggere. (oc:8492)

`WM_TRAIL_REGISTRY_ENABLED` va tenuta allineata in **sei** posti, di cui uno fuori dal repository:
`.env`, `.env-deploy`, `.env-example`, `phpunit.xml`, `.env.testing-example` (da cui nasce
`.env.testing`, letto dai comandi artisan lanciati con `--env=testing`, dove `phpunit.xml` non
arriva) e il `.env` del server. Solo i primi cinque si vedono in un diff. (oc:8492)

### I tematismi concordati con Forestas

Il campo 45 del modulo FORES_02 («Tematismo») viaggia sul canale come `themes`, una lista
facoltativa di identifier. L'elenco è chiuso: un valore fuori da questi dieci fa rispondere `422`.

| Identifier | Etichetta |
|---|---|
| `history-archaeology` | Storia e archeologia |
| `mining-geology` | Miniere e geologia |
| `transhumance` | Transumanza e pastorizia |
| `spirituality` | Fede e spiritualità |
| `woods-forests` | Boschi e foreste |
| `flora-fauna` | Flora e fauna |
| `waters` | Acque: fiumi, sorgenti e cascate |
| `sea-coast` | Mare e coste |
| `villages` | Borghi e centri storici |
| `rural-landscape` | Paesaggio agrario e tradizioni rurali |

Proposti da Webmapp e **validati da Alessio Saba**, riportato da Alessio Piccioli nella call del
23/11/2026: «ha validato questa lista e basta». Il formato era stato fissato il 19/11: al Catasto
serve l'array degli identifier, le etichette del portale non si trasmettono — Moreno Santucci:
«se li trasmettiamo, ignorate comunque i label nostri, prendete solo l'identificativo».

Vivono nella costante `THEMES` di `ApplicationSchema` (package) e nella tabella della pagina delle
API (`config/scramble.php`). **L'Excel del format li descrive ancora come testo libero, «Max 600»**:
quella riga è precedente alla decisione sugli identifier e non è stata riscritta. (oc:9039)

### Il canale rifiuta ciò che non è concordato

Dal 25/11/2026 una chiamata che porta una chiave non dichiarata dallo schema — o un valore fuori
dagli elenchi — riceve `422` con un errore che la nomina, invece di essere accettata in silenzio.
Vale anche per i tredici campi della forma precedente dei soggetti. Il meccanismo e il perché sono
nel package: [wm-package/docs/knowledge/operazioni-del-fascicolo-e-canale-dell-ente.md](../../wm-package/docs/knowledge/operazioni-del-fascicolo-e-canale-dell-ente.md).

**Ne segue che un campo nuovo va dichiarato da noi prima che il SUS lo mandi.** Finché non è nello
schema, inviarlo fa fallire la creazione: è il prezzo scelto per non perdere più un refuso dentro
`api_data`. (oc:9039)

### I dati personali dei soggetti privati non arrivano al Catasto

Un soggetto dichiarato persona fisica (`subject: person`) si manda **senza nome e senza e-mail**:
se arrivano valorizzati la risposta è `422`, e lo stesso vale per un segnaposto convenzionale al
loro posto. Il vincolo viene dalla CR, che esclude la trasmissione di dati di persone fisiche al
Catasto, e la riga 24 del documento dei 34 quesiti di Engineering aggiunge che quei dati non vanno
trasmessi prima di una decisione formale del titolare del trattamento — decisione che, al
26/11/2026, Forestas non ha ancora preso.

**Chi in Forestas deve sapere chi sia quel privato apre la pratica sul SUS**, con il riferimento
che la domanda porta nella colonna `reference` e che in Nova si vede come «External reference». Ne
segue che due privati dello stesso ruolo arrivano indistinguibili fra loro: è voluto, e la pagina
delle API lo dice perché non sia scambiato per una perdita di dati.

In call era stato proposto da Engineering di mandare un segnaposto testuale nei campi del privato.
Non si fa: la scelta e il perché sono nel package,
[wm-package/docs/knowledge/operazioni-del-fascicolo-e-canale-dell-ente.md](../../wm-package/docs/knowledge/operazioni-del-fascicolo-e-canale-dell-ente.md).
(oc:9061)

### Condizione di go-live

```sql
select count(*) from trail_registry_anomalies where type = 'codice_gia_assegnato';
```

Rilevazione locale (2026-09-12): 9 `codice_gia_assegnato`, 18 `geometria_duplicata`,
7 `settore_discordante`; 588 righe in `trail_registry_codes`. La join di controllo fra
`trail_registry_codes` e `trail_registry_anomalies` tornava 0, come il dominio prescrive. (oc:8489)

Dopo `forestas:clean-track-titles` la join torna 8, le tracce con i cartelli sbagliati, che hanno
insieme un codice e l'anomalia. Va limitata alle anomalie del catasto: quelle del registro catastale
riguardano per forza tracce con un codice. Un numero diverso da 8 è un problema vero. (oc:9160)

```sql
select count(*) from trail_registry_codes c
join trail_registry_anomalies a on a.ec_track_id = c.ec_track_id
where a.source = 'catasto';
```

### Le tracce senza tipo non si toccano

Sono 6 (locale, 2026-09-12) e hanno tutte un `ref`; tutte e 6 hanno già un codice nel registro. Da
quando il catasto guarda il codice e non il tipo, il tipo mancante non nasconde più niente. Il
rischio residuo — un tracciato senza tipo non compare nella Resource `Sentieri` — è stato accettato
dal dev. (oc:8489)

### Nessuna Resource `Sentiero`

Sarebbe un doppione del Registro dei codici, che mostra già codice, denominazione e collegamento al
sentiero. (oc:8489)

## Perché così

- **Nel `ref` area e numero, non solo il numero né il codice completo** (oc:9160): con il solo numero
  258 sentieri su 610 avrebbero lo stesso codice di un altro. È la forma che i redattori scrivevano
  nel titolo.
- **Il codice si toglie dal titolo solo se numero e variante sono quelli del registro** (oc:9160): un
  titolo può finire con il codice di un altro sentiero, come «Esterzili - Bivio col C 551». Gli altri
  casi finiscono in un elenco, da correggere a mano.
- **Le 8 eccezioni stanno in forestas e non nel package** (oc:9160): sono un errore storico di questo
  shard, e il registro deve continuare a rifiutare un codice con il settore discordante.
- **Gli indirizzi del sito seguono il titolo** (oc:9160): quelli con il codice rimandano ai nuovi con
  un redirect 301, che il plugin `wp-package` fa da sé (oc:8983).
- **La descrizione non è cercabile, e il codice si trova anche a pezzi** (oc:9253): cercando «100» i
  sentieri con quel numero finivano dietro a quelli che lo citano nella descrizione. I campi si scelgono
  in «Track Search In» dell'App, un valore del database da impostare in ogni ambiente:
  [ricerca-dei-percorsi-senza-descrizione.md](../howto/ricerca-dei-percorsi-senza-descrizione.md). Il
  prezzo è che una parola presente solo nella descrizione, come «ginepro», non trova più nulla.

## Come ci siamo arrivati

- **Ordinare i risultati dell'API per `ref` e poi per nome** (oc:9253, scartata): i codici si ordinano
  per lettera, e con «100» G-100 finirebbe fra gli ultimi. L'ordine per attinenza in app e web app è rimandato a
  un ticket a parte; sul sito lo dà `wp-package` (oc:9262).
- **Il `ref` di Drupal come codice del sentiero** (oc:8489, superata da oc:9160): non seguiva una
  regola — codice completo, area e numero, o solo numero — e una traccia nata da un'istanza restava
  senza. Ora è una copia del registro.
- **Tenere nell'indirizzo del sito il codice tolto dal titolo** (oc:9160, scartata): serviva una
  modifica a WordPress, e alle 8 eccezioni sarebbe rimasto un codice superato dopo la nuova
  segnaletica.
- **«Zero righe in conflitto nel registro» come condizione di go-live** (oc:8489) — caduta: lo
  stato «in conflitto» non esiste più nel dominio, un sentiero in conflitto non entra affatto nel
  registro. Sostituita dal conteggio delle anomalie `codice_gia_assegnato`.
- **Una Resource `Sentiero` astratta**, che selezionava i tracciati con un codice assegnato invece
  di filtrare per tassonomia (oc:8489) — scritta e poi rimossa: stesso doppione dell'altra.
- **«Le istanze sono zero, il troncamento notturno non morde»** (oc:8489) — non reggeva più: al
  2026-09-12 `trail_applications` aveva 2 righe in locale. Il troncamento notturno è stato tolto
  con oc:9139; resta il rischio di un `--reset` lanciato a mano, descritto in
  [.claude/rules/import-sardegna-sentieri.md](../../.claude/rules/import-sardegna-sentieri.md).
