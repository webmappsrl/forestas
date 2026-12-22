# Ambienti di forestas e import da Sardegna Sentieri

> **`sardegnasentieri:import` è deprecato in tutto e per tutto**, con ogni sua opzione: il suo codice
> non si modifica (oc:9182). `SardegnaSentieriImportService` non si usa per sviluppo nuovo: una
> funzionalità nuova va in un command a sé.

## Come funziona oggi

**Nessun ambiente importa più da solo da Sardegna Sentieri** (oc:9139). `routes/console.php` non
pianifica nessun `sardegnasentieri:*` né la rigenerazione del `config.json`, e
`tests/Feature/Import/NoImportScheduleTest.php` lo verifica. Il comando `sardegnasentieri:import`
resta, e si lancia a mano: [docs/howto/import-sardegna-sentieri-a-mano.md](../howto/import-sardegna-sentieri-a-mano.md).

**Su ogni ambiente i dati sono permanenti**: niente li tronca a orario. Si perdono solo se qualcuno
lancia a mano `sardegnasentieri:import --reset`, che dopo un backup tronca tracce, POI, collegamenti
degli enti, storia dei codici e istanze di accatastamento.

| Ambiente | Server | Indirizzo | `APP_NAME` | Branch e deploy |
|---|---|---|---|---|
| locale | la macchina del dev | — | `forestas` | — |
| dev | `dev.forestas` | `forestas.dev.maphub.it` | `forestasdev` | `develop`, a ogni push ([deploy-automatico.md](../howto/deploy-automatico.md)) |
| UAT | `uat.forestas` | `forestas.uat.maphub.it` | `forestasuat` | `uat`, a ogni push ([deploy-automatico.md](../howto/deploy-automatico.md)) |
| produzione | `prod.forestas` | `catasto.forestas.maphub.it` (alias `catasto.sardegnasentieri.it`) | `forestas` | `main`, a ogni push, con il backup del database ([deploy-automatico.md](../howto/deploy-automatico.md)) |

I container si chiamano `<servizio>-<APP_NAME>`: `php-forestasdev` su dev, `php-forestasuat` su
UAT, `php-forestas` in produzione e in locale. In produzione il sito WordPress risponde su
`www.sardegnasentieri.it` e `forestas.maphub.it`, la copia del Drupal su `legacy.forestas.maphub.it`
(vhost Apache di `prod.forestas`, letti il 16/12/2026).

**La produzione** è in esercizio dal 15/12/2026 (oc:9139). È un duplicato del server di UAT, con
immagini e allegati su AWS S3 (bucket `wmfe`, prefisso `forestas/`) invece che su MinIO. I dati
vengono da un solo `sardegnasentieri:import --reset`, lanciato a mano il 15/12 sulla copia del
Drupal congelata (data entry chiuso alle 16:00 del 14/12): 776 tracce (617 sentieri e 159
itinerari), 954 POI, 93 enti, uguali ai nodi pubblicati di Drupal. Da quel momento **la sorgente
del dato è forestas**: in produzione l'import non si lancia, e `--reset` non si lancia mai.

**Dev e UAT** restano con i dati dell'ultimo import. La copia del DB Drupal su UAT è
ricaricata dal dump `on-demand-2026-12-14`, cioè lo stesso Drupal congelato della produzione
([copia-database-drupal.md](copia-database-drupal.md)).

## Perché così

- **Nessun import automatico, su nessun ambiente** (oc:9139): Drupal viene dismesso e forestas
  diventa la sorgente del dato. Un import che riparte da solo riscriverebbe sopra il lavoro fatto
  in Nova, e un troncamento porterebbe via anche ciò che da Drupal non viene: la storia dei cambi
  di stato dei codici e le istanze di accatastamento, che cadono in cascata. Vale su ogni
  ambiente, non solo in produzione.
- **Il comando resta** (oc:9139): si lancia a mano quando serve.
- **Un branch per ambiente, che avanza solo in fast-forward** (oc:9171): in produzione va lo stesso
  commit provato su UAT. Un branch per ambiente non è il modello più consigliato, ma il
  fast-forward ne toglie il difetto principale, cioè che i branch divergano.
- **Nessuna approvazione prima del deploy in produzione** (oc:9171): chi fa il push su `main` è chi
  decide il rilascio, e confermarlo su GitHub ripeterebbe la stessa decisione. Le PR sono già state
  controllate e il commit è già passato da UAT.

## Come ci siamo arrivati

- **UAT e produzione sullo stesso `main`, produzione aggiornata a mano** (superata da oc:9171): un
  merge su `main` arrivava subito su UAT, mentre la produzione restava indietro senza che nulla lo
  segnalasse.
- **Un solo branch e un'immagine Docker promossa fra gli ambienti** (oc:9171, rimandata): è il
  modello consigliato, ma chiede un registry e il rifacimento di compose e deploy sui tre server.

- **Reset notturno su dev e UAT, import orario altrove** (oc:8489, superata da oc:9139):
  `SARDEGNASENTIERI_DAILY_RESET` acceso faceva `sardegnasentieri:import --reset` ogni giorno alle
  06:00, così la piattaforma era lo specchio di Drupal, record cancellati compresi. Spento, l'import
  girava ogni ora senza `--reset` e marcava i record spariti con `deleted_from_source`. Serviva
  finché il dato nasceva in Drupal; dopo la chiusura del data entry avrebbe solo cancellato il
  lavoro fatto in forestas. La variabile non la legge più nessuno.
- **Dati di prova persi ogni notte su UAT, accettato** (oc:8910, oc:8981, superata da oc:9139):
  inclusività compilata a mano, avvisi, collegamenti degli enti, istanze di accatastamento
  sparivano alle 06:00, e gli id delle tracce cambiavano. Da qui viene la scelta, ancora valida,
  del nid di Drupal come chiave stabile verso il WordPress (oc:8959).
