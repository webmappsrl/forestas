# Lanciare a mano l'import da Sardegna Sentieri

> **L'import è deprecato in tutto e per tutto: il suo codice non si modifica** (oc:9182). Toglie dalle tracce «Alte vie»:
> dopo un import su dev o UAT si rilancia `forestas:assign-high-routes`. Rimette anche le attività
> dell'inclusività come le dà Drupal: si rilancia pure `forestas:align-inclusivity-activities`. E riporta
> i titoli con il codice e il `ref` di Drupal: si rilancia anche `forestas:clean-track-titles`.

Da oc:9139 l'import non parte più da solo su nessun ambiente: si lancia a mano. Perché, e quali
ambienti esistono: [docs/knowledge/ambienti-e-import.md](../knowledge/ambienti-e-import.md).

**In produzione non si lancia.** La sorgente del dato è forestas: un import riscriverebbe il
lavoro fatto in Nova, e `--reset` cancellerebbe anche la storia dei codici e le istanze di
accatastamento, che da Drupal non vengono.

## Prima di cominciare

- La copia del DB Drupal deve essere accesa e caricata: senza, il comando non ha da dove leggere
  ([copia-database-drupal.md](copia-database-drupal.md)). `--only=aree` è l'unico che non la usa.
- Il comando si lancia nel container PHP dell'ambiente, `php-<APP_NAME>`: `php-forestasdev` su dev,
  `php-forestasuat` su UAT, `php-forestas` in locale.

## Il comando

```bash
docker exec php-<APP_NAME> php artisan sardegnasentieri:import [opzioni]
```

| Opzione | Cosa fa |
|---|---|
| nessuna | importa solo i record cambiati in Drupal dall'ultimo giro, e marca con `deleted_from_source` quelli spariti |
| `--only=pois\|tracks\|enti\|aree` | una parte sola; gli enti si importano sempre, tranne con `aree` |
| `--force` | reimporta tutto, ignorando la data di modifica |
| `--reset` | fa un backup del database, poi **tronca** tracce, POI, collegamenti degli enti, storia dei codici e istanze di accatastamento, e reimporta tutto. Se il backup fallisce si ferma prima di cancellare. Non si combina con `--only=aree` |

`--reset` cancella dati che nessun comando ricrea: si usa solo su un ambiente di prova che si vuole
riportare al Drupal congelato.

## Dopo

Il comando accoda i job e ritorna subito: quando finisce, l'import è appena cominciato
([import-asincrono-e-anomalie.md](../knowledge/import-asincrono-e-anomalie.md)).

1. **Aspetta la fine del batch** in Horizon, poi controlla il canale di log `import`
   (`storage/logs/import-AAAA-MM-GG.log`): la riga
   `[sardegnasentieri:<runId>] Anomalie ricalcolate (job falliti: N/M).` arriva qualche minuto dopo.
2. **Rigenera il `config.json` dell'App**, perché gli observer lo riscrivono anche a metà import e
   l'ultima copia può avere i filtri incompleti:

   ```bash
   docker exec php-<APP_NAME> php artisan tinker --execute="dispatch(new \Wm\WmPackage\Jobs\UpdateAppConfigJob(1));"
   ```

   Il sito WordPress rinnova la sua copia del `config.json` ogni ora.
3. **Riallinea le attività** che l'import ha sostituito, a batch finito: `forestas:assign-high-routes`
   per «Alte vie» e `forestas:align-inclusivity-activities` per «Sentieri accessibili» e «Sentieri per
   tutti». Entrambi hanno `--dry-run`; il secondo riscrive anche il `config.json`.

   Se il secondo è già stato lanciato su quell'ambiente, si usa `--skip-home`: senza, una card
   «Sentieri per tutti» tolta dalla HOME ricompare. Se invece è il **primo** lancio, dopo si lancia
   anche `forestas:align-inclusivity-activities --republish`: l'import ha già rinominato l'attività,
   quindi il command non trova niente da rinominare e non ripubblica le tracce accessibili, che
   possono restare pubblicate con il nome vecchio.
4. **Ripulisci titoli e `ref`** con `forestas:clean-track-titles`, dopo il ricalcolo delle anomalie del
   punto 1: [pulire-i-titoli-delle-tracce.md](pulire-i-titoli-delle-tracce.md).
5. **Se l'import ha portato solo enti**, rigenera la ricerca:
   [rigenerare-la-ricerca-per-ente.md](rigenerare-la-ricerca-per-ente.md). Un ente rinominato o sparito da
   Drupal altrimenti resta com'era nella ricerca di percorsi e POI.
