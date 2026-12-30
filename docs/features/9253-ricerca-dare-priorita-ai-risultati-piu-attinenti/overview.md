> Ticket: oc:9253
> Stato: approvata il 2026-12-30

# Ricerca: dare priorità ai risultati più attinenti

## Cosa cambia

La ricerca dei percorsi non guarda più la descrizione: restano nome, codice, luoghi, attività ed enti
gestori. Il codice del sentiero si trova anche scritto senza trattino, senza la lettera dell'area o senza
la lettera finale: «G100» e «100» trovano sia G-100 sia G-100A.

## Perché

Il cliente cerca «100» per trovare i sentieri numero 100 e G-100 finisce in seconda pagina, dietro a
percorsi che hanno «100» solo nella descrizione. Meno risultati estranei portano G-100 in prima pagina.
L'ordine sul sito, prima il codice e poi il nome, è già coperto da oc:9262.

## Punto di partenza

- **`searchable` contiene tutto**: nome, descrizione, excerpt, `ref`, attività, luoghi
  (`EcTrack::getSearchableString()` di `wm-package`), più codice catastale completo ed enti gestori
  (`App\Models\EcTrack::toSearchableArray()`). I campi si scelgono in Nova, nell'App, con «Track Search
  In» (`apps.track_searchables`); vuoto vuol dire «tutti».
- **«G-100» nell'indice diventa due parole**, `g` e `100`: «G100» non corrisponde a nessuna delle due.
  Allo stesso modo «100» non trova G-100A e «486» non trova B-486B.
- **Il codice non è più nel titolo** (oc:9160): G-100 si riconosce solo dal `ref`. In produzione i 618
  `ref` presenti hanno tutti la stessa forma: lettera, trattino, numero, eventuale lettera finale.
- **L'API ordina per nome**, in ordine alfabetico (`ElasticsearchController::index()` di `wm-package`).
  Web app e app mostrano quell'ordine; il sito mette prima il codice e poi il nome (oc:9262).

Misure in produzione del 30/12/2026, sull'API:

| Ricerca | Risultati | G-100 |
|---|---|---|
| `100` | 31 | 27° |
| `G-100` | 2 | 2°, dopo G-100A |
| `G 100` | 36 | trovato fra molti altri |
| `G100` | 0 | non trovato |

## Requisiti

- <a id="r2"></a>**R2** — G-100 si trova scrivendo «100», «G-100», «G 100» o «G100», in maiuscolo o
  minuscolo.
- <a id="r3"></a>**R3** — La descrizione e l'excerpt non sono più cercabili. Nome, codice (anche quello
  catastale completo), luoghi, attività ed enti gestori lo restano.
- <a id="r4"></a>**R4** — Senza testo cercato la risposta dell'API non cambia. Con un testo cercato, a
  parità di percorsi trovati, filtri e conteggi (`aggregations`) non cambiano.
- <a id="r5"></a>**R5** — La modifica sta tutta in forestas: `wm-package` non si tocca e gli altri shard
  non cambiano comportamento.
- <a id="r6"></a>**R6** — Un codice con la lettera finale si trova anche senza: G-100A con «100A»,
  «G100A», «100» e «G100»; «486» trova B-486 e tutti i B-486 con una lettera finale.
- <a id="r7"></a>**R7** — Un percorso senza `ref` si indicizza senza errori e senza varianti.

## Rischi

- **Le parole presenti solo nella descrizione non danno più risultati.** «ginepro» passa da 15 a 0,
  «foresta» da 76 a circa 11. Accettato in review. Si torna indietro rimettendo Description in «Track
  Search In» e reindicizzando.
- **Il rilascio ha due passi a mano, e se si saltano non c'è nessun errore.** In ogni ambiente e in
  quest'ordine: deploy, «Track Search In» in Nova con Name, REF, Wheres e Activity,
  `scout:import "App\Models\EcTrack"`. Il campo sta nel database, quindi non arriva con il deploy, e
  salvarlo non reindicizza. Controllo: `query=G100` deve trovare G-100, `query=ginepro` nulla.
- **I test automatici non interrogano Elasticsearch** (`SCOUT_DRIVER=collection`): coprono il testo
  indicizzato. La ricerca vera si prova a mano su sito e web app con «100», «G100», «G-100», «486»,
  «oliena» e il nome di un ente gestore.
- **In app e web app l'ordine resta alfabetico**: con «100» i risultati scendono a 7, ma G-100 non è il
  primo.

## Out of scope

- L'ordine per attinenza in app e web app: ticket a parte. Idea già valutata in review: un controller di
  forestas che estende quello del package e riordina i risultati di `parent::index()` in quattro gruppi
  (codice identico, codice che contiene il testo, nome, altro).
- L'ordine sul sito WordPress: oc:9262.
- Gli altri contenuti del sito (POI, enti, news, eventi, pagine): dal codice danno già priorità al titolo.
- La lista dei POI in web app e app (`wm-core`).
- L'errore 500 dell'API con caratteri speciali, come «(100», e le grafie «G.100» e «G - 100».

## Moduli toccati

Previsti, tutti in forestas:

- `app/Models/EcTrack.php` — le varianti del codice in `searchable`
- `tests/Feature/` — i test delle varianti
- `docs/knowledge/` e `docs/howto/` — la pagina di conoscenza e i passi del rilascio
