> Ticket: oc:9253
> Stato: approvata il 2026-12-30, in attesa della review

# Ricerca: dare priorità ai risultati più attinenti

## Cosa cambia

Quando si cerca un testo fra i percorsi, l'API `api/v2/elasticsearch` di forestas restituisce prima
quelli con quel numero di sentiero (`ref`), poi quelli che lo contengono nel numero, poi quelli che lo
hanno nel nome, poi tutti gli altri. Il numero si trova anche scritto senza trattino: «G100» trova G-100.

## Perché

Il cliente cerca «100» per trovare i sentieri numero 100 e G-100 finisce in seconda pagina, dietro a
percorsi che hanno «100» solo nella descrizione. Chiede di dare priorità a nome e numero «posponendo i
risultati che matchano col contenuto».

## Punto di partenza

- **L'API ordina per nome**, in ordine alfabetico, e ignora la rilevanza
  (`ElasticsearchController::index()` di `wm-package`, `orderBy('name.keyword', 'asc')`).
- **`searchable` contiene tutto**: nome, descrizione, excerpt, `ref`, attività, aree
  (`EcTrack::getSearchableString()` di `wm-package`), più codice catastale completo ed enti gestori
  (`App\Models\EcTrack::toSearchableArray()`).
- **«G-100» nell'indice diventa due parole**, `g` e `100`: «G100» non corrisponde a nessuna delle due.
- **Il codice non è più nel titolo** (oc:9160): G-100 si riconosce solo dal `ref`.

Misure in produzione del 30/12/2026, sull'API:

| Ricerca | Risultati | G-100 |
|---|---|---|
| `100` | 31 | 27° |
| `G-100` | 2 | 2°, dopo G-100A |
| `G 100` | 36 | trovato fra molti altri |
| `G100` | 0 | non trovato |

- **Web app e app** mostrano i percorsi nell'ordine dell'API.
- **Il sito** riordina i risultati in JavaScript mettendo prima chi ha il testo nel nome, senza guardare
  il `ref` (`rankByText()` in `search-logic.js` di `wp-package`); a parità tiene l'ordine dell'API.

## Requisiti

- <a id="r1"></a>**R1** — Con un testo cercato, l'API restituisce i percorsi in quattro gruppi: numero del
  sentiero identico al testo, numero che lo contiene, nome che lo contiene, tutti gli altri. Dentro ogni
  gruppo resta l'ordine alfabetico per nome. «Identico» vale con o senza la lettera dell'area: per «100»
  sono identici B-100, D-100 e G-100; per «G-100» solo G-100, e G-100A viene dopo.
- <a id="r2"></a>**R2** — Il numero del sentiero si trova scritto in tutti questi modi, maiuscoli o
  minuscoli: «100», «G-100», «G 100», «G100». In tutti i casi G-100 è nel primo gruppo.
- <a id="r3"></a>**R3** — Nessun percorso trovato prima della modifica sparisce dai risultati: la
  descrizione resta cercabile.
- <a id="r4"></a>**R4** — Senza testo cercato la risposta non cambia. Con un testo cercato, a parità di
  percorsi trovati, filtri e conteggi (`aggregations`) non cambiano.
- <a id="r5"></a>**R5** — La modifica sta tutta in forestas: `wm-package` non si tocca e gli altri shard
  non cambiano comportamento.

## Rischi

- **Sul sito l'effetto è parziale finché non cambia anche `wp-package`.** Con «100», i 9 percorsi che
  hanno 100 nel nome restano davanti a G-100. Serve un ticket collegato per WordPress. Prima si rilascia
  forestas, poi il sito; la risposta al cliente parte quando ci sono entrambi.
- **La reindicizzazione dimenticata non dà errori.** «G100» funziona solo dopo
  `scout:import "App\Models\EcTrack"`, che `scripts/deploy.sh` non lancia: va lanciato a mano in ogni
  ambiente. Controllo: `query=G100` deve dare almeno un risultato.
- **I test automatici non interrogano Elasticsearch** (`SCOUT_DRIVER=collection`): coprono l'ordine e il
  testo indicizzato. Che «G100» trovi G-100 si prova a mano su dev, con tutte le forme di [R2](#r2).
- **159 percorsi su 777 non hanno il `ref`**: possono salire solo grazie al nome.

## Da confermare con il reviewer

1. **La descrizione resta cercabile.** Allo scrum del 30/12/2026 era stato proposto di lasciare in
   `searchable` solo nome e `ref`, provandolo. Simulato sui dati di produzione, «100» scenderebbe da 31 a
   circa 6 risultati, ma «ginepro» da 15 a 0 e «foresta» da 76 a circa 11.
   *Proposta:* riordinare senza togliere nulla.
2. **Come si sostituisce la rotta.** `ElasticsearchController::index()` del package è un metodo unico:
   copiarlo vorrebbe dire perdere le sue correzioni future.
   *Proposta:* un controller di forestas che lo estende, chiama `parent::index()` e riordina solo `hits`,
   calcolando i gruppi da `ref` e `name` già presenti nella risposta. Così l'ordine nuovo vale subito, senza
   reindicizzare.
3. **La rotta esiste due volte**: il package la registra come `api/v2/elasticsearch` e come
   `api/elasticsearch`. *Proposta:* sostituirle entrambe, con gli stessi nomi di oggi.
4. **Dove mettere la forma senza trattino** («G100»). *Proposta:* in `searchable`, da
   `App\Models\EcTrack::toSearchableArray()`, senza campi nuovi nella risposta dell'API.
5. **Il sito invia `G\-100`, non `G-100`** (`cleanQuery()` in `search-logic.js`).
   *Proposta:* confrontare solo lettere e cifre, con un test per questa forma.
6. **Ricerche di più parole.** «sentiero 100» dà 30 risultati, con G-100 al 25° posto: nessun numero
   contiene la frase intera. *Proposta:* contano nel nome anche tutte le parole in ordine sparso, come fa
   già il sito; le ricerche che mescolano parole e numero restano nell'ultimo gruppo, come limite noto.
7. **In quale lingua si guarda il nome.** L'API non riceve la lingua dell'utente. *Proposta:* tutte le
   lingue; con «100» sale così anche D-101, che ha 100 solo nel nome inglese.
8. **Caratteri speciali.** «(100» dà errore 500 sull'API già oggi; il sito li pulisce prima di inviare.
   *Proposta:* fuori da questo ticket.
9. **Altre grafie.** «G.100» e «G - 100» danno 0 risultati oggi e continueranno a darli.
   *Proposta:* limite noto.

## Out of scope

- L'ordinamento sul sito WordPress (`wp-package`): ticket collegato.
- Gli altri contenuti del sito (POI, enti, news, eventi, pagine): dal codice danno già priorità al titolo.
- La lista dei POI in web app e app (`wm-core`).
- Togliere la descrizione da `searchable`: se serve, in un ticket a parte.

## Moduli toccati

Previsti, tutti in forestas:

- `app/Models/EcTrack.php` — la forma senza trattino nell'indice
- un controller nuovo in `app/Http/Controllers/Api/` e una classe per l'ordine dei risultati
- `app/Providers/AppServiceProvider.php` — le rotte che sostituiscono quelle del package
- `tests/Feature/` — i test dei requisiti
- `docs/knowledge/` e `docs/howto/` — la pagina di conoscenza e la reindicizzazione dopo il deploy
