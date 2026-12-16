#!/bin/bash
# Nome storico: il deploy e' uno solo per tutti gli ambienti, scripts/deploy.sh.
# Qui non vanno passi propri (oc:9142).
exec bash "$(dirname "$0")/deploy.sh" "$@"
