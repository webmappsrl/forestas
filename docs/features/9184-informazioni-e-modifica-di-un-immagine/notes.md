> Ticket: oc:9184
> Overview approvata il 2026-12-21 · impronta `a862f2a72a6791162fd0a6e8b89c530cc9e384fb`

# Notes — Informazioni e modifica di un'immagine

## Modifiche ai requisiti

## Divergenze dal piano, task per task

- **Task 1 — test nel file esistente.** Il piano prevedeva `ForestasMediaFieldsTest`; il caso
  «un solo campo foto» era già in `MediaFieldsTest`, quindi il test nuovo (campo del package e
  avviso su tracce, POI ed enti) sta lì. Aggiornati anche `MediaFieldsTest` e
  `LayerExistingMediaTest`, che si aspettavano i soli tre campi della foto.
- **Task 2 — niente `Http::assertNothingSent()`.** Il downloader di Spatie non passa dalla facade
  `Http`, quindi quel controllo non avrebbe visto un download. Il test conta le chiamate a un
  downloader finto. Controprova fatta: senza l'id della foto sostituita il test fallisce con 2 foto.
- **Task 3 — verifica nel browser fatta** in locale sulla traccia 759, con il consenso del dev: il
  bucket `wmfe` su MinIO esisteva già (i 404 della prima prova erano file mancanti, non il
  bucket). Il cropper mostra la foto, il form invia `source_media_id`, la foto ritagliata tiene
  chiavi dell'import, didascalia, autore, crediti e posizione. Il dev ha ripetuto la prova con
  esito positivo. La foto di prova resta sulla traccia locale: decisione del dev. Il rischio
  dell'overview sul bucket `wmfe` assente in locale non è vero.
- **Task 3 — non provati nel browser** il ritaglio dell'immagine di un layer e l'assenza delle
  forbici sul logo: li coprono i test PHP del package (`uses the croppable images field…`,
  `removes the scissors…`), non il browser.
- **Task 4 — PHPStan** lanciato su tutto forestas il 21/12/2026, dopo le correzioni della review:
  nessun errore.
- **Review del 21/12/2026** — le correzioni stanno nel package (note del package, «Bug trovati»).
  Ripetuta la prova in Chrome sulla traccia 759: foto ritagliata con le sue proprietà, le altre
  foto non riscritte.

## Bug trovati

## Decisioni

- **2026-12-21 — Niente tag sul ticket** (dev): la proposta dei tag d'ambiente e di contenuto è
  stata saltata.
- **2026-12-21 — Le call non sono state consultate** (dev): `wm-transcript-research` non ha trovato
  la cartella delle call dello scrum su Drive (`RICERCA FALLITA`). Il dev ha confermato che del
  ticket non si è parlato.
- **2026-12-21 — Matita e lente senza correzione** (dev). Verifica in produzione, in sola lettura:
  sulle 3.386 foto importate delle tracce autore e crediti coincidono con Drupal (0 differenze).
  Le foto con `custom_properties` vuote sono le due dei layer 26 e 49, caricate dal computer il
  17/12. Al cliente si spiega che i dati mancanti mancavano già in Drupal.
  - Scartato: mostrare le informazioni nella lente, perché il pacchetto non lo prevede e il dato
    c'è già nella matita.
- **2026-12-21 — Correzione nel package, non solo in forestas** (dev): le forbici sono attive su
  ogni shard (`default-croppable` è `true` di default).
  - Scartato: correggere solo il trait di forestas, che avrebbe lasciato lo stesso difetto in
    maphub, sullo stesso bucket.
- **2026-12-21 — Solo il parametro sull'URL dell'originale** (dev).
  - Scartato: `conversionOnForm('thumbnail_400_200')`, perché una foto appena caricata si vede
    rotta finché la coda non genera la miniatura.
  - Scartato: sostituire la rotta di «Add Existing Media» per ritagliare prima del salvataggio. Si
    ritaglia dopo aver salvato.
- **2026-12-21 — Il ritaglio conserva i dati ma non l'originale** (dev). Le forbici non si
  spengono, perché il cliente le ha viste e le chiede. I dati si conservano con
  `source_media_id`, l'originale no: lo segnala un avviso sotto il campo. Motivo: i file originali
  li ha il cliente, ed è il comportamento standard del pacchetto.
  - Scartato: archiviare l'originale in una collection nascosta, perché il redattore non potrebbe
    ripristinarlo da solo.
- **2026-12-21 — osm2cai2 escluso** (dev): i suoi cinque campi foto propri restano com'è.

## Follow-up

- Le voci aperte sul package (observer a ogni salvataggio, `sha256` delle UGC) sono nelle note
  del package.
