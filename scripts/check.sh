#!/bin/bash
# I controlli del codice, dal piu' veloce al piu' lento: al primo che fallisce ci si ferma. E' la
# stessa sequenza in locale e nelle Actions (run-tests.yml), cosi' un errore si trova prima del
# push e non dopo (oc:9171).
#
#   docker exec php-forestas bash scripts/check.sh                      tutta la sequenza
#   docker exec php-forestas bash scripts/check.sh phpstan              un controllo solo
#   docker exec php-forestas bash scripts/check.sh tests --filter=Foo   con i suoi argomenti
#
# Lo stile si corregge con `composer format`: qui si controlla soltanto.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

# Migration e test scrivono sul database: deve essere quello di prova. Si chiede a Laravel, perche'
# una configurazione in cache o una variabile del container vincerebbero su .env.testing.
require_testing_database() {
    if [ ! -f .env.testing ]; then
        echo "Manca .env.testing: si crea da .env.testing-example (docs/howto/setup-progetto.md)." >&2
        exit 1
    fi
    local database
    database=$(php artisan config:show database.connections.pgsql.database --env=testing)
    if ! grep -qE '(^|[^[:alnum:]_])forestas_testing[[:space:]]*$' <<< "$database"; then
        echo "Il database non e' forestas_testing: mi fermo. Laravel risponde: $database" >&2
        exit 1
    fi
}

run_check() {
    local check="$1"
    shift
    echo "==> $check"
    case "$check" in
        style) vendor/bin/pint --test "$@" ;;
        phpstan) vendor/bin/phpstan analyse --no-progress --memory-limit=2G "$@" ;;
        migrations)
            require_testing_database
            php artisan migrate --env=testing --force
            php artisan wm-package:publish-missing-migrations --env=testing --with=trail_registry --dry-run "$@"
            ;;
        tests)
            require_testing_database
            php artisan test "$@"
            ;;
        *)
            echo "Controllo sconosciuto: $check. Quelli validi: style, phpstan, migrations, tests." >&2
            exit 2
            ;;
    esac
}

if [ $# -gt 0 ]; then
    run_check "$@"
    exit
fi

for check in style phpstan migrations tests; do
    run_check "$check"
done
echo "Tutti i controlli sono passati"
