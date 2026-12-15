# Copia di sola lettura del Drupal di Sardegna Sentieri su UAT e in produzione

> Ticket: oc:9122, oc:9153 (password di accesso). Da non confondere con la copia del **database** Drupal che legge l'import
> ([copia-database-drupal.md](copia-database-drupal.md)): questa è una copia **funzionante del sito**,
> per consultare e confrontare il vecchio Drupal con il nuovo WordPress.

Copia di `www.sardegnasentieri.it` (Drupal 10.1.6), con contenuti, grafica, immagini e file privati,
dietro una password (vedi [Password di accesso](#password-di-accesso)):

| Server | Indirizzo | Vhost Apache (in `/etc/apache2/sites-available/`) |
|---|---|---|
| UAT | https://drupal.forestas.uat.maphub.it | `zz-drupal.forestas.uat.maphub.it.conf` e `…-le-ssl.conf` |
| produzione | https://drupal.forestas.prod.maphub.it | `zz-drupal.forestas.prod.maphub.it.conf` e `…-le-ssl.conf` |
| produzione | https://legacy.forestas.maphub.it | `legacy.forestas.maphub.it.conf` e `…-le-ssl.conf` |

In produzione la copia c'è dal 14/12/2026, e lì le due righe del crontab di root
(`drupal-dump-sync.sh` e `drupal-mirror-sync.sh`) sono commentate dal 15/12/2026: Drupal è
dismesso e la copia non va più aggiornata (oc:9139). Quanto scritto sotto sulla sincronizzazione
vale quindi solo per UAT.

## Dove sta

Sui server UAT e produzione, con la stessa struttura, fuori dal repo: nel repo c'è soltanto lo script
di sincronizzazione (`scripts/drupal-mirror-sync.sh`), che il deploy non esegue.

| Cosa | Dove |
|---|---|
| Cartella della copia | `/var/www/html/drupal-sardegnasentieri/` |
| Codice Drupal (dallo zip di produzione `/root/sardegnasentieri.zip`) | `app/` |
| File pubblici e privati | `files/`, `private/` |
| Compose, immagine, configurazione | `compose.yml` (progetto `drupal-sardegnasentieri`), `Dockerfile`, `php-copy.ini`, `settings.local.php` |
| Password del MySQL della copia e password di accesso | `.env` (permessi `600`) |
| File delle credenziali di Apache (solo hash) | `/etc/apache2/htpasswd-drupal-sardegnasentieri` (`root:www-data`, `640`) |
| Container | `drupal-sardegnasentieri` (su `127.0.0.1:8091`), `mysql-drupal-sardegnasentieri` (volume `drupal-sardegnasentieri-mysql`) |
| Vhost Apache | vedi la tabella degli indirizzi sopra; in `sites-enabled/` ci sono symlink, i file si modificano in `sites-available/` |
| Script e log | `scripts/drupal-mirror-sync.sh`, `drupal-mirror-sync.log` |

Il progetto compose è separato da quello dello shard: un `docker compose` lanciato nella cartella di
`forestas` non lo vede, e un `docker compose down -v` nella cartella della copia non tocca lo shard.

I vhost hanno il prefisso `zz-` di proposito: Apache usa come vhost predefinito il primo in ordine
alfabetico, e senza prefisso le richieste fatte all'IP del server finirebbero al Drupal invece che
a `forestas.uat.maphub.it`.

## Password di accesso

Ogni pagina e ogni file della copia, su tutti e tre gli indirizzi, chiede utente e password con la
finestra del browser (basic auth di Apache); senza credenziali risponde `401`. Serve a tenere fuori
chi capita sul sito per caso: la copia è per il team e per il cliente (oc:9153).

- **Utente** `root`, **password** unica per tutti e tre gli indirizzi e per i due server. Il testo
  in chiaro sta nel `.env` della copia, variabile `LEGACY_BASIC_AUTH_PASSWORD`; il file htpasswd ne
  contiene solo l'hash. La password non va mai nel repo. Per leggerla, da root sul server:
  `grep '^LEGACY_BASIC_AUTH_PASSWORD=' /var/www/html/drupal-sardegnasentieri/.env`.
- **Dove è configurata:** nel `<Location />` dei soli vhost `-le-ssl.conf`, in un `<RequireAll>`
  con `Require valid-user`. I vhost della porta 80 restano senza password: fanno solo il redirect a
  HTTPS e servono `/.well-known/acme-challenge/`, e con una password lì il rinnovo dei certificati
  Let's Encrypt fallirebbe senza avvisi.
- **Per cambiarla:** scrivi il valore nuovo nel `.env` di **tutti e due** i server, poi su ciascuno
  `grep '^LEGACY_BASIC_AUTH_PASSWORD=' .env | cut -d= -f2- | htpasswd -ciB /etc/apache2/htpasswd-drupal-sardegnasentieri root`
  (da stdin: `-b` la lascerebbe nella cronologia dei comandi) e ricontrolla `root:www-data` e `640`.
  Non serve ricaricare Apache. I browser ricordano le credenziali fino alla chiusura: chi è già
  entrato resta dentro finché non chiude il browser.
- **Se `www-data` non legge il file** le pagine rispondono `500`, e `apache2ctl configtest` non se
  ne accorge: dopo ogni modifica prova un indirizzo con `curl -u root:<password>` (atteso `200`) e
  senza credenziali (atteso `401`).

## Sola lettura

- Dietro la password, sui due indirizzi `drupal.forestas.*` Apache accetta solo `GET` e `HEAD`
  (`Require method GET HEAD` nello stesso `<RequireAll>` della password) e risponde `403` su `/user`
  e `/admin` (anche sotto `/en`): nessun login e nessun invio di form, anche con le credenziali di
  produzione. Drupal 10.1.6 è fuori supporto e il dump contiene gli utenti di produzione.
- Su `legacy.forestas.maphub.it` invece il login di Drupal è aperto, sempre dietro la password: i
  metodi di scrittura sono negati (`Require not method POST PUT …`) tranne `GET`, `HEAD` e `POST`
  su `/user/login` (anche sotto `/en`).
- Le regole stanno dentro `<RequireAll>` insieme a `Require valid-user` di proposito: una
  `Require valid-user` accanto a un `<Limit>`/`<LimitExcept>` verrebbe messa in OR con lui, e un
  `POST` con la password passerebbe.
- Il cron di Drupal è spento (`settings.local.php`).
- `X-Robots-Tag: noindex, nofollow` su ogni risposta: la copia resta fuori dai motori di ricerca.

## Sincronizzare la copia

```bash
cd /var/www/html/drupal-sardegnasentieri && scripts/drupal-mirror-sync.sh
```

Da root. Lo stesso comando gira ogni notte alle 03:00 UTC dal crontab di root:

```
0 3 * * * cd /var/www/html/drupal-sardegnasentieri && scripts/drupal-mirror-sync.sh >> drupal-mirror-sync.log 2>&1
```

Fa due cose, in quest'ordine:

1. **File da Acquia**, con `rsync` attraverso l'accesso SSH `prod.sardegnasentieri` dello shard
   (solo letture): i pubblici in `files/`, i privati da `files-private` e da
   `sites/default/files/private` in `private/`. Copia solo file nuovi o cambiati e **non cancella mai
   nulla** nella copia. Restano fuori i file che Drupal rigenera (`styles/`, `css/`, `js/`, `php/`,
   `languages/`). Se Acquia non risponde scrive `ATTENZIONE` nel log e passa al database.
2. **Database**: ricarica nel MySQL della copia il dump più recente in
   `/var/www/html/forestas/storage/drupal-dump/`, quello che `drupal-dump-sync.sh` dello shard scarica
   alle 10:00 UTC. Con un argomento carica un dump preciso:
   `scripts/drupal-mirror-sync.sh /percorso/del/dump.sql.gz`.

Dura circa 13 minuti, quasi tutti per il database: in quel tempo la copia non risponde (rimanda a
`/core/install.php`). L'ultima riga del log deve essere `=== … UTC — fine`. Un lock impedisce due
sincronizzazioni insieme.

Lo script ha il percorso della copia scritto per esteso: lanciato dalla cartella dello shard non
ne usa mai il `.env` né i file.

## Dopo lo spegnimento di Acquia

- La copia continua a funzionare con l'ultimo dump e i file già sincronizzati: non dipende dal sito
  di produzione.
- `drupal-dump-sync.sh` dello shard fallisce il download e non cancella i dump già scaricati.
- Il passo dei file fallisce con un `ATTENZIONE`, e il database viene ricaricato ogni notte dallo
  stesso dump: dati invariati, ma circa 13 minuti al giorno di sito non disponibile. Quando non
  servono più aggiornamenti si può togliere la riga dal crontab.

## Differenze note dalla produzione

- Alcune liste ordinate per «ordine di visualizzazione» (es. sentieri per attività) mostrano gli
  stessi contenuti in un ordine diverso: molti elementi hanno lo stesso valore e la produzione usa
  MySQL 5.7, la copia 8.0. Accettata: correggerla vorrebbe dire modificare il Drupal.
- 14 file elencati nel database non esistevano più nemmeno su Acquia: nella copia mancano come in
  produzione.
