> Ticket: oc:9228
> Stato: seguito, con divergenze annotate in notes.md per 3 task

# Info associate alla ricerca di un ente — piano

> **Per chi esegue:** SUB-SKILL richiesta: `superpowers:executing-plans` oppure
> `superpowers:subagent-driven-development`. I passi usano le caselle `- [x]`.

**Obiettivo:** cercando il nome di un ente escono i percorsi che gestisce e i POI legati a lui o a
quei percorsi.

**Architettura:** un service compone il testo degli enti. Lo usano `EcTrack::toSearchableArray()` per
l'indice dei percorsi e una sottoclasse di `StorageService`, che completa `pois.geojson` quando si
salva. Due observer accodano l'aggiornamento quando in Nova cambia un collegamento o un ente.

**Stack:** Laravel 12, PHP 8.4, PostgreSQL, Scout con Elasticsearch, Pest.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- Tutto il codice sta in forestas: nessuna modifica a `wm-package`, `wp-forestas` e `wp-package` ([R8](overview.md#r8)).
- `sardegnasentieri:import` e `SardegnaSentieriImportService` non si modificano e non si usano.
- **Nessun commit, `git add` o push durante l'esecuzione.** Il primo commit lo fa il dev alla chiusura.
- `overview.md` non si modifica: un requisito che cambia va in `notes.md`.
- Identificatori in inglese; commenti, docblock e nomi dei test in italiano.
- Prima dei test si verifica che `.env.testing` abbia `DB_DATABASE=forestas_testing` e
  `SCOUT_DRIVER=collection`. Se non è così, ci si ferma.
- I comandi si lanciano nel container: `docker exec php-forestas …`.

## Casi da non dimenticare

Quelli che la spec implica e che hanno un test nel task indicato:

1. Lo stesso ente è gestore e manutentore dello stesso percorso: il nome compare una volta, e
   togliendo il ruolo di manutentore resta (Task 1 e 3).
2. Un POI è associato a più percorsi dello stesso ente: il nome compare una volta (Task 1).
3. Un ente ha il nome solo in italiano: si trova lo stesso (Task 1).
4. Il `searchable` di un POI è vuoto, o un oggetto del file è vuoto (`{}`): il file resta valido e il
   resto non cambia (Task 2).
5. Redis non risponde mentre si salva in Nova: il salvataggio riesce e l'errore va nel log (Task 3).

## File

| File | Compito |
|---|---|
| `app/Services/EnteSearchTextService.php` (nuovo) | Quali enti ha un percorso o un POI, e con quale testo |
| `app/Models/EcTrack.php` | Aggiunge il testo degli enti a `searchable` |
| `app/Services/ForestasStorageService.php` (nuovo) | Aggiunge gli enti ai POI quando si salva `pois.geojson` |
| `app/Jobs/ReindexTracksJob.php` (nuovo) | Reindicizza un gruppo di percorsi |
| `app/Jobs/UniqueBuildAppPoisGeojsonJob.php` (nuovo) | Rigenera `pois.geojson` senza perdere richieste |
| `app/Support/EnteSearchPublisher.php` (nuovo) | Accoda i due job dopo il commit |
| `app/Observers/EnteableObserver.php`, `app/Observers/EnteObserver.php` (nuovi) | Si accorgono delle modifiche |
| `app/Providers/AppServiceProvider.php` | Registra la sottoclasse e gli observer |
| `docs/howto/rigenerare-la-ricerca-per-ente.md` (nuovo) | Procedura dopo rilascio, import e ritorno indietro |

I nomi delle classi sono proposte, da confermare con l'approvazione del piano.

---

### Task 1: il testo degli enti, e la ricerca dei percorsi

⚠️ Eseguito con differenze: [notes.md](notes.md#task-1).

Requisiti: [R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3), [R4](overview.md#r4),
[R5](overview.md#r5), [R10](overview.md#r10).

**File:** crea `app/Services/EnteSearchTextService.php`; modifica `app/Models/EcTrack.php`
(`toSearchableArray()`); test `tests/Feature/Entes/EnteSearchTextTest.php`.

**Interfacce prodotte** (classe non `final`, risolta con `app()`, così i test possono sostituirla):

- `forTrack(int $trackId): string` — testo semplice, `''` se non ci sono gestori.
- `forPois(array $poiIds): array` — `array<int, string>`, id del POI ⇒ gruppi `{it:…,en:…}`; i POI
  senza enti non compaiono.

**Due formati diversi, apposta.** L'analyzer dell'indice legge `{it:Comune di Esterzili}` come
`it:comune | di | esterzili`: la prima parola resta attaccata alla lingua, e «Esterzili Comune» non
troverebbe nulla. Per i percorsi si scrivono quindi i nomi semplici. Per i POI servono i gruppi,
perché il plugin del sito legge solo quelli.

- [x] **Passo 1: scrivi i test.** Dati creati come in `tests/Feature/Ente/EnteTrackRolesTest.php`; le
  associazioni POI-percorso si inseriscono in `ec_poi_ec_track` con `DB::table()`.

```php
it('mette nel testo del percorso solo gli enti gestori, una volta sola', function () {
    // «Comune di Esterzili» gestore e manutentore, «CAI Nuoro» rilevatore, «Delegato» custode
    expect(app(EnteSearchTextService::class)->forTrack($track->id))->toBe('Comune di Esterzili');
});

it('esclude gli enti spariti da Drupal', function () {
    // properties.forestas.deleted_from_source = true
    expect(app(EnteSearchTextService::class)->forTrack($track->id))->toBe('');
});

it('scrive anche la sigla senza punti', function (string $name, string $expected) {
    expect(app(EnteSearchTextService::class)->forTrack($track->id))->toBe($expected);
})->with([
    ['Agenzia Fo.Re.S.T.A.S. (ex Ente Foreste Sardegna)', 'Agenzia Fo.Re.S.T.A.S. (ex Ente Foreste Sardegna) FoReSTAS'],
    ['O.d.V. Villaggio Normann', 'O.d.V. Villaggio Normann OdV'],
    ["Unità di Sant'Antonio", "Unità di Sant'Antonio"],
    ['Monte Linas,  Ente foreste', 'Monte Linas, Ente foreste'],
]);

it('dà al POI gli enti collegati direttamente e i gestori dei suoi percorsi', function () {
    // $poi: «Comune di Bolotana» operatore diretto; due percorsi, entrambi di «Comune di Esterzili»
    // (nome solo in italiano), uno rilevato da «CAI Nuoro». $other: nessun ente.
    expect(app(EnteSearchTextService::class)->forPois([$poi->id, $other->id]))->toBe([
        $poi->id => '{it:Comune di Bolotana,en:Municipality of Bolotana} {it:Comune di Esterzili}',
    ]);
});

it('aggiunge i gestori al documento di ricerca del percorso senza togliere il resto', function () {
    // stesso percorso, prima e dopo aver collegato il gestore
    expect($after['searchable'])->toBe(trim($before['searchable']).' Comune di Esterzili')
        ->and(Arr::except($after, 'searchable'))->toEqual(Arr::except($before, 'searchable'));
});
```

- [x] **Passo 2: verifica che falliscano.**
  `docker exec php-forestas vendor/bin/pest tests/Feature/Entes/EnteSearchTextTest.php` → FAIL, la
  classe non esiste.
- [x] **Passo 3: scrivi il service.**
  - Gestori di un percorso: righe di `enteables` con `enteable_type` = `App\Models\EcTrack::class` e
    `ruolo` = `gestore`.
  - Enti di un POI: righe con `enteable_type` = `Wm\WmPackage\Models\EcPoi::class`, con qualsiasi
    ruolo, in unione con i gestori dei percorsi in `ec_poi_ec_track`. I percorsi spariti da Drupal si
    escludono con `DeletedFromSource::notDeletedSql('ec_tracks')`. Una sola query per tutti i POI.
  - Gli enti si caricano con `Ente::active()`, in ordine di id: una riga rimasta orfana non dà nomi.
  - Nel testo del percorso entrano i nomi diversi fra loro di tutte le lingue, separati da uno spazio.
  - Dai nomi si tolgono `"`, `\`, `{` e `}`, e gli spazi ripetuti diventano uno.
  - Sigle: per ogni corrispondenza si aggiunge in coda al nome la stessa sigla senza punti.

    ```php
    private const DOTTED_ACRONYM = '/(?<![\p{L}.])(?:\p{L}{1,2}\.){2,}\p{L}{0,2}(?!\p{L})/u';
    ```
- [x] **Passo 4: aggiungi `forTrack()` a `searchable`** in `EcTrack::toSearchableArray()`, dopo il
  codice del Catasto, e aggiorna il docblock.
- [x] **Passo 5: rilancia** il file del passo 2 e
  `tests/Feature/TrailRegistry/TrackRegistryCodeTest.php` → PASS.

---

### Task 2: gli enti in `pois.geojson`

Requisiti: [R2](overview.md#r2), [R5](overview.md#r5), [R7](overview.md#r7), [R8](overview.md#r8).

**File:** crea `app/Services/ForestasStorageService.php`; modifica
`app/Providers/AppServiceProvider.php` (`register()`); test
`tests/Feature/Entes/EntePoisGeojsonTest.php`.

**Interfacce:** usa `EnteSearchTextService::forPois(array $poiIds): array` del Task 1. Produce
`ForestasStorageService extends StorageService`, con il solo override
`storePois(int $appId, string $contents): string|false`.

- [x] **Passo 1: scrivi i test.** Il file si genera sempre da `App::BuildPoisGeojson()`, il metodo del
  package, e si legge da `Storage::disk('wmfe')` (finto in `tests/TestCase.php`): se il package
  cambiasse il modo di salvare, il test deve fallire.

```php
it('aggiunge gli enti al searchable dei POI nel file salvato', function () {
    expect($searchable)->toEndWith(' {it:Comune di Esterzili}');
});

it('cambia solo searchable', function () {
    // stesso file generato con StorageService del package e con quello di forestas
    expect($withoutSearchable($forestasFile))->toBe($withoutSearchable($packageFile));
});

it('regge un searchable vuoto e conserva gli oggetti vuoti', function () {
    app(StorageService::class)->storePois($app->id, '{"type":"FeatureCollection","features":[{"properties":{"id":'.$poi->id.',"searchable":"","extra":{}}}]}');
    expect($contents)->toContain('"searchable":"{it:Comune di Esterzili}"')->toContain('"extra":{}');
});

it('scrive il file senza enti se il loro calcolo fallisce', function () {
    // EnteSearchTextService sostituito con un mock che lancia
    expect($forestasFile)->toBe($packageFile);
    Log::shouldHaveReceived('error')->once();
});
```

- [x] **Passo 2: verifica che falliscano.**
  `docker exec php-forestas vendor/bin/pest tests/Feature/Entes/EntePoisGeojsonTest.php` → FAIL.
- [x] **Passo 3: scrivi `ForestasStorageService`.** Decodifica il contenuto in oggetti, non in array,
  così `{}` non diventa `[]`; `JSON_THROW_ON_ERROR` in lettura e scrittura, con gli altri flag di
  default come nel package. L'id del POI è `properties.id`. Qualsiasi `Throwable` va nel log con
  `Log::error` e si salva il contenuto originale.
- [x] **Passo 4: registrala** in `AppServiceProvider::register()`:
  `$this->app->bind(StorageService::class, ForestasStorageService::class);`
- [x] **Passo 5: rilancia** il file del passo 2 e i test che passano da `StorageService`:
  `docker exec php-forestas vendor/bin/pest tests/Feature/Entes tests/Feature/EcPoi tests/Feature/EcTrack tests/Feature/Taxonomy`
  → PASS.

---

### Task 3: l'aggiornamento automatico

⚠️ Eseguito con differenze: [notes.md](notes.md#task-3).

Requisiti: [R6](overview.md#r6), [R11](overview.md#r11).

**File:** crea `app/Jobs/ReindexTracksJob.php`, `app/Jobs/UniqueBuildAppPoisGeojsonJob.php`,
`app/Support/EnteSearchPublisher.php`, `app/Observers/EnteableObserver.php`,
`app/Observers/EnteObserver.php`; modifica `AppServiceProvider::boot()` e `tests/TestCase.php` (i due
job nuovi nell'elenco di `Bus::fake`); test `tests/Feature/Entes/EnteSearchRefreshTest.php`.

**Interfacce prodotte:**

- `ReindexTracksJob::__construct(array $trackIds)` — `list<int>`, coda `default`, non unico.
- `UniqueBuildAppPoisGeojsonJob extends BuildAppPoisGeojsonJob implements ShouldBeUniqueUntilProcessing`,
  con `$uniqueFor = 600`. Il lock si libera quando il job parte, quindi una modifica arrivata dopo
  accoda una nuova scrittura: è la soluzione di `UniqueUpdateEcTrackAwsJob` (oc:9141).
- `EnteSearchPublisher::publish(array $trackIds, array $poiIds = []): void`.

- [x] **Passo 1: scrivi i test**, con `Bus::fake()` sui due job e i collegamenti fatti dalle relazioni
  usate da Nova.

```php
it('aggiorna la ricerca quando si collega un gestore', function (Closure $attach) {
    // dai due lati: EcTrack::enti() con ruolo gestore, Ente::ecTracksGestore()
    Bus::assertDispatched(ReindexTracksJob::class, fn ($job) => $job->trackIds === [$track->id]);
    Bus::assertDispatched(UniqueBuildAppPoisGeojsonJob::class);
})->with('attach dai due lati');

it('aggiorna la ricerca quando si stacca un gestore');            // delete() sul pivot, come «Detach»
it('aggiorna la ricerca quando il ruolo diventa gestore o smette di esserlo');
it('non fa nulla per gli altri ruoli');                           // attach e detach da manutentore: assertNotDispatched
it('aggiorna percorsi e POI quando un ente cambia nome');         // non quando cambia solo la descrizione
it('aggiorna percorsi e POI quando un ente si cancella');
it('riscrive il file anche per un ente che ha solo POI diretti'); // assertNotDispatched(ReindexTracksJob)

it('divide i percorsi in gruppi da 50', function () {
    EnteSearchPublisher::publish($trackIds);                      // 51 percorsi
    Bus::assertDispatchedTimes(ReindexTracksJob::class, 2);
});

it('non fa fallire il salvataggio se Redis non risponde', function () {
    config(['cache.stores.redis' => ['driver' => 'missing']]);
    Cache::forgetDriver('redis');
    $ente->update(['name' => ['it' => 'Nome nuovo']]);
    expect($ente->fresh()->getTranslation('name', 'it'))->toBe('Nome nuovo');
    Log::shouldHaveReceived('error')->once();
});

it('accoda una nuova scrittura del file se la precedente è già partita', function () {
    expect(new UniqueBuildAppPoisGeojsonJob(1))->toBeInstanceOf(ShouldBeUniqueUntilProcessing::class);
});
```

- [x] **Passo 2: verifica che falliscano.**
  `docker exec php-forestas vendor/bin/pest tests/Feature/Entes/EnteSearchRefreshTest.php` → FAIL.
- [x] **Passo 3: scrivi i due job.** `ReindexTracksJob::handle()` carica i percorsi e chiama
  `searchable()` sulla collection. `UniqueBuildAppPoisGeojsonJob` ha un proprio `uniqueId()` e, come
  `UniqueUpdateEcTrackAwsJob`, libera il lock in `failed()`.
- [x] **Passo 4: scrivi `EnteSearchPublisher`.** Tutto dentro `DB::afterCommit()`, con un
  `try/catch` che manda gli errori a `Log::error`, come `TrailRegistryCodeObserver`. Un
  `ReindexTracksJob` ogni 50 percorsi; un `UniqueBuildAppPoisGeojsonJob` per ogni `app_id` dei
  percorsi e dei POI ricevuti. Con due elenchi vuoti non accoda nulla.
- [x] **Passo 5: scrivi gli observer** e registrali in `AppServiceProvider::boot()`.
  - `EnteableObserver`: `created`, `updated` e `deleted`; agisce solo se il collegamento è di un
    percorso e il ruolo, di adesso o di prima, è `gestore`.
  - `EnteObserver`: `updated` se è cambiato `name`; `deleting`, che legge i collegamenti prima che
    spariscano. Passa al publisher i percorsi gestiti e i POI diretti.
- [x] **Passo 6: rilancia** i test del passo 2, poi
  `docker exec php-forestas vendor/bin/pest tests/Feature/Entes tests/Feature/Ente tests/Feature/Nova`
  → PASS.

---

### Task 4: procedura di rigenerazione e prova sui dati locali

⚠️ Eseguito con differenze: [notes.md](notes.md#task-4).

Requisiti: [R9](overview.md#r9), e la prova di [R1](overview.md#r1), [R2](overview.md#r2) e
[R10](overview.md#r10) sui dati veri.

**File:** crea `docs/howto/rigenerare-la-ricerca-per-ente.md`; aggiungi la riga alla tabella
«Procedure» del `CLAUDE.md`, dopo averla mostrata al dev.

- [x] **Passo 1: salva una copia di `pois.geojson` locale** nello scratchpad, per il confronto.
- [x] **Passo 2: chiedi al dev il permesso**, poi rigenera in locale:

```bash
docker exec php-forestas php artisan horizon:terminate          # i worker tengono in memoria il codice vecchio
docker exec php-forestas php artisan scout:import "App\Models\EcTrack"
docker exec php-forestas php artisan wm:build-pois-geojson 1
```

- [x] **Passo 3: confronta con la simulazione dell'overview**, sull'API dei percorsi e sul file dei POI:

| Ricerca | Percorsi | POI |
|---|---|---|
| Comune di Esterzili | 8, con i 6 dell'ente | 15 |
| Agenzia Forestas | 204 | 391 |
| foreste | 164 | 402 |

  Confronta il file nuovo con la copia: oltre a `searchable` non deve cambiare niente. Una differenza
  si spiega prima di andare avanti.
- [x] **Passo 4: prova l'aggiornamento automatico in Nova**: collega e poi stacca un gestore da un
  percorso, e controlla che la ricerca segua. Annota quanto durano i due job.
- [x] **Passo 5: scrivi la procedura**, sul modello di `docs/howto/pulire-i-titoli-delle-tracce.md`:
  i comandi con `php-<APP_NAME>`, i tempi misurati, «Aggiorna ora» nel pannello «Aggiornamento dei dati
  dello shard» del plugin per rinnovare la copia del sito, come verificare. Tre casi: subito dopo il
  deploy, dopo un import, dopo un ritorno indietro.
- [x] **Passo 6: controlli finali.** `docker exec php-forestas composer check` → tutto verde.
