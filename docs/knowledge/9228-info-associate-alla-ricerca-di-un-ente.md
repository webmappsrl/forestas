# Ricerca di percorsi e POI per ente

Cercando un ente sul sito escono i percorsi che gestisce e i POI legati a lui: dove sono scritti i nomi, quando
si aggiornano, cosa non si trova.

## Come funziona oggi

**La ricerca legge due copie dei dati**, e in tutte e due il testo cercabile è il campo `searchable`:

| Contenuto | Dove si cerca | Enti che entrano | Chi li scrive |
|---|---|---|---|
| Percorsi | indice Elasticsearch, dall'API `api/v2/elasticsearch` | solo i gestori | `EcTrack::toSearchableArray()` |
| POI | copia di `pois.geojson` tenuta dal sito | quelli collegati al POI, con qualsiasi ruolo, e i gestori dei percorsi associati in `ec_poi_ec_track` | `ForestasStorageService::storePois()` |

I nomi li compone `EnteSearchTextService`, senza gli enti spariti da Drupal (`Ente::active()`). I due formati
sono diversi: testo semplice per i percorsi, perché l'analyzer legge `{it:Comune` come una parola sola;
gruppi `{it:…,en:…}` per i POI, perché il plugin del sito legge solo quelli. Una sigla con i punti si scrive
anche senza: «Forestas» trova «Agenzia Fo.Re.S.T.A.S.».

**`ForestasStorageService` sostituisce `StorageService` del package** con un `bind` in `AppServiceProvider`:
è il punto in cui lo shard può aggiungere dati a `pois.geojson`. Cambia solo `searchable`. Se il calcolo
fallisce, scrive il file del package e lascia nel log `Enti non aggiunti al testo di ricerca dei POI`.

**In Nova la ricerca si aggiorna da sola.** `EnteableObserver` segue i collegamenti dei gestori,
`EnteObserver` il nome e la cancellazione dell'ente. `EnteSearchPublisher` accoda, dopo il commit, il
reindex dei percorsi e la riscrittura del file. Sul sito i POI cambiano quando WordPress rinnova la sua
copia.

**Fuori da Nova va rigenerata a mano**, perché gli observer non vedono una query né un import di soli enti,
che li salva senza eventi. Quando e come:
[rigenerare-la-ricerca-per-ente.md](../howto/rigenerare-la-ricerca-per-ente.md).

**Limiti accettati:**

- Nei percorsi, un nome la cui prima o ultima parola contiene punti, virgole o trattini non trova nulla:
  «O.d.V. Villaggio Normann» dà 0 percorsi, «Villaggio Normann» 15. Nei POI funzionano tutte e due.
- Nei percorsi gli accenti contano: «comunita montana» senza accento non trova nulla.
- Le parole generiche danno molti risultati: «foreste» 173 percorsi e 402 POI sui dati locali del
  23/12/2026.
- La ricerca chiede tutte le parole, non vicine: «Comune di Esterzili» dà anche 2 percorsi del Comune di
  Orroli che citano Esterzili.
- Un POI o un percorso creato in Nova prima di oc:9231 non ha righe in `ec_poi_ec_track` finché non si
  lancia `forestas:relink-proximity`: fino ad allora quel POI esce solo per gli enti collegati direttamente.
- In Nova il campo «Nome» dell'ente cambia solo l'italiano: dopo una rinomina, sulla pagina inglese i POI si
  trovano ancora con il nome vecchio.

## Perché così

- **Per i percorsi conta solo il gestore** (oc:9228): è il ruolo dei «Sentieri gestiti» della pagina
  dell'ente, con cui il cliente confronta la ricerca.
- **I POI passano dai percorsi gestiti** (oc:9228): è il ragionamento del cliente, dall'ente ai suoi percorsi
  e da questi ai loro POI. I collegamenti diretti da soli sono 35 in tutto.
- **Tutto nello shard** (oc:9228): gli enti sono una personalizzazione di Forestas, mentre package e plugin
  sono condivisi.
- **Un job proprio per `pois.geojson`** (oc:9228): quello del package è unico fino alla fine e scarta una
  modifica arrivata mentre scrive. `UniqueBuildAppPoisGeojsonJob` libera il posto quando parte.

## Come ci siamo arrivati

- **Override di `searchable` in `App\Models\EcPoi`** (oc:9228, scartato): `pois.geojson` lo costruisce il
  package con la propria classe `EcPoi`, quindi non avrebbe effetto.
- **Un campo in più nell'indice con le parole dei gestori che hanno punteggiatura** (oc:9228, provato e
  tolto): faceva trovare «O.d.V. Villaggio Normann», ma era un pezzo in più da mantenere per 3 enti su 46.
  Il codice del Catasto ha invece il suo campo, `registry_code`, perché ha sempre i trattini.
