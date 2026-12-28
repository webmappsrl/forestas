> Ticket: oc:9231
> Overview approvata il 2026-12-28 · impronta `6c54a8d9dc70bfc0973d94879c4616c6a2ceb7a3`

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano

- **Task 2 — la ripubblicazione delle tracce è un job a parte**, `RepublishLinkedTracksJob`. Nel piano la
  faceva `RelinkProximityJob`: se falliva dopo aver scritto i collegamenti, al nuovo tentativo le tracce
  collegate prima non si potevano più ricavare e restavano con il JSON vecchio.
- **Task 1 — il ricalcolo confronta anche le distanze**, non solo gli id: un POI spostato vicino alle stesse tracce
  ne cambia l'ordine nei JSON. Il raggio lo decide `ST_Distance` (vedi «Bug trovati»).
- **Task 4 — `EcPoi::delete()` accoda `RepublishLinkedTracksJob`** invece di chiamare `republishLinks()`: se la
  pubblicazione fallisce, si ritenta.
- **Task 5 — gli avvisi si riconoscono in `ForestasGeoJsonService`**, che sostituisce `GeoJsonService` nel
  container, e non in `getDetailGeojson()`: i `related_pois` li aggiunge il package dopo quel metodo. Per la
  foto, `App\Models\EcTrack::ecPois()` usa ora `App\Models\EcPoi`, con lo stesso pivot e lo stesso ordine.
- **Task 5 — il rosso nella mappa di Nova** viene da `EcTrack::defaultMapPoiColor()` e si può cambiare con `color`
  nelle `properties` di «Avvertenze»; per app e sito resta quello del piano.
- **Task 6 — `InclusivityIconSet` accetta i nomi delle icone** invece di un servizio nuovo: la lettura e la
  scrittura prudente del set c'erano già.
- **Task 7 — `forestas:relink-proximity` ha in più `--republish`**, e la copia dei collegamenti sta in
  `storage/app/private/proximity-links/`, la cartella del disco locale. La durata sulle 776 tracce non è stata misurata.
- **Task 8 — il testo guida è più corto** di quello del piano, per stare nei 160 caratteri di oc:9162.

## Bug trovati

Dalla revisione finale, corretti prima del primo commit:

- Attaccare o togliere «Avvertenze» a un POI già collegato non rigenerava i JSON delle tracce:
  `WarningPoiTypeObserver`.
- `forestas:relink-proximity` interrotto a metà non si completava rilanciandolo: opzione `--republish`.
- `forestas:restore-geohub-warnings` interrotto dopo aver creato gli avvisi li lasciava senza collegamenti al
  rilancio: ora ripassa tutti quelli recuperati.
- Un POI spostato restando vicino alle stesse tracce non risultava cambiato: il confronto guarda anche le
  distanze.

Dalla prova sui dati locali, corretto prima del primo commit:

- Il ricalcolo collegava tracce lontane anche più di un chilometro (279 e 662). `ST_DWithin` su `geography` può
  rispondere vero oltre il raggio quando la linea ha punti ripetuti (PostGIS 3.5.3): `ProximityLinksService`
  controlla anche `ST_Distance`. Nel database locale l'import ha scritto così 14 righe su 3.160 di
  `ec_track_related_tracks` e nessuna di `ec_poi_ec_track`.
- Nella mappa di Nova il triangolo restava coperto dall'icona di un POI vicino (ponte tibetano, traccia 229):
  l'avviso porta `pointZIndex` e si disegna sopra gli altri punti.

Dalla review, corretti prima del primo commit:

- `EcPoi::delete()` lasciava la riga in `taxonomy_poi_typeables`, e poi il type non si poteva cancellare.
- `TrailRegistryCodeObserver` ricalcolava i collegamenti anche per i codici registrati dall'import: ora solo per
  le tracce nate da un'istanza.

## Decisioni

- La catena DEM che non parte per le tracce create da Nova resta com'è (dev, 2026-12-28).
- Il triangolo che sparisce quando l'avviso è selezionato sulla mappa della traccia è un difetto
  accettato: `webmapp-app` non si tocca (dev, 2026-12-28).

- Un import lanciato a mano non passa da `ProximityObserver`, perché salva POI e tracce senza eventi: i
  collegamenti li calcola con i suoi job, come prima.
- Il lock dei ricalcoli non ha un test automatico, perché servono due connessioni. Provato a mano sul database
  di test: il secondo ricalcolo ha aspettato il commit del primo e la coppia è rimasta una sola.

## Follow-up

- Mappa della pagina del sentiero su WordPress: avvisi sempre visibili e con l'icona. Ticket da aprire
  alla fine, se il dev conferma.
- Correzione del triangolo selezionato in `webmapp-app`: eventuale altro ticket.
- Su app e mappa interattiva del sito l'ordine di disegno lo decide `webmapp-app`: su dev va controllato se
  l'avviso del ponte tibetano resta coperto dal POI del ponte.
- I job dell'import hanno ancora il solo `ST_DWithin`: il codice non si modifica (oc:9182). Le tracce «vicine»
  sbagliate le toglie `forestas:relink-proximity`; un import lanciato a mano le riscriverebbe.
