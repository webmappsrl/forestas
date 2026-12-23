> Ticket: oc:9162
> Stato: seguito, con 6 divergenze annotate in notes.md

# Testi guida sotto i campi del sentiero — piano di implementazione

> **Per chi esegue:** usare superpowers:executing-plans o superpowers:subagent-driven-development, un task alla volta.

**Obiettivo:** ogni campo compilabile o in sola lettura del form Nova di `EcTrack` ha un help breve, in italiano e inglese.

**Architettura:** una classe, `App\Support\TrackFieldHelp`, tiene l'elenco attributo → testo. `App\Nova\EcTrack::fields()` compone i campi come oggi e alla fine li passa a `TrackFieldHelp::apply()`, che scende in panel, tab e campi traducibili. `wm-package` non si tocca.

**Stack:** Laravel 12, PHP 8.4, Nova 5.7, Pest.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- **Nessun commit, `git add` o push durante l'esecuzione**: i messaggi di commit qui sotto sono solo testo, il primo commit lo fa il dev. `overview.md` non si modifica: un requisito che cambia va in `notes.md`.
- Identificatori in inglese; commenti e documentazione in italiano.
- `wm-package` non si modifica ([R11](overview.md#r11)). Campi, ordine, regole e valori salvati non cambiano ([R12](overview.md#r12)).
- Al massimo 160 caratteri per help, in ogni lingua, dopo aver sostituito `:min` e `:max` ([R14](overview.md#r14)).
- Gli help sono testo semplice, senza tag: Nova li stampa come HTML.
- **Prima di lanciare i test**: `.env.testing` esiste con `DB_DATABASE=forestas_testing` e `SCOUT_DRIVER=collection`, il database `forestas_testing` esiste (verificato il 23/12/2026). Se non è più così, fermarsi.

## Casi a rischio, ciascuno con il suo test

1. Campo traducibile: nel form esistono solo le copie `translations_<attributo>_<lingua>`, create nel costruttore. L'help sull'originale non si vedrebbe.
2. Help che resta senza campo perché il package rinomina un attributo.
3. Database senza classificazioni, come in CI: il controllo passerebbe a vuoto.
4. «Immagini»: `Images::help()` accoda da sé l'avviso sul ritaglio, che non va perso né ripetuto.
5. Famiglia creata in Nova dopo questo lavoro: nessun help e nessun errore ([R13](overview.md#r13)).

---

### Task 1: elenco dei testi

**File:**
- Creare: `app/Support/TrackFieldHelp.php`
- Modificare: `lang/it.json`, `lang/en.json`, `app/Nova/EcTrack.php`
- Test: `tests/Feature/Nova/TrackFieldHelpTest.php`

**Interfacce prodotte:**
- `App\Nova\EcTrack::INCLUSIVITY_TEXT_MAX_LENGTH = 30`, costante pubblica usata dalle due regole `max:` e dagli help ([R4](overview.md#r4))
- `TrackFieldHelp::texts(): array<string, string>`: attributo del campo → testo nella lingua corrente

Realizza [R3](overview.md#r3)–[R10](overview.md#r10) e [R14](overview.md#r14).

- [ ] **Passo 1: test che falliscono**

```php
it('tiene ogni help entro 160 caratteri e lo traduce', function () {
    app()->setLocale('en');
    $english = TrackFieldHelp::texts();
    app()->setLocale('it');
    $italian = TrackFieldHelp::texts();

    expect(array_keys($italian))->toBe(array_keys($english));
    foreach ($italian as $attribute => $text) {
        expect(mb_strlen($text))->toBeLessThanOrEqual(160, $attribute)
            ->and(mb_strlen($english[$attribute]))->toBeLessThanOrEqual(160, $attribute)
            ->and($text)->not->toBe($english[$attribute], $attribute)
            ->and($text)->not->toMatch('/:(min|max)\b/', $attribute);
    }
});

it('prende limiti e intervalli dalla fonte della validazione', function () {
    app()->setLocale('it');
    config(['forestas.inclusivity_ranges.physical' => ['min' => 7, 'max' => 77]]);
    $texts = TrackFieldHelp::texts();

    expect($texts['forestas_inclusivity_physical'])->toContain('Da 7 a 77')
        ->and($texts['properties->forestas->inclusivity_independent_use'])
        ->toContain('Massimo '.EcTrackResource::INCLUSIVITY_TEXT_MAX_LENGTH.' caratteri');
});
```

- [ ] **Passo 2:** `docker exec php-forestas vendor/bin/pest --filter=TrackFieldHelp` → FAIL, classe non trovata.
- [ ] **Passo 3:** scrivere `texts()` con le 63 voci della tabella «Testi». La chiave di `__()` è il testo inglese; `:min` e `:max` arrivano da `config('forestas.inclusivity_ranges.*')` e dalla costante. Aggiungere le voci a `lang/en.json` (uguali alla chiave) e `lang/it.json`, solo dove mancano: il testo di `walkability_note` è già nel package.
- [ ] **Passo 4:** stesso comando → PASS.

Commit (testo): `feat(oc:9162): testi guida dei campi del sentiero`

### Task 2: help applicati al form

**File:**
- Modificare: `app/Support/TrackFieldHelp.php`, `app/Nova/EcTrack.php`, `lang/it.json`, `lang/en.json`
- Test: `tests/Feature/Nova/TrackFieldHelpTest.php`, `tests/Feature/Nova/InclusivityActivitiesSaveTest.php`, `tests/Feature/Nova/MediaFieldsTest.php`

**Interfacce:** consuma `texts()`; produce `TrackFieldHelp::apply(array $fields): array`, che restituisce gli stessi oggetti nello stesso ordine.

Realizza [R1](overview.md#r1), [R2](overview.md#r2), [R9](overview.md#r9), [R11](overview.md#r11), [R12](overview.md#r12), [R13](overview.md#r13).

- [ ] **Passo 1: test che falliscono.** Il `beforeEach` è quello di `EcTrackInclusivityFieldsTest.php` (App con `IMPORT_APP_ID` e `sardegnasentieri:configure-taxonomy-terms`). La traccia ha `properties` non vuoto, altrimenti il pannello «Proprietà» non compare. L'helper `trackFormFields(EcTrackResource $resource): array` appiattisce panel e tab, sostituisce ogni `NovaTabTranslatable` con i suoi `data`, tiene i campi con `showOnUpdate` ed esclude `ID`, `Heading`, `BelongsToMany` e `MorphToMany`.

```php
it('mette un help su ogni campo del form', function () {
    $missing = array_filter(trackFormFields($this->resource), fn ($field) => blank($field->helpText));

    expect(array_map(fn ($field) => $field->attribute, $missing))->toBe([]);
});

it('non ha help rimasti senza campo', function () {
    $attributes = array_map(
        fn ($field) => preg_replace('/^translations_(.+)_[a-z]{2}$/', '$1', $field->attribute),
        trackFormFields($this->resource)
    );

    expect(array_values(array_diff(array_keys(TrackFieldHelp::texts()), $attributes)))->toBe([]);
});

it('lascia senza help una famiglia creata da Nova', function () {
    TaxonomyTerm::create(['identifier' => 'tassonomia-nuova', 'name' => ['it' => 'Nuova']]);
    $field = collect(trackFormFields(new EcTrackResource($this->track)))->firstWhere('attribute', 'taxonomy_tassonomia_nuova');

    expect($field)->not->toBeNull()->and($field->helpText)->toBeNull();
});

it('tiene una volta sola l\'avviso sul ritaglio delle foto', function () {
    $field = collect(trackFormFields($this->resource))->firstWhere('attribute', 'default');

    expect($field->helpText)->toStartWith(TrackFieldHelp::texts()['default'])
        ->and(substr_count($field->helpText, __(WmImages::CROP_WARNING)))->toBe(1);
});

it('non cambia gli help dei POI', function () {
    $help = TrackFieldHelp::texts()['name'];
    $names = array_filter(trackFormFields(new EcPoiResource(new EcPoi)), fn ($field) => $field->helpText === $help);

    expect($names)->toBe([]);
});
```

- [ ] **Passo 2:** `docker exec php-forestas vendor/bin/pest --filter=TrackFieldHelp` → i test nuovi FAIL.
- [ ] **Passo 3:** scrivere `apply()`: su un `Panel` (anche `TabsGroup`) ripete su `->data`; su un `NovaTabTranslatable` ripete su `->data`, ricavando l'attributo originale da `meta['locale']`; sugli altri campi chiama `->help()` se l'attributo è nell'elenco. Relazioni e campi fuori elenco restano intatti.
- [ ] **Passo 4:** in `EcTrack::fields()` avvolgere l'array restituito con `TrackFieldHelp::apply([...])`. Togliere `withInclusivityActivitiesHelp()`, la costante `ACTIVITIES_FIELD` e i due `->help()` di messaggio dell'avviso e nota di validazione: ora stanno nell'elenco. Togliere da `lang/*.json` le chiavi che nessuno usa più.
- [ ] **Passo 5:** aggiornare i testi attesi nei due test esistenti: quello delle attività in `InclusivityActivitiesSaveTest.php`; quello delle immagini in `MediaFieldsTest.php`, che per la traccia deve ora **contenere** l'avviso sul ritaglio invece di coincidere.
- [ ] **Passo 6:** `docker exec php-forestas vendor/bin/pest tests/Feature/Nova tests/Unit/TranslationKeysTest.php` → PASS.

Commit (testo): `feat(oc:9162): help su tutti i campi del form del sentiero`

### Task 4: help su POI ed enti

> Aggiunto il 2026-12-23, dopo i task 1 e 2: il dev vuole gli help anche su `EcPoi` ed `Ente` ([notes.md](notes.md#modifiche-ai-requisiti)). Si esegue prima del task 3.

**File:**
- Rinominare: `app/Support/TrackFieldHelp.php` → `app/Support/ResourceFieldHelp.php`; `tests/Feature/Nova/TrackFieldHelpTest.php` → `tests/Feature/Nova/ResourceFieldHelpTest.php`
- Modificare: `app/Nova/EcTrack.php`, `app/Nova/EcPoi.php`, `app/Nova/Ente.php`, `lang/it.json`, `lang/en.json`

**Interfacce:** `ResourceFieldHelp::trackTexts()`, `poiTexts()`, `enteTexts()`: `array<string, string>`; `ResourceFieldHelp::apply(array $fields, array $texts): array`. Nuova costante `App\Nova\Ente::SLUG_MAX_LENGTH = 255`, usata da regola e help; il numero di foto del PDF viene da `ForestasPrintSheet::POI_PHOTOS`.

- [ ] **Passo 1:** estendere i test alle tre Resource con un dataset (Resource, testi): nessun campo del form senza help, nessun help senza campo, testo giusto sotto ogni campo, 160 caratteri e traduzione, avviso sul ritaglio una volta sola. Il test «non cambia gli help dei POI» si toglie: il requisito è cambiato.
- [ ] **Passo 2:** `docker exec php-forestas vendor/bin/pest --filter=ResourceFieldHelp` → i casi di POI ed enti FAIL.
- [ ] **Passo 3:** scrivere i testi delle tabelle «Testi dei POI» e «Testi degli enti» e avvolgere i campi di `EcPoi::fields()` ed `Ente::fields()` con `apply()`. «Mostra immagine sulla mappa» e «Globale» tengono l'help del package.
- [ ] **Passo 4:** `docker exec php-forestas vendor/bin/pest tests/Feature/Nova tests/Unit/TranslationKeysTest.php` → PASS.

Commit (testo): `feat(oc:9162): help su tutti i campi di POI ed enti`

### Task 3: controllo finale

- [ ] **Passo 1:** `composer format`, poi `docker exec php-forestas composer check` → tutto verde.
- [ ] **Passo 2:** aprire in locale il form di modifica di un sentiero, in italiano e in inglese, senza salvare. Controllare: help sotto «Nome» in ogni lingua, sotto un campo di ogni tab, sotto «Immagini» e «Blocchi Dettaglio»; form ancora leggibile.
- [ ] **Passo 3:** scrivere in `notes.md` i significati da far confermare a Forestas (elenco qui sotto).

---

## Testi

> ⚠️ Alcuni testi sono cambiati con la review: vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task).

`:min`, `:max` sono sostituiti a runtime.

| Attributo | Italiano | Inglese |
|---|---|---|
| `name` | Il nome del percorso. È il titolo su sito, PDF, app e webapp, e si trova con la ricerca. | The route name. It is the title on website, PDF, app and webapp, and the search finds it. |
| `app` | L'app in cui esce il percorso. Forestas ne ha una sola. | The app the route is published in. Forestas has only one. |
| `user` | L'utente di Nova a cui appartiene il percorso. L'ente che lo gestisce si collega invece in «Enti». | The Nova user who owns the route. The body that manages it is linked under «Enti» instead. |
| `geometry` | Il tracciato sulla mappa. Da qui si calcolano distanza, quote, durate e zone. | The route on the map. Distance, elevations, durations and zones are calculated from it. |
| `taxonomy_route_type` | Sentiero, itinerario o cammino. Decide quali sezioni mostra la pagina sul sito e l'intestazione del PDF. | Trail, itinerary or walk. It decides which sections the website page shows and the PDF heading. |
| `taxonomy_itinerary_type` | Il tema del percorso, solo per itinerari e cammini. Sul sito serve ai filtri e, per i cammini, è il «Tematismo». | The route theme, only for itineraries and walks. The website uses it in the filters and, for walks, as «Theme». |
| `taxonomy_warnings` | Pericoli e disagi da segnalare a chi cammina. Sul sito stanno in «Attività e avvertenze». | Dangers and nuisances walkers should know about. On the website they are under «Activities and warnings». |
| `legacy_taxonomy_activities` | Come si può percorrere. «Sentieri accessibili» e «Sentieri per tutti» si assegnano da sole in base ai dati del tab Inclusività. | How it can be travelled. Accessible trails and Trails for everyone are assigned automatically from the data in the Inclusivity tab. |
| `taxonomy_primary_activity` | La principale fra le attività scelte sopra. Per i sentieri nati da una domanda del SUS si sceglie all'approvazione. | The main one among the activities chosen above. For trails created from a SUS application it is chosen on approval. |
| `taxonomy_hiking_difficulty` | Scala CAI: T turistico, E escursionistico, EE per esperti, EEA con attrezzatura. Si vede su sito e PDF. | CAI scale: T tourist, E hiking, EE for experts, EEA with equipment. Shown on website and PDF. |
| `taxonomy_mtb_difficulty` | Scala CAI: TC turistico, MC medie, BC buone, OC ottime capacità tecniche, EC estremo. Si vede su sito e PDF. | CAI scale: TC tourist, MC average, BC good, OC excellent technical skills, EC extreme. Shown on website and PDF. |
| `taxonomy_horse_difficulty` | Quanto è difficile a cavallo. Si vede su sito e PDF. | How difficult it is on horseback. Shown on website and PDF. |
| `taxonomy_nordic_walking_difficulty` | Quanto è impegnativo per il Nordic Walking. Si vede su sito e PDF. | How demanding it is for Nordic Walking. Shown on website and PDF. |
| `taxonomy_soft_mobility_difficulty` | Quanto è difficile per la mobilità dolce. Si vede su sito e PDF. | How difficult it is for soft mobility. Shown on website and PDF. |
| `taxonomy_educational_trails_difficulty` | Quanto è impegnativo come sentiero didattico. Si vede su sito e PDF. | How demanding it is as an educational trail. Shown on website and PDF. |
| `taxonomy_inclusivity_difficulty` | AT accessibile turistico, AE escursionistico, AEE per esperti. Si vede su sito e PDF e assegna «Sentieri accessibili». | AT accessible for tourists, AE for hikers, AEE for expert hikers. Shown on website and PDF, it assigns Accessible trails. |
| `taxonomy_inclusivity_disabilities` | Per quali disabilità il percorso è adatto. Accende le icone su sito e PDF e assegna «Sentieri accessibili». | Which disabilities the route suits. It turns on the icons on website and PDF and assigns Accessible trails. |
| `forestas_inclusivity_physical` | Da :min a :max: accessibilità fisica del percorso. «Sentiero per tutti» compare su sito e PDF solo con tutti e tre i punteggi. | From :min to :max: physical accessibility of the route. «Trail for everyone» appears on website and PDF only with all three scores. |
| `forestas_inclusivity_aids` | Da :min a :max: presenza di ausili. «Sentiero per tutti» compare su sito e PDF solo con tutti e tre i punteggi. | From :min to :max: available aids. «Trail for everyone» appears on website and PDF only with all three scores. |
| `forestas_inclusivity_digital` | Da :min a :max: accessibilità digitale. «Sentiero per tutti» compare su sito e PDF solo con tutti e tre i punteggi. | From :min to :max: digital accessibility. «Trail for everyone» appears on website and PDF only with all three scores. |
| `properties->forestas->inclusivity_independent_use` | Se e come si percorre senza aiuto. Si vede su sito e PDF solo con tutti e tre i punteggi. Massimo :max caratteri. | Whether and how it can be used without help. Shown on website and PDF only with all three scores. Maximum :max characters. |
| `properties->forestas->inclusivity_assistance` | Quale aiuto si trova sul percorso. Si vede su sito e PDF solo con tutti e tre i punteggi. Massimo :max caratteri. | What help is available on the route. Shown on website and PDF only with all three scores. Maximum :max characters. |
| `validation_status` | A che punto è la pratica nel catasto. Le condizioni del terreno vanno in «Percorribilità», qui sotto. Si vede su sito e PDF. | Where the trail registry procedure stands. Ground conditions go under «Walkability», below. Shown on website and PDF. |
| `validation_note` | Perché lo stato è cambiato: resta nello storico, con il tuo nome e la data. | Why the status changed: it stays in the history, with your name and the date. |
| `walkability_status` | Le condizioni del terreno. La pratica nel catasto va in «Validazione», qui sopra. Si vede su sito e PDF. | Ground conditions. The trail registry procedure goes under «Trail validation», above. Shown on website and PDF. |
| `walkability_note` | Cosa hai visto sul terreno: resta nello storico, con il tuo nome e la data. | What you saw on the ground: it stays in the history, with your name and the date. |
| `properties->not_accessible` | Mostra l'avviso su sito, PDF, app e webapp. Se lo spegni il messaggio resta salvato, ma non si vede. | Shows the notice on website, PDF, app and webapp. If you turn it off the message stays saved but is not shown. |
| `properties->not_accessible_message` | Cosa succede e in quale tratto. Senza messaggio in italiano l'avviso non compare né sul sito né nel PDF. | What is happening and where. Without an Italian message the notice appears neither on the website nor in the PDF. |
| `properties->config_detail` | Blocchi con titolo e testo, per esempio uno per tappa. Sul sito sono la «Descrizione tappe (roadbook)»; si vedono anche su app e webapp. | Blocks with title and text, for example one per stage. On the website they are the «Stage description (roadbook)»; also on app and webapp. |
| `forestas_registry_code` | Il codice del catasto, arrivato dal vecchio sito. Non si modifica qui. Si vede su sito e PDF. | The trail registry code, imported from the old website. It cannot be edited here. Shown on website and PDF. |
| `forestas_survey_date` | Quando il percorso è stato rilevato. Arriva dal vecchio sito e non si modifica qui. Si vede su sito e PDF. | When the route was surveyed. Imported from the old website, it cannot be edited here. Shown on website and PDF. |
| `properties->sardegnasentieri_id` | Il numero del percorso sul vecchio sito. Arriva dall'import e non si modifica qui. | The route number on the old website. It comes from the import and cannot be edited here. |
| `properties->forestas->source_id` | Il numero con cui l'import riconosce il percorso sul vecchio sito. Non si modifica qui. | The number the import uses to recognise the route on the old website. It cannot be edited here. |
| `properties->forestas->url` | L'indirizzo del percorso sul vecchio sito. Serve a portare chi lo usa alla pagina nuova. Non si modifica qui. | The route address on the old website. It takes whoever uses it to the new page. It cannot be edited here. |
| `properties->forestas->updated_at` | L'ultima modifica sul vecchio sito, non in Nova. Non si modifica qui. | The last change on the old website, not in Nova. It cannot be edited here. |
| `properties->forestas->created_at` | Quando è stato creato sul vecchio sito, non in Nova. Non si modifica qui. | When it was created on the old website, not in Nova. It cannot be edited here. |
| `properties->forestas->info_utili` | Le «Informazioni utili» del sito. Arrivano dal vecchio sito e non si modificano qui. | The «Useful information» on the website. Imported from the old website, it cannot be edited here. |
| `default` | La prima è la foto principale. Didascalia, autore e crediti si scrivono aprendo la foto e si vedono sul sito. | The first one is the main photo. Caption, author and credits are written by opening the photo and appear on the website. |
| `attachments` | Documenti utili, per esempio PDF. Sul sito stanno in «Allegati». | Useful documents, for example PDFs. On the website they are under «Attachments». |
| `videos` | File video. Sul sito stanno in «Allegati», dopo i documenti. | Video files. On the website they are under «Attachments», after the documents. |
| `properties->description` | Il testo che presenta il percorso. Si vede su sito, app e webapp, non nel PDF. | The text that introduces the route. Shown on website, app and webapp, not in the PDF. |
| `properties->related_url` | Link utili: a sinistra il testo da mostrare, a destra l'indirizzo completo. Sul sito stanno in «Collegamenti». | Useful links: the text to show on the left, the full address on the right. On the website they are under «Links». |
| `properties->dem_data->round_trip` | Calcolato dal modello del terreno: non va compilato. Non si vede da nessuna parte e il prossimo ricalcolo lo sovrascrive. | Calculated from the terrain model: do not fill it in. It is not shown anywhere and the next recalculation overwrites it. |
| `properties->manual_data->ascent` | In metri. Se compilato, sostituisce il valore calcolato. Si vede su sito, PDF, app e webapp. | In metres. If filled in, it replaces the calculated value. Shown on website, PDF, app and webapp. |
| `properties->manual_data->ele_max` | In metri. Se compilato, sostituisce il valore calcolato. Si vede su sito, PDF, app e webapp. | In metres. If filled in, it replaces the calculated value. Shown on website, PDF, app and webapp. |
| `properties->manual_data->ele_min` | In metri. Se compilato, sostituisce il valore calcolato. Si vede su sito, PDF, app e webapp. | In metres. If filled in, it replaces the calculated value. Shown on website, PDF, app and webapp. |
| `properties->manual_data->descent` | In metri. Se compilato, sostituisce il valore calcolato. Si vede su sito, app e webapp. | In metres. If filled in, it replaces the calculated value. Shown on website, app and webapp. |
| `properties->manual_data->ele_from` | In metri. Se compilato, sostituisce il valore calcolato. Si vede su app e webapp. | In metres. If filled in, it replaces the calculated value. Shown on app and webapp. |
| `properties->manual_data->ele_to` | In metri. Se compilato, sostituisce il valore calcolato. Si vede su app e webapp. | In metres. If filled in, it replaces the calculated value. Shown on app and webapp. |
| `properties->manual_data->distance` | In km. Se compilato, sostituisce il valore calcolato. Si vede su sito, PDF, app e webapp. | In km. If filled in, it replaces the calculated value. Shown on website, PDF, app and webapp. |
| `properties->manual_data->duration_forward` | In minuti. Se compilato, sostituisce il valore calcolato. Si vede su sito, PDF, app e webapp. | In minutes. If filled in, it replaces the calculated value. Shown on website, PDF, app and webapp. |
| `properties->manual_data->duration_backward` | In minuti. Se compilato, sostituisce il valore calcolato. Si vede su app e webapp. | In minutes. If filled in, it replaces the calculated value. Shown on app and webapp. |
| `properties->dem_data->duration_forward_bike` | Calcolata, non si vede e il prossimo ricalcolo la sovrascrive. Per correggere la durata usa «Durata andata». | Calculated, not shown, and the next recalculation overwrites it. To correct the duration use «Duration Forward». |
| `properties->dem_data->duration_backward_bike` | Calcolata, non si vede e il prossimo ricalcolo la sovrascrive. Per correggere la durata usa «Durata ritorno». | Calculated, not shown, and the next recalculation overwrites it. To correct the duration use «Duration Backward». |
| `properties->dem_data->duration_forward_hiking` | Calcolata, non si vede e il prossimo ricalcolo la sovrascrive. Per correggere la durata usa «Durata andata». | Calculated, not shown, and the next recalculation overwrites it. To correct the duration use «Duration Forward». |
| `properties->dem_data->duration_backward_hiking` | Calcolata, non si vede e il prossimo ricalcolo la sovrascrive. Per correggere la durata usa «Durata ritorno». | Calculated, not shown, and the next recalculation overwrites it. To correct the duration use «Duration Backward». |
| `properties->excerpt` | Un riassunto di una o due frasi. Si vede in cima alla pagina su app e webapp, e si trova con la ricerca. | A one or two sentence summary. Shown at the top of the page on app and webapp, and the search finds it. |
| `properties->ref` | Il codice breve del percorso. Sul sito e nel PDF sta accanto al nome, e si trova con la ricerca. | The short route code. It is next to the name on website and PDF, and the search finds it. |
| `properties->from` | La località di partenza. Si vede su sito, PDF, app e webapp. | The starting place. Shown on website, PDF, app and webapp. |
| `properties->via` | Una località intermedia fra partenza e arrivo. Si vede solo nel PDF. | A place between start and end. Shown only in the PDF. |
| `properties->to` | La località di arrivo. Si vede su sito, PDF, app e webapp. | The end place. Shown on website, PDF, app and webapp. |
| `properties->geohub_id` | Numero automatico di Geohub, la piattaforma precedente. Non va modificato a mano. | Automatic number from Geohub, the previous platform. Do not edit it by hand. |
| `properties->taxonomy_where` | Comuni e aree calcolati dalla geometria. Non va modificata a mano: il prossimo ricalcolo la sovrascrive. | Municipalities and areas calculated from the geometry. Do not edit it by hand: the next recalculation overwrites it. |

## Testi dei POI

| Attributo | Italiano | Inglese |
|---|---|---|
| `name` | Il nome del punto di interesse. È il titolo su sito, PDF, app e webapp, e si trova con la ricerca. | The name of the point of interest. It is the title on website, PDF, app and webapp, and the search finds it. |
| `app` | L'app in cui esce il punto di interesse. Forestas ne ha una sola. | The app the point of interest is published in. Forestas has only one. |
| `user` | L'utente di Nova a cui appartiene il punto di interesse. | The Nova user who owns the point of interest. |
| `geometry` | La posizione sulla mappa. Da qui si ricavano comuni, aree e percorsi vicini. | The position on the map. Municipalities, areas and nearby routes are worked out from it. |
| `legacy_taxonomy_poi_types` | Che cosa c'è in questo punto. Si vede su sito, PDF, app e webapp; con più tipologie il PDF mostra solo la prima. | What is at this point. Shown on website, PDF, app and webapp; with several types the PDF shows only the first one. |
| `legacy_taxonomy_activities` | Le attività legate a questo punto. Servono ai filtri di app e webapp: non si vedono su sito e PDF. | The activities linked to this point. They are used by the app and webapp filters: not shown on website and PDF. |
| `properties->config_detail` | Blocchi con titolo e testo. Si vedono su app e webapp, non sul sito né nel PDF. | Blocks with title and text. Shown on app and webapp, not on the website or in the PDF. |
| `properties->description` | Il testo che presenta il punto di interesse. Si vede su sito, app e webapp, non nel PDF. | The text that introduces the point of interest. Shown on website, app and webapp, not in the PDF. |
| `properties->contact_email` | Si vede su app e webapp, in «Informazioni». Non compare sul sito né nel PDF. | Shown on app and webapp, under «Informazioni». It is not on the website or in the PDF. |
| `properties->contact_phone` | Più numeri si separano con una virgola. Si vede su app e webapp, in «Informazioni». Non compare sul sito né nel PDF. | Separate several numbers with a comma. Shown on app and webapp, under «Informazioni». It is not on the website or in the PDF. |
| `properties->opening_hours` | Non si vede da nessuna parte: se gli orari servono al pubblico, scrivili nella descrizione. | It is not shown anywhere: if the public needs the opening hours, write them in the description. |
| `properties->addr_locality` | Il paese o la località. Si vede su app e webapp solo se l'indirizzo completo è vuoto. | The town or place. Shown on app and webapp only if the complete address is empty. |
| `properties->addr_housenumber` | Non si vede da nessuna parte: scrivi il numero civico nell'indirizzo completo. | It is not shown anywhere: write the house number in the complete address. |
| `properties->related_url` | Link utili: a sinistra il testo da mostrare, a destra l'indirizzo completo. Sul sito stanno in «Collegamenti». | Useful links: the text to show on the left, the full address on the right. On the website they are under «Links». |
| `properties->addr_complete` | Via, numero e località. Si vede su app e webapp, in «Informazioni». Non compare sul sito né nel PDF. | Street, number and place. Shown on app and webapp, under «Informazioni». It is not on the website or in the PDF. |
| `properties->out_source_feature_id` | Il numero del punto di interesse sul vecchio sito. Arriva dall'import e non si modifica qui. | The number of the point of interest on the old website. It comes from the import and cannot be edited here. |
| `properties->forestas->codice` | Il codice del punto di interesse. Si vede solo nel PDF. | The code of the point of interest. Shown only in the PDF. |
| `properties->forestas->come_arrivare` | Come raggiungere il punto. Si vede sul sito. Arriva dal vecchio sito e non si modifica qui. | How to reach the point. Shown on the website. Imported from the old website, it cannot be edited here. |
| `properties->forestas->url` | L'indirizzo del punto di interesse sul vecchio sito. Non si modifica qui. | The address of the point of interest on the old website. It cannot be edited here. |
| `properties->forestas->updated_at` | L'ultima modifica sul vecchio sito, non in Nova. Non si modifica qui. | The last change on the old website, not in Nova. It cannot be edited here. |
| `properties->forestas->created_at` | Quando è stato creato sul vecchio sito, non in Nova. Non si modifica qui. | When it was created on the old website, not in Nova. It cannot be edited here. |
| `default` | La prima è la foto principale. Didascalia, autore e crediti si scrivono aprendo la foto. Il PDF mostra al massimo :max foto. | The first one is the main photo. Caption, author and credits are written by opening the photo. The PDF shows at most :max photos. |
| `attachments` | Documenti utili, per esempio PDF. Sul sito stanno in «Allegati». | Useful documents, for example PDFs. On the website they are under «Attachments». |
| `videos` | File video. Sul sito stanno in «Allegati», dopo i documenti. | Video files. On the website they are under «Attachments», after the documents. |

## Testi degli enti

| Attributo | Italiano | Inglese |
|---|---|---|
| `name` | Il nome dell'ente. È il titolo della sua pagina sul sito, e si trova con la ricerca. | The name of the body. It is the title of its page on the website, and the search finds it. |
| `sardegnasentieri_id` | Il numero dell'ente sul vecchio sito. Arriva dall'import e non si modifica qui. | The number of the body on the old website. It comes from the import and cannot be edited here. |
| `contatti` | Indirizzo, telefono, email. Si vedono sulla pagina dell'ente sul sito. | Address, phone, email. Shown on the body's page on the website. |
| `pagina_web` | L'indirizzo completo, con https://. Si vede sulla pagina dell'ente sul sito. | The full address, with https://. Shown on the body's page on the website. |
| `pagina_web_title` | Il testo del link alla pagina web. Se è vuoto, il sito mostra l'indirizzo. | The text of the link to the web page. If empty, the website shows the address. |
| `slug` | La parte finale dell'indirizzo della pagina sul sito: se la cambi, cambia l'indirizzo. Se è vuota si ricava dal nome. Massimo :max caratteri. | The last part of the page address on the website: changing it changes the address. If empty it comes from the name. Maximum :max characters. |
| `drupal_created_at` | Quando è stato creato sul vecchio sito. Si vede in fondo alla pagina dell'ente. Non si modifica qui. | When it was created on the old website. Shown at the bottom of the body's page. It cannot be edited here. |
| `properties->related_url` | Link utili, sul sito in «Collegamenti». Arrivano dal vecchio sito e non si modificano qui. | Useful links, under «Links» on the website. Imported from the old website, they cannot be edited here. |
| `tipo_ente` | Si vede sulla pagina e sulla card dell'ente, e serve a filtrare l'elenco degli enti sul sito. | Shown on the body's page and card, and used to filter the list of bodies on the website. |
| `default` | La prima è la foto in testata alla pagina. Didascalia, autore e crediti si scrivono aprendo la foto. | The first one is the photo at the top of the page. Caption, author and credits are written by opening the photo. |
| `attachments` | I documenti dell'ente. Non si vedono sul sito. | The body's documents. They are not shown on the website. |
| `videos` | I video dell'ente. Non si vedono sul sito. | The body's videos. They are not shown on the website. |
| `description` | Il testo che presenta l'ente. Si vede sulla sua pagina sul sito. | The text that introduces the body. Shown on its page on the website. |
| `geometry` | La posizione dell'ente. Non si vede sul sito. | The position of the body. It is not shown on the website. |

## Significati da far confermare a Forestas

Dedotti dal nome del campo, non scritti in nessun documento:

- «Fruibilità in autonomia» e «Disponibilità di assistenza»
- «Difficoltà mobilità dolce», «sentiero didattico», «equitazione» e «Nordic Walking»: cosa distingue i livelli
- «Stato» sotto «Validazione» come il «tipo di validazione» citato nella call del 15/12/2026
- Le sigle delle scale CAI (escursionistica e mountain bike) vengono dalla scala CAI generale, non dal repo
