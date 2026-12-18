> Ticket: oc:9191
> Stato: chiusa il 2026-12-18 · approvata il 2026-12-18

# Foto già caricate sull'immagine dei layer

## Cosa cambia

Il campo «Immagine» dei layer in Nova ha il pulsante «Add Existing Media», come le immagini di
tracce, POI ed enti. La redazione può mettere su un'area una foto già caricata per un sentiero,
trovarla con la ricerca della libreria, e la foto arriva con la sua didascalia, il suo autore e i
suoi crediti.

## Perché

Il cliente, il 17/12/2026, con la schermata dell'«Update Layer» di «Gerrei e bacini del
Flumendosa» in produzione, dove il campo «Immagine» ha solo «Add New Media»: «Non si riesce ad usare
una foto già inserita per sentieri. Non c'è ricerca tra le risorse foto già inserite. E
nell'inserirla ex novo, non c'è possibilità di inserire alcun metadato (titolo, autore....)».

La ricerca, i campi della foto sul layer e la qualità della foto sul sito sono il lavoro di oc:9190.
Qui resta la prima frase: riusare sul layer una foto dei sentieri.

## Punto di partenza

- Il campo è `Images::make(__('Image'), 'default')` della Resource `Layer` del package
  (`wm-package/src/Nova/Layer.php`), senza `enableExistingMedia()`. La Resource di forestas,
  [Layer.php](../../../app/Nova/Layer.php), lo eredita così com'è.
- Il pulsante su tracce, POI ed enti lo accende forestas: il trait
  [HasForestasMediaFields.php](../../../app/Nova/Concerns/HasForestasMediaFields.php) chiama
  `enableExistingMedia()` sui suoi campi, e
  [config/nova-media-library.php](../../../config/nova-media-library.php) ha
  `enable-existing-media` a `true` (oc:8932). Nel package nessun campo lo chiama.
- La libreria non sposta il file scelto, lo copia sul layer. Le proprietà della copia vengono dalla
  richiesta, che la pagina compila leggendole dal file scelto, per i campi che il campo dichiara:
  didascalia, autore e crediti ci sono sul layer da oc:9190 (`ImageCredits::fields()`).

## Requisiti

- <a id="r1"></a>**R1** — Sul campo «Immagine» di un layer c'è «Add Existing Media»; sul «Logo» no.
  - Verifica: [LayerExistingMediaTest.php](../../../tests/Feature/Nova/LayerExistingMediaTest.php) › `mostra «Add Existing Media» sulla foto del layer, non sul logo`
- <a id="r2"></a>**R2** — La foto scelta arriva sul layer come copia, con didascalia, autore e
  crediti del file scelto; la foto del sentiero resta dov'era.
  - Verifica: [LayerExistingMediaTest.php](../../../tests/Feature/Nova/LayerExistingMediaTest.php) › `tiene didascalia, autore e crediti sulla foto del layer`
  - Verifica: [LayerExistingMediaTest.php](../../../tests/Feature/Nova/LayerExistingMediaTest.php) › `copia sul layer la foto di un sentiero con didascalia, autore e crediti`
  - Verifica: [LayerExistingMediaTest.php](../../../tests/Feature/Nova/LayerExistingMediaTest.php) › `non lascia salvare la foto scelta a chi non entra in Nova`
  - Verifica: a mano — agente, 2026-12-18: Playwright in locale come Editor sul layer 48, la pagina compila didascalia,
    autore e crediti dal file scelto e il salvataggio li tiene (notes.md, «Prove nel browser»)
- <a id="r3"></a>**R3** — La foto scelta arriva al sito: miniature, `config.json` e testata della
  pagina dell'area con il pulsante «Credits foto».
  - Verifica: a mano — agente, 2026-12-18: Playwright in locale come Editor sul layer 48: copia con le miniature,
    `config.json` con `feature_image` e i campi della foto, testata di `/carte/gerrei-e-bacini-del-flumendosa/` con
    la foto, l'alt e il pulsante «Credits foto» (notes.md, «Prove nel browser»)

## Rischi

- **Copia vuota se manca il file originale.** La libreria copia il file senza controllare che ci
  sia: se manca, nasce sul layer una foto di dimensione zero, senza miniature e senza errore. La
  finestra propone tutti i file della tabella `media`, di qualsiasi contenuto e collection. Il
  18/12/2026, controllati uno per uno contro il disco: in produzione 3 su 5.620 non hanno il file
  (due foto e un PDF di tre tracce, creati dall'import del 15/12/2026, con la cartella vuota); su
  UAT (5.695) e dev (5.749) nessuno. In locale molti, perché il MinIO locale non ha tutti i file del
  DB. I tre file di produzione sono in [notes.md](notes.md#bug-trovati).
- **Una copia per ogni scelta.** Il file si duplica sul disco a ogni scelta: è il comportamento
  della libreria già scelto con oc:8932, e la sua pulizia è fuori da oc:9190.

## Out of scope

- La ricerca fra le foto, i campi della foto sul layer e la qualità della foto sul sito: oc:9190.
- Il pulsante nel package: oggi la scelta dei file esistenti la decide forestas, e accenderla nel
  `Layer` del package la porterebbe anche negli altri shard che hanno `enable-existing-media`
  acceso (mpt2).

## Moduli toccati

In questo repo:

- `app/Nova/Layer.php` — `fields()` accende `enableExistingMedia()` sul campo `default` del package
- `app/Nova/Concerns/HasForestasMediaFields.php` — il docblock rimanda al layer
- `tests/Feature/Nova/LayerExistingMediaTest.php` — i test
- `docs/knowledge/9191-foto-gia-caricate-in-nova.md` e la sua riga nel `CLAUDE.md` — dove c'è il pulsante e perché

Nessuna modifica in `wm-package`, oltre a quelle di oc:9190 su cui si appoggia [R2](#r2).
