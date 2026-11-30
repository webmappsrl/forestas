> Ticket: oc:9063
> Stato: seguito senza divergenze

# Le cinque fotografie nella pagina delle API — piano (forestas)

> **Per chi esegue:** il task si fa **dopo** i quattro task del package, altrimenti la pagina
> documenta un canale che non esiste ancora. I commit indicati sono istruzioni testuali, non
> azioni da eseguire.

**Obiettivo:** la pagina delle API del canale SUS descrive le cinque collection `photo_1` …
`photo_5` e dice come si sostituisce un allegato, in ogni punto in cui lo scrive.

**Specifica:** [overview.md](overview.md). Il lavoro sul codice sta nel package:
[wm-package/docs/features/9063-le-cinque-fotografie-diventano-cinque-allegati-distinti/plan.md](../../../wm-package/docs/features/9063-le-cinque-fotografie-diventano-cinque-allegati-distinti/plan.md).

## Vincoli globali

- **La pagina non nomina il ticket né i numeri interni** ([R3](overview.md#r3)): la motivazione si
  scrive per esteso.
- **La pagina nasce da due sorgenti**: la prosa di `config/scramble.php` nello shard e i docblock
  dei controller nel package (Task 2 e 3 del piano del package). Il controllo finale è guardare la
  pagina pubblicata, non i singoli file.
- **Nessun commit durante l'esecuzione.**

## A cosa guardare in review

- Una frase superstite che dice che le fotografie «si sommano»: è il contrario del comportamento
  nuovo, ed è la più facile da lasciare indietro.
- Il conteggio «quattro allegati» nei due punti della prosa: resta quattro, ma la frase elenca gli
  allegati per nome e la fotografia va nominata come `photo_1`.
- Il modulo di prova: se carica ancora su `photos`, il `422` lo vede chiunque provi la pagina.

---

### Task 5: La pagina delle API e il suo modulo di prova

**Requisiti:** [R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3)

**File** (repo `forestas`):
- Modifica: `config/scramble.php` — la riga del campo 70 nella tabella (367), la prosa sulla
  sostituzione subito sotto (370-371), le due frasi sui «quattro allegati» (337-338 e 677-678),
  l'esempio `curl` (661)
- Modifica: `resources/views/vendor/scramble/docs.blade.php:290-295` — `REQUIRED_ATTACHMENTS`

**Interfacce consumate:** i nomi `photo_1` … `photo_5` e il comportamento del canale, dai Task 1-3
del package.

- [ ] **Step 1: la tabella degli allegati**

La riga del campo 70 diventa cinque collection: `photo_1` … `photo_5`, immagini, una per
collection, e la colonna «Serve per trasmettere» dice «si', `photo_1`» — le altre quattro no.

- [ ] **Step 2: la prosa sulla sostituzione**

Oggi dice che un documento rimandato sostituisce il precedente «le fotografie invece si sommano,
fino a cinque». Diventa la regola unica: **ogni** allegato rimandato sulla stessa `collection`
sostituisce il precedente, fotografie comprese, e per cambiare la terza fotografia si rimanda su
`photo_3`. Qui va detto, per esteso e senza numeri di ticket, che la collection `photos` non esiste
più.

- [ ] **Step 3: le due frasi sui «quattro allegati» e l'esempio `curl`**

Restano quattro gli allegati che servono a trasmettere, ma l'elenco nomina `photo_1` al posto di
«una fotografia». Nell'esempio `curl`, `-F collection=photos` diventa `-F collection=photo_1`.

- [ ] **Step 4: il modulo di prova**

In `REQUIRED_ATTACHMENTS`, la voce `['photos', jpeg, 'foto-di-prova.jpg']` diventa
`['photo_1', jpeg, 'foto-di-prova.jpg']`.

- [ ] **Step 5: verifica sulla pagina pubblicata**

Apri la pagina della documentazione SUS e cerca `photos`: non deve comparire da nessuna parte —
né nella tabella, né negli esempi, né nelle descrizioni della conferma e della lettura, che
arrivano dai docblock del package. Poi premi «Prova una domanda completa», «Carica gli allegati
obbligatori» e «Trasmetti»: i tre passi devono andare a buon fine.

- [ ] **Step 6: commit** (istruzione, non da eseguire)

`docs(oc:9063): la pagina delle API descrive le cinque collection delle fotografie`
