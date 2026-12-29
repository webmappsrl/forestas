> Ticket: oc:9240
> Stato: seguito, con 3 divergenze annotate in notes.md

# Link alla scheda del sentiero sul sito — piano di implementazione

> **Per chi esegue:** SUB-SKILL RICHIESTA: superpowers:executing-plans o superpowers:subagent-driven-development.
> I passi usano le caselle (`- [ ]`).

**Obiettivo:** ogni traccia ha in `related_url` la voce «Scheda completa», che apre la sua pagina sul sito.

**Architettura:** una classe costruisce l'indirizzo della pagina sul sito, e la usano sia il QR code delle schede
PDF sia il dettaglio della traccia. La voce si aggiunge in `App\Models\EcTrack::getDetailGeojson()`, da cui
nascono entrambi i file della traccia, senza scrivere nel DB.

**Stack:** Laravel 12, PHP 8.4, Pest.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- **Nessun commit, `git add` o push durante l'esecuzione**, nemmeno dai subagent. Il primo commit lo fa il dev.
- `overview.md` non si tocca: un requisito che cambia va in `notes.md`, «Modifiche ai requisiti».
- Solo file di forestas: niente in `wm-package`, `wp-forestas` o frontend ([R8](overview.md#r8)).
- Testo esatto della voce: `Scheda completa`. Indirizzo esatto: `<sito>/?wmwp_detail=track&wmwp_id=<id>`.
- Identificatori in inglese; commenti e documentazione in italiano.
- Prima di lanciare i test si verifica l'isolamento (`.claude/rules/test.md`): `.env.testing` punta a
  `forestas_testing` e il database esiste. Se non è verificabile, non si lancia e si chiede al dev.

## Casi da non dimenticare

- `related_url` come lista di indirizzi: ogni indirizzo resta, con sé stesso come testo, non «0» (Task 2).
- `related_url` come stringa: il file si scrive e l'indirizzo resta come link (Task 2).
- Una voce «Scheda completa» già scritta a mano: esce una volta sola (Task 2).
- Sito non configurato: `related_url` esce identico a oggi (Task 2).
- Un'etichetta di sole cifre, come «2024»: non viene rinumerata (Task 2).

---

### Task 1: l'indirizzo della pagina in un punto solo

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-1-lindirizzo-della-pagina-in-un-punto-solo)

Realizza [R7](overview.md#r7).

**File:**
- Creare: `app/Support/WebsiteDetailUrl.php`
- Modificare: `app/Support/ForestasPrintSheet.php` (metodo `link()`), `config/forestas.php` e `.env-example`
  (commento di `FORESTAS_WEBSITE_URL`)
- Test: `tests/Feature/WebsiteDetailUrlTest.php`; `tests/Feature/Print/ForestasPrintOverrideTest.php` resta invariato

**Interfaccia prodotta:** `App\Support\WebsiteDetailUrl::for(string $detail, mixed $id): ?string`, con `$detail`
`track` o `poi`.

- [x] **Passo 1: test che fallisce**

```php
it('costruisce l\'indirizzo della pagina sul sito', function (string $base) {
    config(['forestas.website_url' => $base]);

    expect(WebsiteDetailUrl::for('track', 326))->toBe('https://www.example.test/?wmwp_detail=track&wmwp_id=326')
        ->and(WebsiteDetailUrl::for('poi', 7))->toBe('https://www.example.test/?wmwp_detail=poi&wmwp_id=7');
})->with(['https://www.example.test', 'https://www.example.test/']);

it('non dà un indirizzo se il sito non è configurato o non è http(s)', function (?string $base) {
    config(['forestas.website_url' => $base]);

    expect(WebsiteDetailUrl::for('track', 326))->toBeNull();
})->with([[null], [''], ['javascript:alert(1)'], ['https://www.example.test/sentieri']]);

it('non dà un indirizzo senza id', function () {
    config(['forestas.website_url' => 'https://www.example.test']);

    expect(WebsiteDetailUrl::for('track', null))->toBeNull();
});
```

- [x] **Passo 2:** `docker exec php-forestas vendor/bin/pest --filter=WebsiteDetailUrlTest` → fallisce, la classe non esiste.
- [x] **Passo 3:** creare `WebsiteDetailUrl` spostando da `ForestasPrintSheet::link()` il controllo del dominio e la
  costruzione dell'indirizzo, con la stessa espressione regolare. In `link()` restano solo gli escape per il QR
  code e per LaTeX, applicati al risultato di `for()`; `null` resta `null`.
- [x] **Passo 4:** nel commento di `config/forestas.php` e di `.env-example` aggiungere che lo stesso indirizzo è la
  voce «Scheda completa» della app, che vuoto toglie anche quella, e che un dominio nuovo richiede di
  rigenerare i file delle tracce.
- [x] **Passo 5:** `docker exec php-forestas vendor/bin/pest --filter='WebsiteDetailUrlTest|ForestasPrintOverrideTest'` → tutto
  verde, senza aver toccato i valori attesi del secondo.

### Task 2: «Scheda completa» nel JSON della traccia

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2-scheda-completa-nel-json-della-traccia)

Realizza [R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3), [R4](overview.md#r4),
[R5](overview.md#r5) e [R6](overview.md#r6).

**File:**
- Modificare: `app/Models/EcTrack.php` (`getDetailGeojson()`)
- Test: `tests/Feature/EcTrack/TrackWebsiteLinkTest.php`

**Interfaccia:** usa `WebsiteDetailUrl::for('track', $id)`. Produce `EcTrack::WEBSITE_LINK_LABEL = 'Scheda completa'` e il
metodo privato `withWebsiteLink(mixed $relatedUrl): mixed`.

- [x] **Passo 1: test che falliscono.** Preparazione come in `ForestasPropertiesInTrackVersionsTest` (dischi finti,
  `wmfe_track_versions` = `legacy,v1`) più `config(['forestas.website_url' => 'https://www.example.test'])`. Due
  funzioni di supporto nel file: `websiteLinkTrack(mixed $relatedUrl = null): EcTrack` crea la traccia;
  `publishedRelatedUrl(EcTrack $track, string $versionPrefix): ?array` lancia `UpdateEcTrackAwsJob` e legge
  `properties.related_url` dal file scritto. `$url` è `https://www.example.test/?wmwp_detail=track&wmwp_id=<id>`.

| Test | `related_url` nel DB | Atteso, con `toBe` (l'ordine conta) |
|---|---|---|
| `mette Scheda completa in entrambi i file` | assente | `['Scheda completa' => $url]` con prefisso `''` e `'v1/'` |
| `la mette in cima e lascia gli altri link` | `['B' => 'https://b.it', 'A' => 'https://a.it']` | `['Scheda completa' => $url, 'B' => …, 'A' => …]` |
| `esce una volta sola se c'è già` | `['A' => 'https://a.it', 'Scheda completa' => 'https://vecchio.it']` | `['Scheda completa' => $url, 'A' => …]` |
| `tiene gli indirizzi di una lista` | `['https://a.it']` | `['Scheda completa' => $url, 'https://a.it' => 'https://a.it']` |
| `tiene un indirizzo scritto come stringa` | `'https://a.it'` | come sopra |
| `non rinumera un'etichetta di sole cifre` | `['2024' => 'https://a.it']` | la chiave `2024` c'è ancora, con `https://a.it` |
| `senza sito configurato lascia i link com'erano` | `['A' => 'https://a.it']`, `website_url` `null` | `['A' => 'https://a.it']` |
| `senza sito e senza link non aggiunge la chiave` | assente, `website_url` `null` | `null` |
| `non scrive nel DB` | `['A' => 'https://a.it']` | dopo il job, `$track->fresh()->properties['related_url']` è `['A' => 'https://a.it']` |

- [x] **Passo 2:** `docker exec php-forestas vendor/bin/pest --filter=TrackWebsiteLinkTest` → falliscono quelli che
  aspettano la voce.
- [x] **Passo 3:** implementare `withWebsiteLink()`. Se `for()` dà `null` torna il valore ricevuto. Altrimenti una
  stringa o una lista diventano `indirizzo => indirizzo`, e la voce si antepone con l'operatore `+`, non con
  `array_merge`, che rinumera le chiavi di sole cifre. `getDetailGeojson()` assegna il risultato solo se non è
  `null`. Il docblock dice perché la voce è calcolata e che il sito la nasconde con un filtro.
- [x] **Passo 4:** `docker exec php-forestas vendor/bin/pest tests/Feature/EcTrack` → tutto verde.

### Task 3: procedura di rilascio e documentazione

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-3-procedura-di-rilascio-e-documentazione)

Realizza [R9](overview.md#r9).

**File:**
- Creare: `docs/howto/link-alla-scheda-sul-sito.md`
- Modificare: `docs/howto/deploy-automatico.md` (elenco «Cosa non fa, e va fatto a mano» e la riga su
  `FORESTAS_WEBSITE_URL`)

- [x] **Passo 1:** scrivere la procedura, con queste parti:
  1. **Prima del deploy:** `FORESTAS_WEBSITE_URL` valorizzata nel `.env` del server. **In produzione**, il filtro
     di `wp-forestas` già online: senza, ogni pagina di sentiero mostra un link a sé stessa.
  2. **Dopo il deploy:** in Nova, dettaglio dell'App, action «Update Tracks on AWS» (solo super admin): riscrive i
     file di tutte le tracce.
  3. **Controllare:** `curl -s <aws>/tracks/<id>.json | jq '.properties.related_url'` e lo stesso su
     `tracks/v1/<id>.json`; poi la voce nella app, sotto «Link utili».
  4. **Tornare indietro:** deploy della versione precedente, poi di nuovo l'action: i file già scritti tengono la
     voce finché non si riscrivono.
  5. **Se cambia il dominio del sito:** aggiornare il `.env`, riavviare Horizon, rilanciare l'action.
- [x] **Passo 2:** in `deploy-automatico.md` aggiungere la voce «Il primo deploy del link alla scheda sul sito
  (oc:9240)» con il rimando, e correggere «Vuoto: le schede escono senza QR code».
- [x] **Passo 3:** `docker exec php-forestas composer check` → stile, PHPStan, migration e test verdi.
- [x] **Passo 4:** prova sul DB locale, in sola lettura: con `tinker`, `getDetailGeojson()` di una traccia con link e
  di una senza; la voce è la prima e l'indirizzo si apre sul sito.

La pagina di conoscenza e l'indice del `CLAUDE.md` si aggiornano alla chiusura, in `Fase: update-context`.
