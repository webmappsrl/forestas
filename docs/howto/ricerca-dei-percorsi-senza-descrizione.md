# Togliere la descrizione dalla ricerca dei percorsi

La ricerca dei percorsi guarda nome, codice, luoghi, attività ed enti gestori, non la descrizione. Il
codice si trova anche scritto «G100», «100A» o «100» (oc:9253). Il codice arriva con il deploy; il resto
si fa a mano, **una volta per ambiente**: prima dev, poi UAT, poi produzione.

`<APP_NAME>` è il suffisso dei container dell'ambiente: `php-forestasdev` su dev, `php-forestasuat` su
UAT, `php-forestas` in produzione e in locale.

## Lanciarla

L'ordine conta: salvare il campo in Nova non reindicizza.

1. **Fai il deploy** della versione che contiene oc:9253.
2. **Annota il valore attuale di «Track Search In»**, in Nova, nell'App, tab «searchable». Serve per
   tornare indietro.
3. **Scegli in «Track Search In»** Name, REF, Wheres e Activity, e salva. Non lasciarlo vuoto: vuoto vuol
   dire «tutti i campi», descrizione compresa.
4. **Reindicizza i percorsi:**

   ```bash
   docker exec php-<APP_NAME> php artisan scout:import "App\Models\EcTrack"
   ```

   Costruisce un indice nuovo e lo scambia con il vecchio alla fine. Se si ferma con
   `unavailable_shards_exception`, guarda lo spazio su disco: oltre il 90% Elasticsearch non attiva
   indici nuovi. La ricerca continua a rispondere con quello vecchio; liberato lo spazio, si rilancia.

## Controllare

Sull'API dell'ambiente: `https://forestas.dev.maphub.it`, `https://forestas.uat.maphub.it` o, in
produzione, `https://catasto.forestas.maphub.it`.

```bash
curl -sG https://forestas.dev.maphub.it/api/v2/elasticsearch --data-urlencode 'app=1' \
  --data-urlencode 'query=G100' | jq -c '[.hits[].ref]'
```

- `G100`, `G-100` e `100` trovano G-100 e G-100A; `486` trova B-486 e i B-486 con una lettera finale;
- `ginepro` non trova nulla;
- `oliena` e il nome di un ente gestore trovano ancora i loro percorsi.

Un numero trova anche il percorso che ha quell'id interno: in produzione `100` dà anche F-311 (id 100) e
`486` dà anche D-117 (id 486). Succedeva già prima di oc:9253 e non è un errore del rilascio.

Poi le stesse ricerche sul sito e nella web app.

## Tornare indietro

Rimetti in «Track Search In» il valore annotato e ripeti il punto 4. Le varianti del codice restano finché
c'è il codice di oc:9253.
