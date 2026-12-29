> Ticket: oc:9234
> Stato: seguito, con 5 task con divergenze annotate in notes.md

# Gestione media library su Laravel — piano di implementazione

> **Per chi esegue:** SUB-SKILL RICHIESTA: superpowers:subagent-driven-development oppure
> superpowers:executing-plans, un task alla volta. I passi usano le checkbox (`- [ ]`).

**Obiettivo:** una voce «Foto» in Nova, per Administrator ed Editor, da cui sfogliare, aggiungere,
assegnare e cancellare le foto di tracce, POI, enti e layer.

**Architettura:** una Resource `App\Nova\Photo` sul modello `Media` del package, con una policy propria. Le
regole (quali foto, copertina, stessa foto, permessi, aggiunta, copia, pubblicazione) stanno in un solo
service, `App\Services\PhotoLibraryService`; Resource, policy e action lo chiamano.

**Stack:** Laravel 12, Nova 5.7.6, Spatie Media Library 11, ebess/advanced-nova-media-library, Pest.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- Il codice sta solo in forestas: nessun file di `wm-package/` cambia ([R15](overview.md#r15)).
- Il branch nasce da `origin/develop` aggiornato, non da quello di oc:9240.
- **Nessun commit, `git add` o push durante l'esecuzione**, nemmeno dai subagent. Il primo commit lo fa il dev.
  `overview.md` non si modifica: i cambiamenti vanno in `notes.md`.
- Identificatori in inglese; commenti, docblock e nomi dei test in italiano.
- Testi con `__('…')`: chiave in inglese, voce in `lang/en.json` e `lang/it.json` ([R16](overview.md#r16)).
- Prima di lanciare un test si legge `.claude/rules/test.md` e si verifica che `phpunit.xml` e `.env.testing`
  puntino a `forestas_testing`. Mai scrivere sul DB reale.
- Comando dei test: `docker exec php-forestas vendor/bin/pest --filter=<NomeFile>`.
- Nei test: `Storage::fake('wmfe')`, `Storage::fake('s3')`, `Queue::fake()` e il PNG in base64, come nel
  `beforeEach` di `tests/Feature/Nova/LayerExistingMediaTest.php`.

## Fatti del codice da conoscere

- `$media->model` restituisce la classe **del package** per tracce, POI e layer (morphMap). Gli observer di forestas
  stanno sulle classi `App\Models\…`: per pubblicare si ricarica il contenuto da quelle.
- Con `$policy` sulla Resource, Nova passa alla policy la **Resource**, non il modello.
- Senza un metodo `runAction` nella policy, Nova chiede `update` per eseguire una action: qui `update` è
  negato, quindi `runAction` serve.
- `Media::copy()` conserva posizione e tutte le proprietà. L'ultimo parametro, `fileAdderCallback`, permette di
  cambiarle. Con `setOrder(null)` Spatie mette la foto in fondo.

## Review Focus

1. Foto con miniatura non ancora generata: si vede l'originale, non un'immagine rotta (Task 2).
2. Nomi e didascalie con HTML: escono come testo, non vengono eseguiti (Task 2).
3. Id di un media fuori elenco (PDF, icona dell'app) aperto o cancellato dall'indirizzo: negato (Task 2 e 3).
4. Una delle foto caricate non è un'immagine: non se ne salva nessuna (Task 4).
5. Due foto con la stessa posizione: la copertina è una sola (Task 1).

---

### Task 1: regole della library

> ⚠️ Fatto in parte in modo diverso: vedi [notes.md](notes.md#task-1-regole-della-library).

Realizza [R2](overview.md#r2), [R6](overview.md#r6), [R13](overview.md#r13) e la parte di calcolo di
[R19](overview.md#r19).

**File:**
- Crea: `app/Services/PhotoLibraryService.php`
- Test: `tests/Feature/Media/PhotoLibraryServiceTest.php`

**Interfacce prodotte:**
- `const COLLECTION = 'default'`
- `const CONTENT_MODELS`: da `media.model_type` alla classe da caricare. `'App\Models\EcTrack' => App\Models\EcTrack`,
  `'App\Models\EcPoi' => App\Models\EcPoi`, `'App\Models\Ente' => App\Models\Ente`,
  `'App\Models\Layer' => Wm\WmPackage\Models\Layer`
- `scopeToPhotos(Builder $query): Builder` — collection, `mime_type like 'image/%'`, i quattro tipi, contenuto
  esistente; seleziona `media.*` e l'attributo booleano `is_cover`
- `isPhoto(Media $media): bool` — le stesse condizioni su una riga
- `isCover(Media $media): bool`
- `contentOf(Media $media): ?Model` — caricato dalla classe di `CONTENT_MODELS`
- `canEditContent(User $user, Model $content): bool` — `Gate::forUser($user)->allows('update', $content)`
- `samePhotoElsewhere(Media $media): Collection` — stesso `file_name` e `size`, altro contenuto, dentro `scopeToPhotos`
- `contentHasPhoto(Model $content, Media $media): bool`

La copertina è la riga con la coppia `(COALESCE(order_column, 0), id)` più bassa fra quelle del contenuto nella
collection `default`. `is_cover` è una sottoquery `NOT EXISTS`, così la index non fa una query per riga.

- [ ] **Passo 1: test che falliscono**
  - `elenca le foto di tracce, POI, enti e layer`: quattro foto, `scopeToPhotos` ne restituisce quattro
  - `lascia fuori documenti, loghi, icone e foto senza contenuto`: un PDF in `attachments`, un `logo` di layer, un
    `icon` di `App`, una foto con `model_id` inesistente; risultato vuoto e `isPhoto` falso per ognuna
  - `la copertina è una sola anche a parità di posizione`: due foto con `order_column` 0; `is_cover` vero solo per
    quella con `id` minore, e `isCover` dà lo stesso esito
  - `trova la stessa foto sugli altri contenuti`: stessa foto su traccia e POI, una diversa su un ente;
    `samePhotoElsewhere` restituisce solo quella del POI
  - `l'Editor modifica solo i contenuti della sua app`: `canEditContent` vero sulla traccia della sua app, falso
    su quella di un'altra app; vero per l'`Administrator` su entrambe
- [ ] **Passo 2:** `--filter=PhotoLibraryServiceTest` → falliscono, la classe non esiste
- [ ] **Passo 3:** scrivi `PhotoLibraryService`
- [ ] **Passo 4:** `--filter=PhotoLibraryServiceTest` → passano

### Task 2: Resource, policy e voce di menu

> ⚠️ Fatto in parte in modo diverso: vedi [notes.md](notes.md#task-2-resource-policy-e-voce-di-menu).

Realizza [R1](overview.md#r1), [R3](overview.md#r3), [R4](overview.md#r4), [R5](overview.md#r5),
[R6](overview.md#r6), [R15](overview.md#r15), [R17](overview.md#r17), [R19](overview.md#r19).

**File:**
- Crea: `app/Nova/Photo.php`, `app/Policies/PhotoPolicy.php`, `app/Nova/Filters/PhotoContentTypeFilter.php`
- Modifica: `app/Providers/NovaServiceProvider.php` (sezione «EC», dopo `Ente`), `lang/it.json`, `lang/en.json`
- Test: `tests/Feature/Nova/PhotoResourceTest.php`

**Interfacce:**
- Usa: `PhotoLibraryService` del Task 1
- Produce: `App\Nova\Photo extends Wm\WmPackage\Nova\Media`, `uriKey(): 'photos'`,
  `public static $policy = PhotoPolicy::class`; `PhotoPolicy`, che riceve `App\Nova\Photo`

**Policy:**
- `viewAny(User)` e `runAction(User, Photo)`: `hasAnyRole(['Administrator', 'Editor'])`
- `view(User, Photo)`: `viewAny` e `isPhoto`
- `delete(User, Photo)`: `view` e `canEditContent` sul contenuto
- `create`, `update`, `replicate`, `restore`, `forceDelete`: `false`

**Resource:**
- `indexQuery` e `detailQuery` passano da `scopeToPhotos` e caricano `model`. L'ordine di default di Nova, `id`
  decrescente, è già dalla più recente. La ricerca è quella ereditata.
- `fields()` sostituisce quelli del package: anteprima, nome, didascalia, contenuto con link, copertina; nella detail
  view anche immagine grande, autore, crediti, link «Modifica» del contenuto e «Stessa foto anche in».
- L'anteprima usa `thumbnail_400_200` se `hasGeneratedConversion()`, altrimenti `getUrl()`.
- I link si costruiscono con `Nova::url('/resources/<uriKey>/<id>')`, `/edit` per la modifica; ogni testo passa da
  `e()`. Il link «Modifica» c'è solo se `canEditContent`.
- La didascalia può essere una stringa o un oggetto con le lingue: si mostra la lingua corrente, poi l'italiano.
- Sulla copertina la detail view mostra: «Questa è la foto di copertina: se la cancelli, la foto successiva
  prende il suo posto.»

**Menu:** `MenuItem::resource(Photo::class)`, con `canSee` che chiede `Photo::authorizedToViewAny($request)`.
Etichetta: `__('Photos')`, «Foto».

- [ ] **Passo 1: test che falliscono**, con le richieste vere a `/nova-api/photos`
  - `la aprono Administrator ed Editor`: 200; `EcEditor`, `Validator`, `Contributor`: 403
  - `la voce del menu segue la stessa regola`
  - `la voce Media resta agli Administrator`: `Nova::resourceForModel(Media)` è `App\Nova\Media`, e per ogni ruolo
    `MediaPolicy` risponde come prima
  - `la index mostra anteprima, didascalia, contenuto e copertina`
  - `si cerca per didascalia e si filtra per tipo di contenuto`
  - `senza miniatura mostra l'originale`
  - `nomi e didascalie con HTML escono come testo`: `<script>` diventa `&lt;script&gt;`
  - `la detail view elenca le altre schede con la stessa foto`
  - `un media fuori elenco non si apre`: `/nova-api/photos/{id del PDF}` non risponde 200
  - `non si modifica da qui`: PUT a `/nova-api/photos/{id}` → 403; la detail view ha il link `/edit` del contenuto
- [ ] **Passo 2:** `--filter=PhotoResourceTest` → falliscono
- [ ] **Passo 3:** scrivi policy, filtro, Resource, voce di menu e traduzioni
- [ ] **Passo 4:** `--filter=PhotoResourceTest` → passano

### Task 3: pubblicazione e cancellazione

> ⚠️ Fatto in parte in modo diverso: vedi [notes.md](notes.md#task-3-pubblicazione-e-cancellazione).

Realizza [R12](overview.md#r12), [R13](overview.md#r13), [R14](overview.md#r14).

**File:**
- Modifica: `app/Services/PhotoLibraryService.php`, `app/Nova/Photo.php`
- Test: `tests/Feature/Nova/PhotoDeleteTest.php`, `tests/Feature/Media/PhotoPublishTest.php`

**Interfacce prodotte:** `publishContent(Model $content): void`, eseguito con `DB::afterCommit()`:
- traccia: `TrackPublisher::republishLinks([$id])`, che riscrive il file e l'indice
- POI: `touch()` su `App\Models\EcPoi`; `EcPoiObserver` rigenera `pois.geojson` e le tracce collegate
- ente: `touch()`, che aggiorna l'indice
- layer: niente, perché `LayerMediaObserver` rigenera già il `config.json` quando una foto si crea o si cancella

In `App\Nova\Photo`:
- `authorizedToDelete()` ferma le richieste con più foto, come `App\Nova\EcPoi::authorizedToDelete()`: `abort(500)` con
  «Le foto si cancellano una alla volta: selezionane una sola.»
- `afterDelete(NovaRequest $request, Model $model)` chiama `publishContent()`

- [ ] **Passo 1: test che falliscono**
  - `cancella una foto e lascia le copie`: DELETE con un id; riga e file spariti, copia sul POI presente
  - `non cancella più foto insieme`: due id → 500, e le foto restano
  - `l'Editor non cancella le foto di un'altra app`: la foto resta
  - `un media fuori elenco non si cancella`: l'id di un PDF; il media resta
  - `la voce Media non cambia`: l'Editor non cancella da `/nova-api/media`
  - `pubblica il contenuto`: per ognuno dei quattro tipi, cancellando la **seconda** foto; `UniqueUpdateEcTrackAwsJob`
    per la traccia, il job di `pois.geojson` per il POI, `UpdateAppConfigJob` per il layer, `updated_at` cambiato per l'ente
- [ ] **Passo 2:** `--filter='PhotoDeleteTest|PhotoPublishTest'` → falliscono
- [ ] **Passo 3:** scrivi `publishContent`, `authorizedToDelete`, `afterDelete`
- [ ] **Passo 4:** stesso comando → passano

### Task 4: aggiungere foto

> ⚠️ Fatto in parte in modo diverso: vedi [notes.md](notes.md#task-4-aggiungere-foto).

Realizza [R7](overview.md#r7), [R13](overview.md#r13), [R14](overview.md#r14), [R18](overview.md#r18).

**File:**
- Crea: `app/Nova/Fields/PhotoUpload.php`, `app/Nova/Actions/AddPhotos.php`,
  `app/Nova/Concerns/HasPhotoContentFields.php`
- Modifica: `app/Services/PhotoLibraryService.php`, `app/Nova/Photo.php`, `lang/*.json`
- Test: `tests/Feature/Nova/AddPhotosTest.php`

**Interfacce prodotte:**
- `PhotoLibraryService::addPhotos(User $user, Model $content, array $files): Collection` — `AuthorizationException` senza
  `canEditContent`; aggiunge in fondo; una sola chiamata a `publishContent()`
- `PhotoLibraryService::editableContentOptions(User $user, string $type): array<int, string>` — id ed etichetta
- `PhotoLibraryService::findContent(string $type, int $id): ?Model` — `null` se il tipo non è in `CONTENT_MODELS`
- `HasPhotoContentFields::contentFields(): array` — due `Select` obbligatori: `content_type` e `content_id`, quest'ultimo
  `searchable()` e con le opzioni caricate da `dependsOn('content_type')`
- `PhotoUpload extends EbessImages`: `resolve()` dà un elenco vuoto, `fillAttributeFromRequest()` mette nell'attributo i
  file di `__media__.<attributo>`, `getCreationRules()` chiede `required|array|min:1` e, per ogni file, `image`; senza ritaglio
- `AddPhotos`: action `standalone()` e `onlyOnIndex()`, etichetta «Aggiungi foto»

- [ ] **Passo 1: test che falliscono**, con POST a `/nova-api/photos/action?action=add-photos`
  - `aggiunge due foto in fondo e la copertina resta la stessa`
  - `sul contenuto senza foto la prima aggiunta è la copertina`
  - `senza contenuto o senza foto non salva`: 422
  - `un file che non è un'immagine blocca tutto`: un PNG e un PDF → 422, nessuna foto aggiunta
  - `l'Editor non aggiunge foto a un'altra app`: nessuna foto aggiunta, anche con l'id scritto a mano
  - `pubblica il contenuto una volta sola`
- [ ] **Passo 2:** `--filter=AddPhotosTest` → falliscono
- [ ] **Passo 3:** scrivi campo, trait, action e metodi del service
- [ ] **Passo 4:** `--filter=AddPhotosTest` → passano
- [ ] **Passo 5: prova nel browser**, con il dev: la finestra della action accetta due foto insieme. Se il campo ebess non
  funziona dentro una action, si usano cinque `File` di Nova («Foto 1»…«Foto 5», obbligatoria la prima) con lo stesso
  `addPhotos()`, e la scelta va in `notes.md`

### Task 5: «Assegna a…»

> ⚠️ Fatto in parte in modo diverso: vedi [notes.md](notes.md#task-5-assegna-a).

Realizza [R10](overview.md#r10), [R11](overview.md#r11), [R13](overview.md#r13), [R14](overview.md#r14),
[R18](overview.md#r18).

**File:**
- Crea: `app/Nova/Actions/AssignPhoto.php`
- Modifica: `app/Services/PhotoLibraryService.php`, `app/Nova/Photo.php`, `lang/*.json`
- Test: `tests/Feature/Nova/AssignPhotoTest.php`

**Interfacce:**
- Usa: `HasPhotoContentFields`, `findContent()`, `contentHasPhoto()`, `publishContent()`
- Produce: `PhotoLibraryService::assignPhoto(User $user, Media $photo, Model $content): Media` — usa `Media::copy()` con
  `setOrder(null)` e le sole `caption`, `author` e `credits` di `ImageCredits`; `AuthorizationException` senza `canEditContent`
- `AssignPhoto`: action `sole()` e `showInline()`, etichetta «Assegna a…». Se il contenuto ha già la foto risponde
  `Action::danger()` con «Questo contenuto ha già la stessa foto.»

- [ ] **Passo 1: test che falliscono**
  - `copia la foto con didascalia, autore e crediti`: file proprio, `id` diverso, originale invariato
  - `la copia non porta le chiavi dell'import`: senza `sardegnasentieri_import` e `sardegnasentieri_nid`
  - `la copia va in fondo`: assegnando una copertina con posizione 0, quella del contenuto di arrivo resta
  - `non crea un doppione`: seconda assegnazione → messaggio di errore, una sola copia
  - `l'Editor non assegna a un'altra app`: nessuna copia
  - `pubblica il contenuto di arrivo`
- [ ] **Passo 2:** `--filter=AssignPhotoTest` → falliscono
- [ ] **Passo 3:** scrivi `assignPhoto()` e la action
- [ ] **Passo 4:** `--filter=AssignPhotoTest` → passano

### Task 6: verifica finale e documentazione

**File:**
- Crea: `docs/knowledge/9234-gestione-foto-in-nova.md`
- Modifica: `CLAUDE.md`, una riga in «Conoscenza», mostrata prima al dev

- [ ] **Passo 1:** `docker exec php-forestas composer check` → stile, PHPStan, migration e test passano
- [ ] **Passo 2:** `git -C wm-package status --short` → vuoto ([R15](overview.md#r15))
- [ ] **Passo 3: prova nel browser con il dev**, da Editor e da Administrator: index, ricerca, filtro, detail view, aggiunta,
  assegnazione, avviso sulla copertina, cancellazione di una foto di prova
- [ ] **Passo 4:** scrivi la pagina di conoscenza con le sezioni «Come funziona oggi», «Perché così», «Come ci siamo
  arrivati». Fra le strade scartate: riusare la voce «Media», la foto in archivio senza contenuto, ritaglio e
  dati modificabili dalla pagina
