> Ticket: oc:9191
> Stato: seguito senza divergenze

# Piano — foto già caricate sull'immagine dei layer

**Obiettivo:** «Add Existing Media» sul campo «Immagine» dei layer, acceso dalla Resource di
forestas.

**Spec:** [overview.md](overview.md)

## Vincoli che valgono per ogni task

- Nessuna modifica nel package per questo ticket: la scelta dei file esistenti resta decisa da
  forestas ([overview.md](overview.md), «Out of scope»).
- Nessun commit durante l'esecuzione: li fa il dev alla chiusura.
- Identificatori in inglese; commenti, docblock e documentazione in italiano.
- Prima di lanciare la suite vanno verificate le condizioni di
  [.claude/rules/test.md](../../../.claude/rules/test.md).

### Task 1: il pulsante sul campo del layer

**File**
- Modifica: `app/Nova/Layer.php`
- Modifica: `app/Nova/Concerns/HasForestasMediaFields.php` (solo il docblock)
- Test: `tests/Feature/Nova/LayerExistingMediaTest.php`

- [x] **Passo 1: scrivi i test** — il pulsante sull'immagine e non sul logo ([R1](overview.md#r1)),
  i campi della foto e la copia con le sue proprietà ([R2](overview.md#r2)).
- [x] **Passo 2: verifica che il test del pulsante fallisca senza la modifica.**
- [x] **Passo 3: `App\Nova\Layer::fields()`** prende i campi del package e chiama
  `enableExistingMedia()` sul solo campo `Images` della collection `default`.
- [x] **Passo 4: test, Pint e PHPStan** sui file toccati, e i test di `tests/Feature/Nova`.

### Task 2: la prova nel browser

- [x] **Passo 1:** come Editor, in locale, sul layer 48 senza foto: «Add Existing Media», ricerca,
  scelta di una foto di un sentiero, campi della foto, salvataggio ([R1](overview.md#r1),
  [R2](overview.md#r2)).
- [x] **Passo 2:** miniature, `config.json` e testata della pagina dell'area sul WordPress locale
  ([R3](overview.md#r3)).
