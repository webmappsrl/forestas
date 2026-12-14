> Ticket: oc:9093
> Stato: in approvazione

# I file dei media cancellati restano su MinIO — Piano

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development
> (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use
> checkbox (`- [ ]`) syntax for tracking.

**Goal:** l'import smette di cancellare e riscaricare le foto a ogni reset, e un command toglie
dal bucket le cartelle dei media che a database non esistono più.

**Architecture:** ogni media importato porta nei `custom_properties` il nid del contenuto Drupal
da cui viene. Il reset, prima di troncare, cancella i media il cui nid la fonte non ha più e
stacca gli altri portandoli a `model_id = 0`; ogni job si riprende poi i suoi per nid, su
qualunque `model_id` si trovino. La cancellazione avviene all'inizio, dove la risposta della
fonte è certa, e non alla fine, dove «nessuno l'ha reclamato» confonderebbe un contenuto sparito
con un job caduto. Un command a parte, manuale, rimuove dal bucket le cartelle senza riga.

**Tech Stack:** PHP 8.4, Laravel 12, PostgreSQL, `spatie/laravel-medialibrary`, MinIO, Pest.

**Spec:** [overview.md](overview.md)

## Global Constraints

- Commit con scope `fix(oc:9093): …`, messaggi, commenti e docblock in italiano.
- Identificatori in inglese, anche locali e parametri di closure.
- Nessun commit durante l'esecuzione: il primo lo fa il dev.
- Prima di lanciare la suite, leggere [.claude/rules/test.md](../../../.claude/rules/test.md):
  il database reale non va toccato.
- Le chiavi dei `custom_properties` esistenti — `sardegnasentieri_import`,
  `sardegnasentieri_source_url` — non cambiano nome né significato.
- Nessuna migration: `model_id` e `model_type` restano `not null`, e lo stato «staccato» è la
  sentinella `model_id = 0`.

## Review Focus

- Un contenuto importato **senza** nid: due tracce locali non hanno
  `properties->sardegnasentieri_id`. Il sync non deve trattare `null` come un nid valido che
  accomuna media di contenuti diversi, e quei media non vanno né staccati né cancellati.
- Lo stesso URL su contenuti diversi: 1.188 URL in locale stanno su più contenuti, uno su 81.
  La coppia (nid, URL) deve restare la chiave, mai l'URL da solo.
- Una cancellazione di massa al posto di `$media->delete()` riga per riga: con una delete SQL i
  file restano sul bucket, cioè esattamente il difetto che il ticket chiude.
- La fonte che non risponde durante il reset: la lista dei nid torna vuota e non deve valere come
  «non esiste più niente».
- Il command lanciato mentre l'import scarica: una cartella appena creata non va cancellata.

---

### Task 1: Il nid del contenuto nei `custom_properties`

Realizza [R1](overview.md#r1).

**Files:**
- Modify: `app/Services/Import/SardegnaSentieriMediaSyncService.php`
- Test: `tests/Feature/Import/MediaSourceNidTest.php` (create)

**Interfaces:**
- Produces: sulla classe `SardegnaSentieriMediaSyncService`, la costante
  `SOURCE_NID = 'sardegnasentieri_nid'` e il metodo pubblico
  `sourceNid(Model $model): ?string`, usati dai task 2 e 3.

La chiave sta in posti diversi secondo il modello, e il metodo li copre tutti e tre:

| Modello | Dove | Verificato in locale |
|---|---|---|
| `EcTrack` | `properties['sardegnasentieri_id']` | 761 tracce su 763 |
| `EcPoi` | `properties['out_source_feature_id']`, con fallback su `properties['sardegnasentieri_id']` | 971 POI su 971 con `out_source_feature_id`, **nessuno** con `sardegnasentieri_id` |
| `Ente` | colonna `sardegnasentieri_id` | 93 su 93 |

- [ ] **Step 1: Write the failing test**

```php
it('scrive il nid della traccia nei custom properties del media', function () {
    $track = EcTrack::factory()->create(['properties' => ['sardegnasentieri_id' => '4321']]);

    app(SardegnaSentieriMediaSyncService::class)->syncImportedImages($track, [
        ['url' => 'https://example.test/a.jpg', 'autore' => '', 'credits' => '', 'order' => 0],
    ]);

    expect($track->fresh()->getMedia('default')->first()->custom_properties['sardegnasentieri_nid'])
        ->toBe('4321');
});

it('legge il nid del poi da out_source_feature_id', function () { /* EcPoi con out_source_feature_id */ });

it('legge il nid dell ente dalla sua colonna', function () { /* Ente::factory()->create(['sardegnasentieri_id' => '77']) */ });

it('non scrive la chiave quando il contenuto non ha un nid', function () {
    $track = EcTrack::factory()->create(['properties' => []]);
    // il media nasce senza la chiave `sardegnasentieri_nid`, non con null
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `docker exec php-forestas php artisan test --filter=MediaSourceNidTest`
Expected: FAIL — la chiave non esiste nei `custom_properties`.

- [ ] **Step 3: Implementare `sourceNid()` e aggiungere la chiave in `syncOne()`**

`sourceNid()` restituisce il nid come stringa, o `null` se il modello non ne ha uno. In
`syncOne()` la chiave entra in `$customProps` solo quando il nid non è `null`, con la stessa
logica già usata per `caption` e `title`: una chiave assente non si scrive, così il merge non
sovrascrive con `null` quello che c'è.

Nel docblock spiegare perché serve: `model_id` non sopravvive al `RESTART IDENTITY` del reset.

- [ ] **Step 4: Run test to verify it passes**

Run: `docker exec php-forestas php artisan test --filter=MediaSourceNidTest`
Expected: PASS

- [ ] **Step 5: Verificare che il merge riempia anche i media già esistenti**

Un test che crea un media con i soli `sardegnasentieri_import` e `sardegnasentieri_source_url`,
rilancia il sync con lo stesso URL e verifica che ora porti anche il nid, senza che il file
venga riscaricato.

- [ ] **Step 6: Commit** (lo fa il dev)

---

### Task 2: Il sync reclama i media dal nid, ovunque siano

Realizza [R2](overview.md#r2) e la parte di [R8](overview.md#r8) che riguarda il sync.

**Files:**
- Modify: `app/Services/Import/SardegnaSentieriMediaSyncService.php`
- Test: `tests/Feature/Import/MediaReclaimByNidTest.php` (create)

**Interfaces:**
- Consumes: `SOURCE_NID` e `sourceNid()` dal Task 1.
- Produces: sulla classe, la costante `DETACHED_MODEL_ID = 0` (usata dal Task 3) e il metodo
  privato `mediaForSource(Model&HasMedia $model, string $collection, ?string $nid): Collection`,
  che sostituisce `$model->getMedia($collection)` in `syncOne()`, `pruneRemoved()` e
  `pruneDuplicates()`.

Comportamento di `mediaForSource()`:

- con un nid, cerca nella tabella `media` le righe di quella collection e di quel
  `model_type` che portano quel nid, **su qualunque `model_id`**, zero compreso, e riattacca al
  modello corrente quelle che puntano altrove, aggiornando `model_id` senza eventi (i file non si
  spostano: il path dipende dall'id del media, non da quello del modello);
- senza nid, torna a `$model->getMedia($collection)`, il comportamento di oggi;
- in entrambi i casi **esclude** i media attaccati al modello che portano un nid diverso dal suo.

Il filtro sul tipo usa `$model->getMorphClass()` e non `$model::class`: il package salva il tipo
come `App\Models\<Classe>`.

- [ ] **Step 1: Write the failing test**

```php
it('riprende le foto staccate che portano il suo nid', function () {
    // media con nid 4321 e model_id = 0; traccia con nid 4321 e id qualsiasi.
    // Atteso: dopo il sync il media è sulla traccia, il suo id di riga non è cambiato
    // e il file non è stato riscaricato.
});

it('riprende le foto attaccate a un altro contenuto che portano il suo nid', function () {});

it('non tocca le foto che portano il nid di un altro contenuto', function () {
    // traccia con nid 1111 che si ritrova addosso un media con nid 2222:
    // dopo un sync con manifest vuoto il media con nid 2222 esiste ancora.
});

it('toglie le foto che il manifest non ha più, fra quelle del proprio nid', function () {});

it('senza nid si comporta come prima', function () {
    // traccia senza sardegnasentieri_id: pruneRemoved cancella i media del modello come oggi.
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `docker exec php-forestas php artisan test --filter=MediaReclaimByNidTest`
Expected: FAIL — oggi il sync guarda solo i media del modello: quelli staccati non vengono visti e quelli di un altro nid vengono cancellati.

- [ ] **Step 3: Implementare `mediaForSource()` e usarlo nei tre punti**

La query filtra `collection_name`, `model_type` e `custom_properties->>'sardegnasentieri_nid'`.
La colonna è `json` senza indice: su 5.592 righe locali una query costa ~10 ms, circa un minuto
su un import intero, accettabile. Il riaggancio usa `updateQuietly` per non far scattare gli
observer del package.

- [ ] **Step 4: Run test to verify it passes**

Run: `docker exec php-forestas php artisan test --filter=MediaReclaimByNidTest`
Expected: PASS

- [ ] **Step 5: Verificare che i test esistenti dei media passino ancora**

Run: `docker exec php-forestas php artisan test tests/Feature/Import`
Expected: PASS — in particolare `AttachmentsImportTest`, `MediaCaptionTest` e `MediaSizeLimitTest`, che usano il service vero.

- [ ] **Step 6: Commit** (lo fa il dev)

---

### Task 3: Il reset cancella i nid spariti e stacca il resto

Realizza [R3](overview.md#r3), [R6](overview.md#r6), [R7](overview.md#r7) e la parte di
[R8](overview.md#r8) che riguarda il reset.

**Files:**
- Modify: `app/Console/Commands/ImportSardegnaSentieriCommand.php` (`resetData()`, riga 901)
- Test: `tests/Feature/Import/ResetMediaHandoverTest.php` (create)

**Interfaces:**
- Consumes: `SOURCE_NID`, `DETACHED_MODEL_ID` e `sourceNid()` dai task 1 e 2.
- Produces: in `resetData()`, prima dei `TRUNCATE` già presenti, tre passi nuovi. Il metodo
  privato `liveSourceNids(SardegnaSentieriSource $source): array` restituisce i nid che la fonte
  ha ancora.

I tre passi, nell'ordine:

1. **La lista.** `liveSourceNids()` unisce le chiavi di `getPoiList()`, `getTrackList()` e
   `getEnteList()`, come stringhe. Sono tre chiamate che `importPois()`, `importTracks()` e
   `importEnti()` rifaranno poco dopo: `resetData()` gira alla riga 186, prima di loro, e il
   doppio costo di tre liste su un reset da 45 minuti è accettabile. Spiegarlo in un commento.
2. **La guardia.** Se la lista è vuota, o se i media da cancellare superano il 20% dei media
   importati, si esce con un ERROR e `self::FAILURE` **senza cancellare né troncare**: una lista
   vuota vuol dire che la fonte non ha risposto.
3. **La cancellazione e il distacco.** I media importati il cui nid non è nella lista si
   cancellano uno per uno con `$media->delete()` — mai una delete di massa, o i file restano sul
   bucket. Gli altri media importati **che hanno la chiave del nid** passano a
   `DETACHED_MODEL_ID`. Quelli **senza** la chiave non si toccano: staccati, nessuno potrebbe più
   reclamarli.

- [ ] **Step 1: Write the failing test**

```php
it('cancella i media il cui nid la fonte non ha piu', function () {
    // fonte che elenca il nid 4321; media con nid 4321 e media con nid 7777.
    // Atteso: il media 7777 non esiste più, il 4321 sì.
});

it('cancella anche i media staccati il cui nid la fonte non ha piu', function () {
    // media con nid 7777 e model_id = 0.
});

it('stacca i media che restano', function () {
    // dopo resetData, il media con nid 4321 ha model_id = 0 e `getMedia()` della traccia
    // non lo restituisce più.
});

it('non tocca i media senza nid', function () {
    // restano attaccati al loro model_id e non vengono cancellati.
});

it('si ferma senza cancellare se la fonte non elenca nulla', function () {
    // lista vuota: nessun media cancellato, nessuna tabella troncata, exit FAILURE.
});

it('si ferma se dovrebbe cancellare piu di un quinto dei media importati', function () {});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `docker exec php-forestas php artisan test --filter=ResetMediaHandoverTest`
Expected: FAIL — `resetData()` oggi non tocca la tabella `media`.

- [ ] **Step 3: Implementare i tre passi in `resetData()`**

`resetData()` oggi non riceve la sorgente: va passata dal punto di chiamata (riga 186), dove è
già disponibile. La soglia del 20% è una costante della classe con un nome che la spiega.
La cancellazione e il distacco riguardano solo i media con `custom_properties->>'sardegnasentieri_import' = 'true'`.

- [ ] **Step 4: Run test to verify it passes**

Run: `docker exec php-forestas php artisan test --filter=ResetMediaHandoverTest`
Expected: PASS

- [ ] **Step 5: Verificare che un media staccato sia invisibile**

Un test che mette un media a `model_id = 0` e verifica che `getMedia()` della traccia che aveva
quell'id non lo restituisca.

- [ ] **Step 6: Commit** (lo fa il dev)

---

### Task 4: Il command che rimuove le cartelle orfane

Realizza [R4](overview.md#r4) e [R5](overview.md#r5).

**Files:**
- Create: `app/Console/Commands/CleanOrphanMediaFilesCommand.php`
- Test: `tests/Feature/Media/CleanOrphanMediaFilesCommandTest.php` (create)

**Interfaces:**
- Produces: il command `sardegnasentieri:clean-orphan-media` con le opzioni `--dry-run`,
  `--force` (salta la conferma, per un uso non interattivo) e `--min-age-hours=6`.

Cosa fa, nell'ordine:

1. stampa endpoint, bucket, prefisso dello shard, numero di righe `media` e numero di cartelle
   trovate sul bucket;
2. si ferma se le righe `media` sono zero;
3. prende un campione di media vivi e verifica che le loro cartelle esistano sul bucket: se non
   ne trova nessuna, database e bucket non sono dello stesso ambiente e si ferma;
4. chiede conferma, a meno di `--dry-run` o `--force`;
5. cancella una cartella per volta, saltando quelle scritte da meno di `--min-age-hours` ore e
   rileggendo la riga `media` di quell'id subito prima di cancellare;
6. scrive l'elenco dei prefissi cancellati in `storage/logs/clean-orphan-media-<data>.txt` e
   stampa quante cartelle ha tolto;
7. stampa due righe informative: quanti media importati non hanno `sardegnasentieri_nid` e
   quanti sono rimasti staccati a `model_id = 0`.

- [ ] **Step 1: Write the failing test**

```php
it('cancella solo le cartelle senza riga a database', function () {
    // due cartelle sul disco finto: una di un media esistente, una di un id che non esiste.
    // Atteso: resta solo la prima.
});

it('conta anche i media staccati fra quelli vivi', function () {
    // un media a model_id = 0 ha la sua riga: la sua cartella non va cancellata.
});

it('con dry-run non cancella niente', function () {});

it('si ferma quando la tabella media è vuota', function () {});

it('si ferma quando nessun media vivo ha la sua cartella sul bucket', function () {});

it('salta le cartelle scritte da poco', function () {});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `docker exec php-forestas php artisan test --filter=CleanOrphanMediaFilesCommandTest`
Expected: FAIL — la classe del command non esiste.

- [ ] **Step 3: Implementare il command**

Il prefisso da cui elencare è `StorageService::make()->getShardBasePath($appId).'media'`, con
`$appId` preso dall'app dell'import. Le cartelle si elencano con `directories()` sul disco
`wmfe`, e l'id è l'ultimo segmento del path.

- [ ] **Step 4: Run test to verify it passes**

Run: `docker exec php-forestas php artisan test --filter=CleanOrphanMediaFilesCommandTest`
Expected: PASS

- [ ] **Step 5: Provare il dry-run sul MinIO locale**

Run: `docker exec php-forestas php artisan sardegnasentieri:clean-orphan-media --dry-run`
Expected: stampa i conteggi e l'elenco, non cancella nulla. Il MinIO locale va acceso
(`docker start minio-forestas`) e rifermato dopo.

- [ ] **Step 6: Commit** (lo fa il dev)

---

### Task 5: PHPStan e formattazione

**Files:** nessuno nuovo.

- [ ] **Step 1: PHPStan**

Run: `docker exec php-forestas vendor/bin/phpstan analyse`
Expected: nessun errore sui file toccati; gli errori preesistenti su altri file non bloccano.

- [ ] **Step 2: Formattazione dei soli file toccati**

Run: `docker exec php-forestas vendor/bin/pint app/Services/Import/SardegnaSentieriMediaSyncService.php app/Console/Commands/ImportSardegnaSentieriCommand.php app/Console/Commands/CleanOrphanMediaFilesCommand.php tests/Feature/Import tests/Feature/Media`
Expected: nessuna modifica fuori dai file della feature.
