# Avvisi puntuali e collegamenti per vicinanza

Una frana o un ponte chiuso si segnala con un POI di tipo «Avvertenze», che esce come triangolo rosso. I
collegamenti fra POI e tracce, e fra tracce vicine, si calcolano da soli al salvataggio.

## Come funziona oggi

**Tre cose diverse con nomi simili:**

| Cosa | Dove si compila | Cosa dice |
|---|---|---|
| POI di tipo «Avvertenze» | poi type `warnings` | un problema in un punto preciso |
| Avviso della traccia | `not_accessible`, vedi [8981-avvisi-dei-sentieri.md](8981-avvisi-dei-sentieri.md) | un messaggio sull'intero sentiero |
| Avvertenze della traccia | tassonomie della traccia | rischi fissi, come zecche e cinghiali |

**La redazione lo crea dalla mappa della traccia**: nella detail view, «Aggiungi EC POI» e un clic sul punto
aprono il form con punto e app già compilati. Il pulsante sta nel `wm-package`.

**I collegamenti si ricalcolano quando cambia la geometria o l'app.** `ProximityObserver` accoda
`RelinkProximityJob`, che riscrive solo i collegamenti dell'elemento salvato con `ProximityLinksService`, e
`RepublishLinkedTracksJob`, che rigenera i JSON delle tracce coinvolte, quelle di prima e quelle nuove.

| Elemento salvato | Collegamenti | Raggio (`config/sardegnasentieri.php`) |
|---|---|---|
| POI | `ec_poi_ec_track` | 1 km |
| Traccia | `ec_poi_ec_track` e `ec_track_related_tracks`, nei due versi | 1 km e 50 m |

- **Un ricalcolo alla volta:** il service prende un lock di Postgres prima di leggere la geometria, così due
  salvataggi vicini non lasciano collegamenti doppi o di una posizione superata. L'import non usa il lock.
- **Il raggio lo decide `ST_Distance`:** `ST_DWithin` serve a usare l'indice, ma con punti ripetuti nella linea
  può rispondere vero anche oltre un chilometro. L'import ha solo quello: qualche traccia «vicina» scritta da
  lui è lontana, e il ricalcolo la toglie.
- **Creazioni senza eventi:** le tracce del Catasto passano da `TrailRegistryCodeObserver`, i POI da Excel da
  `UploadPoiFileWithLinks`, quelli da UGC dall'observer registrato anche sul modello del package.
- **Se un ricalcolo fallisce** tre volte resta fra i job falliti, e il log dice quale elemento rifare con
  `forestas:relink-proximity --poi=<id>` o `--track=<id>`.
- **La traccia di partenza non conta:** `wm-package.attach_new_poi_to_source_track` qui è `false`, decide solo
  la distanza.

**Un POI si cancella anche se è collegato.** `EcPoi::delete()` toglie i collegamenti e rigenera le tracce. In
Nova se ne cancella uno alla volta: il blocco del package proteggeva quasi tutti i POI, e una cancellazione
multipla per errore si recupera solo dal backup.

**Il rosso si aggiunge in uscita.** `ForestasGeoJsonService` sostituisce nel container il `GeoJsonService` del
package, da cui passano `pois.geojson` e i `related_pois`. `WarningPoi::decorate()` mette
`color` a `#ff0000` e porta «Avvertenze» in `taxonomy.poi_type`, anche se il POI ha altri type. Nella mappa
della traccia la foto non prende il posto del triangolo. Se il type si aggiunge o si toglie a un POI già
collegato, `WarningPoiTypeObserver` rigenera i JSON delle sue tracce.

**Nella mappa di Nova i colori si cambiano dal poi type**, nel campo «Properties»: `color` per lo sfondo e
`borderColor` per il contorno, in esadecimale. Senza `color` un avviso è rosso
(`EcTrack::defaultMapPoiColor()`) e gli altri POI hanno il colore di `POI_MAP_COLOR` nel `.env`, o
l'arancione se manca. App e sito non leggono questi valori: lì gli avvisi restano rossi. Nelle `properties` di
«Avvertenze» c'è anche l'elenco degli avvisi già recuperati: i colori si aggiungono, il resto non si tocca.

**Limiti accettati:**

- Nella mappa della traccia, in app e webapp, il triangolo di un avviso selezionato è rosso su rosso e non si
  vede: la correzione sta in `webmapp-app`. Dedotto dal codice, non provato.
- La mappa della pagina del sentiero su WordPress mostra solo i primi tre POI, come cerchi numerati.
- Una geometria aggiornata da OSM (`EcTrackService::updateOsmData()`) si salva senza eventi e non ricalcola i
  collegamenti: va passata a `forestas:relink-proximity --track=<id>`. In locale nessuna traccia ha un `osmid`.
- L'elenco degli avvisi già recuperati da GeoHub sta nelle `properties` del type: cancellando il type si perde.

I due command e quando lanciarli:
[recuperare-gli-avvisi-di-geohub.md](../howto/recuperare-gli-avvisi-di-geohub.md).

## Perché così

- **Un POI e non un campo della traccia** (oc:9231, call del 23/12/2026): una frana all'incrocio di due
  sentieri compare su entrambi, e l'avviso testuale resta per ciò che riguarda tutto il percorso.
- **«Avvertenze» come su GeoHub** (oc:9231, decisione del dev, «per ora»): è il nome che la redazione usava,
  anche se in Forestas ne esiste già uno simile.
- **Automazione solo in Forestas** (oc:9231, decisione del dev): negli altri shard il POI creato dalla mappa si
  collega alla traccia di partenza.
- **Colore non salvato:** togliendo il type, il POI torna normale da solo.
