> Ticket: oc:9153
> Stato: approvato il 2026-12-15

# Password di accesso al sito legacy — piano di implementazione

> **Per chi esegue:** usare `superpowers:executing-plans`. I passi usano le checkbox (`- [ ]`).
> **Nessun commit durante l'esecuzione**: i commit indicati sono istruzioni per la chiusura.

**Obiettivo:** basic auth di Apache (utente `root`, una password) davanti ai tre vhost della copia
del Drupal, su UAT e produzione.

**Architettura:** l'autenticazione va nel `<Location />` dei vhost `-le-ssl.conf`, insieme alle
regole esistenti riscritte con `Require method` dentro un `<RequireAll>`. I vhost della porta 80
non si toccano. Un file htpasswd per server, la password in chiaro nel `.env` della copia.

**Tecnologie:** Apache 2.4.41 (Ubuntu) su entrambi i server, `mod_auth_basic`, `mod_authn_file`,
`mod_authz_user` (già attivi), `htpasswd`, `certbot`.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- Si lavora via SSH da root: `ssh uat.forestas`, `ssh prod.forestas`. Prima UAT, poi produzione.
- Si modificano i file in `/etc/apache2/sites-available/`: quelli in `sites-enabled/` sono symlink.
- Copia di ogni vhost prima di toccarlo in `/root/oc-9153-vhost-backup/`, mai in `sites-enabled/`.
- `apache2ctl configtest` deve stampare `Syntax OK` prima di ogni `systemctl reload apache2`.
- **La password non si stampa mai**: né nei comandi, né nei log, né nelle risposte. Si genera sul
  server e si legge dal `.env` dentro la sessione SSH; da UAT a produzione passa con una pipe.
- Utente: `root`. Variabile nel `.env`: `LEGACY_BASIC_AUTH_PASSWORD`.
- File htpasswd: `/etc/apache2/htpasswd-drupal-sardegnasentieri`, `root:www-data`, `640`, hash bcrypt.
- `AuthName "Sardegna Sentieri legacy"`.

## Punti da guardare in review

1. **Metodi di scrittura con credenziali valide:** un `POST` autenticato su `drupal.forestas.*`
   deve restare `403`. Il rischio è il merging dei `Require`: una `Require valid-user` messa accanto
   a un `<LimitExcept>` lo trasformerebbe in un OR. Per questo le regole passano a `<RequireAll>`.
   Coperto dal controllo `post_auth` dei task 2 e 4.
2. **File statici:** immagini e CSS senza credenziali devono rispondere `401`, non solo le pagine
   ([R1](overview.md#r1)). Controllo `img_noauth`.
3. **Challenge di Let's Encrypt:** `http://<indirizzo>/.well-known/acme-challenge/x` resta `404`,
   non `401` ([R5](overview.md#r5)). Controllo `acme` e task 5.
4. **htpasswd illeggibile da `www-data`:** `configtest` passa, ma le pagine rispondono `500`.
   Controllo `root_auth` atteso `200`.
5. **Login di Drupal su `legacy`:** dietro la password il form di login deve ancora accettare il
   `POST` ([R3](overview.md#r3)). Controllo `login_post`.

## Matrice dei controlli

Valori misurati il 2026-12-15 prima del lavoro, senza credenziali: `/` `200`, `druplicon.png`
`200`, `/user/login` `403` sui `drupal.*` e `200` su `legacy`, challenge `404`.

Si lancia **sul server**, così la password non esce dalla sessione:

```bash
H=<indirizzo>
P=$(grep '^LEGACY_BASIC_AUTH_PASSWORD=' /var/www/html/drupal-sardegnasentieri/.env | cut -d= -f2-)
c() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
echo "root_noauth $(c https://$H/)"
echo "root_wrong  $(c -u root:wrong https://$H/)"
echo "root_auth   $(c -u "root:$P" https://$H/)"
echo "img_noauth  $(c https://$H/core/misc/druplicon.png)"
echo "img_auth    $(c -u "root:$P" https://$H/core/misc/druplicon.png)"
echo "post_auth   $(c -u "root:$P" -X POST https://$H/)"
echo "login_auth  $(c -u "root:$P" https://$H/user/login)"
echo "login_post  $(c -u "root:$P" -X POST -d 'name=x&pass=x&form_id=user_login_form&op=Accedi' https://$H/user/login)"
echo "robots      $(curl -s -I -u "root:$P" https://$H/ | grep -ci '^x-robots-tag: noindex')"
echo "acme        $(c http://$H/.well-known/acme-challenge/x)"
unset P
```

| Controllo | `drupal.forestas.*` | `legacy.forestas.maphub.it` |
|---|---|---|
| `root_noauth`, `root_wrong`, `img_noauth` | `401` | `401` |
| `root_auth`, `img_auth` | `200` | `200` |
| `post_auth` | `403` | `403` |
| `login_auth` | `403` | `200` |
| `login_post` | `403` | `200` (form con errore di credenziali) |
| `robots` | `1` | `1` |
| `acme` | `404` | `404` |

Se anche un solo valore è diverso: ripristino immediato (vedi task 2, passo 6) e ci si ferma.

---

### Task 1: password e htpasswd su UAT

Realizza [R2](overview.md#r2) e [R4](overview.md#r4) su UAT.

**File (su `uat.forestas`):**
- Modifica: `/var/www/html/drupal-sardegnasentieri/.env`
- Crea: `/etc/apache2/htpasswd-drupal-sardegnasentieri`

**Produce:** `LEGACY_BASIC_AUTH_PASSWORD` nel `.env` di UAT, letto dai task 2, 3 e 4.

- [ ] **Passo 1:** controllare che la variabile non esista già:
  `grep -c '^LEGACY_BASIC_AUTH_PASSWORD=' .env` → `0`.
- [ ] **Passo 2:** aggiungere al `.env` la riga `LEGACY_BASIC_AUTH_PASSWORD=$(openssl rand -hex 12)`,
  senza stamparla (append con `printf`). Verifica: `stat -c '%a %U' .env` → `600 root`.
- [ ] **Passo 3:** creare il file htpasswd leggendo la password dal `.env` via stdin:
  `htpasswd -ciB /etc/apache2/htpasswd-drupal-sardegnasentieri root` (mai `-b`, che la mette
  nella riga di comando). Poi `chown root:www-data` e `chmod 640`.
- [ ] **Passo 4:** verifica: `htpasswd -viB /etc/apache2/htpasswd-drupal-sardegnasentieri root`
  con la password dal `.env` su stdin → `Password for user root correct.`;
  `sudo -u www-data test -r /etc/apache2/htpasswd-drupal-sardegnasentieri && echo ok` → `ok`.

### Task 2: vhost di UAT

Realizza [R1](overview.md#r1), [R3](overview.md#r3), [R5](overview.md#r5) su UAT.

**File (su `uat.forestas`):**
- Modifica: `/etc/apache2/sites-available/zz-drupal.forestas.uat.maphub.it-le-ssl.conf`
- Crea: `/root/oc-9153-vhost-backup/zz-drupal.forestas.uat.maphub.it-le-ssl.conf`

**Consuma:** htpasswd e `.env` del task 1.

- [ ] **Passo 1:** copia del vhost in `/root/oc-9153-vhost-backup/` (`cp -p`).
- [ ] **Passo 2:** sostituire il blocco `<Location />` … `</Location>` con:

  ```apache
  <Location />
      AuthType Basic
      AuthName "Sardegna Sentieri legacy"
      AuthBasicProvider file
      AuthUserFile /etc/apache2/htpasswd-drupal-sardegnasentieri
      <RequireAll>
          Require valid-user
          Require method GET HEAD
      </RequireAll>
  </Location>
  ```

  `Require method GET HEAD` prende il posto di `<LimitExcept GET HEAD> Require all denied`. Il
  `<LocationMatch "^/(en/)?(user|admin)(/|$)">` con `Require all denied` resta com'è: è una sezione
  successiva e, con `AuthMerging Off`, vince sempre con `403`.
- [ ] **Passo 3:** `apache2ctl configtest` → `Syntax OK`.
- [ ] **Passo 4:** `systemctl reload apache2`.
- [ ] **Passo 5:** matrice dei controlli con `H=drupal.forestas.uat.maphub.it`: tutti i valori della
  colonna `drupal.forestas.*`. Controllare anche che lo shard risponda:
  `curl -s -o /dev/null -w '%{http_code}' https://forestas.uat.maphub.it/` → stesso codice di prima.
- [ ] **Passo 6 (solo se il passo 5 fallisce):** `cp -p` della copia sopra il vhost,
  `apache2ctl configtest`, `systemctl reload apache2`, matrice di nuovo con i valori misurati prima
  del lavoro. Annotare in `notes.md` e fermarsi.

### Task 3: password e htpasswd in produzione

Realizza [R2](overview.md#r2) e [R4](overview.md#r4) in produzione.

**File (su `prod.forestas`):** gli stessi del task 1.

**Consuma:** `LEGACY_BASIC_AUTH_PASSWORD` del task 1.

- [ ] **Passo 1:** controllare che la variabile non esista nel `.env` di produzione (`0`).
- [ ] **Passo 2:** copiare la riga da UAT con una pipe, senza mostrarla:
  `ssh uat.forestas "grep '^LEGACY_BASIC_AUTH_PASSWORD=' /var/www/html/drupal-sardegnasentieri/.env" | ssh prod.forestas 'cat >> /var/www/html/drupal-sardegnasentieri/.env'`.
  Verifica: `sha256sum` della riga sui due server → stesso hash; `.env` sempre `600 root`.
- [ ] **Passo 3:** htpasswd come al task 1, passi 3 e 4.

### Task 4: vhost di produzione

Realizza [R1](overview.md#r1), [R3](overview.md#r3), [R5](overview.md#r5) in produzione.

**File (su `prod.forestas`):**
- Modifica: `/etc/apache2/sites-available/zz-drupal.forestas.prod.maphub.it-le-ssl.conf`
- Modifica: `/etc/apache2/sites-available/legacy.forestas.maphub.it-le-ssl.conf`
- Crea: le due copie in `/root/oc-9153-vhost-backup/`

- [ ] **Passo 1:** copia dei due vhost in `/root/oc-9153-vhost-backup/`.
- [ ] **Passo 2:** `zz-drupal.forestas.prod.maphub.it-le-ssl.conf`: stesso blocco del task 2.
- [ ] **Passo 3:** `legacy.forestas.maphub.it-le-ssl.conf`: sostituire `<Location />` e il
  `<LocationMatch "^/(en/)?user/login(/|$)">` con:

  ```apache
  <Location />
      AuthType Basic
      AuthName "Sardegna Sentieri legacy"
      AuthBasicProvider file
      AuthUserFile /etc/apache2/htpasswd-drupal-sardegnasentieri
      <RequireAll>
          Require valid-user
          Require not method POST PUT PATCH DELETE PROPFIND PROPPATCH MKCOL COPY MOVE LOCK UNLOCK
      </RequireAll>
  </Location>
  <LocationMatch "^/(en/)?user/login(/|$)">
      <RequireAll>
          Require valid-user
          Require method GET HEAD POST
      </RequireAll>
  </LocationMatch>
  ```

  La seconda sezione sostituisce la prima per il percorso del login (`AuthMerging Off`): per
  questo ripete `Require valid-user`. Le direttive `Auth*` invece si ereditano da `<Location />`.
- [ ] **Passo 4:** `apache2ctl configtest` → `Syntax OK`, poi `systemctl reload apache2`.
- [ ] **Passo 5:** matrice dei controlli per `drupal.forestas.prod.maphub.it` e per
  `legacy.forestas.maphub.it`, ciascuno con la sua colonna; shard
  (`https://forestas.maphub.it/` o l'indirizzo di produzione nel `.env` dello shard) con lo stesso
  codice di prima.
- [ ] **Passo 6 (solo se il passo 5 fallisce):** ripristino come al task 2, passo 6, per tutti e due
  i vhost.

### Task 5: rinnovo dei certificati

Realizza [R5](overview.md#r5).

- [ ] **Passo 1:** su ogni server
  `certbot renew --dry-run --cert-name <indirizzo>` per ciascuno dei suoi indirizzi →
  `Congratulations, all simulated renewals succeeded`.

### Task 6: procedura nel repo

Realizza [R6](overview.md#r6).

**File (forestas):**
- Modifica: `docs/howto/copia-drupal-sardegna-sentieri-uat.md`

- [ ] **Passo 1:** aggiornare «Dove sta»: due server, tre indirizzi, i vhost di ciascuno, il file
  htpasswd. Aggiungere che in produzione la copia c'è dal 14/12 e che lì le sincronizzazioni
  notturne sono disattivate dal 15/12 (oc:9139).
- [ ] **Passo 2:** nuova sezione «Password di accesso»: utente `root`, testo in chiaro in
  `LEGACY_BASIC_AUTH_PASSWORD` del `.env` della copia, file htpasswd, perché il vhost della porta 80
  resta senza password, come si legge la password (`grep` sul server) e come si cambia (nuovo valore
  nel `.env` di **tutti e due** i server, poi `htpasswd -iB` su entrambi, nessun reload necessario).
  Nessuna password nel testo.
- [ ] **Passo 3:** «Sola lettura»: le regole ora sono `Require method` dentro `<RequireAll>`, e su
  `legacy` il login resta aperto dietro la password.
- [ ] **Passo 4:** `grep -c "$(ssh uat.forestas "grep '^LEGACY_BASIC_AUTH_PASSWORD=' /var/www/html/drupal-sardegnasentieri/.env | cut -d= -f2-")" docs/howto/copia-drupal-sardegna-sentieri-uat.md`
  → `0`.
- [ ] **Commit (alla chiusura):** `docs(oc:9153): password di accesso alla copia del Drupal`.

### Task 7: comunicazione della password

Realizza [R7](overview.md#r7). Lo fa il dev.

- [ ] **Passo 1:** il dev legge la password con
  `! ssh uat.forestas "grep '^LEGACY_BASIC_AUTH_PASSWORD=' /var/www/html/drupal-sardegnasentieri/.env"`
  e la manda per email al team e al cliente, con l'utente `root` e i tre indirizzi.
