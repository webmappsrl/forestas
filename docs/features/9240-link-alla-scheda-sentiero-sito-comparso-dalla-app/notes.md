> Ticket: oc:9240
> Overview approvata il 2026-12-29 · impronta `51e65afcfb55a50358eb332099d5c3a786ef65cb`

# Notes — Link alla scheda-sentiero (sito) comparso dalla app

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

### Task 1: l'indirizzo della pagina in un punto solo

Aggiornato anche il commento di `.env-deploy`, che ripete quello di `.env-example`, e corretto quello di
`config/forestas.php`: diceva «senza schema», ma senza `https://` l'indirizzo viene scartato.

### Task 2: «Scheda completa» nel JSON della traccia

Il test sull'ordine dei link usa «A», «B» e non «B», «A»: `properties` è `jsonb`, e Postgres riordina le chiavi
al salvataggio. L'ordine «di prima» è quindi quello del DB, che la voce non cambia.

Dopo la review, i testi vuoti di una lista senza etichette si scartano: sarebbero usciti come un link vuoto.

### Task 3: procedura di rilascio e documentazione

I controlli di `composer check` sono stati lanciati uno per uno con `scripts/check.sh` (stile, PHPStan,
migration) e i test in gruppi su database di prova dedicati, per farli girare insieme.

## Bug trovati

- **`artisan test --parallel` fallisce in locale** con `type "geography" does not exist`: i database
  `forestas_testing_test_N` non hanno PostGIS. Preesistente, non corretto. La suite è stata lanciata in cinque
  gruppi su database di prova dedicati: 1399 test passati, 9 saltati.

## Decisioni

- **2026-12-29 — La voce si calcola in uscita, non si salva in `related_url`** (dev). Scartato: salvarla nel DB con un
  comando e un aggancio alla creazione, l'idea nata allo scrum del 28/12; andrebbe riscritta su ogni traccia a
  ogni cambio di dominio, e un redattore potrebbe cancellarla.
- **2026-12-29 — La voce sta in entrambi i file della traccia** (dev). Scartato: metterla solo nel file senza versione,
  per non mostrarla sul sito senza toccare `wp-forestas`; la webapp passa a `v1` a breve e la perderebbe.
  Scartata anche una chiave separata letta da `wm-core`, perché tocca un componente condiviso.
- **2026-12-29 — Il filtro sul sito lo fa Rubens dopo, prima della produzione** (dev). Nessun ticket dedicato, per scelta
  del dev.
- **2026-12-29 — Nessun tag aggiunto al ticket** (dev).
- **2026-12-29 — Testo «Scheda completa», come su Geohub** (dev). Scartato: «Consulta la scheda sul sito», chiesto dal
  cliente nel ticket.

## Follow-up

- Filtro sul sito, in `wp-forestas`: previsto prima della produzione. Come farlo lo decide chi se ne occupa: il modo
  indicato nei rischi dell'overview non è vincolante.
