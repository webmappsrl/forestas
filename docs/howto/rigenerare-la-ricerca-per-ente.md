# Rigenerare la ricerca per ente

Cercando un ente sul sito escono i percorsi di cui è gestore e i POI collegati a lui o a quei percorsi
(oc:9228). I nomi degli enti stanno in due copie dei dati, l'indice Elasticsearch dei percorsi e il file
`pois.geojson`, che i comandi qui sotto riscrivono per intero.

**Quando serve**

- **Subito dopo il deploy che introduce la ricerca per ente**, una volta per ambiente. Prima, la ricerca
  di un ente dà solo i percorsi salvati in Nova dopo il deploy.
- **Dopo un ritorno indietro** a una versione precedente: indice e file conservano i nomi degli enti
  finché non si riscrivono.
- **Dopo un import che ha portato solo enti**, per esempio con `--only=enti`: gli enti si salvano senza
  aggiornare la ricerca. Se l'import porta anche percorsi o POI, alla fine riscrive da solo indice e file,
  e la procedura serve solo se quel passo non è riuscito. Nel dubbio si lancia: non fa danni.
- **Dopo una modifica agli enti fatta fuori da Nova**, per esempio con una query.

Non serve dopo una modifica in Nova: collegare o staccare un gestore, cambiargli ruolo, rinominare o
cancellare un ente aggiorna da solo indice e file, in pochi secondi. Sul sito i percorsi cambiano subito, i
POI al rinnovo successivo della copia di WordPress (punto 3).

`<APP_NAME>` è il suffisso dei container dell'ambiente: `php-forestasdev` su dev, `php-forestasuat` su
UAT, `php-forestas` in produzione e in locale.

## Lanciarla

1. **Reindicizza i percorsi:**

   ```bash
   docker exec php-<APP_NAME> php artisan scout:import "App\Models\EcTrack"
   ```

   In locale, con 777 percorsi, 11 secondi. Costruisce un indice nuovo e lo scambia con il vecchio alla
   fine: nel frattempo la ricerca risponde con quello vecchio.
2. **Riscrivi `pois.geojson`:**

   ```bash
   docker exec php-<APP_NAME> php artisan wm:build-pois-geojson 1
   ```

   Il command accoda soltanto: la scrittura la fa Horizon, in locale in 4 secondi. È finita quando nel log
   compare `File pois.geojson generato con successo per App 1`. Se la riga non arriva entro qualche minuto,
   rilancia il command.
3. **Rinnova la copia dei POI sul sito WordPress**, dopo che il file è scritto: Impostazioni → WP Package,
   sezione «Aggiornamento dei dati dello shard», «Aggiorna ora» sulla riga «Percorsi e punti di
   interesse». Senza, il sito la rinnova da solo all'intervallo scelto nella stessa riga. La ricerca dei
   percorsi non ne ha bisogno: interroga direttamente lo shard.

## Controllare

- **I percorsi**, sull'API dell'ambiente su cui hai lanciato la procedura: `https://forestas.dev.maphub.it`,
  `https://forestas.uat.maphub.it` o, in produzione, `https://catasto.forestas.maphub.it`.

  ```bash
  curl -sG https://forestas.dev.maphub.it/api/v2/elasticsearch --data-urlencode 'app=1' \
    --data-urlencode 'query=comune di esterzili' | jq '[.hits[].id] | length'
  ```

  In locale, il 23/12/2026, rispondeva 8: i 6 percorsi del Comune di Esterzili e 2 del Comune di Orroli, nei
  cui testi compare già «Esterzili».
- **I POI**, sul sito: la stessa ricerca, sugli stessi dati locali, ne trovava 15.
- **Se i POI non cambiano**, cerca nel log dello shard `Enti non aggiunti al testo di ricerca dei POI`: il
  file è stato scritto senza gli enti, e la riga dice perché. Risolta la causa, si riparte dal punto 2.
- **Se una modifica in Nova non si vede**, cerca `la ricerca di percorsi e POI non è stata aggiornata`: la
  coda non rispondeva. Basta lanciare i comandi qui sopra.

## Tornare indietro

Dopo il deploy della versione precedente si lanciano gli stessi tre passi: con il codice di prima indice e
file si riscrivono senza i nomi degli enti. Il database non cambia, quindi non c'è altro da ripristinare.
