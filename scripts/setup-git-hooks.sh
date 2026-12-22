#!/bin/bash
# Attiva gli hook versionati in .githooks. Lo lancia composer (post-autoload-dump), cosi' valgono
# per tutti senza configurare nulla. Non fa mai fallire composer. Li attiva anche
# sui server e nella CI, dove non hanno effetto: da li' nessuno fa push (oc:9171).
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 0

CURRENT=$(git config --get core.hooksPath 2>/dev/null)
if [ "$CURRENT" = .githooks ]; then exit 0; fi
if ! GIT_DIRECTORY=$(git rev-parse --git-common-dir 2>/dev/null); then exit 0; fi

case "$CURRENT" in
    "" | *.git/hooks) ;;
    *)
        echo "Gli hook di git puntano gia' a $CURRENT: non li cambio. Per usare quelli del repo:" \
            "git config core.hooksPath .githooks" >&2
        exit 0
        ;;
esac

PERSONAL=$(find "$GIT_DIRECTORY/hooks" -type f ! -name '*.sample' 2>/dev/null)
if [ -n "$PERSONAL" ]; then
    echo "Hai hook tuoi, che smetterebbero di funzionare: $PERSONAL. Non cambio nulla. Per usare" \
        "quelli del repo: git config core.hooksPath .githooks" >&2
    exit 0
fi

git config core.hooksPath .githooks 2>/dev/null || true
