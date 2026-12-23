> Ticket: oc:9228
> Overview approvata il 2026-12-23 · impronta `a1409a5103a7395675c40d250026d712e45edf50`

# Notes — Info associate alla ricerca di un ente

## Modifiche ai requisiti

### 2026-12-23 — Un nome con punteggiatura sulla prima o sull'ultima parola può non trovare i percorsi
- **Requisito:** [R1](overview.md#r1)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** la ricerca dei percorsi mette un asterisco sulla prima e sull'ultima parola, ed Elasticsearch
  confronta una parola con l'asterisco così com'è, mentre nell'indice la punteggiatura non c'è più.
  Succede con il nome completo di 3 enti gestori su 46: «O.d.V. Villaggio Normann», «Agenzia Regionale
  Fo.Re.S.T.A.S.» e «Forestas, Servizio di Lanusei». Chi cerca scrive «Villaggio Normann».
- **Scartato:** un campo in più nell'indice con le parole dei gestori che hanno punteggiatura, sul modello
  di `registry_code`. Provato: 46 enti su 46. Tolto perché è un pezzo in più da mantenere. Scartato anche
  correggere la ricerca nel package o nel plugin del sito ([R8](overview.md#r8)).
- **Testo nuovo:**
  > Cercando il nome di un ente escono tutti i percorsi di cui è gestore. Se la prima o l'ultima parola
  > cercata contiene punti, virgole o trattini i percorsi possono non uscire: «O.d.V. Villaggio Normann»
  > non ne trova, «Villaggio Normann» sì. Per i POI questo limite non c'è.

## Divergenze dal piano, task per task

### Task 1

- Nei gruppi `{…}` dei POI l'inglese viene prima dell'italiano, al contrario di quanto scritto nel test
  del piano: `entes.name` è `jsonb`, che ordina le chiavi. Il plugin separa le lingue per codice, quindi
  l'ordine non conta.
- Il ruolo del gestore è una costante, `Ente::MANAGER_ROLE`, accanto a `KEEPER_ROLE`: serve al service e
  agli observer.
- Un test in più: i gestori dei percorsi spariti da Drupal non arrivano ai POI.

### Task 3

- `EnteObserver` usa `deleted` e non `deleting`: fuori da una transazione `DB::afterCommit()` parte
  subito, quindi in `deleting` i job partirebbero prima della cancellazione. I collegamenti si leggono
  anche dopo, perché `enteables` non ha una foreign key. Se un giorno ne avesse una con cancellazione a
  cascata, il test «aggiorna percorsi e POI quando un ente si cancella» fallirebbe.
- `UniqueBuildAppPoisGeojsonJob` ha anche `WithoutOverlapping`, 25 tentativi e un timeout di 120 s: due
  scritture insieme potrebbero lasciare il file più vecchio, contro [R11](overview.md#r11).

### Task 4

- **Risultati sui dati locali**, misurati sull'API dei percorsi e con le funzioni del plugin del sito:

  | Ricerca | Percorsi prima → dopo | POI prima → dopo |
  |---|---|---|
  | Comune di Esterzili | 1 → 8 | 2 → 15 |
  | Agenzia Forestas | 66 → 211 | 27 → 391 |
  | OdV Villaggio Normann | 0 → 15 | 0 → 28 |
  | foreste | 6 → 173 | 34 → 402 |
  | agenzia | 30 → 169 | 27 → 391 |
  | sardegna | 227 → 287 | 128 → 460 |
  | comune | 46 → 141 | 62 → 163 |

- **I percorsi sulle parole generiche non coincidono con la tabella dei Rischi dell'overview**, per due
  motivi. L'API chiede anche la parola intera, mentre la prima misura usava solo la ricerca con gli
  asterischi («foreste» trovava anche «foresteria»). E l'indice di partenza era nato da un altro stato del
  database. Verificato che ogni percorso in più ha un gestore con quella parola nel nome.
- **`pois.geojson` si confronta con quello del package**, non con la copia salvata prima: la copia veniva
  dall'altro stato del database (949 POI contro 954, con id diversi). Sullo stesso database i due file
  sono identici byte per byte, tolto `searchable`; gli enti si aggiungono a 667 POI su 954.
- **Aggiornamento automatico provato con le code vere**: due gestori collegati, il secondo mentre il file
  si stava scrivendo, poi staccati. Il salvataggio dura 45 ms; percorsi e POI seguono in pochi secondi,
  12 quando una scrittura ne aspetta un'altra. Alla fine collegamenti e ricerca sono come prima.
- **Le rotte HTTP di Nova sono coperte da un test**, «aggiorna la ricerca quando da Nova si collega o si
  stacca un gestore», in `tests/Feature/Nova/EnteTrackRolesFieldsTest.php`.
- La riga nella tabella «Procedure» del `CLAUDE.md` si aggiunge alla chiusura, con quella della pagina di
  conoscenza.

## Bug trovati

Nessuno.

## Decisioni

- **`ReindexTracksJob` al posto di `ReindexEcTrackSearchableJob` del package**: quello è unico fino alla
  fine, e scarterebbe una modifica arrivata mentre gira ([R11](overview.md#r11)).
- **La scrittura di `pois.geojson` del package può girare insieme a quella di forestas**: non ha un lock, e
  il package non si modifica ([R8](overview.md#r8)). Si accetta: gli enti si leggono dentro `storePois()`,
  subito prima di salvare, quindi il file più vecchio resterebbe solo se il suo salvataggio durasse più di
  un'intera generazione.
- **Un import che porta solo enti non aggiorna la ricerca**: li salva senza eventi e non lancia la
  rigenerazione finale. Scartato: aggiungerla all'import, che è deprecato e non si modifica. Lo dice
  la procedura di [R9](overview.md#r9). La procedura e la regola dell'import non si toccano, per scelta del
  dev: l'import è già avvenuto.
- **Allowlist degli identificatori**: aggiunta la parola `ruolo` in `claude-marketplace`
  (`plugins/wm-skills/scripts/data/identifier-allowlist.txt`), perché è una colonna già in produzione. È
  una modifica in un altro repo, da committare lì.

## Follow-up

- **Rinominare un ente in Nova cambia solo il nome italiano.** Il campo `name` di `app/Nova/Ente.php` è un
  `Text` semplice su un campo tradotto, quindi l'inglese resta quello di prima. Dopo una rinomina i
  percorsi si trovano con tutti e due i nomi, e sulla pagina inglese i POI solo con il vecchio. Il campo
  era già così prima di questo ticket; oggi tutti i 93 enti hanno lo stesso nome nelle due lingue.
- **I percorsi si cercano con gli accenti giusti.** «comunita montana gennargentu mandrolisai» dà 0
  percorsi, con l'accento 10; per i POI vanno bene tutti e due i modi. Vale per ogni testo dell'indice, non
  solo per gli enti, e dipende dall'analyzer.
