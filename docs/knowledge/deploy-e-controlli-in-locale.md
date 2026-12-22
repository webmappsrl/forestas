# Come funzionano i deploy, e cosa si fa in locale

I comandi per rilasciare, fare un hotfix o ripristinare stanno in
[deploy-automatico.md](../howto/deploy-automatico.md). Qui c'è come funziona e perché.

## Il percorso del codice

```
locale ──PR──▶ develop ──push──▶ uat ──push──▶ main
                  │               │             │
                 dev             UAT        produzione
```

Una modifica entra in `develop` con una PR. Da lì avanza solo in fast-forward: in produzione arriva
lo stesso commit provato su UAT, non una sua copia. L'unica eccezione è
l'[hotfix](../howto/deploy-automatico.md#hotfix), che parte da `main` e poi torna indietro. Ogni push su uno dei tre branch aggiorna il suo
ambiente, senza altre conferme.

## In locale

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
5. **La PR va verso `develop`.** Se la CI fallisce si corregge e si riprova in locale, rilanciando
   solo il controllo fallito.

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

## Cosa succede dopo un push

1. **Controlli**, gli stessi di sopra. In produzione si verifica anche che il commit sia già in `uat`.
2. **`scripts/deploy-host.sh`, sul server.** Porta il codice al commit testato, ricostruisce
   l'immagine e aggiorna i container. In produzione, prima di toccare il codice, mette il sito in
   manutenzione e fa il backup del database.
3. **`scripts/deploy.sh`, dentro il container PHP.** Dipendenze, cache, migration, riavvio di Horizon,
   sito di nuovo online.
4. **Di nuovo sul server, a sito online:** ricrea il container di Horizon e, se è cambiato il puntatore
   di `wp-forestas`, aggiorna WordPress.
5. **Verifiche** su `/up` e `/docs/api/sus`, poi l'esito su Slack.

Gli script sono due perché agiscono in due posti: il primo governa git e Docker sull'host, il secondo
ha bisogno di PHP e del database.

### Se qualcosa fallisce

Conta **se le migration sono partite**:

- **prima**, il sito torna online da solo. Fino all'avvio del container torna anche il codice di
  prima; se fallisce `composer install` resta quello nuovo. Se però il sito era già in manutenzione
  all'inizio, per una migration fallita nel deploy precedente, ci resta;
- **durante**, il sito resta in manutenzione apposta: servirebbe codice nuovo su uno schema a metà.

Cosa fare caso per caso: [Se un deploy fallisce](../howto/deploy-automatico.md#se-un-deploy-fallisce).

## Perché così

- **Un solo script di controlli** (oc:9171): con comandi diversi fra locale e CI gli errori di PHPStan
  si scoprivano dopo il push, e si correggevano con commit ripetuti.
- **La CI non corregge più lo stile** (oc:9171): aggiungeva un commit automatico alla PR, uguale a ciò
  che `composer format` avrebbe prodotto in locale.
- **Un job solo per i controlli** (oc:9171): `laravel-tests` è il check obbligatorio di `develop`, e
  GitHub conta come superato un check obbligatorio saltato.
- **Manutenzione e backup prima del codice** (oc:9171): la cartella del repo è montata nel container,
  quindi il codice nuovo è servito appena cambia.
- **Si pubblica il commit testato, non la punta del branch** (oc:9171): nel frattempo il branch può
  essere avanzato con codice non ancora controllato.
- Perché un branch per ambiente e nessuna approvazione in produzione:
  [ambienti-e-import.md](ambienti-e-import.md#perché-così).
