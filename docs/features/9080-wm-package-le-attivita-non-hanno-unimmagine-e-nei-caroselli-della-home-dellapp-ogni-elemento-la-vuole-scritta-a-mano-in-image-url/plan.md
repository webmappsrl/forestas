> Ticket: oc:9080
> Stato: seguito, con una divergenza sul Task 1 annotata in notes.md

# Immagini delle tassonomie da Drupal — piano di implementazione

**Goal:** i termini di `itinerary-type` e `route-type` hanno l'immagine presa da Drupal, caricata
da un comando idempotente che l'import chiama a ogni giro.

## Vincoli

- La copia Drupal **non c'è per forza**: prima di interrogarla si verifica, e la sua assenza non fa
  fallire l'import (`.claude/rules/import-sardegna-sentieri.md`).
- L'URL del file si costruisce **solo** con `DrupalValues::fileUrl()`: è la chiave con cui il sync
  riconosce un'immagine già scaricata, e un carattere codificato diversamente le fa riscaricare
  tutte (oc:8900).
- Le righe della copia sono **doppie per lingua**: ogni query sui termini va distinta.
- Nessun commit durante l'esecuzione.

### Task 1: Leggere da Drupal i termini con immagine ([R1](overview.md#r1), [R2](overview.md#r2))

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-1-leggere-da-drupal-i-termini-con-immagine)

- [x] **Step 1** — un metodo in `SardegnaSentieriDatabaseSource` (o un reader accanto) che, dati i
  vocabolari, restituisce per ogni `tid` l'`uri` del file: join fra `taxonomy_term_field_data`,
  `taxonomy_term__field_immagine_principale_media`, `media__field_media_image` e `file_managed`,
  con `DISTINCT` per via delle righe per lingua.
- [x] **Step 2** — i vocabolari stanno in una costante o in `config/forestas.php`, non sparsi nel
  codice: aggiungerne uno deve essere una riga.
- [x] **Step 3** — test sulla query con la copia Drupal, saltato se il container non risponde.

### Task 2: Il comando che carica le immagini ([R1](overview.md#r1), [R3](overview.md#r3))

- [x] **Step 1** — `sardegnasentieri:import-taxonomy-images`, con `--dry-run` come gli altri
  comandi della famiglia.
- [x] **Step 2** — per ogni termine: dal `tid` al nostro `TaxonomyTerm` con la mappa
  `properties->source->drupal_tid`, poi `DrupalValues::fileUrl($uri)` e il caricamento nella
  collection `default`.
- [x] **Step 3** — riusare `SardegnaSentieriMediaSyncService` se la sua interfaccia lo consente;
  altrimenti replicare solo il riconoscimento per URL, che è la parte che rende idempotente.
- [x] **Step 4** — un termine senza immagine su Drupal resta com'è; un'immagine tolta su Drupal
  **non** si cancella di qua (decisione da annotare, non è un requisito).
- [x] **Step 5** — test: carica dove manca, non riscarica dove c'è, non tocca i termini fuori dai
  vocabolari previsti.

### Task 3: La chiamata dall'import ([R4](overview.md#r4))

- [x] **Step 1** — `ImportSardegnaSentieriCommand` lo chiama dopo `configure-taxonomy-terms`.
- [x] **Step 2** — se la copia Drupal non risponde, avviso e uscita senza errore: l'import prosegue.
- [x] **Step 3** — test che l'import non fallisce con la copia assente.

### Task 4: Controlli finali

- [x] **Step 1** — nessuna migrazione.
- [x] **Step 2** — Pint sui file toccati.
- [x] **Step 3** — PHPStan: su forestas è un gate vero in CI.
- [x] **Step 4** — prova sui dati veri: lanciare il comando in locale e guardare i termini in Nova.
