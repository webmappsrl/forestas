---
paths:
  - "scripts/**"
  - ".github/workflows/**"
  - "config/**"
---

# Trappole: deploy e configurazione

- **Il deploy è uno solo per tutti gli ambienti, `scripts/deploy.sh`**: `deploy_dev.sh` e
  `deploy_prod.sh` sono rimandi con il nome storico, e non vanno riempiti di passi propri (oc:9142)
- **Non togliere i `trap` dopo `php artisan down` in `deploy.sh`**: con `set -e` un passo fallito
  chiuderebbe lo script prima di `php artisan up`, e il sito resterebbe in 503 finché qualcuno non
  se ne accorge (oc:9142)
- **Non estendere a `migrate` il `trap` che riporta su il sito**: le migrazioni del batch già
  applicate restano, e il sito servirebbe il codice nuovo su uno schema a metà mentre i worker di
  Horizon, fermi in manutenzione, ripartirebbero con il codice vecchio (oc:9142)
- **In `deploy-host.sh` manutenzione e backup vengono prima di `git merge`**: la cartella è montata
  nel container, e il codice nuovo è servito appena cambia. Spostarli dopo farebbe girare il codice
  nuovo sullo schema vecchio, e un backup fallito non lascerebbe più online la versione precedente
  (oc:9171)
- **Mai uno squash fra `main`, `uat` e `develop`**: i commit di arrivo non sarebbero più antenati
  di quelli di partenza, e il fast-forward successivo verrebbe rifiutato (oc:9171)
- **Usa `env()` solo nei file di `config/`**: il deploy non mette in cache la configurazione
  (`optimize:clear`), ma se un giorno si aggiungesse `php artisan optimize` fuori da lì
  restituirebbe null. Un `.env` modificato vale dalla richiesta successiva; i worker di Horizon
  lo rileggono solo quando ripartono, cioè al deploy (oc:9142)
- **Se il `.env` del server perde `WM_TRAIL_REGISTRY_ENABLED`**, route e Nova resource del Catasto
  spariscono mentre la tabella resta piena di dati, e il SUS riceve 404. **Se il Catasto smette di
  rispondere senza motivo apparente, la causa va cercata qui per prima.** Una verifica automatica
  al deploy è stata valutata e scartata: rischio accettato consapevolmente (oc:8492)
- **Non impostare `EC_TRACK_MODEL=Wm\WmPackage\Models\EcTrack` nel `.env`**: il package userebbe il
  suo modello al posto di `App\Models\EcTrack`, e il dettaglio su AWS perderebbe `properties.forestas`
  costruito da forestas, oltre a inclusività nell'indice e legami traccia-layer. La variabile va
  tolta (default del package `App\Models\EcTrack`, come gli altri shard); su dev e UAT era
  impostata (oc:8959)
- **La licenza Nova è scaduta**: dalla 5.8.0 in poi le release rispondono HTTP 402. Sia forestas
  sia wm-package vanno tenuti su `laravel/nova 5.7.6` — `composer.json` esclude esplicitamente
  `5.7.7`. Il rinnovo diventa obbligatorio prima di passare a Laravel 13 (oc:8469)
- **Il gate `publish-missing-migrations --dry-run` in CI** va invocato con `--with=trail_registry`
  finché il dominio è acceso, e va aggiornato se il dominio si spegne: il dettaglio è in
  [docs/knowledge/gate-pubblicazione-migrazioni.md](../../docs/knowledge/gate-pubblicazione-migrazioni.md) (oc:8492)
- **`elasticsearch-init` è un container curl one-shot** che imposta la password di `kibana_system`
  via API (Elasticsearch non supporta variabili d'ambiente per quell'utente) e si rimuove da solo.
  La sequenza di avvio è `elasticsearch` → `elasticsearch-init` → `kibana`; `scout-init` (solo
  `local.compose.yml`) esegue `scout:import` sui modelli del package quando Elasticsearch e il
  database sono pronti
- **Un mapping Elasticsearch di forestas non va in un file di config**:
  `WmPackageServiceProvider::packageRegistered()` sostituisce `elasticsearch.indices` con quella del
  package e il file verrebbe ignorato; la chiave si aggiunge in `AppServiceProvider::boot()`, come
  `entes` (oc:8965)
