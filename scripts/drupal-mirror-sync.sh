#!/usr/bin/env bash
# Aggiorna la copia di sola lettura del Drupal di Sardegna Sentieri (oc:9122): prima i file, poi il database.
#
# Uso: scripts/drupal-mirror-sync.sh [percorso-dump.sql.gz]
# Lanciato dal cron alle 03:00 UTC, si può lanciare anche a mano. Procedura:
# docs/howto/copia-drupal-sardegna-sentieri-uat.md nel repo forestas.
#
# File: rsync da Acquia (accesso SSH prod.sardegnasentieri dello shard, solo letture) di file pubblici e
# privati. Copia solo file nuovi o cambiati e non cancella mai nulla nella copia. I file che Drupal
# rigenera (styles, css, js, php, languages) restano fuori. Se Acquia non risponde, lo segnala e prosegue.
#
# Database: senza argomento usa il prod-*.sql.gz più recente scaricato dallo shard forestas.
# Scrive SOLO nel MySQL della copia (mysql-drupal-sardegnasentieri): la copia del DB dello shard
# (mysql-sardegnasentieri-dump) si legge soltanto, come file di dump.
# Durante il caricamento del database il sito risponde con un errore.
set -euo pipefail

# Percorso fisso: lo script vive anche nel repo forestas (scripts/), e lanciato da lì non deve mai
# usare la cartella, il .env o i file dello shard.
COPY_DIR=/var/www/html/drupal-sardegnasentieri
ACQUIA_HOST=prod.sardegnasentieri
ACQUIA_FILES=/mnt/files/sardegnasentieri.prod/sites/default/files
ACQUIA_PRIVATE=/mnt/files/sardegnasentieri.prod/files-private
SHARD_DUMP_DIR=/var/www/html/forestas/storage/drupal-dump
MIN_FREE_GB=30
MYSQL_CONTAINER=mysql-drupal-sardegnasentieri
DRUPAL_CONTAINER=drupal-sardegnasentieri

set -a; source "$COPY_DIR/.env"; set +a
echo "=== $(date -u '+%Y-%m-%d %H:%M:%S') UTC — inizio"

# 0. Un solo aggiornamento per volta.
exec 9>"$COPY_DIR/load-database.lock"
flock -n 9 || { echo "Un altro aggiornamento è in corso"; exit 1; }

# 1. File da Acquia. Un errore qui non ferma la ricarica del database.
sync_files() {
    local rc=0
    rsync -rt --size-only --stats -e "ssh -o BatchMode=yes -o ConnectTimeout=20" \
        --exclude=/styles/ --exclude=/php/ --exclude=/css/ --exclude=/js/ --exclude='/config_*' \
        --exclude=/languages/ --exclude=/private/ --exclude=.htaccess \
        "$ACQUIA_HOST:$ACQUIA_FILES/" "$COPY_DIR/files/" | grep -E 'Number of regular files transferred' || rc=1
    rsync -rt --size-only --stats -e "ssh -o BatchMode=yes -o ConnectTimeout=20" --exclude=.htaccess \
        "$ACQUIA_HOST:$ACQUIA_PRIVATE/" "$COPY_DIR/private/" | grep -E 'Number of regular files transferred' || rc=1
    rsync -rt --size-only --stats -e "ssh -o BatchMode=yes -o ConnectTimeout=20" --exclude=.htaccess \
        "$ACQUIA_HOST:$ACQUIA_FILES/private/" "$COPY_DIR/private/" | grep -E 'Number of regular files transferred' || rc=1
    chown -R www-data:www-data "$COPY_DIR/files" "$COPY_DIR/private"
    return "$rc"
}
echo "File da Acquia: inizio $(date -u +%H:%M:%S) UTC"
if sync_files; then echo "File da Acquia: fine $(date -u +%H:%M:%S) UTC"
else echo "ATTENZIONE: sincronizzazione dei file da Acquia non riuscita (Acquia spento o irraggiungibile?): proseguo con il database"; fi

# 2. Dump da caricare.
SOURCE_DUMP="${1:-$(ls -1t "$SHARD_DUMP_DIR"/prod-*.sql.gz 2>/dev/null | head -1)}"
[ -n "$SOURCE_DUMP" ] && [ -f "$SOURCE_DUMP" ] || { echo "Nessun dump trovato"; exit 1; }
echo "Dump: $SOURCE_DUMP"

# 3. Spazio libero.
FREE_GB=$(df -BG --output=avail / | tail -1 | tr -dc '0-9')
[ "$FREE_GB" -ge "$MIN_FREE_GB" ] || { echo "Spazio libero ${FREE_GB}G, servono ${MIN_FREE_GB}G"; exit 1; }

# Il dump si legge direttamente dalla cartella dello shard, in sola lettura: nessuna copia.

mysql_root() { docker exec -i -e MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$MYSQL_CONTAINER" mysql -uroot "$@"; }

# 4. Database ricreato da zero e utente della copia.
mysql_root -e "DROP DATABASE IF EXISTS \`$DB_NAME\`;
  CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
  CREATE USER IF NOT EXISTS '$DB_USER'@'%' IDENTIFIED BY '$DB_PASSWORD';
  ALTER USER '$DB_USER'@'%' IDENTIFIED BY '$DB_PASSWORD';
  GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'%';"

# 5. Caricamento.
echo "Caricamento iniziato: $(date -u +%H:%M:%S) UTC"
zcat "$SOURCE_DUMP" | mysql_root "$DB_NAME"
echo "Caricamento finito: $(date -u +%H:%M:%S) UTC"

# 6. Cache di Drupal ricostruite (vendor/bin/drush nello zip non è eseguibile).
docker exec "$DRUPAL_CONTAINER" sh -c 'cd /opt/drupal && php vendor/drush/drush/drush cr'
echo "=== $(date -u '+%Y-%m-%d %H:%M:%S') UTC — fine"
