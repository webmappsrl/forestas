> Ticket: oc:9153
> Overview approvata il 2026-12-15 · impronta `24e1ba68e53fa944b4166c74c3c56bbb422a12af`

# Notes — Password di accesso (basic auth) al sito legacy di Sardegna Sentieri

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

Nessuna.

## Bug trovati

### 2026-12-15 — Vhost `legacy` diverso da come era stato letto
Il primo tentativo del task 4 cercava `<Location />` e `<LocationMatch>` di
`legacy.forestas.maphub.it-le-ssl.conf` come un blocco unico, ma fra i due c'è una riga di commento
(«Il solo POST consentito: il form di accesso…») che la lettura iniziale aveva tolto. Lo script si è
fermato dopo aver già scritto il vhost di `drupal.forestas.prod`, prima di `configtest` e di ogni
`reload`: nessun effetto sul servizio. Rifatto sostituendo i due blocchi separatamente; il commento
resta, e vale ancora.

## Decisioni

### 2026-12-15 — Nessun tag proposto
- **Decide:** dev
- **Perché:** il dev ha chiesto di saltare la proposta dei tag (ambiente e contenuto). Il ticket ha
  solo `26Q4`, assegnato da Orchestrator.

### 2026-12-15 — Utente `root` invece della sola password
- **Decide:** dev
- **Perché:** la finestra della basic auth è del browser e mostra sempre utente e password.
- **Scartato:** utente vuoto con la sola password (non verificato che Apache e `htpasswd` lo
  accettino, e chi vede due campi tende a compilarli entrambi); pagina con il solo campo password
  (codice da scrivere e mantenere, sproporzionato per tenere fuori un visitatore casuale).

### 2026-12-15 — Stessa password su UAT e produzione, copia in chiaro nel `.env`
- **Decide:** dev
- **Perché:** i tre indirizzi mostrano lo stesso sito alle stesse persone; il `.env` della copia è
  già il posto dei suoi segreti, e l'htpasswd contiene solo l'hash.
- **Scartato:** password diverse per server (due password da comunicare); solo email (la password
  dipenderebbe dal ritrovare un messaggio).

## Follow-up

Nessuno.
