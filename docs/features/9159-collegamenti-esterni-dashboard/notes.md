> Ticket: oc:9159
> Overview approvata il 2026-12-16 · impronta `c1b83e32ecffcbd8e4c9449fc4d7e479aac053c3`

# Notes — Collegamenti a legacy, web app e sito dalla dashboard

## Modifiche ai requisiti

### 2026-12-16 — la card non ha titolo, e non si chiama più «esterni»
- **Chiede:** dev, a implementazione finita
- **Cosa cambia rispetto a [R2](overview.md#r2):** l'overview approvata dava alla card il titolo
  «Collegamenti esterni». Il dev ha fatto notare che esterni non lo sono — legacy, web app e sito
  sono pezzi della stessa piattaforma — e ha scelto di non avere nessun titolo. La classe si chiama
  `PlatformLinksCard`, non `ExternalLinksCard`, e le chiavi di traduzione del titolo sono state
  tolte da `lang/it.json` e `lang/en.json`.
- **Cosa è costato:** il titolo vuoto non bastava, perché il componente del package ripiega su
  «API Links» quando non gli arriva niente. Nel package l'intestazione è diventata condizionale
  (`v-if`), con un test che tiene distinto il titolo vuoto dal titolo assente.

### 2026-12-16 — la card sta in testa alla dashboard
- **Chiede:** dev
- **Cosa cambia rispetto al piano:** era montata in coda, dopo le card del Catasto. Ora è la prima.
- **Perché:** è il punto da cui si raggiungono gli altri sistemi, e chi entra ci passa prima di
  mettersi a lavorare.

### 2026-12-16 — via le incongruenze catastali dalla dashboard
- **Chiede:** dev, durante l'implementazione («togli la card incongruenze catastali non serve più»)
- **Cosa cambia:** `TrailRegistryInconsistenciesCard` non è più montata in `Main::cards()`. È
  fuori dall'ambito dichiarato in [overview.md](overview.md), che parlava solo di aggiungere i
  collegamenti: è una modifica chiesta a parte e portata in questa stessa PR.
- **Cosa resta:** la card vive nel package e gli altri shard continuano a usarla; qui è solo
  smontata, e un test lo verifica.

## Divergenze dal piano, task per task

### Task 4 — il puntatore del submodule
Non eseguito, e non è una divergenza dal piano ma il suo ordine: il bump si fa quando il branch del
package è stato mergiato. Finché non succede, in locale il package sta sul suo branch di feature.

## Bug trovati

### 2026-12-16 — la card vuota compariva lo stesso
Il riepilogo del diff ha visto che [R3](overview.md#r3) non era soddisfatto per intero: senza
nemmeno un indirizzo configurato la card veniva montata comunque, e Nova disegnava il riquadro con
il solo titolo e niente dentro. I test guardavano l'elenco dei collegamenti, non la sparizione
della card. Corretto con `canSee()` nel costruttore e due test nuovi — uno che non autorizza la
card senza collegamenti, uno che la autorizza appena ne compare uno.

PHPStan sullo shard: 0 errori su 384 file.

## Decisioni

### 2026-12-16 — i collegamenti vanno nella dashboard, non nel menu
- **Decide:** dev
- **Perché:** il menu è già lungo, e una sezione in più lo appesantirebbe.
- **Scartato:** le voci `MenuItem::externalLink` nel `NovaServiceProvider`, che il ticket dava
  come prima strada.

### 2026-12-16 — l'autenticazione del legacy resta il basic auth
- **Decide:** dev
- **Perché:** il legacy è un sito di sola consultazione con contenuti fino a ieri pubblici; il basic
  auth serve a tenerlo fuori dai motori di ricerca, non a proteggere dati riservati.
- **Scartato:** far passare le credenziali dal catasto. Nessuna forma regge: il referer non
  distingue le due aperture ed è falsificabile (e la card usa `rel="noopener noreferrer"`, che lo
  toglie del tutto); le credenziali nell'indirizzo finirebbero nella cronologia e sotto gli occhi
  di chiunque apra il catasto. L'unica strada solida — link firmato dal catasto e validato dal
  proxy del legacy, in stile forward auth — è configurazione di un'altra macchina e vorrebbe un
  ticket suo.

### 2026-12-16 — tre chiavi nuove, e il sito riusa il valore del QR code tramite il `.env`
- **Decide:** dev
- **Perché:** una variabile sola da valorizzare nel caso normale, e la possibilità di separarle
  quando il QR dovesse puntare altrove.
- **Scartato:** riusare `forestas.website_url` direttamente nel codice (una chiave con due padroni,
  e il vincolo di formato del QR code addosso al collegamento), e il ripiego scritto in PHP
  (`env('FORESTAS_LINKS_WEBSITE', env('FORESTAS_WEBSITE_URL'))`), che nascondeva il legame dentro
  la configurazione invece di mostrarlo nel `.env`. Il legame si scrive dove si legge:
  `FORESTAS_LINKS_WEBSITE="\${FORESTAS_WEBSITE_URL}"`, interpolazione già usata nel repo
  (`.env-example` con `\${APP_NAME}`).

## Follow-up

- **Collegamenti al legacy scritti nel codice, e ora rotti.** `app/Nova/Ente.php`:72-73 e
  `app/Nova/EcPoi.php`:46 portano a `https://www.sardegnasentieri.it/node/…` e `/ss/poi/…`, cioè al
  Drupal che su quel dominio non c'è più: oggi quel dominio serve WordPress. Trovato lavorando a
  questo ticket, fuori dal suo ambito: vuole un ticket suo.
