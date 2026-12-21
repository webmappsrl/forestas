> Ticket: oc:9184
> Stato: chiusa il 2026-12-21 · approvata il 2026-12-21

# Informazioni e modifica di un'immagine

## Cosa cambia

In Nova le forbici sulle foto di tracce, POI ed enti e sull'immagine dei layer aprono il cropper
con la foto, invece di una finestra vuota. La correzione è nel package (vedi
`wm-package/docs/features/9184-informazioni-e-modifica-di-un-immagine/overview.md`). Qui la
adottano i campi foto propri di forestas. Una foto ritagliata conserva i dati dell'import, e un
avviso sotto il campo dice che il ritaglio elimina l'originale.

## Perché

Il cliente segnala tre cose su una foto (ticket del 17/12/2026): la lente non mostra
informazioni, le forbici non fanno niente, la matita apre il form con i campi vuoti.

Verifiche del 21/12/2026, sul DB di produzione in sola lettura:

- **Matita.** Le 3.386 foto importate delle tracce hanno autore e crediti uguali a quelli di
  Drupal: 0 differenze su 3.386. Su 1.343 sono vuoti, ma lo sono anche in Drupal. Le foto con
  `custom_properties` vuoto sono le due dei layer 26 e 49, caricate dal computer il 17/12 alle
  13:15 e alle 13:42, poco prima del ticket. Un file caricato da zero non ha informazioni.
  Decisione del dev: nessuna correzione, si spiega al cliente.
- **Lente.** Per come è fatto il pacchetto apre solo il file in una nuova scheda, su ogni foto.
  Nessuna correzione.
- **Forbici.** Il difetto è la cache del browser con il CORS di S3, descritto nell'overview del
  package. Si corregge.

## Punto di partenza

- Il trait `App\Nova\Concerns\HasForestasMediaFields` costruisce il campo foto di tracce, POI ed
  enti con `Ebess\AdvancedNovaMediaLibrary\Fields\Images`.
- `App\Nova\Layer::fields()` prende i campi del `Layer` del package e accende «Add Existing
  Media» sul campo «Image» (oc:9191).
- `config/nova-media-library.php` ha `default-croppable` a `true`.

## Requisiti

- <a id="r1"></a>**R1** — In Nova, le forbici su una foto salvata di una traccia, di un POI, di un
  ente o sull'immagine di un layer aprono il cropper con la foto visibile, anche dopo che il form
  ha mostrato la miniatura.
  - Verifica: a mano — dev e agente, 2026-12-21: in Chrome sulla traccia locale 759 il cropper mostra la foto; la foto ritagliata tiene chiavi dell'import, crediti e posizione, le altre foto non vengono riscritte
- <a id="r2"></a>**R2** — Il campo foto del trait `HasForestasMediaFields` usa la classe `Images`
  del package. L'immagine dei layer la riceve dal `Layer` del package. Forestas non ha una propria
  copia della correzione.
  - Verifica: [MediaFieldsTest.php](../../../tests/Feature/Nova/MediaFieldsTest.php) › `usa il campo foto del package, con le forbici che funzionano e l'avviso`
  - Verifica: wm-package tests/Feature/Nova/CroppableImagesTest.php › `uses the croppable images field on the package photo fields`
- <a id="r3"></a>**R3** — Una foto importata da Sardegna Sentieri, ritagliata e salvata in Nova,
  resta riconosciuta dall'import come la stessa foto di Drupal: un import successivo non crea un
  doppione e non la sostituisce con l'originale.
  - Verifica: [CroppedPhotoImportTest.php](../../../tests/Feature/Import/CroppedPhotoImportTest.php) › `recognises a cropped imported photo at the next import`
- <a id="r4"></a>**R4** — Sotto il campo delle foto di tracce, POI ed enti e sotto l'immagine dei
  layer, nel form, un testo avvisa che ritagliare o ruotare una foto la sostituisce ed elimina
  l'originale.
  - Verifica: [MediaFieldsTest.php](../../../tests/Feature/Nova/MediaFieldsTest.php) › `usa il campo foto del package, con le forbici che funzionano e l'avviso`
  - Verifica: wm-package tests/Feature/Nova/CroppableImagesTest.php › `uses the croppable images field on the package photo fields` (il layer usa il campo del package)

## Rischi

Quelli ancora aperti sono ripresi in `docs/knowledge/9191-foto-gia-caricate-in-nova.md`.

- **Il ritaglio elimina l'originale**, come fa il pacchetto: l'avviso di [R4](#r4) lo dice al
  redattore. Decisione del dev (21/12/2026): i file originali li ha anche il cliente.
- **Foto scelta con «Add Existing Media» e non ancora salvata**: il ritaglio resta vuoto fino al
  salvataggio (vedi l'overview del package). Va detto nella risposta al cliente: prima si salva,
  poi si ritaglia.

## Out of scope

- Mostrare didascalia, autore e crediti nella lente.
- Compilare le informazioni delle due foto dei layer 26 e 49.
- La miniatura del form da una conversion (decisione del dev, 21/12/2026).
- Archiviare l'originale di una foto ritagliata (decisione del dev, 21/12/2026).

## Moduli toccati

- `app/Nova/Concerns/HasForestasMediaFields.php`
- `tests/Feature/Import/CroppedPhotoImportTest.php` (nuovo), `tests/Feature/Nova/MediaFieldsTest.php`,
  `tests/Feature/Nova/LayerExistingMediaTest.php`
- `wm-package` (puntatore del submodule, dopo il merge del package)
- `docs/features/9184-informazioni-e-modifica-di-un-immagine/`
