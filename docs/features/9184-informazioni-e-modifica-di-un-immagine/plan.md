> Ticket: oc:9184
> Stato: seguito, con 4 divergenze annotate in notes.md

# Informazioni e modifica di un'immagine — piano (forestas)

> **Per chi esegue:** sub-skill richiesta `superpowers:subagent-driven-development` o
> `superpowers:executing-plans`. **Nessun commit durante l'esecuzione**: i passi «Commit» sono
> istruzioni per la chiusura, e il primo lo fa il dev.

**Obiettivo:** i campi foto propri di forestas usano la classe `Images` del package, e una foto
importata ritagliata resta riconosciuta dall'import.

**Architettura:** la correzione è tutta nel package
(`wm-package/docs/features/9184-informazioni-e-modifica-di-un-immagine/plan.md`). Qui:
- il trait `HasForestasMediaFields` cambia import;
- un test prova [R3](overview.md#r3) con il service di import vero;
- una verifica nel browser prova il JS, che i test PHP non vedono.

**Stack:** Laravel 12, Nova 5.7.6, Pest, PHPStan in CI.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- Si mergia prima il package. Il puntatore di `wm-package` va in un commit suo, nella stessa PR.
- **Prima di lanciare la suite si verifica l'isolamento** (`.claude/rules/test.md`):
  `.env.testing` esiste e punta a `forestas_testing`, e il database esiste. Se non è
  verificabile, non si lancia e si chiede al dev. Nessun test parla con la rete
  (`Http::preventStrayRequests()`).
- Il DB locale contiene dati importati: **nessuna scrittura senza il consenso del dev**, nemmeno
  per la prova nel browser.

## Punti da presidiare in review

1. **Il filtro `withoutPackageImageField()`** riconosce con `instanceof` di `ebess` anche la
   sottoclasse del package: le foto non devono comparire due volte nel form. Test nel Task 1.
2. **Una foto importata, ritagliata e poi reimportata** non deve produrre un doppione né perdere
   il ritaglio. Test nel Task 2.
3. **Il campo `Hidden` arriva davvero dal browser** per una foto ritagliata: lo prova solo il
   Task 3.

---

### Task 1: il trait usa la classe del package — [R2](overview.md#r2), [R4](overview.md#r4)

**File:**
- Modifica: `app/Nova/Concerns/HasForestasMediaFields.php`. Il campo foto diventa
  `Wm\WmPackage\Nova\Fields\Images`; `Files` e `Media` restano di `ebess`;
  `withoutPackageImageField()` continua a filtrare con `instanceof` di `ebess`. Si aggiorna il
  docblock con oc:9184.
- Test: `tests/Feature/Nova/ForestasMediaFieldsTest.php`

- [ ] **Passo 1: test che falliscono**
  - `it('uses the package croppable images field for photos')`: nei campi della Resource `App\Nova\EcTrack`, il campo `default` è un'istanza di `Wm\WmPackage\Nova\Fields\Images` e ha l'avviso `Images::CROP_WARNING` tradotto.
  - `it('shows the photos field once')`: nei campi di `EcTrack` e di `EcPoi` c'è un solo campo con attributo `default`.
- [ ] **Passo 2:** verifica l'isolamento, poi `docker exec php-forestas vendor/bin/pest tests/Feature/Nova/ForestasMediaFieldsTest.php`. Atteso: FAIL.
- [ ] **Passo 3:** cambia l'import del campo foto nel trait.
- [ ] **Passo 4:** rilancia, poi i test esistenti di Layer ed EcTrack in Nova: `docker exec php-forestas vendor/bin/pest tests/Feature/Nova`. Atteso: PASS.
- [ ] **Passo 5 (alla chiusura):** `fix(oc:9184): le foto di tracce, POI ed enti usano il campo Images del package`

### Task 2: una foto ritagliata resta riconosciuta dall'import — [R3](overview.md#r3)

**File:**
- Test: `tests/Feature/Import/CroppedPhotoImportTest.php`

**Interfacce consumate:** `Wm\WmPackage\Nova\Fields\Images::SOURCE_MEDIA_ID`, il formato di
richiesta del Task 2 del package, il metodo pubblico di `SardegnaSentieriMediaSyncService` che
sincronizza una collection (leggerne la firma nel file).

- [ ] **Passo 1: test che fallisce** — `it('recognises a cropped imported photo at the next import')`:
  1. una `EcTrack` con una foto creata come la crea l'import (custom properties con
     `sardegnasentieri_import`, `sardegnasentieri_source_url` = `https://www.sardegnasentieri.it/sites/default/files/a.jpg`, `author`, `credits`);
  2. il fill del campo foto del trait, con un `UploadedFile::fake()->image('a.jpg')` e
     `source_media_id` = l'id della foto;
  3. la sync dell'import con lo stesso elemento (`url`, `autore`, `credits`, `order`), con
     `Http::fake()` sull'URL.

  Attesi: la traccia ha **una** foto, è quella ritagliata (stesso `id` del passo 2) e
  `Http::assertNothingSent()`.
- [ ] **Passo 2:** lancia. Atteso: PASS se il Task 2 del package è già fatto. Il test serve a
  provarlo sul codice di forestas. Se fallisce, è un bug da annotare in `notes.md`.
- [ ] **Passo 3 (alla chiusura):** `test(oc:9184): una foto importata ritagliata non si duplica al reimport`

### Task 3: verifica nel browser — [R1](overview.md#r1)

Il JS del pacchetto si prova solo nel browser: l'apertura del cropper e l'invio di
`source_media_id` per la foto ritagliata. In locale il bucket `wmfe` di MinIO non c'è.

- [ ] **Passo 1:** chiedi al dev il consenso a scrivere in locale. Servono: il bucket `wmfe` su
  MinIO, se manca; una foto di prova su una traccia di prova; la rimozione di entrambe alla fine.
  Senza consenso, la verifica si fa sull'ambiente dev dopo il deploy, con il dev.
- [ ] **Passo 2:** in Nova locale, form di modifica di una traccia con una foto jpeg:
  - le forbici aprono il cropper con la foto visibile, e la console non ha errori CORS;
  - ritaglia e salva: il media nuovo ha le `custom_properties` della foto vecchia (query `SELECT`)
    e nessuna `source_media_id`;
  - l'avviso è sotto il campo.
- [ ] **Passo 3:** ripeti le forbici sull'immagine di un layer, e controlla che il logo non le
  abbia.
- [ ] **Passo 4:** annota l'esito in `notes.md`, alla sezione «Prove nel browser», e rimuovi i
  dati di prova.

### Task 4: puntatore del submodule e PHPStan

- [ ] **Passo 1:** `docker exec php-forestas vendor/bin/phpstan analyse` sui file toccati. Atteso:
  nessun errore nuovo.
- [ ] **Passo 2 (alla chiusura, dopo il merge del package):** commit del solo puntatore di `wm-package` — `chore(oc:9184): puntatore di wm-package con il ritaglio corretto`
