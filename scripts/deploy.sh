#!/bin/bash
# Il deploy di ogni ambiente, dentro il container PHP dello shard. Lo
# lanciano i workflow di GitHub Actions (deploy-dev.yml, deploy-uat.yml, deploy-prod.yml) dopo che
# deploy-host.sh ha portato il codice sull'host; si puo' lanciare anche a mano: docker exec php-<APP_NAME> bash scripts/deploy.sh
# deploy_dev.sh e deploy_prod.sh sono rimandi a questo script con il nome storico.
set -e

echo "Deployment started ..."

# Solo wm-package, e prima della manutenzione. Lo script gira nel container
# PHP come www-data: il submodule wp-forestas lo aggiorna l'host, la sua
# cartella in .git/modules e' di root, e un `--recursive` qui fallisce sul suo
# config. Con il fallimento dopo `php artisan down` il sito restava in
# manutenzione. wp-forestas si aggiorna dall'host con scripts/wordpress-up.sh.
git submodule update --init wm-package

# Enter maintenance mode or return true
# if already is in maintenance mode
(php artisan down) || true

# Un passo fallito, o lo script interrotto, dopo la manutenzione: con set -e lo script
# uscirebbe prima di `php artisan up`, lasciando il sito in 503 (oc:9142). Se artisan non
# parte (vendor rotto), si toglie a mano il file del driver di manutenzione `file`.
# Il deploy resta fallito: dopo un ERR il codice di uscita e' quello del passo fallito, il
# workflow va in rosso e Slack lo segnala.
bring_site_up() {
  echo "Deploy fallito: riporto il sito fuori dalla manutenzione"
  php artisan up || rm -f storage/framework/down
}
trap bring_site_up ERR
trap 'bring_site_up; exit 1' INT TERM HUP

# Install composer dependencies
composer install  --no-interaction --prefer-dist --optimize-autoloader

# Prima di migrate, perche' giri con la configurazione del .env e non con una cache
# rimasta da un deploy precedente. optimize:clear comprende config:clear.
php artisan optimize:clear

# Una migrazione fallita invece lascia il sito in manutenzione (oc:9142). Ogni
# migrazione gira in una sua transazione, ma il batch no: le precedenti restano
# applicate. Rimesso su, il sito servirebbe il codice nuovo su uno schema a meta', e i
# worker di Horizon, fermi durante la manutenzione, ripartirebbero con il codice vecchio.
trap 'echo "Migrazione fallita: il sito resta in manutenzione e Horizon in pausa. Corretta la causa, rilancia il deploy."' ERR
trap 'echo "Deploy interrotto durante le migrazioni: il sito resta in manutenzione."; exit 1' INT TERM HUP

# Run database migrations. --force perche' UAT gira con APP_ENV=production,
# dove migrate senza --force si ferma a chiedere conferma.
php artisan migrate --force

trap bring_site_up ERR
trap 'bring_site_up; exit 1' INT TERM HUP

# I worker di Horizon girano nel loro container con il codice vecchio in memoria:
# terminati, il supervisore li riavvia con quello nuovo.
php artisan horizon:terminate

# Exit maintenance mode
php artisan up

echo "Deployment finished!"
echo "Se hai lanciato questo script a mano e il puntatore di wp-forestas e' cambiato, sull'host: git submodule update wp-forestas && scripts/wordpress-up.sh"
