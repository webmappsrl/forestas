#!/bin/bash
# Il deploy di uno shard, eseguito sull'host del server. Lo lancia via SSH il workflow
# deploy.yml, che lo legge dal commit in rilascio (script_path): non e' la copia presente sul
# server, che in quel momento e' ancora quella vecchia (oc:9171).
#
# Variabili:
#   APP_NAME       forestasdev, forestasuat, forestas: da qui i nomi dei container
#   BRANCH         il branch dell'ambiente, da cui si scarica il commit
#   DEPLOY_SHA     il commit testato: si porta questo, non la
#                  punta del branch, che nel frattempo puo' essere avanzata
#   DEPLOY_BACKUP  true: manutenzione e backup del database prima di toccare il codice
#   DEPLOY_DIR     la cartella dello shard
set -euo pipefail

DEPLOY_BACKUP="${DEPLOY_BACKUP:-false}"
cd "${DEPLOY_DIR:-/var/www/html/forestas}"

git fetch origin "$BRANCH"
PREVIOUS_SHA=$(git rev-parse HEAD)
if ! git merge-base --is-ancestor "$DEPLOY_SHA" "origin/$BRANCH"; then
    echo "Il commit $DEPLOY_SHA non e' nel branch $BRANCH, quello di questo ambiente. Non tocco nulla." >&2
    exit 1
fi
if ! git merge-base --is-ancestor "$PREVIOUS_SHA" "$DEPLOY_SHA"; then
    echo "Il server e' su $PREVIOUS_SHA, che non e' contenuto in $DEPLOY_SHA: e' piu' avanti o" \
        "ha commit suoi. Non tocco nulla." >&2
    exit 1
fi

# I file compose sono quelli con cui gira lo shard (label del container), come in
# wordpress-up.sh: se non si leggono il deploy si ferma, senza ripiegare su compose.yml.
SHARD="php-$APP_NAME"
# shellcheck source=compose-args.sh
source scripts/compose-args.sh
echo "File compose dello shard: ${FILES}"

# Un sito gia' in manutenzione vuol dire che un deploy precedente puo' essersi fermato a meta'
# delle migration (scripts/deploy.sh lo lascia li' apposta): non va rimesso online da qui.
DOWN_FILE=storage/framework/down
WAS_DOWN=false
if [ -e "$DOWN_FILE" ]; then WAS_DOWN=true; fi

# Fino a scripts/deploy.sh nessuna migration e' partita: se qualcosa fallisce, o la
# connessione cade, tornare al commit precedente e' sicuro. EXIT copre ogni uscita.
restore_previous_version() {
    local status=$?
    trap - EXIT
    # Se la connessione e' caduta nessuno legge piu' l'output, e la prima scrittura fermerebbe
    # anche il ripristino, lasciando il sito in manutenzione: da qui si va fino in fondo.
    trap '' INT TERM HUP PIPE
    set +e
    [ "$status" -ne 0 ] || status=1
    if [ "$WAS_DOWN" = true ]; then
        echo "Deploy fallito. Il sito era gia' in manutenzione e ci resta: controlla le migration" \
            "del deploy precedente, poi rilancia." >&2
        exit "$status"
    fi
    echo "Deploy fallito prima delle migration: torno a $PREVIOUS_SHA" >&2
    git reset --keep "$PREVIOUS_SHA"
    git submodule update --init wm-package
    if [ -e "$DOWN_FILE" ]; then
        docker exec "$SHARD" php artisan up || rm -f "$DOWN_FILE"
    fi
    exit "$status"
}
trap restore_previous_version EXIT
trap 'exit 1' INT TERM HUP PIPE

# compose.yml monta questa cartella nel container: il codice nuovo e' servito appena cambia.
# Per questo manutenzione e backup vengono prima.
if [ "$DEPLOY_BACKUP" = true ]; then
    docker exec "$SHARD" php artisan down
    docker exec "$SHARD" php artisan wm:backup-run --only-db --disable-notifications
fi

git merge --ff-only "$DEPLOY_SHA"
git submodule update --init wm-package
git log --oneline -1

# L'immagine si ricostruisce sempre: il package (TeX Live, font) o il Dockerfile possono
# cambiare le dipendenze di sistema. Con la cache di Docker, se nulla e' cambiato, la build e'
# quasi istantanea (oc:8982).
docker compose "${ARGS[@]}" build php horizon
# Prima php: deploy.sh gira nel suo container, con vendor e migration. Horizon si ricrea dopo,
# cosi' non riparte con vendor vecchio e database non migrato. Il `horizon:terminate` di
# deploy.sh agisce sul vecchio Horizon e non confligge.
docker compose "${ARGS[@]}" up -d php

# Da qui la manutenzione la governano i trap di deploy.sh.
trap - EXIT INT TERM HUP PIPE
docker exec "$SHARD" bash scripts/deploy.sh
docker compose "${ARGS[@]}" up -d horizon

# Si confronta con l'ultimo WordPress aggiornato con successo, non con il commit di prima del
# deploy: dopo un deploy fallito a meta' i due coinciderebbero e WordPress resterebbe vecchio.
# Il segnaposto sta in .git. La prima volta non c'e', e vale il checkout del submodule.
WP_MARKER="$(git rev-parse --git-dir)/deployed-wp-forestas"
WP_TARGET=$(git rev-parse HEAD:wp-forestas)
if [ ! -e "$WP_MARKER" ]; then git -C wp-forestas rev-parse HEAD > "$WP_MARKER"; fi
if [ "$(cat "$WP_MARKER")" != "$WP_TARGET" ]; then
    echo "Puntatore di wp-forestas cambiato: aggiorno WordPress"
    git submodule update --init wp-forestas
    bash scripts/wordpress-up.sh
    echo "$WP_TARGET" > "$WP_MARKER"
fi
