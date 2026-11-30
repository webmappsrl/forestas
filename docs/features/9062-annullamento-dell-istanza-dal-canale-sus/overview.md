> Ticket: oc:9062
> Stato: approvata il 2026-11-30

# Annullamento dell'istanza dal canale SUS — la parte di Forestas

Il dominio e il comportamento stanno nel package: la sua overview è
[wm-package/docs/features/9062-annullamento-dell-istanza-dal-canale-sus/overview.md](../../../wm-package/docs/features/9062-annullamento-dell-istanza-dal-canale-sus/overview.md).
Qui c'è solo ciò che è di questo shard: la rotta che espone la chiamata e la documentazione che
Engineering legge.

## Cosa cambia

Il canale SUS espone una sesta rotta, l'annullamento della domanda, accanto alle cinque che ha
oggi. E la pagina delle API racconta la chiamata nuova, il valore nuovo dello stato, e il fatto
che la motivazione di chiusura cambia nome: il campo che oggi si chiama `rejection_reason` diventa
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

- <a id="r2"></a>**R2** — Nella rotta di collaudo della decisione la motivazione cambia nome in
  entrambe le direzioni: è `closure_reason` sia nel corpo che il SUS manda sia nella risposta.
  Resta obbligatoria, come oggi.

- <a id="r3"></a>**R3** — La pagina delle API descrive la chiamata di annullamento, elenca il
  valore nuovo fra quelli che la lettura può restituire, dice che da quello stato non si torna
  indietro, e avverte che il riferimento della pratica resta legato alla domanda annullata.

- <a id="r4"></a>**R4** — La pagina delle API dice, in modo che chi integra non possa non vederlo,
  che il campo della motivazione di chiusura ha cambiato nome, che vale ora per entrambi gli esiti,
  e che nella rotta di collaudo il nome cambia anche in ingresso.

## Rischi

**Il cambio di nome del campo è l'unica cosa di questo lavoro che può rompere qualcosa fuori da
qui, e rompe in due modi diversi.** In lettura, chi legge `rejection_reason` nella risposta della
`GET` troverebbe `null`: un campo che smette di esistere senza errore. Nella rotta di collaudo della
decisione è peggio, perché lì è un campo **di input obbligatorio**
(`SusTestDecisionController`: `'rejection_reason' => ['required', 'string', 'max:2000']`): chi non
aggiorna la propria chiamata riceve un `422` e il collaudo si ferma. Engineering ha un client sul
collaudo dal 10/11/2026; non è verificato cosa usino già. Mitigazione: lo si scrive nella pagina
delle API, che è il canale concordato, e lo si fa adesso — siamo nella seconda revisione, prima del
go-live, ed è il momento in cui costa meno.

**Il throttle è condiviso**, ma il caso peggiore non cresce: una domanda o si conferma o si
annulla, mai tutte e due, quindi la ventina di chiamate del conto resta quella. Il commento va
riletto perché resti vero, non perché il limite vada rivisto.

**L'allineamento del database è un passo a mano, e va fatto anche qui.** Lo statement è
nell'overview del package: senza, su dev.forestas e UAT l'annullamento è rifiutato dal `CHECK` e la
rotta di collaudo della decisione va in errore.

## Out of scope

**Una sottoclasse dello shard per il controller nuovo.** Le altre cinque rotte puntano
direttamente al package, e non c'è niente da personalizzare qui.

**La comunicazione a Engineering fuori dalla pagina delle API.** Sul canale SUS si scrive lì e si
chiude.

## Moduli toccati

Previsti:

- `routes/sus.php` — la rotta nuova e il commento del throttle
- `config/scramble.php` — la chiamata nuova nella prosa del canale, il valore nuovo dello stato, il
  cambio di nome della motivazione
- `app/Http/Controllers/Api/Sus/SusTestDecisionController.php` — la motivazione rinominata
- `tests/Feature/Sus/` — la rotta nuova in `SusApplicationRoutesTest`, la documentazione in
  `SusApiDocumentationTest`, la decisione di collaudo in `SusTestDecisionTest`

Il lavoro va su un branch del ticket aperto da `feature/sus-2026-seconda-revisione`, con la PR
verso quel branch e non verso `develop`.
