> Ticket: oc:9063
> Stato: chiusa il 2026-11-30 · approvata il 2026-11-30

# Le cinque fotografie nella pagina delle API del canale SUS

La parte di oc:9063 che vive nello shard. Il lavoro vero — la divisione della collection delle
fotografie in `photo_1` … `photo_5` — sta nel package:
[wm-package/docs/features/9063-le-cinque-fotografie-diventano-cinque-allegati-distinti/overview.md](../../../wm-package/docs/features/9063-le-cinque-fotografie-diventano-cinque-allegati-distinti/overview.md).

## Cosa cambia

La pagina delle API del canale SUS smette di descrivere una collection `photos` che accetta da una
a cinque immagini, e descrive cinque collection a file singolo, `photo_1` … `photo_5`, di cui solo
la prima è obbligatoria. Dice anche, dove prima diceva il contrario, che **una fotografia si sostituisce
rimandandola sulla sua collection**, come ogni altro allegato.

Il modulo di prova della pagina — il pulsante «Carica gli allegati obbligatori» — carica la
fotografia su `photo_1`.

## Perché

La pagina Scramble è il modo in cui comunichiamo a Engineering che cosa cambia nel canale: è lì che
leggono prima di scrivere una chiamata. Il nome della collection delle fotografie è l'unico che
cambia in questa revisione, e una chiamata con il vecchio `photos` riceve un `422` con il messaggio
generico di validazione, che non dice perché — abbiamo scelto di non aggiungere un messaggio
dedicato al nome vecchio, quindi tutto il peso della segnalazione sta sulla pagina.

Alessio Piccioli, call del 23/11/2026: «il passo successivo è lo sviluppo della nuova versione API
con relativa documentazione, completa e dal lato nostro definitiva, in modo tale che voi ne
possiate prendere visione e implementare di conseguenza lato SUS».

## Punto di partenza

Letto sul codice il 30/11/2026.

**La tabella degli allegati** sta in `config/scramble.php:362-370` e ha una riga per campo del
Format: `| 70 — Documentazione fotografica | `photos` | immagini, da 1 a 5 | si', almeno una |`.
Subito sotto, la prosa dice che «un documento caricato di nuovo nella stessa `collection`
sostituisce il precedente; le fotografie invece si sommano, fino a cinque».

**Gli allegati obbligatori sono descritti come quattro** in due punti della stessa prosa, righe
337-338 e 677-678: «carica un file di prova per ciascuno dei quattro allegati che servono a
trasmettere: relazione, tabella dati, una fotografia, piano di manutenzione». Restano quattro anche
dopo, perché le quattro fotografie in più sono facoltative, ma la frase va riletta.

**L'esempio `curl`** della riga 661 usa `-F collection=photos -F file=@foto-1.jpg`.

**Il modulo di prova** sta in `resources/views/vendor/scramble/docs.blade.php:290-295`: l'elenco
`REQUIRED_ATTACHMENTS` nomina `['photos', jpeg, 'foto-di-prova.jpg']`.

## Requisiti

- <a id="r1"></a>**R1** — La pagina delle API elenca le cinque collection delle fotografie, dice
  quale è obbligatoria, e dice che un allegato si sostituisce rimandandolo sulla sua collection:
  in tutti i punti in cui la pagina lo scrive, non solo nella tabella.
  - Verifica: [config/scramble.php](../../../config/scramble.php) › `Documentazione fotografica`
  - Verifica: a mano — Claude, 2026-11-30: scaricata la specifica pubblicata da `/docs/api/sus.json` (HTTP 200); `photo_1` … `photo_5` compaiono, `photos` solo nelle due righe che ne annunciano la rimozione

- <a id="r2"></a>**R2** — Il modulo di prova della pagina carica una domanda completa con le
  collection nuove, così chi lo usa verifica il canale vero e non una forma superata.
  - Verifica: [docs.blade.php](../../../resources/views/vendor/scramble/docs.blade.php) › `REQUIRED_ATTACHMENTS`

- <a id="r3"></a>**R3** — La pagina non nomina il ticket né i numeri interni: il motivo del
  cambiamento si legge per esteso.
  - Verifica: a mano — Claude, 2026-11-30: `grep 'oc:' config/scramble.php` dà due sole occorrenze, in commenti PHP che Scramble non pubblica

## Rischi

Nessuno. Quello che l'overview approvata elencava — «il vecchio nome resta nei loro appunti» — era
una preoccupazione sul modo di scrivere la pagina, non un rischio del lavoro: il cambiamento non è
una riga in mezzo a una tabella, è un paragrafo a sé che dice che `photos` non esiste più e cosa
risponde il canale a chi lo usa ancora.

## Out of scope

**Una comunicazione a parte a Engineering**: sul canale SUS non si comunica fuori dalla pagina, che
è il documento condiviso.

**Il messaggio d'errore dedicato al vecchio `photos`**: scartato, vedi `R4` dell'overview del
package.

## Moduli toccati

Quelli toccati davvero, da `git diff --name-only` sul branch del ticket:

- `config/scramble.php` — la riga del campo 70 nella tabella, la regola sulla sostituzione valida
  ora per tutti gli allegati, il paragrafo sulla `collection` `photos` che non esiste più,
  l'esempio `curl` e le due descrizioni dei passi guidati
- `resources/views/vendor/scramble/docs.blade.php` — `REQUIRED_ATTACHMENTS` del modulo di prova
- il puntatore del submodule `wm-package`, nel suo commit a sé

Il lavoro sta sul branch `feature/oc-9063-le-cinque-fotografie-diventano-cinque-allegati-distinti`,
nato da `feature/sus-2026-seconda-revisione`, dove torna con la PR.
