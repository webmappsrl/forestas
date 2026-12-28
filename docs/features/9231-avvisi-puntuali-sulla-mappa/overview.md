> Ticket: oc:9231
> Stato: chiusa il 2026-12-28 · approvata il 2026-12-28

# Avvisi puntuali sui sentieri, visibili sulla mappa di sito e app

La parte del `wm-package` (aggiungere un POI dalla mappa della traccia, icone dei POI in Nova, icona
`txn-warning`) ha la sua overview: `wm-package/docs/features/9231-avvisi-puntuali-sulla-mappa/overview.md`.

## Cosa cambia

La redazione segnala un problema in un punto preciso di un sentiero (frana, ponte chiuso, vegetazione)
creando un POI di tipo «Avvertenze». Il POI si collega da solo ai sentieri vicini e compare con il
triangolo rosso sulla mappa dell'app e su quella interattiva del sito. Quando il problema è risolto, il
POI si cancella.

Il collegamento automatico vale per tutti i POI e per tutte le tracce, non solo per gli avvisi: finora
lo calcolava soltanto l'import.

## Perché

Forestas (Alessio Saba, oc:9231) ha perso con la migrazione il triangolino che su GeoHub indicava il
punto del problema. L'avviso testuale sulla traccia (oc:8981) non basta: sulla mappa non si vede, e
spesso mancano riferimenti per descrivere il luogo a parole (oc:9186).

La call del 23/12/2026 delle 14:44 ha deciso di tenere entrambi: l'avviso è un testo sull'intera
traccia, il POI indica un punto. «Uno non esclude l'altro» (Giuseppe).

## Punto di partenza

- `ec_poi_ec_track` (POI e tracce entro 1 km) la scrive solo `CalculatePoiTracksChunkJob`;
  `ec_track_related_tracks` (tracce entro 50 m) solo `CalculateNearbyTracksJob`. Li avvia soltanto
  `sardegnasentieri:import`, che in produzione non si lancia.
- Provato in locale il 28/12/2026: una traccia nuova con 11 POI entro 1 km e 6 tracce entro 50 m nasce
  con 0 collegamenti di entrambi i tipi.
- `EcTrackObserver` del package non scatta su `App\Models\EcTrack`, che è una sottoclasse. Quello dei
  POI invece scatta.
- Alcune creazioni non passano dagli eventi dei modelli di Forestas: l'approvazione di un'istanza del
  Catasto, la conversione di un UGC in POI e l'upload Excel dei POI.
- `EcPoiObserver::deleting()` impedisce di cancellare un POI collegato a una traccia, e
  `HasMirroredRelations` impedisce di scollegarlo da Nova.
- Nessun poi type è adatto agli avvisi. «Avvertenze» esiste già come tassonomia di termini, per i rischi
  fissi del sentiero.
- I poi type non hanno un colore: il frontend disegna i POI in arancione, salvo un `color` sul POI.

## Requisiti

**Collegamenti automatici**

- <a id="r1"></a>**R1** — Quando si crea un POI o se ne cambia la posizione, il POI risulta collegato alle tracce della stessa app entro il raggio configurato (1 km), e solo a quelle. Vale anche per un POI nato da un UGC o da un upload Excel.
  - Verifica: [RelinkOnSaveTest.php](../../../tests/Feature/Proximity/RelinkOnSaveTest.php) › `collega un POI appena creato e ripubblica le sue tracce`
  - Verifica: [ProximityLinksServiceTest.php](../../../tests/Feature/Proximity/ProximityLinksServiceTest.php) › `links a poi only to tracks of the same app within the radius`
  - Verifica: [RelinkOnOtherCreationsTest.php](../../../tests/Feature/Proximity/RelinkOnOtherCreationsTest.php) › `il POI convertito da un UGC`
- <a id="r2"></a>**R2** — Quando si crea una traccia o se ne cambia la geometria, la traccia risulta collegata ai POI entro 1 km e alle tracce entro 50 m, e solo a quelli; la vicinanza fra tracce vale nei due versi. Vale anche per una traccia nata dal Catasto.
  - Verifica: [RelinkOnSaveTest.php](../../../tests/Feature/Proximity/RelinkOnSaveTest.php) › `collega una traccia appena creata a POI e tracce vicine, e la pubblica anche senza vicini`
  - Verifica: [RelinkOnOtherCreationsTest.php](../../../tests/Feature/Proximity/RelinkOnOtherCreationsTest.php) › `la traccia creata approvando un\'istanza del Catasto`
- <a id="r3"></a>**R3** — Il ricalcolo tocca solo i collegamenti dell'elemento salvato: quelli fra altri POI e altre tracce restano identici.
  - Verifica: [ProximityLinksServiceTest.php](../../../tests/Feature/Proximity/ProximityLinksServiceTest.php) › `does not touch links between other elements`
- <a id="r4"></a>**R4** — Dopo un ricalcolo si rigenerano i JSON di tutte le tracce coinvolte, sia quelle collegate prima sia quelle collegate dopo, con i collegamenti già aggiornati; anche la scheda PDF di quelle tracce risulta da rigenerare.
  - Verifica: [RelinkOnSaveTest.php](../../../tests/Feature/Proximity/RelinkOnSaveTest.php) › `spostando un POI ripubblica le tracce di prima e quelle di adesso`
  - Verifica: [RelinkOnSaveTest.php](../../../tests/Feature/Proximity/RelinkOnSaveTest.php) › `dopo la ripubblicazione il PDF già stampato non vale più`
- <a id="r5"></a>**R5** — Un salvataggio che non cambia la posizione o la geometria non avvia nessun ricalcolo.
  - Verifica: [RelinkOnSaveTest.php](../../../tests/Feature/Proximity/RelinkOnSaveTest.php) › `accoda il ricalcolo solo se cambia la posizione o l\'app`
- <a id="r6"></a>**R6** — Un command ricalcola i collegamenti dei contenuti creati in Nova prima di questo lavoro, senza svuotare le tabelle e con una modalità di sola prova.
  - Verifica: [RelinkProximityCommandTest.php](../../../tests/Feature/Proximity/RelinkProximityCommandTest.php) › `collega POI e tracce creati senza eventi e ripubblica solo chi cambia`
  - Verifica: [RelinkProximityCommandTest.php](../../../tests/Feature/Proximity/RelinkProximityCommandTest.php) › `con --dry-run elenca e non scrive`
- <a id="r7"></a>**R7** — L'automazione sta solo in `forestas`: gli altri shard non cambiano comportamento.
  - Verifica: [AppServiceProvider.php](../../../app/Providers/AppServiceProvider.php) › `ProximityObserver`
- <a id="r16"></a>**R16** — Due ricalcoli contemporanei non lasciano collegamenti doppi né quelli di una posizione superata.
  - Verifica: [CreatePoiFromTrackTest.php](../../../tests/Feature/Proximity/CreatePoiFromTrackTest.php) › `si collega una volta sola a ogni traccia entro il chilometro`
  - Verifica: a mano — agente, 2026-12-28: sul database di test, con due connessioni, il secondo ricalcolo ha aspettato il commit del primo e la coppia è rimasta una sola
- <a id="r17"></a>**R17** — Un ricalcolo che fallisce viene ritentato; se fallisce ancora, l'errore resta fra i job falliti e nel log.
  - Verifica: [RelinkOnSaveTest.php](../../../tests/Feature/Proximity/RelinkOnSaveTest.php) › `se una traccia non si ripubblica il job fallisce, e si ritenta`
  - Verifica: [RelinkOnSaveTest.php](../../../tests/Feature/Proximity/RelinkOnSaveTest.php) › `se fallisce scrive nel log quale elemento`

**Cancellazione**

- <a id="r8"></a>**R8** — In Nova si può cancellare un POI anche se è collegato a delle tracce: i collegamenti spariscono e i JSON di quelle tracce si rigenerano.
  - Verifica: [DeletePoiTest.php](../../../tests/Feature/EcPoi/DeletePoiTest.php) › `cancella da Nova un POI collegato e ripubblica le sue tracce`
- <a id="r18"></a>**R18** — Nova rifiuta la cancellazione di più POI insieme, di qualunque tipo, e chiede di cancellarli uno alla volta.
  - Verifica: [DeletePoiTest.php](../../../tests/Feature/EcPoi/DeletePoiTest.php) › `rifiuta la cancellazione di più POI insieme, senza cancellarne nessuno`

**Avvisi**

- <a id="r9"></a>**R9** — Esiste il poi type «Avvertenze» (en «Warnings»), con identifier `warnings` e icona `txn-warning`, selezionabile su qualunque POI. Se il POI ha anche altri type, sulla mappa vince «Avvertenze».
  - Verifica: [RestoreGeohubWarningsCommandTest.php](../../../tests/Feature/EcPoi/RestoreGeohubWarningsCommandTest.php) › `crea il type, i quattro avvisi e l\'icona, senza chiamare nessuno`
  - Verifica: [WarningPoiOutputTest.php](../../../tests/Feature/EcPoi/WarningPoiOutputTest.php) › `sulla mappa generale e su quella della traccia è rosso e il suo type vince sugli altri`
- <a id="r10"></a>**R10** — I POI di tipo «Avvertenze» escono in rosso (`#ff0000`) sia in `pois.geojson` sia nei `related_pois` delle tracce.
  - Verifica: [WarningPoiOutputTest.php](../../../tests/Feature/EcPoi/WarningPoiOutputTest.php) › `sulla mappa generale e su quella della traccia è rosso e il suo type vince sugli altri`
- <a id="r11"></a>**R11** — [UX] Un POI di tipo «Avvertenze» con una foto mostra comunque il triangolo sulla mappa della traccia; la foto resta nella scheda del POI.
  - Verifica: [WarningPoiOutputTest.php](../../../tests/Feature/EcPoi/WarningPoiOutputTest.php) › `sulla mappa della traccia la foto non copre il triangolo, ma resta nella scheda`
- <a id="r12"></a>**R12** — [UX] Il testo guida del form spiega la differenza fra il POI «Avvertenze», l'avviso testuale della traccia e le avvertenze fisse.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `avvisi generali e rischi fissi vanno nella traccia`

**Recupero da GeoHub**

- <a id="r13"></a>**R13** — Un command crea i 4 avvisi mancanti (GeoHub 105639, 106276, 105640, 106278) con nome, descrizione, posizione e type, usando dati scritti nel codice e senza chiamare GeoHub.
  - Verifica: [RestoreGeohubWarningsCommandTest.php](../../../tests/Feature/EcPoi/RestoreGeohubWarningsCommandTest.php) › `crea il type, i quattro avvisi e l\'icona, senza chiamare nessuno`
- <a id="r14"></a>**R14** — Lo stesso command crea il type di [R9](#r9) se manca. Rilanciarlo non crea doppioni e non sovrascrive le modifiche della redazione; un avviso che la redazione ha cancellato non viene ricreato.
  - Verifica: [RestoreGeohubWarningsCommandTest.php](../../../tests/Feature/EcPoi/RestoreGeohubWarningsCommandTest.php) › `rilanciato non cambia nulla, nemmeno se un avviso è stato cancellato o modificato`
- <a id="r15"></a>**R15** — Il POI «Ponte tibetano sul rio Nuluttu», già presente, non cambia.
  - Verifica: a mano — agente, 2026-12-28: lanciato il command sul database locale, il POI 1 ha ancora il suo type e `updated_at` del 3/12/2026
- <a id="r19"></a>**R19** — Il command aggiunge `txn-warning` al set di icone dello shard se manca, e si ferma senza creare nulla se non ci riesce.
  - Verifica: [RestoreGeohubWarningsCommandTest.php](../../../tests/Feature/EcPoi/RestoreGeohubWarningsCommandTest.php) › `se l\'icona non si può scrivere si ferma prima di toccare il database`
- <a id="r20"></a>**R20** — L'id GeoHub sta in una chiave propria, non in `out_source_feature_id`, che in Forestas è l'id di Drupal.
  - Verifica: [RestoreGeohubWarningsCommand.php](../../../app/Console/Commands/RestoreGeohubWarningsCommand.php) › `geohub_id`

## Rischi

- **Raggio di 1 km.** Una frana compare su tutti i sentieri entro 1 km, anche se ne interessa uno solo.
  È la regola scelta in call; il punto sulla mappa resta esatto.
- **Zoom.** Sulla mappa generale i POI compaiono solo da un livello di zoom configurato sull'app: da
  lontano il triangolo non si vede.
- **Icona e colore nel frontend.** La stessa icona rossa si vede in `webmapp-app` con i dati di GeoHub
  (traccia 80157). Con i dati di Forestas va provata su dev, dopo il deploy.
- **Triangolo che sparisce alla selezione.** Sulla mappa della traccia un avviso rosso selezionato
  diventa rosso su rosso (`track.related-pois.directive.ts`). Difetto accettato: `webmapp-app` non si
  tocca in questo ticket.
- **Avvisi in un layer.** Il frontend filtra i POI per layer, e un POI nuovo può non averne ancora
  uno: da provare su dev.
- **Avvisi fra i luoghi vicini.** Il POI entra nei `related_pois`: sulla pagina del sentiero di
  WordPress può occupare uno dei tre posti senza sembrare un avviso, finché non si fa quel ticket.
- **Import lanciato a mano.** Non usa il lock dei ricalcoli: se gira insieme a un salvataggio può lasciare
  collegamenti parziali, che `forestas:relink-proximity` rimette a posto.
- **Tornare indietro.** Il codice si ripristina, i dati no: type, 4 avvisi e collegamenti restano, e
  con il codice vecchio quei POI non si cancellano da Nova. Prima del command di [R6](#r6) si esporta
  la pivot.
- **[UX] Cancellare una frana per sbaglio.** Il blocco che proteggeva i POI collegati non c'è più per
  tutti i POI; restano la conferma di Nova e [R18](#r18). I POI non hanno soft delete.

## Out of scope

- Mappa della pagina del sentiero su WordPress, che mostra solo i primi tre POI senza icona: ticket
  separato, da aprire alla fine.
- Catena DEM, che non parte alla creazione di una traccia da Nova: resta com'è.
- Avviso testuale della traccia (`not_accessible`) e API `api/v1/avvisi`.
- Ridurre i `related_pois` a un riferimento al POI: rimandato in call.
- Correzione del triangolo selezionato in `webmapp-app`: eventuale altro ticket.
- Import da Sardegna Sentieri: deprecato, il suo codice non si modifica (oc:9182).

## Moduli toccati

- Ricalcolo: `app/Services/ProximityLinksService.php`, `app/Observers/ProximityObserver.php`,
  `app/Observers/TrailRegistryCodeObserver.php`, `app/Jobs/{RelinkProximityJob,RepublishLinkedTracksJob}.php`,
  `app/Support/{ProximityChange,TrackPublisher}.php`, `app/Nova/Actions/UploadPoiFileWithLinks.php`
- Avvisi: `app/Support/WarningPoi.php`, `app/Services/ForestasGeoJsonService.php`,
  `app/Observers/WarningPoiTypeObserver.php`, `app/Services/InclusivityIconSet.php`, `resources/icons/txn-warning.svg`
- Command: `app/Console/Commands/{RestoreGeohubWarningsCommand,RelinkProximityCommand}.php`
- Modelli e Nova: `app/Models/{EcPoi,EcTrack}.php`, `app/Nova/EcPoi.php`,
  `app/Nova/Concerns/HasMirroredRelations.php`, `app/Providers/AppServiceProvider.php`
- Testi e configurazione: `app/Support/ResourceFieldHelp.php`, `lang/{en,it}.json`, `config/sardegnasentieri.php`
- Documentazione: `CLAUDE.md`, `docs/howto/recuperare-gli-avvisi-di-geohub.md`, quattro pagine di `docs/knowledge/`
- Puntatore di `wm-package`, dopo il merge della sua PR
