# Dallo sviluppo alla produzione: come funziona il ciclo

Come una modifica arriva in produzione, cosa la controlla lungo la strada e cosa succede sui server.
I comandi per rilasciare, fare un hotfix o ripristinare stanno in
[deploy-automatico.md](../howto/deploy-automatico.md).

## Il quadro

```
locale ──PR──▶ develop ──push──▶ uat ──push──▶ main
                  │               │             │
                 dev             UAT        produzione
```

| | dev | UAT | produzione |
|---|---|---|---|
| Branch | `develop` | `uat` | `main` |
| Come avanza | merge di una PR | fast-forward da `develop` | fast-forward da `uat` |
| Workflow | `deploy-dev.yml` | `deploy-uat.yml` | `deploy-prod.yml` |
| Controlli prima del deploy | sì | sì | sì, più la provenienza da `uat` |
| Backup prima del deploy | no | solo lanciandolo a mano con `backup` | sempre |

Ogni push su uno dei tre branch aggiorna il suo ambiente, senza altre conferme. In produzione arriva
lo stesso commit provato su UAT, non una sua copia. Server, indirizzi e dati di ogni ambiente:
[ambienti-e-import.md](ambienti-e-import.md).

## 1. Sviluppo in locale

Tutto gira nel container `php-forestas`, che deve essere acceso. Per migration e test servono anche
`.env.testing` e il database `forestas_testing`:
[ambiente di test](../howto/setup-progetto.md#4-ambiente-di-test).

1. **Partire da `develop` aggiornato** e lanciare `docker exec php-forestas composer install`: oltre alle
   dipendenze attiva l'hook `pre-push`.
2. **Mentre si lavora**, un controllo per volta:
   ```bash
   docker exec php-forestas composer format                              # corregge lo stile
   docker exec php-forestas bash scripts/check.sh phpstan                # un controllo solo
   docker exec php-forestas bash scripts/check.sh tests --filter=<nome>  # solo alcuni test
   ```
3. **Prima del push**, la sequenza intera: `docker exec php-forestas composer check`.
4. **Al push** l'hook ricontrolla stile e PHPStan, e lo ferma se falliscono. I test no: durano minuti.

### I controlli

`scripts/check.sh` è lo stesso in locale e nelle Actions. Va dal più veloce al più lento e si ferma al
primo che fallisce:

| Controllo | Cosa fa |
|---|---|
| `style` | Pint, in sola verifica: né la CI né `check.sh` correggono lo stile |
| `phpstan` | analisi statica |
| `migrations` | esegue le migration sul database di prova e verifica quelle del package ([dettaglio](gate-pubblicazione-migrazioni.md)) |
| `tests` | la suite |

Gli ultimi due scrivono sul database: lo script chiede a Laravel quale userebbe e, se non è
`forestas_testing`, si ferma.

### L'hook

Sta in `.githooks/pre-push`, versionato, quindi è uguale per tutti. Quattro comportamenti da conoscere:

- controlla i file **come sono adesso**, non il commit: se ci sono file PHP modificati e non
  committati avvisa;
- con il container spento, o senza `.env`, ferma il push;
- lascia passare un push senza commit nuovi, come un rilascio in fast-forward;
- da un worktree non controlla nulla e avvisa: il container vede solo il checkout principale.

Chi ha già hook propri non li perde: `composer install` stampa il comando per passare a quelli del repo.

## 2. PR verso `develop`

GitHub accetta modifiche a `develop` solo con una PR e con il check `laravel-tests` superato: è il job
di `run-tests.yml`, che lancia gli stessi quattro controlli su un database vuoto. Un push nuovo sulla
PR annulla i controlli del commit precedente. Se falliscono si corregge e si riprova in locale,
rilanciando solo il controllo fallito.

Il merge aggiorna dev.

## 3. Versione

release-please, a ogni push su `develop`, tiene aperta una PR con la versione successiva e il
`CHANGELOG.md`, ricavati dai messaggi di commit. Il merge di quella PR crea il tag. **Il tag dice che
la versione esiste, non che è in produzione**: ci arriva quando `main` avanza.

## 4. Rilascio su UAT e in produzione

Il rilascio è un push da terminale che sposta il branch in avanti: prima `uat` su `develop`, poi, dopo
la prova, `main` su `uat`. `uat` e `main` non possono essere cancellati né riscritti con un force push.

Il push su `main` va in produzione solo se il commit è già in `uat` (`scripts/check-release-origin.sh`).
L'eccezione è l'[hotfix](../howto/deploy-automatico.md#hotfix): parte da `main`, si dichiara a mano nel
workflow e poi torna in `uat` e in `develop`.

Restano a mano le variabili nuove nei `.env` dei server e i passi propri di un rilascio, da fare
[prima del push](../howto/deploy-automatico.md#cosa-non-fa-e-va-fatto-a-mano).

## 5. Deploy

I tre workflow chiamano lo stesso `deploy.yml`, che legge server, chiave SSH e nome dei container
dall'environment di GitHub (`dev`, `uat`, `prod`). Ogni environment accetta solo il suo branch.

1. **Controlli.** Se uno fallisce il server non viene toccato.
2. **`scripts/deploy-host.sh`, sul server.** Se il deploy è con backup, mette il sito in manutenzione e
   salva il database. Poi porta il codice al commit testato, ricostruisce l'immagine e aggiorna il
   container PHP.
3. **`scripts/deploy.sh`, dentro il container PHP.** Con il sito in manutenzione: dipendenze, cache,
   migration, riavvio di Horizon. Poi il sito torna online.
4. **Di nuovo sul server, a sito online.** Ricrea il container di Horizon, aspettando che i job in corso
   finiscano, e aggiorna WordPress se è cambiato il puntatore di `wp-forestas`.
5. **Verifiche** su `/up` e `/docs/api/sus`, poi l'esito su Slack, riuscito o no.

Gli script sono due perché agiscono in due posti: il primo governa git e Docker sull'host, il secondo
ha bisogno di PHP e del database.

Due deploy dello stesso ambiente non girano mai insieme: il secondo aspetta, e se ne arrivano altri
resta in attesa solo il più recente. Un deploy già partito non viene annullato. Quanto dura:
[misure](../howto/deploy-automatico.md#cosa-fa).

## 6. Se qualcosa fallisce

Conta **se le migration sono partite**:

- **prima**, il sito torna online da solo. Fino all'avvio del container torna anche il codice di
  prima; se fallisce `composer install` resta quello nuovo. Se però il sito era già in manutenzione
  all'inizio, per una migration fallita nel deploy precedente, ci resta;
- **durante**, il sito resta in manutenzione apposta: servirebbe codice nuovo su uno schema a metà.

Cosa fare caso per caso: [Se un deploy fallisce](../howto/deploy-automatico.md#se-un-deploy-fallisce).

**Un server non torna mai a un commit precedente**: si pubblica un commit nuovo che annulla la
modifica ([Tornare indietro](../howto/deploy-automatico.md#tornare-indietro)). Il revert non tocca lo
schema del database.

## 7. Backup

Vanno sul bucket S3 `wmdumps`, in una cartella per ambiente che porta il suo `APP_NAME`: quelli di UAT
non sovrascrivono quelli di produzione. Oltre a quello del deploy, il package ne pianifica altri dove
`APP_ENV` è `production`, cioè in produzione e su UAT:

| Cosa | Quando |
|---|---|
| database | ogni giorno alle 20:00 |
| file | il venerdì alle 18:00 |
| pulizia dei vecchi | la domenica alle 03:00 |

Il backup dei file in produzione fallisce dal 18/12/2026, e nessuno viene avvisato: è in oc:9222. Il
ripristino è [l'ultima risorsa](../howto/deploy-automatico.md#ripristinare-il-database-da-un-backup).

## Perché così

- **Un solo script di controlli** (oc:9171): con comandi diversi fra locale e CI gli errori di PHPStan
  si scoprivano dopo il push, e si correggevano con commit ripetuti.
- **La CI non corregge più lo stile** (oc:9171): aggiungeva un commit automatico alla PR, uguale a ciò
  che `composer format` avrebbe prodotto in locale.
- **Un job solo per i controlli** (oc:9171): `laravel-tests` è il check obbligatorio di `develop`, e
  GitHub conta come superato un check obbligatorio saltato.
- **release-please su `develop`** (oc:9171): su `main` creerebbe un commit che `uat` non ha, e il
  fast-forward successivo verrebbe rifiutato.
- **Mai uno squash fra i tre branch** (oc:9171): crea un commit diverso con lo stesso contenuto, e i
  branch divergono.
- **Manutenzione e backup prima del codice** (oc:9171): la cartella del repo è montata nel container,
  quindi il codice nuovo è servito appena cambia.
- **Si pubblica il commit testato, non la punta del branch** (oc:9171): nel frattempo il branch può
  essere avanzato con codice non ancora controllato.
- Perché un branch per ambiente e nessuna approvazione in produzione:
  [ambienti-e-import.md](ambienti-e-import.md#perché-così).

## Come ci siamo arrivati

- **Controlli diversi fra locale e CI, produzione aggiornata a mano** (superata da oc:9171): UAT e
  produzione condividevano `main`, e solo UAT si aggiornava da sola.
- **Un'approvazione su GitHub prima della produzione** (oc:9171, scartata): chi fa il push su `main` ha
  già deciso, e confermarlo ripeterebbe la stessa scelta.
- **I miglioramenti raccolti alla messa in opera** sono in oc:9222, fra cui saltare i test già superati
  e portare i backup di dev e UAT su MinIO.
