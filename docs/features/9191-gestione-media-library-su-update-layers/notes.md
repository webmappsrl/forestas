> Ticket: oc:9191
> Overview approvata il 2026-12-18 · impronta `d399c9110cc0b43f7392ed5c11d523ead99f71f6`

# Notes — Foto già caricate sull'immagine dei layer

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

Nessuna.

## Bug trovati

- **Copia vuota con il file originale assente (solo in locale).** Alla prima prova la foto scelta,
  la 95355, nel MinIO locale non aveva il file: il DB locale ha i record di tutte le 4.716 foto, il
  MinIO solo 3.365 cartelle. La libreria ha creato sul layer una copia di dimensione zero, senza
  miniature e senza errore, e il `config.json` puntava a una miniatura inesistente. La copia è stata
  tolta e la prova rifatta con una foto che ha il file.
- **Tre file mancanti in produzione (di prima di questo lavoro).** Il 18/12/2026, controllati uno
  per uno contro il disco tutti i media che la finestra propone: in produzione 3 su 5.620 non hanno
  il file originale né le miniature, e la loro cartella è vuota; su UAT (5.695) e dev (5.749)
  nessuno, e in nessun ambiente c'è un media di dimensione zero. I tre sono stati creati dall'import
  del 15/12/2026 alle 01:40, con la dimensione registrata nel DB:
  - 304247, l'unica foto della traccia 503 «Arcu Sa Spina - Arcu Su Crabiolu (C 806)»;
  - 304254, l'undicesima foto della galleria della traccia 467 «Monte Olisetzo - Ortueri»;
  - 304226, un allegato PDF della traccia 466.

  Il loro indirizzo sul disco risponde 403 a chiunque, quindi dove sono usati il file non si vede
  già oggi; scelti con «Add Existing Media», darebbero una copia vuota sul layer.

## Decisioni

- **Il pulsante sta in forestas, non nel package** (dev, 18/12/2026). Il pulsante su tracce, POI ed
  enti lo accende già forestas, e nel package nessun campo lo chiama: accenderlo nel `Layer` del
  package lo porterebbe anche a mpt2, che ha `enable-existing-media` acceso.
- **Si accende sul campo del package, non con un campo nuovo.** `App\Nova\Layer::fields()` prende i
  campi del package e chiama `enableExistingMedia()` sul campo `Images` della collection `default`:
  didascalia, autore e crediti restano quelli del package (oc:9190), e il logo resta com'è.

## Test aggiunti dopo la review interna

- `non lascia salvare la foto scelta a chi non entra in Nova` (18/12): Guest e Sus ricevono 403 sul
  salvataggio del layer con un file scelto, e il layer resta senza foto. È fra le verifiche di
  [R2](overview.md#r2); che la pagina legga didascalia, autore e crediti dal file scelto lo prova
  solo il browser, qui sotto, perché il test manda la richiesta già compilata.

## Prove nel browser

Il 18/12/2026, in locale, come Editor (Playwright, Chromium):

- sul layer 48 «Gerrei e bacini del Flumendosa», senza foto come in produzione, c'è un solo
  pulsante «Add Existing Media», sul campo «Immagine»;
- la ricerca «osini serbissi» trova la foto del sentiero, e dopo la scelta la matita mostra
  didascalia, autore e crediti già compilati;
- il salvataggio risponde HTTP 200; la copia ha il file, la miniatura da 400×200 e la conversione da
  1920×1080; il `config.json` rigenerato da Horizon porta `feature_image` e i campi della foto;
- sul WordPress locale collegato allo shard locale, `/carte/gerrei-e-bacini-del-flumendosa/` ha la
  testata con la foto, l'alt dalla didascalia e il pulsante «Credits foto».

La foto resta sul layer 48 del DB locale per la verifica del dev.

## Follow-up

- **I tre file mancanti in produzione** ([Bug trovati](#bug-trovati)): la foto della traccia 503,
  la foto 11 della galleria della traccia 467 e l'allegato PDF della traccia 466 vanno ricaricati in
  Nova. La richiesta va nella risposta al cliente; il ticket, se serve, lo decide il dev a fine
  lavoro (dev, 18/12/2026). Nessun blocco nel codice: proteggerebbe solo questi tre casi.
