# Foto già caricate in Nova («Add Existing Media»)

> Lavori d'origine: oc:8932 (tracce, POI ed enti), oc:9191 (immagine dei layer) e oc:9184 (ritaglio). Artefatti in
> `docs/features/9191-gestione-media-library-su-update-layers/`. La ricerca dei file è del package:
> `wm-package/docs/knowledge/media-e-avatar.md`, «Ricerca delle foto» (oc:9190).

- **Dove c'è il pulsante**: immagini, documenti e video di tracce, POI ed enti (trait
  `HasForestasMediaFields`) e il campo «Immagine» dei layer (`App\Nova\Layer::fields()`); il logo dei
  layer no. Lo mostra solo `enable-existing-media` di `config/nova-media-library.php`, acceso qui.
- **Sta in forestas, non nel package.** Nel package nessun campo chiama `enableExistingMedia()`, e
  accenderlo sul `Layer` del package lo porterebbe anche a mpt2, che ha `enable-existing-media`
  acceso (decisione del dev, 18/12/2026).
- **La libreria copia il file, non lo collega**: il layer ha un suo media, con la didascalia, l'autore
  e i crediti che la pagina copia dal file scelto. Correggerli sul layer non cambia la foto del
  sentiero, e viceversa.
- **Chi entra in Nova può salvare la foto scelta**; Guest e Sus ricevono 403
  (`tests/Feature/Nova/LayerExistingMediaTest.php`).
- **Dopo il salvataggio il `config.json` si rigenera da solo**, con l'osservatore dei media dei layer
  del package (oc:9190): la foto arriva in `feature_image` e i suoi campi in `media[].custom_properties`.
- **Una foto scelta così si ritaglia dopo il salvataggio**: prima il cropper resta vuoto. Il
  ritaglio elimina l'originale (lo avvisa il testo sotto il campo) e passa alla foto nuova le
  proprietà della vecchia, comprese le chiavi dell'import: un import successivo la riconosce e non
  crea un doppione (oc:9184, `tests/Feature/Import/CroppedPhotoImportTest.php`). Il meccanismo è
  del package: `wm-package/docs/knowledge/media-e-avatar.md`, «Ritaglio delle foto».
- **Nessuna immagine è obbligatoria**: una traccia si salva anche senza foto. Renderne obbligatoria
  almeno una, chiesto in oc:9183, non si fa (decisione del dev, 18/12/2026).
