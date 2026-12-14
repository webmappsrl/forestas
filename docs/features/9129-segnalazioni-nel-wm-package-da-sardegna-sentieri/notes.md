> Ticket: oc:9129
> Overview approvata il 2026-12-11 · impronta `db39d7295cd8377f43125f2d674237590b3790cd`

# Notes — Segnalazioni nel wm-package (da Sardegna Sentieri)

## Modifiche ai requisiti

- **[R3](overview.md#r3) — `reports` si svuota con un `TRUNCATE` esplicito** (conseguenza della
  relazione polimorfica chiesta dal dev il 2026-12-14). Effetto: senza la chiave esterna verso
  `ec_tracks` il `CASCADE` non svuota più `reports`, quindi il reset la tronca a parte, dopo aver
  cancellato gli allegati. Il risultato per chi usa il collaudo non cambia. Testo nuovo per intero:

  > Sul collaudo il reset notturno azzera le segnalazioni, come gli avvisi: la tabella `reports` si
  > svuota con un `TRUNCATE` esplicito, e prima si cancellano gli allegati delle segnalazioni, così
  > nessuna segnalazione nuova eredita i file di una vecchia con lo stesso id.

## Divergenze dal piano, task per task

- **Task 1 — migrazioni pubblicate.** Oltre ai due stub delle segnalazioni, il bump porta lo stub
  delle tiles di oc:9085 (`source_type`), già in `develop` del package e non ancora pubblicato su
  forestas: senza, il controllo `publish-missing-migrations` della CI fallirebbe. È solo additivo.
- **Task 3 — reset notturno.** Gli allegati si cancellano con il `Media` del package (il percorso dei
  file dipende dall'App del media), scorrendo per id; poi `TRUNCATE TABLE reports RESTART IDENTITY`,
  vedi [R3](overview.md#r3).

## Bug trovati

## Decisioni

### 2026-12-11 — `develop` aggiornato prima di cominciare
Repo e `wm-package` portati su `develop` con `git pull --ff-only` su richiesta del dev (repo:
`78c88ca`, package: `2b81228d`).

### 2026-12-11 — Token delle segnalazioni uguale a `WP_API_TOKEN`
`WM_REPORTS_CLIENT_TOKEN="${WP_API_TOKEN}"`: un solo segreto per il sito WordPress.
- **Scartato:** valore distinto (due segreti da ruotare per lo stesso client).

### 2026-12-11 — Sul collaudo il reset notturno azzera le segnalazioni
Come gli avvisi; prima si cancellano gli allegati per non farli ereditare.
- **Scartato:** niente chiave esterna e `ec_track_id` azzerato a ogni reset (segnalazioni
  sopravvissute ma con il sentiero perso, e un id vecchio nel contenuto).

## Follow-up

- Condizioni del passaggio da Drupal, per chi coordina lo spegnimento di Acquia: segnalazioni vere
  solo su un server con `SARDEGNASENTIERI_DAILY_RESET` spento; Acquia spento dopo l'ultimo import
  delle segnalazioni storiche.
- Configurare a mano l'App di Sardegna Sentieri (segnalazioni accese, schema del webform) dopo
  `main`.
