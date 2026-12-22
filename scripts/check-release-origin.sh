#!/bin/bash
# Il commit in rilascio e' gia' passato da UAT? Lo chiede deploy-prod.yml prima
# del deploy: GitHub non sa imporre che main avanzi solo da uat (oc:9171).
# Uso: check-release-origin.sh <sha> <ref> <hotfix>, con hotfix `true` per saltare il controllo.
set -euo pipefail

SHA="$1"
REF="$2"
HOTFIX="${3:-false}"

if [ "$HOTFIX" = true ]; then
    echo "Hotfix dichiarato: $SHA va in produzione senza passare da $REF"
    exit 0
fi

if ! git merge-base --is-ancestor "$SHA" "$REF"; then
    echo "$SHA non e' in $REF: in produzione va solo cio' che e' stato provato su UAT. Se e' un" \
        "hotfix, lancia il workflow a mano su main con «hotfix» acceso (docs/howto/deploy-automatico.md)." >&2
    exit 1
fi

echo "$SHA e' in $REF"
