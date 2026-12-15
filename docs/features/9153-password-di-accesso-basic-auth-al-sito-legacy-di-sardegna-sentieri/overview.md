> Ticket: oc:9153
> Stato: approvata il 2026-12-15

# Password di accesso (basic auth) al sito legacy di Sardegna Sentieri

## Cosa cambia

La copia del vecchio Drupal di Sardegna Sentieri non mostra più nessuna pagina senza credenziali:
il browser apre la finestra di sistema che chiede utente e password, e senza quelle giuste non
arriva nulla, nemmeno le immagini. Vale per tutti e tre gli indirizzi che servono la copia, su UAT
e in produzione.

## Perché

Il sito legacy è raggiungibile da chiunque conosca l'indirizzo, ma serve solo al team e al
cliente per consultarlo. Nella call di migrazione del 15/12 (11:23) Alessio Saba ha chiesto di
mettere «una single basic authentication» sul legacy; allo scrum dello stesso giorno (13:11)
Giuseppe ha precisato che la password serve «per nascondere il frontend», perché per entrare in
Drupal c'è già una password propria, e ha affidato il lavoro ad Alessandro, da fare in giornata.

## Punto di partenza

La copia gira nel container `drupal-sardegnasentieri` (`127.0.0.1:8091`) di ciascun server,
installata in `/var/www/html/drupal-sardegnasentieri/`, fuori dal repo. La servono tre vhost
Apache, nessuno con autenticazione:

| Server | Indirizzo | Vhost (in `/etc/apache2/sites-enabled/`) | Regole oggi |
|---|---|---|---|
| UAT | `drupal.forestas.uat.maphub.it` | `zz-drupal.forestas.uat.maphub.it-le-ssl.conf` | solo `GET`/`HEAD`, `403` su `/user` e `/admin`, `noindex` |
| produzione | `drupal.forestas.prod.maphub.it` | `zz-drupal.forestas.prod.maphub.it-le-ssl.conf` | come UAT |
| produzione | `legacy.forestas.maphub.it` | `legacy.forestas.maphub.it-le-ssl.conf` | metodi di scrittura negati tranne `POST` su `/user/login`: il login di Drupal è aperto; `noindex` |

Ogni indirizzo ha anche un vhost sulla porta 80 che fa solo il redirect a HTTPS e serve
`/.well-known/acme-challenge/` per Let's Encrypt. Su dev la copia non c'è.

Nel repo la copia è descritta solo da `docs/howto/copia-drupal-sardegna-sentieri-uat.md`, che
parla soltanto di UAT: non dice che dal 14/12 la copia è anche in produzione, con l'indirizzo
`legacy`, né che le sincronizzazioni notturne in produzione sono state disattivate il 15/12
(oc:9139). Nessun file del backend o di `wp-forestas` nomina questi indirizzi.

## Requisiti

- <a id="r1"></a>**R1** — Ciascuno dei tre indirizzi, senza credenziali o con credenziali
  sbagliate, risponde `401` con la richiesta di autenticazione del browser, e non restituisce
  nessun contenuto della copia: pagine, immagini, file.
- <a id="r2"></a>**R2** — Le credenziali sono uniche per tutti e tre gli indirizzi: utente
  `root` e una password sola, uguale su UAT e produzione. Con quelle credenziali la copia si
  comporta come prima del lavoro.
- <a id="r3"></a>**R3** — Le regole già presenti restano invariate dietro la password: sola
  lettura e `403` su `/user` e `/admin` per i due indirizzi `drupal.forestas.*`; login di Drupal
  funzionante su `legacy.forestas.maphub.it`; `X-Robots-Tag: noindex, nofollow` ovunque.
- <a id="r4"></a>**R4** — La password in chiaro sta nel `.env` della copia
  (`/var/www/html/drupal-sardegnasentieri/.env`, permessi `600`) su entrambi i server; nel file
  htpasswd c'è solo l'hash, fuori dalla document root; la password non entra mai nel repo.
- <a id="r5"></a>**R5** — Il rinnovo dei certificati Let's Encrypt dei tre indirizzi continua a
  funzionare: la password non si applica a `/.well-known/acme-challenge/`.
- <a id="r6"></a>**R6** — La procedura nel repo descrive la copia com'è dopo il lavoro: i due
  server e i tre indirizzi, la password (utente, dove sta il testo in chiaro, dove sta il file
  htpasswd, come si cambia), senza riportare la password.
- <a id="r7"></a>**R7** — La password arriva per email al team e al cliente.

## Rischi

- **Modifica ad Apache in produzione.** Un errore di sintassi in un vhost, con un `reload`,
  ferma tutti i siti del server, compreso lo shard. Mitigazione: copia dei vhost prima di
  toccarli, `apache2ctl configtest` prima di ogni `reload`, e prima UAT poi produzione.
- **Rinnovo dei certificati.** Se la password finisse sul vhost della porta 80, la challenge di
  Let's Encrypt prenderebbe `401` e il certificato scadrebbe senza avvisi. Mitigazione: la
  password va solo nei vhost `-le-ssl.conf` (vedi [R5](#r5)).

## Out of scope

- Una pagina con il solo campo password al posto della finestra del browser.
- Cambiare il contenuto della copia, il Drupal o le sue regole di sola lettura.
- La copia su dev, che non esiste.

## Moduli toccati

Previsti:

- UAT e produzione, fuori dal repo: i vhost `-le-ssl.conf` dei tre indirizzi, un file htpasswd
  per server, il `.env` della copia.
- forestas: `docs/howto/copia-drupal-sardegna-sentieri-uat.md`.
