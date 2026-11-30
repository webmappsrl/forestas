> Ticket: oc:9062
> Overview approvata il 2026-11-30 · impronta `2a7d66977cfab20a37401e9be7e9f01391ec9f68`

# Notes — Annullamento dell'istanza dal canale SUS (Forestas)

Le decisioni sul comportamento stanno nelle note del package:
[wm-package/docs/features/9062-annullamento-dell-istanza-dal-canale-sus/notes.md](../../../wm-package/docs/features/9062-annullamento-dell-istanza-dal-canale-sus/notes.md).
Qui ci sono quelle di questo shard.

## Modifiche ai requisiti

Nessuna finora.

## Divergenze dal piano, task per task

### Task 1: Allineare i database che hanno già la tabella

Il piano prevedeva una cosa sola: lo stub aggiornato nel package più l'`ALTER` a mano sui database
applicativi. Ne mancavano due, scoperte quando i test del Task 3 sono falliti con
`column "closure_reason" does not exist`.

**La copia pubblicata della migration nello shard.** `database/migrations/2026_09_10_073030_zz_2026_09_09_000001_create_trail_applications_table.php`
è una copia dello stub, e `RefreshDatabase` rimigra da **quella**, non dallo stub del package: i
test ricreavano lo schema vecchio a ogni esecuzione. È stata riallineata copiandoci sopra lo stub
aggiornato — che è anche ciò che il gate `publish-missing-migrations` pretende, perché confronta i
due file.

**Il database di test.** `forestas_testing` ha già la tabella come gli altri, quindi è stato
allineato con lo stesso `ALTER` di `forestas`. Il piano diceva che «i test girano su un database
migrato da zero»: non è vero per questo shard.

Ne resta una conseguenza che vale per dev.forestas e UAT: il gate `publish-missing-migrations`
ora **passa** — i due file sono identici — ma su quei database la colonna ha ancora il nome
vecchio finché qualcuno non esegue l'`ALTER`. È il falso verde descritto in
[docs/knowledge/gate-pubblicazione-migrazioni.md](../../knowledge/gate-pubblicazione-migrazioni.md).

## Bug trovati

Nessuno finora.

## Decisioni

### 2026-11-30 — Il submodule `wp-forestas` resta 2 commit behind
- **Perché:** non è toccato da questa feature, e allinearlo porterebbe nel branch un cambio di
  puntatore estraneo al ticket, più il `scripts/wordpress-up.sh` da lanciare sull'host.
- **Decide:** dev.

### 2026-11-30 — Nella rotta di collaudo della decisione la motivazione cambia nome anche in ingresso
- **Perché:** `SusTestDecisionController` valida `rejection_reason` come campo obbligatorio del
  corpo, non solo come chiave della risposta. Tenere due nomi per lo stesso dato sarebbe
  un'eccezione permanente nata per risparmiare a Engineering una riga, e su una rotta di collaudo
  il cambio costa poco.
- **Conseguenza:** chi manda ancora il nome vecchio riceve `422`. Va scritto nella pagina delle
  API, che è il canale con cui si comunica con Engineering.

### 2026-11-30 — Branch del ticket, non il branch della famiglia
- **Perché:** l'overview scritta nel ticket diceva di lavorare direttamente su
  `feature/sus-2026-seconda-revisione`. Si apre invece un branch del ticket da lì, con la PR verso
  quel branch.
- **Decide:** dev.

## Follow-up

- **L'`ALTER` va eseguito su dev.forestas e su UAT**, e il gate di CI non lo segnalerà: dopo questo
  lavoro il file pubblicato è di nuovo identico allo stub, quindi `publish-missing-migrations`
  risponde «allineati» anche dove la colonna ha ancora il nome vecchio. Lo statement è nei Rischi
  dell'[overview del package](../../../wm-package/docs/features/9062-annullamento-dell-istanza-dal-canale-sus/overview.md).
- **Una domanda salvata prima di una regola nuova non è più modificabile, nemmeno con un payload
  vuoto.** Visto il 30/11/2026 provando a mano sul locale: `PATCH /trail-applications/{id}` con
  corpo `{}` risponde `422` su `surveying_subjects.0.name`, perché la Request rivalida l'intero
  fascicolo e quelle domande portano un soggetto `person` con il nome, scritto prima della regola
  di oc:9061. Vale sia sulla domanda 5 (annullata) sia sulla 4 (in compilazione), quindi non c'entra
  l'annullamento. Conseguenza per questo lavoro: su quelle domande il messaggio nuovo della patch
  non si raggiunge, perché la validazione precede la guardia sullo stato. È fuori dallo scope di
  oc:9062.
- **`identifier-check.sh` del plugin `wm-skills` segnala parole italiane della prosa dei docblock**
  (`valori`, `numero`, `sentiero`, `campo`, `testo`…) benché il suo stesso messaggio dichiari che i
  commenti non li guarda. Ha prodotto una decina di falsi positivi durante questo lavoro, tutti su
  testo in italiano legittimo. Riguarda il repo `claude-marketplace`, non questo ticket.
