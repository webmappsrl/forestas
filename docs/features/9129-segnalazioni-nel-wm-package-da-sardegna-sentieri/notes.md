> Ticket: oc:9129
> Overview approvata il 2026-12-11 · impronta `db39d7295cd8377f43125f2d674237590b3790cd`

# Notes — Segnalazioni nel wm-package (da Sardegna Sentieri)

## Modifiche ai requisiti

## Divergenze dal piano, task per task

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
