> Ticket: oc:9105
> Stato: seguito, con 8 divergenze annotate in notes.md · approvato il 2026-12-07

# Shard Forestas: correzioni all'import da Drupal — piano

> **Per chi esegue:** sub-skill richiesta `superpowers:executing-plans` (o
> `superpowers:subagent-driven-development`), task per task. I passi usano le caselle (`- [ ]`) e
> si spuntano appena fatti e verificati.

**Obiettivo:** l'import notturno da Sardegna Sentieri porta nello shard dati completi e corretti
sugli otto punti dell'overview, senza toccare wm-package.

**Architettura:** ogni correzione sta nel punto dell'import che produce il dato: la sorgente Drupal
(`SardegnaSentieriDatabaseSource`) per nomi, lingue, indirizzi e allegati; l'import delle aree
(`TaxonomyWhereLayersImportService`) per la foto dei layer; lettore e importer del registro per
fogli saltati e reindex; lo scheduler per il `config.json`. I DTO e il dettaglio in uscita portano
la sola chiave nuova, `url_en`.

**Stack:** Laravel 12, PHP 8.4 nel container, Pest, PostgreSQL/PostGIS, Scout su Elasticsearch,
Spatie Media Library.

**Spec:** [overview.md](overview.md).

## Vincoli globali

- Nessuna modifica a wm-package, e il suo gitlink non si committa ([R9](overview.md#r9)).
- Nessun commit durante l'esecuzione: i passi «Commit» sono il messaggio che userà il dev, non
  un'azione. Convenzione: `feat(oc:9105): …` / `fix(oc:9105): …`.
- Identificatori in inglese; commenti, docblock e messaggi di log in italiano.
- I test non parlano con la rete (`Http::preventStrayRequests()` in `tests/TestCase.php`): ogni
  chiamata a Geohub o a Google si finge con `Http::fake()`.
- Mai lanciare l'import (`sardegnasentieri:import`) su dev e UAT: lo fa un collega di Rubens.
- Formattazione solo sui file toccati: `vendor/bin/pint <file>`, mai `composer format`, che
  riformatta tutto il repo.

## Cosa controllare in review

I casi che nessun test dei task copre da solo e che più facilmente si vedrebbero sul sito; ognuno
ha il suo test nel task indicato.

1. **Un alias inglese pubblicato su un nodo con la traduzione inglese in bozza**: niente `url_en`,
   altrimenti il sito linka una pagina che per il visitatore non esiste (Task 3).
2. **Un nodo nato in inglese con la traduzione italiana in bozza**: `it` resta l'originale
   inglese, come oggi (test esistente in `DraftTranslationsSourceTest`, Task 2).
3. **Un titolo fatto solo di spazi in una lingua**: quella lingua sparisce dal nome, non diventa
   una stringa vuota (Task 2).
4. **Geohub che non risponde o un indirizzo della foto senza id**: l'area si importa lo stesso e il
   layer tiene la foto di oggi (Task 5).
5. **Un registro in cui si scarica solo il foglio di legenda**: la lettura va avanti con i fogli
   letti, mentre con zero fogli si ferma e il mirror del giro prima resta intatto (Task 6).

---

### Task 0: isolamento dei test

**Files:** nessuno.

- [x] **Passo 1: verificare l'isolamento** come chiede `.claude/rules/test.md`:
  `.env.testing` esiste e ha `DB_DATABASE=forestas_testing` e `SCOUT_DRIVER=collection`; il
  database `forestas_testing` esiste nel container Postgres. Se una delle due cose non torna, non
  si lancia nessun test e si chiede al dev.
- [x] **Passo 2: verificare il submodule**: `git submodule status wm-package` senza `+` davanti
  (puntatore del branch, `0736034`).

### Task 1: rigenerazione del `config.json` alle 08:00 — [R1](overview.md#r1)

**Files:**
- Modify: `routes/console.php` (ramo `SARDEGNASENTIERI_DAILY_RESET`)
- Test: `tests/Feature/Import/AppConfigScheduleTest.php` (nuovo)

**Interfaces:** usa `Wm\WmPackage\Jobs\UpdateAppConfigJob::__construct(int $appId)` e
`SardegnaSentieriImportService::IMPORT_APP_ID` (= 1).

- [x] **Passo 1: scrivere i test.** Il file ricarica `routes/console.php` dopo aver impostato
  `SARDEGNASENTIERI_DAILY_RESET` in `$_SERVER`/`$_ENV` (e lo ripristina in `afterEach`), poi cerca
  l'evento in `app(Schedule::class)->events()` per `description === UpdateAppConfigJob::class`.

```php
it('con il reset notturno rigenera il config.json ogni giorno alle 08:00', function () {
    $event = appConfigEvent(reset: true);

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 8 * * *');
});

it('senza il reset notturno non pianifica la rigenerazione', function () {
    expect(appConfigEvent(reset: false))->toBeNull();
});
```

  L'evento non si esegue nel test: il job è `ShouldBeUniqueUntilProcessing` con il lock su
  `Cache::store('redis')`.
- [x] **Passo 2:** `docker exec php-forestas vendor/bin/pest tests/Feature/Import/AppConfigScheduleTest.php`
  → il primo test FALLISCE (evento assente).
- [x] **Passo 3: implementare.** Nel ramo con il reset, dopo l'import delle 06:00:
  `Schedule::job(new UpdateAppConfigJob(SardegnaSentieriImportService::IMPORT_APP_ID))->dailyAt('08:00');`
  con un commento che dice perché a orario e non a fine catena (decisione di Giuseppe, scrum del
  30/11) e che vale solo con il reset.
- [x] **Passo 4:** stesso comando → PASS.
- [x] **Passo 5 (commit):** `feat(oc:9105): il config.json si rigenera alle 08:00 dopo l'import notturno`

### Task 2: lingua italiana e spazi nei nomi — [R3](overview.md#r3), [R8](overview.md#r8)

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2)

**Files:**
- Modify: `app/Services/Import/Source/SardegnaSentieriDatabaseSource.php` — `languages()`,
  `titles()`, `getNodeDetail()` (`'title'`)
- Modify: `tests/Feature/Import/DraftTranslationsSourceTest.php` (solo il commento del test sulla
  lingua originale, che cita «come le vecchie API»)
- Test: `tests/Feature/Import/NodeNamesSourceTest.php` (nuovo; record Drupal finto con
  `DrupalRecordReader` mockato, come `drupalSource()` in `AttachmentsImportTest`)

**Interfaces:** nessuna firma nuova; cambia il risultato di `name`, `description`, `excerpt` e degli
altri testi per lingua dei DTO, e `title.0.value` di `getNodeDetail()`.

- [x] **Passo 1: scrivere i test.**

```php
it('un nodo nato in inglese con la traduzione italiana prende il nome italiano', function () {
    // POI 327 sulla copia di UAT: originale inglese, traduzione italiana pubblicata.
    $detail = namesPoi(original: 'en', titles: [
        'en' => 'Tonara town center, GAL BMG itinerary starting point',
        'it' => 'Centro abitato di Tonara, partenza itinerario GAL BMG',
    ], bodies: ['en' => '<p>English</p>', 'it' => '<p>Italiano</p>']);

    expect($detail->name)->toBe([
        'it' => 'Centro abitato di Tonara, partenza itinerario GAL BMG',
        'en' => 'Tonara town center, GAL BMG itinerary starting point',
    ])->and($detail->description)->toBe(['it' => '<p>Italiano</p>', 'en' => '<p>English</p>']);
});

it('toglie spazi e tabulazioni ai lati del nome in ogni lingua', function () {
    $detail = namesTrack(original: 'it', titles: [
        'it' => "\tCMSB - TAPPA 04 – DA BUGGERRU A PORTIXEDDU ",
        'en' => ' CMSB - STAGE 04 ',
    ]);

    expect($detail->name)->toBe([
        'it' => 'CMSB - TAPPA 04 – DA BUGGERRU A PORTIXEDDU',
        'en' => 'CMSB - STAGE 04',
    ]);
});

it('una lingua con il titolo fatto solo di spazi sparisce dal nome', function () {
    $detail = namesTrack(original: 'it', titles: ['it' => 'Sentiero', 'en' => " \t "]);

    expect($detail->name)->toBe(['it' => 'Sentiero']);
});

it('toglie lo spazio alla fine del nome di un ente', function () {
    // Ente 18 sul dev.
    $node = namesEnte('Complesso Forestale Parchi, Ente foreste della Sardegna, Servizio Territoriale di Sassari ');

    expect($node['title'][0]['value'])
        ->toBe('Complesso Forestale Parchi, Ente foreste della Sardegna, Servizio Territoriale di Sassari');
});
```

  Il caso «nato in inglese, italiano in bozza» è già coperto da
  `DraftTranslationsSourceTest` («non toglie mai la lingua originale…») e deve restare verde.
- [x] **Passo 2:** `docker exec php-forestas vendor/bin/pest tests/Feature/Import/NodeNamesSourceTest.php`
  → FAIL sul primo, secondo e quarto test.
- [x] **Passo 3: implementare.**
  - `languages()`: la chiave `it` è `'it'` se il record ha la traduzione italiana (dopo
    `record()`, che toglie le bozze, è quindi pubblicata), altrimenti la lingua originale come
    oggi; le altre traduzioni restano con la propria lingua, compresa l'originale quando non è
    `it` o `und`. Docblock riscritto: oggi spiega il comportamento opposto (sentiero 3636).
  - `titles()`: `trim()` del titolo dentro la closure, prima del controllo sul vuoto di
    `byLanguage()`.
  - `getNodeDetail()`: `'title' => [['value' => trim((string) $node['title'])]]`.
- [x] **Passo 4:** `docker exec php-forestas vendor/bin/pest tests/Feature/Import` → PASS (anche
  `DraftTranslationsSourceTest`, `EnteImportTest`, `SardegnaSentieriEnteImportTest`).
- [x] **Passo 5 (commit):** `fix(oc:9105): nomi italiani dalla traduzione italiana e senza spazi ai lati`

### Task 3: indirizzo inglese della pagina Drupal — [R2](overview.md#r2)

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-3)

**Files:**
- Modify: `app/Services/Import/Source/SardegnaSentieriDatabaseSource.php` — nuovo
  `englishUrl()`, chiave `url_en` accanto a `url` in `getTrackDetail()` e `getPoiDetail()`
- Modify: `app/Dto/Api/ApiTrackResponse.php`, `app/Dto/Api/ApiPoiResponse.php` — `url_en`
- Modify: `app/Dto/Import/ForestasTrackData.php`, `app/Dto/Import/ForestasPoiData.php` — `url_en`
  in costruttore, `fromApiResponse()` e `toArray()`
- Modify: `app/Support/ForestasTrackDetail.php`, `app/Support/ForestasPoiDetail.php` — `url_en`
  in uscita, subito dopo `url`
- Modify: `app/Console/Commands/CompareSardegnaSentieriSourceCommand.php` — `url_en` in
  `SHARD_ONLY_FIELDS` (le API non lo davano)
- Test: `tests/Feature/Import/EnglishUrlTest.php` (nuovo)

**Interfaces:**
- Produce: `private function englishUrl(array $record): ?string` nella sorgente;
  `public ?string $url_en = null` come **ultimo** parametro del costruttore dei due DTO
  `Api*Response` e dei due `Forestas*Data` (così le altre chiamate non cambiano); chiave
  `properties.forestas.url_en` salvata e in uscita.

- [x] **Passo 1: scrivere i test.** Gli alias nel record finto hanno la forma di
  `DrupalRecordReader::attachAliases()`: `['id' => …, 'alias' => '/…', 'langcode' => 'en', 'status' => 1]`.

```php
it('pubblica l\'indirizzo inglese completo accanto a quello italiano', function () {
    $detail = englishUrlPoi(translations: ['it' => 1, 'en' => 1], aliases: [
        ['id' => 1, 'alias' => '/poi/centro-abitato-di-tonara', 'langcode' => 'it', 'status' => 1],
        ['id' => 2, 'alias' => '/poi/tonara-town-center', 'langcode' => 'en', 'status' => 1],
    ]);

    expect($detail->url)->toBe('https://www.sardegnasentieri.it/poi/centro-abitato-di-tonara')
        ->and($detail->url_en)->toBe('https://www.sardegnasentieri.it/en/poi/tonara-town-center');
});

it('codifica l\'alias inglese come quello italiano', function () {
    $detail = englishUrlPoi(translations: ['it' => 1, 'en' => 1], aliases: [
        ['id' => 2, 'alias' => '/poi/san-nicolò', 'langcode' => 'en', 'status' => 1],
    ]);

    expect($detail->url_en)->toBe('https://www.sardegnasentieri.it/en/poi/san-nicol%C3%B2');
});

it('senza alias inglese pubblicato non c\'è url_en', function () {
    expect(englishUrlPoi(['it' => 1, 'en' => 1], [
        ['id' => 2, 'alias' => '/poi/x', 'langcode' => 'en', 'status' => 0],
    ])->url_en)->toBeNull();
});

it('con la traduzione inglese in bozza non c\'è url_en anche se l\'alias è pubblicato', function () {
    expect(englishUrlPoi(['it' => 1, 'en' => 0], [
        ['id' => 2, 'alias' => '/poi/x', 'langcode' => 'en', 'status' => 1],
    ])->url_en)->toBeNull();
});

it('a parità di lingua vince l\'alias inglese più recente', function () { /* id 2 e id 5 → id 5 */ });

it('porta url_en in properties.forestas e nel dettaglio della traccia e del POI', function () {
    // ForestasTrackData::fromApiResponse(...)->toArray()['url_en'] e
    // ForestasTrackDetail::build($track)['url_en'] su una traccia con properties.forestas.url_en;
    // stessa cosa per ForestasPoiData e ForestasPoiDetail.
});
```

- [x] **Passo 2:** `docker exec php-forestas vendor/bin/pest tests/Feature/Import/EnglishUrlTest.php` → FAIL.
- [x] **Passo 3: implementare `englishUrl(array $record): ?string`.** Null se il record non ha la
  traduzione `en` (dopo `record()` è pubblicata) o se non c'è un alias `en` con `status` 1; fra
  più alias `en` vince l'`id` più alto. Indirizzo:
  `self::SITE_URL.'/en'` più il path codificato segmento per segmento con `rawurlencode`, come
  `url()` (meglio un helper privato comune, `encodedPath(string $path): string`, usato da tutti e
  due). Nei DTO `url_en` si legge come `url`; `withoutEmpty()` toglie la chiave quando è null.
- [x] **Passo 4:** `docker exec php-forestas vendor/bin/pest tests/Feature/Import` → PASS (anche
  `CompareSardegnaSentieriSourceCommandTest` e `RelatedUrlImportTest`).
- [x] **Passo 5 (commit):** `feat(oc:9105): POI e percorsi pubblicano l'indirizzo inglese della pagina Drupal`

### Task 4: titolo degli allegati — [R7](overview.md#r7)

**Files:**
- Modify: `app/Services/Import/Source/SardegnaSentieriDatabaseSource.php` — `namedFiles()` e il
  suo docblock (oggi dice che Drupal mostra il nome del media, ed è falso)
- Modify: `tests/Feature/Import/AttachmentsImportTest.php` — `drupalFileMedia()` prende un
  `?string $description = null` e lo mette nell'item del file come `'description'` (è la colonna
  `field_media_document_description` senza prefisso, `DrupalRecordReader::fieldItems()`)

- [x] **Passo 1: scrivere il test.**

```php
it('usa come titolo la descrizione del file, il testo del link su Drupal', function () {
    // Nodo 75, media 8725 sulla copia di UAT.
    $detail = drupalSource('sentiero', [
        'field_allegati_media' => ['it' => [0 => drupalFileMedia(
            'field_media_document', 'carta 1 BARONIE  (POR 2010).pdf',
            'carta 1 BARONIE  (POR 2010).pdf', description: 'carta 1 BARONIE (progetto POR 2010)',
        )]],
    ])->getTrackDetail(10);

    expect($detail->attachmentFiles[0]['title'])->toBe('carta 1 BARONIE (progetto POR 2010)');
});
```

  Il test esistente «salva il titolo che Drupal mostra sull'allegato» (senza descrizione) copre il
  ripiego sul nome del media e deve restare verde.
- [x] **Passo 2:** `docker exec php-forestas vendor/bin/pest tests/Feature/Import/AttachmentsImportTest.php` → FAIL.
- [x] **Passo 3: implementare.** Titolo = `trim($file['description'] ?? '')`; se vuoto, il nome
  del media come oggi. Vale anche per i video caricati (`field_media_video_file`), che una
  descrizione oggi non ce l'hanno.
- [x] **Passo 4:** stesso comando → PASS.
- [x] **Passo 5 (commit):** `fix(oc:9105): il titolo degli allegati è il testo del link di Drupal`

### Task 5: foto originale delle aree — [R4](overview.md#r4)

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-5)

**Files:**
- Modify: `app/Services/Import/TaxonomyWhereLayersImportService.php`
- Test: `tests/Feature/Import/AreaOriginalImageTest.php` (nuovo; riusa l'idea di
  `fakeGeohubAreas()` di `TaxonomyWhereLayersImportServiceTest`, con `feature_image` nei layer di
  `32.json`)

**Interfaces:**
- Produce: `private const GEOHUB_MEDIA_URL = 'https://geohub.webmapp.it/api/ec/media/';`
  `private function originalImageUrl(?string $featureImage): ?string`;
  `private function syncLayerImages(TaxonomyWhere $taxonomyWhere, string $imageUrl): void`.
- Il media del layer resta nella forma del package (`LayerService::syncFeatureImageFromTaxonomyWhere()`):
  collection `default`, nome `feature_image_<id area>`, custom properties
  `source_feature_image_url` e `source_taxonomy_where_id`.

- [x] **Passo 1: scrivere i test.** Downloader di Spatie senza rete come `SizedFileDownloader` di
  `AttachmentsImportTest`, ma con un nome suo (le classi dei file di test sono globali), e
  `Storage::fake()` sul disco dei media.

```php
const RESIZED = 'https://ecmedia.s3.eu-central-1.amazonaws.com/EcMedia/Resize/400x200/21091_400x200.jpg';
const ORIGINAL = 'https://ecmedia.s3.eu-central-1.amazonaws.com/EcMedia/21091.jpg';

it('salva sull\'area l\'indirizzo della foto originale di Geohub', function () {
    // 32.json con feature_image = RESIZED; api/ec/media/21091 → properties.url = ORIGINAL
    expect($where->properties['feature_image'])->toBe(ORIGINAL);
});

it('sostituisce la foto del layer quando l\'originale è diverso', function () {
    // layer collegato all'area con un media default che ha source_feature_image_url = RESIZED
    expect($layer->fresh()->getMedia('default'))->toHaveCount(1)
        ->and($layer->fresh()->getFirstMedia('default')->getCustomProperty('source_feature_image_url'))->toBe(ORIGINAL);
});

it('non riscarica la foto se il layer ha già l\'originale', function () {
    // stesso id del media prima e dopo l'import
});

it('se Geohub non risponde resta la foto di oggi', function () {
    // api/ec/media/* → 500: area importata, feature_image = RESIZED, media del layer invariato
});

it('un indirizzo della foto senza id di Geohub non fa chiamate', function () {
    // feature_image = '.../EcMedia/Resize/400x200/PmLKyUVx..._400x200.jpg'
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/ec/media/'));
});
```

- [x] **Passo 2:** `docker exec php-forestas vendor/bin/pest tests/Feature/Import/AreaOriginalImageTest.php` → FAIL.
- [x] **Passo 3: implementare.**
  - `originalImageUrl()`: id da `#/EcMedia/(?:Resize/\d+x\d+/)?(\d+)(?:_\d+x\d+)?\.[a-z]+$#i`
    (in `32.json` ci sono anche due nomi casuali e un `EcMedia/<id>.jpg` già originale); GET
    `GEOHUB_MEDIA_URL.$id` con `Http::timeout(10)`; restituisce `properties.url` se è una stringa
    non vuota, altrimenti null con un `warning` sul canale `import`. Un id già chiesto nello
    stesso giro non si richiede.
  - In `import()`: `feature_image` del payload = originale, o il valore di `32.json` se
    l'originale non c'è.
  - `syncLayerImages()`, chiamata dopo la transazione dell'area e solo con un originale: per ogni
    layer collegato all'area, se il primo media `default` ha già quel
    `source_feature_image_url` non fa niente; altrimenti scarica l'originale con
    `addMediaFromUrl()` e poi cancella gli altri media `default` del layer. Un errore lascia la
    foto di oggi e scrive un `warning` sul canale `import`.
  - Le aree geografiche passano da qui a ogni import; le catastali quando si lancia l'action
    Nova `ImportTaxonomyWhereFromLayersAction`. I layer nuovi delle geografiche nascono già con
    l'originale, perché `createLayerFromTaxonomyWhere()` scarica il `feature_image` dell'area.
- [x] **Passo 4:** `docker exec php-forestas vendor/bin/pest tests/Feature/Import` → PASS (anche
  `TaxonomyWhereLayersImportServiceTest`, `GeographicAreasImportServiceTest`,
  `ImportGeographicAreasCommandTest`: dove `32.json` non ha `feature_image` non cambia niente).
- [x] **Passo 5 (commit):** `feat(oc:9105): le aree prendono la foto originale di Geohub`

### Task 6: un foglio del registro che non si scarica si salta — [R5](overview.md#r5)

**Files:**
- Modify: `app/Services/RegistroCatastale/RegistroCatastaleSheetReader.php` — `readAll()`
- Modify: `tests/Feature/RegistroCatastale/RegistroCatastaleSheetReaderTest.php`
- Modify: `tests/Feature/RegistroCatastale/RegistroCatastaleImporterTest.php`

**Interfaces:** `readAll(): list<RegistroCatastaleSheet>` non cambia firma. Lancia
`RegistroCatastaleReadException` solo se non raggiunge `htmlview` o se nessun foglio si scarica.

- [x] **Passo 1: scrivere i test.** La fixture `htmlview.html` ha due fogli: «AREA D
  (Cagliari+OR)» (gid 0) e «POI» (gid 1001546814).

```php
it('salta il foglio che risponde 400 e legge gli altri, con un ERROR nel log', function () {
    // gid=0 → CSV del registro; gid=1001546814 → 400
    Log::shouldReceive('channel')->with('import')->andReturnSelf();
    Log::shouldReceive('error')->once()->withArgs(fn (string $message) =>
        str_contains($message, '[registro-catastale] Foglio saltato')
        && str_contains($message, '«POI» (gid 1001546814) ha risposto 400'));

    expect(collect(app(RegistroCatastaleSheetReader::class)->readAll())->pluck('gid')->all())->toBe(['0']);
});

it('salta il foglio che risponde con HTML invece del CSV', function () { /* idem, 'non è un CSV' */ });

it('salta il foglio con un errore di connessione', function () { /* ConnectionException sul solo gid 1001546814 */ });
```

  I test esistenti in cui **tutti** i fogli falliscono («si ferma se un foglio risponde con HTML…»,
  «una risposta 500…») restano e si rinominano in «si ferma se nessun foglio si scarica…»: il
  messaggio dell'eccezione contiene «Nessun foglio» e i motivi dei singoli fogli, quindi
  `'non è un CSV'` e `'ha risposto 500'` si trovano ancora.

  Nell'importer:

```php
it('con un foglio saltato scrive le righe degli altri fogli', function () {
    // fakeHtmlview(['0' => 'AREA D', '5' => 'Galleria Sentieri - Monitoraggio Percorsi']);
    // gid=0 → registroCsv([...]); gid=5 → 400
    expect(RegistroCatastaleRow::count())->toBe(1);
});
```

  Il test «se un foglio non si scarica non tocca mirror e anomalie del giro prima» (un solo
  foglio, quindi zero fogli letti) deve restare verde.
- [x] **Passo 2:** `docker exec php-forestas vendor/bin/pest tests/Feature/RegistroCatastale` → FAIL sui nuovi.
- [x] **Passo 3: implementare.** Nel ciclo dei fogli un foglio che fallisce (risposta non 2xx,
  non CSV, `RegistroCatastaleReadException` di `get()`) si mette da parte con il suo messaggio,
  quello di oggi, e si passa al successivo. A fine ciclo: con zero fogli,
  `RegistroCatastaleReadException("Nessun foglio si è scaricato: …")` con i motivi; altrimenti una
  riga `Log::channel('import')->error("[registro-catastale] Foglio saltato: {$message}")` per
  foglio. Docblock della classe aggiornato.
- [x] **Passo 4:** stesso comando → PASS (anche `ImportRegistroCatastaleChainTest`).
- [x] **Passo 5 (commit):** `fix(oc:9105): un foglio del registro che non si scarica non ferma la lettura`

### Task 7: i km del registro arrivano nell'indice — [R6](overview.md#r6)

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-7)

**Files:**
- Modify: `app/Services/RegistroCatastale/RegistroCatastaleImporter.php` — `run()`
- Modify: `tests/Feature/RegistroCatastale/RegistroCatastaleImporterTest.php`

**Interfaces:** `run()` non cambia firma; `tracksUpdated` del risultato resta il conteggio.

- [x] **Passo 1: scrivere i test.** Scout lancia `Laravel\Scout\Events\ModelsImported` per ogni
  blocco reindicizzato da `Builder::searchable()` (`vendor/laravel/scout/src/SearchableScope.php:37-41`).

```php
it('reindicizza i percorsi a cui il registro ha scritto lunghezza e tempi', function () {
    Event::fake([ModelsImported::class]);
    // registro con una riga collegata alla traccia $track, con lunghezzam e tempi
    app(RegistroCatastaleImporter::class)->run();

    Event::assertDispatched(ModelsImported::class,
        fn (ModelsImported $e) => $e->models->pluck('id')->all() === [$track->id]);
});

it('non reindicizza niente se il registro non cambia nessun percorso', function () {
    // secondo giro con lo stesso CSV: apply() restituisce false
    Event::assertNotDispatched(ModelsImported::class);
});
```

- [x] **Passo 2:** `docker exec php-forestas vendor/bin/pest tests/Feature/RegistroCatastale/RegistroCatastaleImporterTest.php` → FAIL.
- [x] **Passo 3: implementare.** Nella transazione si raccolgono gli id per cui
  `$this->writer->apply($write)` è vero; dopo il commit,
  `config('wm-package.ec_track_model')::query()->whereKey($ids)->searchable()` se non sono vuoti.
  Sta nell'importer, così vale sia per il job sia per `ImportRegistroCatastaleCommand`. Il file del
  dettaglio su AWS resta fuori (follow-up in `notes.md`).
- [x] **Passo 4:** `docker exec php-forestas vendor/bin/pest tests/Feature/RegistroCatastale` → PASS.
- [x] **Passo 5 (commit):** `fix(oc:9105): i km scritti dal registro arrivano nell'indice`

### Task 8: verifica complessiva

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-8)

- [x] **Passo 1:** `docker exec php-forestas vendor/bin/pest` → tutta la suite verde (dopo il
  Task 0).
- [x] **Passo 2:** `docker exec php-forestas vendor/bin/phpstan analyse` → nessun errore nuovo
  rispetto alla baseline.
- [x] **Passo 3:** `docker exec php-forestas vendor/bin/pint <file toccati>` → nessuna modifica
  pendente.
- [x] **Passo 4:** `git status` → nessuna modifica a `wm-package` ([R9](overview.md#r9)).

### Task 9: documentazione

**Files:**
- Modify: `docs/knowledge/registro-catastale.md` — fogli saltati con l'ERROR, zero fogli = stop,
  reindex dei percorsi aggiornati ([R5](overview.md#r5), [R6](overview.md#r6))
- Modify: `docs/knowledge/dettaglio-della-traccia-dati-forestas.md`,
  `docs/knowledge/dettaglio-del-poi-dati-forestas.md` — `url_en` ([R2](overview.md#r2)), titolo
  degli allegati ([R7](overview.md#r7))
- Modify: `docs/knowledge/9001-aree-geografiche-nell-import.md` — foto originale e sostituzione
  ([R4](overview.md#r4))
- Modify: `docs/knowledge/copia-database-drupal.md` — in «Come l'import replica le API» le nuove
  eccezioni: italiano dalla traduzione italiana ([R3](overview.md#r3)), nomi senza spazi
  ([R8](overview.md#r8)), titolo degli allegati, `url_en`
- Modify: `docs/knowledge/import-asincrono-e-anomalie.md` — il `config.json` rigenerato alle
  08:00 con il reset ([R1](overview.md#r1))
- Modify: `CLAUDE.md` (tabella «Conoscenza») e `.claude/rules/import-sardegna-sentieri.md` dove le
  voci descrivono il comportamento cambiato

- [x] **Passo 1:** scrivere le pagine e passarle a `wm-context-guard` prima di salvarle.
- [x] **Passo 2:** aggiornare `notes.md` (divergenze dal piano, decisioni) e spuntare piano e
  overview.
- [x] **Passo 3 (commit):** `docs(oc:9105): import da Drupal, aree e registro dopo le correzioni`

### Task 10: verifica su dev e UAT

Dopo il merge in `develop` (deploy su dev) e il passaggio su UAT, la mattina dopo l'import delle
06:00. Solo letture: nessun import lanciato.

- [ ] **[R1](overview.md#r1):** dopo le 08:00 `config.json` di dev e UAT
  (`/wmfe/forestas<dev|uat>/1/config.json`) ha `Last-Modified` alle 08:00 ora italiana (l'intestazione
  è in GMT: 07:00) e 7 voci in `MAP.filters.activities`.
- [ ] **[R2](overview.md#r2):** `api/ec/poi/<id>` del POI con nid 1209 ha
  `properties.forestas.url_en` con `/en/`; il POI 327 (nid 1103), senza alias su Drupal, non ha la
  chiave. Sul sito del dev, con il puntatore di wp-forestas del Task 11,
  `/en/da-vedere/giuanne-stuppa-forest-ranger-station-start-si-z09` risponde 301 verso la pagina
  inglese del POI; dopo il Passo 6 del Task 11 e i giri del cron, anche
  `/en/itinerario/olzai-su-mulinu-vetzu-jewel-industrial-architecture` (percorso con nid 1142).
- [ ] **[R3](overview.md#r3):** il POI 327 ha `name.it` «Centro abitato di Tonara, partenza
  itinerario GAL BMG»; i 14 nodi della copia di UAT hanno il nome italiano.
- [ ] **[R4](overview.md#r4):** il media del layer 45 (Sulcis) su UAT è l'originale (per esempio
  1920×1280, non 400×200), e i layer delle aree hanno solo quella, anche dove c'era una foto
  caricata a mano in Nova (vedi «Decisioni» in `notes.md`).
- [ ] **[R5](overview.md#r5):** nel log `import` c'è
  `[registro-catastale] Foglio saltato: Il foglio «Galleria Sentieri - Monitoraggio Percorsi» (gid 1543787712) ha risposto 400.`
  e poi `Import completato` con `tracks_updated` > 0.
- [ ] **[R6](overview.md#r6):** nell'indice `distance` è diverso da 0 per i percorsi del registro
  (circa 589 su 776).
- [ ] **[R7](overview.md#r7):** l'allegato del nodo 75 ha il titolo «carta 1 BARONIE (progetto
  POR 2010)»; sul sito del dev, con il puntatore di wp-forestas del Task 12, gli allegati del
  dettaglio hanno il formato dopo il nome (per esempio «PDF»).
- [ ] **[R8](overview.md#r8):** zero nomi con spazi o tabulazioni ai lati fra percorsi, POI ed
  enti (query su `name->>'it'` e `name->>'en'`).
- [ ] **[R9](overview.md#r9):** `git diff origin/develop -- wm-package` vuoto.
- [ ] **[R12](overview.md#r12):** dopo l'import, su dev e UAT le attività `accessible-trails` ed
  `educational-trails` si chiamano «Sentieri per tutti» e «Sentieri didattici» (anche in
  `MAP.filters.activities` del `config.json`), e i tre termini `inclusivity-disabilities-*` hanno le
  icone `txn-disability-*`. Poi dire alla sessione «registro-modifiche-import-call» che non vanno più
  rifatti a mano.
- [ ] **Pagine delle lacune:** verificati i requisiti, togliere le voci segnate «in oc:9105» da
  «Lacune dello shard» (1, 2, 3, 4, 5, 6, 7, 8, 9) e da «Lacune WordPress» (17).

### Task 11: vecchi link inglesi sul sito — [R10](overview.md#r10)

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-11)

Aggiunto dopo l'approvazione (vedi «Modifiche ai requisiti» in `notes.md`). Repo wp-forestas, branch
`feature/oc-9105-shard-forestas-correzioni-all-import-da-drupal` da `origin/develop`.

**Files:**
- Modify: `wp-forestas/themes/forestas-child/inc/redirect-drupal.php` —
  `forestas_drupal_path( $url, string $prefix = '' ): string`; in inglese il percorso di
  `forestas.url_en` senza `en/`, altrimenti quello italiano
- Test: `wp-forestas/themes/forestas-child/tests/redirect-drupal.php`

- [x] **Passo 1:** casi 4 (alias inglese diverso, anche con un'altra base: nodi 1209 e 1345) e 5
  (`url_en` di un altro sito, senza `en/`, a tre segmenti, vuoto) →
  `wp eval-file wp-content/themes/forestas-child/tests/redirect-drupal.php` → FAIL sui due del caso 4.
- [x] **Passo 2:** modifica → stesso comando → PASS.
- [x] **Passo 3:** sito locale collegato allo shard locale, POI 438 e 642 reimportati con i job
  dell'import: i vecchi link inglesi danno 301 verso la pagina nuova.
- [x] **Passo 4 (commit in wp-forestas):** `feat(oc:9105): i vecchi link inglesi di Drupal portano alla
  pagina nuova anche con l'alias inglese` (e3984b3, branch del ticket).
- [x] **Passo 5:** PR verso `develop` di wp-forestas: #33, mergiata in squash il 09/12 (`738491f`);
  `develop` → `main` con il merge commit `13e88f4`, poi `develop` in fast-forward. In forestas il
  puntatore a `13e88f4` in un commit a sé, nella PR del ticket, su indicazione del dev.
- [ ] **Passo 6:** sul WordPress di dev e di UAT, dopo il primo import notturno con `url_en`:
  `wp option delete wmwp_detail_legacy_done`, perché i percorsi già passati rileggano gli indirizzi
  vecchi (knowledge 9018 di wp-forestas, «Indirizzi Drupal dei dettagli»).

### Task 12: formato degli allegati nel dettaglio del sito — [R11](overview.md#r11)

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-12)

Aggiunto dopo l'approvazione (vedi «Modifiche ai requisiti» in `notes.md`). Repo wp-forestas, stesso
branch del Task 11.

**Files:**
- Modify: `wp-forestas/themes/forestas-child/inc/dettaglio.php` —
  `forestas_detail_file_format( string $url ): string` e il formato in
  `forestas_dettaglio_allegati_html()`
- Modify: `wp-forestas/themes/forestas-child/assets/css/dettaglio.css` (`.wm-files__format`),
  `wp-forestas/themes/forestas-child/style.css` (Version 1.21.38)
- Test: `wp-forestas/themes/forestas-child/tests/dettaglio.php`

- [x] **Passo 1:** test del formato (PDF, KML, estensione maiuscola, query string, senza estensione)
  e dell'HTML → `wp eval-file wp-content/themes/forestas-child/tests/dettaglio.php` → FAIL.
- [x] **Passo 2:** modifica → stesso comando → PASS; `tests/redirect-drupal.php` → PASS.
- [x] **Passo 3:** pagina del percorso 20 in locale: `dettaglio.css?ver=1.21.38`, icona e formato dopo
  il nome dentro il link, contrasto 5,74:1; visto dal dev.
- [x] **Passo 4 (commit in wp-forestas):** `feat(oc:9105): nel dettaglio gli allegati dicono il formato
  del file` (f3702c6), nella stessa PR del Task 11.

### Task 13: nomi e icone concordati dei termini — [R12](overview.md#r12)

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-13)

Aggiunto dopo l'approvazione (vedi «Modifiche ai requisiti» in `notes.md`). Repo forestas.

**Files:**
- Modify: `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` — `ACTIVITY_NAMES`
  (`accessible-trails` «Sentieri per tutti», `educational-trails` «Sentieri didattici», inglese
  invariato), icone dei tre termini di `inclusivity-disabilities` in `taxonomies()`,
  `ACTIVITY_ICONS['accessible-trails']` `txn-disability-motor`
- Modify: `config/scramble.php` (etichette delle due attività), `app/Services/Import/SardegnaSentieriImportService.php` —
  `ICON_FALLBACK_MAP['accessible-trails']` `txn-disability-motor`
- Test: `tests/Feature/Taxonomy/ConfigureTaxonomyTermsCommandTest.php`,
  `tests/Feature/Import/TaxonomyNamesFromDrupalTest.php`
- Docs: `docs/knowledge/classificazioni-e-inclusivita.md`

- [x] **Passo 1:** test «dà alle due attività di Forestas i nomi concordati, con l'inglese di prima»,
  «dà ai tre termini delle disabilità le icone txn-disability», «un'attività accessible-trails senza
  icona prende txn-disability-motor» e «accessible-trails nata dall'import prende
  txn-disability-motor» → `vendor/bin/pest` sui due file → FAIL.
- [x] **Passo 2:** modifica → stesso comando → PASS; suite intera verde (932 passati, 13 saltati).
  Anche le etichette di `accessible-trails` ed `educational-trails` nella documentazione API
  (`config/scramble.php`).
- [x] **Passo 3:** knowledge «Classificazioni e inclusività» allineata; commit
  `fix(oc:9105): nomi e icone concordati dei termini non tornano indietro a ogni import`.
