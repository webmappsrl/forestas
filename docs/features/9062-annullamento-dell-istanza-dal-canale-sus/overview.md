> Ticket: oc:9062
> Stato: chiusa il 2026-11-30 · approvata il 2026-11-30

# Annullamento dell'istanza dal canale SUS — la parte di Forestas

Il dominio e il comportamento stanno nel package: la sua overview è
[wm-package/docs/features/9062-annullamento-dell-istanza-dal-canale-sus/overview.md](../../../wm-package/docs/features/9062-annullamento-dell-istanza-dal-canale-sus/overview.md).
Qui c'è solo ciò che è di questo shard: la rotta che espone la chiamata e la documentazione che
Engineering legge.

## Cosa cambia

Il canale SUS espone una sesta rotta, l'annullamento della domanda, accanto alle cinque che aveva.
E la pagina delle API racconta la chiamata nuova, il valore nuovo dello stato, e il fatto che la
motivazione di chiusura ha cambiato nome: il campo che si chiamava `rejection_reason` è diventato
`closure_reason` e serve sia il rigetto sia l'annullamento.

## Perché

La rotta sta qui perché il canale sta qui: i controller del Catasto vivono nel package, ma è
questo shard a montarli, a decidere chi li raggiunge e con quali limiti.

La pagina delle API è il modo in cui si comunica con Engineering: un cambiamento al contratto si
scrive lì, non in un messaggio a parte. E questo lavoro ne porta uno che riguarda codice già
scritto — la chiave `rejection_reason` nella risposta della lettura cambia nome — quindi va detto
in modo che chi integra lo veda.

## Punto di partenza

Letto sul codice il 30/11/2026, branch `feature/sus-2026-seconda-revisione`.

`routes/sus.php` ha cinque rotte del Catasto, tutte dentro lo stesso gruppo con `auth:api`,
`LogSusRequest`, il ruolo `Sus` e `throttle:30,1`:

```
POST   /trail-applications                             applications.store
GET    /trail-applications/{application}               applications.show
PATCH  /trail-applications/{application}               applications.patch
POST   /trail-applications/{application}/attachments   applications.attachments.store
POST   /trail-applications/{application}/confirm       applications.confirm
```

Puntano direttamente ai controller del package, senza sottoclassi. Il commento sopra il gruppo
spiega il conto del throttle: una ventina di chiamate nel caso peggiore ragionevole — un'apertura,
i campi su cinque o sei consegne, nove allegati, una conferma — contro le trenta che il limite
lascia passare.

`config/scramble.php` descrive il canale fra le righe 119 e 168 (il diagramma e la tabella dei
passi) e alla riga 305 (la decisione di Forestas). Gli stati sono elencati anche nel docblock di
`ShowApplicationController` nel package, righe 66-73 e 147-151.

Nello shard esiste anche `SusTestDecisionController`, la rotta di collaudo con cui il SUS può far
decidere una domanda senza aspettare Forestas: nomina `rejection_reason` e segue la rinomina.

## Requisiti

- <a id="r1"></a>**R1** — La chiamata di annullamento è raggiungibile dal client SUS alle stesse
  condizioni delle altre cinque: autenticazione, ruolo `Sus`, log della richiesta e lo stesso
  limite di frequenza. Il commento che spiega il conto del throttle resta vero dopo l'aggiunta.
  - Verifica: [SusApplicationRoutesTest.php](../../../tests/Feature/Sus/SusApplicationRoutesTest.php) › `espone le sei rotte sotto il prefisso del canale`, `non lascia passare chi non e il client del canale`, `limita la frequenza delle chiamate su tutte e sei le rotte`

- <a id="r2"></a>**R2** — Nella rotta di collaudo della decisione la motivazione cambia nome in
  entrambe le direzioni: è `closure_reason` sia nel corpo che il SUS manda sia nella risposta.
  Resta obbligatoria, come oggi.
  - Verifica: [SusTestDecisionTest.php](../../../tests/Feature/Sus/SusTestDecisionTest.php) › `respinge una domanda in istruttoria e salva il motivo`, `rifiuta il nome vecchio del campo della motivazione`

- <a id="r3"></a>**R3** — La pagina delle API descrive la chiamata di annullamento, elenca il
  valore nuovo fra quelli che la lettura può restituire, dice che da quello stato non si torna
  indietro, e avverte che il riferimento della pratica resta legato alla domanda annullata.
  - Verifica: [SusApiDocumentationTest.php](../../../tests/Feature/Sus/SusApiDocumentationTest.php) › `descrive l annullamento della domanda e il suo stato terminale`, `avverte che il riferimento resta legato a una domanda annullata`

- <a id="r4"></a>**R4** — La pagina delle API dice, in modo che chi integra non possa non vederlo,
  che il campo della motivazione di chiusura ha cambiato nome, che vale ora per entrambi gli esiti,
  e che nella rotta di collaudo il nome cambia anche in ingresso.
  - Verifica: [SusApiDocumentationTest.php](../../../tests/Feature/Sus/SusApiDocumentationTest.php) › `dice che il campo della motivazione ha cambiato nome, anche in ingresso`, `non usa piu rejection_reason come nome corrente del campo`

## Rischi

**Il cambio di nome del campo resta l'unica cosa che può rompere qualcosa fuori da qui, e il
rischio è verso Engineering, non verso il codice.** In lettura chi usa ancora `rejection_reason`
trova `null`; nella rotta di collaudo della decisione, dove il campo è di input e obbligatorio,
riceve `422` e il collaudo si ferma. È stato scritto nella pagina delle API, che è il canale
concordato, con una sezione che dice che il nome cambia **anche in ingresso**. Resta da vedere
quando Engineering la leggerà: non c'è modo di saperlo da qui.

**L'allineamento del database su dev.forestas e UAT è ancora da fare**, e il gate di CI non lo
segnalerà: lo statement e il motivo sono nell'[overview del package](../../../wm-package/docs/features/9062-annullamento-dell-istanza-dal-canale-sus/overview.md),
il follow-up è nelle note di questa cartella.

Il rischio sul throttle non è più aperto, ed era mal posto: il caso peggiore non cresce, perché una
domanda o si conferma o si annulla. Il commento è stato aggiornato e un test lo fissa.

## Out of scope

**Una sottoclasse dello shard per il controller nuovo.** Le altre cinque rotte puntano
direttamente al package, e non c'è niente da personalizzare qui.

**La comunicazione a Engineering fuori dalla pagina delle API.** Sul canale SUS si scrive lì e si
chiude.

## Moduli toccati

Toccati davvero, da `git diff --name-only` sul branch del ticket:

- `routes/sus.php` — la rotta `applications.cancel` e il commento del throttle
- `config/scramble.php` — la riga «4b. Annullamento» nella tabella dei passi, il diagramma, la riga della lettura, e due sezioni nuove in prosa: la chiusura prima della trasmissione e il campo rinominato
- `app/Http/Controllers/Api/Sus/SusTestDecisionController.php` — `closure_reason` in ingresso e in uscita
- `database/migrations/2026_09_10_073030_zz_2026_09_09_000001_create_trail_applications_table.php` — la copia pubblicata, riallineata allo stub: non era prevista, vedi le note
- `tests/Feature/Sus/` — `SusApplicationRoutesTest`, `SusTestDecisionTest`, `SusApiDocumentationTest`
- il puntatore del submodule `wm-package`

Il lavoro sta sul branch `feature/oc-9062-annullamento-dell-istanza-dal-canale-sus`, aperto da
`feature/sus-2026-seconda-revisione`, con la PR verso quel branch e non verso `develop`.
