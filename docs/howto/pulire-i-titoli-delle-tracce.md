# Togliere il codice del sentiero dai titoli delle tracce

`forestas:clean-track-titles` toglie dai titoli il codice del Catasto, scrive nel `ref` area e numero
(`G-602E`) e mette nel registro le 8 tracce con i cartelli sbagliati. Si lancia **una volta per
ambiente**, dopo il deploy del codice: prima dev, poi UAT, poi produzione. Da lì in poi il `ref` si
aggiorna da solo. Cosa fa e perché: [catasto-sentieri.md](../knowledge/catasto-sentieri.md) (oc:9160).

**Su dev e UAT si rilancia anche dopo un import da Sardegna Sentieri**, che riporta titoli e `ref` di
Drupal ([import-sardegna-sentieri-a-mano.md](import-sardegna-sentieri-a-mano.md)).

`<APP_NAME>` è il suffisso dei container dell'ambiente: `php-forestasdev` su dev, `php-forestasuat` su
UAT, `php-forestas` in produzione e in locale.

## Lanciarlo

1. **Guarda cosa cambierebbe.** Non scrive nulla:

   ```bash
   docker exec php-<APP_NAME> php artisan forestas:clean-track-titles --dry-run
   ```

   Sulla copia di produzione del 23/12/2026: 8 codici da aggiungere, 924 titoli su 615 tracce, 558
   `ref`, 5 titoli da controllare a mano. Se i numeri sono molto diversi, fermati e cerca il motivo.
2. **Lancialo**, con `--isolated`:

   ```bash
   docker exec php-<APP_NAME> php artisan forestas:clean-track-titles --isolated
   ```

   `--isolated` impedisce due lanci insieme. Senza, il secondo si ferma con un errore e non scrive
   nulla. Il command si ferma allo stesso modo se qualcuno cambia un titolo in Nova durante il lancio:
   basta rilanciarlo.
3. **Annota il percorso del file** che stampa all'inizio
   (`storage/app/private/track-titles/AAAA-MM-GG_HHMMSS.json`): contiene i valori di prima e serve per
   tornare indietro. Un deploy non lo cancella.
4. **Tieni l'elenco «Titoli da controllare a mano»**: li corregge Forestas. Vale quello del primo
   lancio. Dal secondo contiene anche le tracce 348 e 753, i cui titoli finiscono con il codice di un
   altro sentiero.
5. **Se la pubblicazione non riesce**, o se il lancio si interrompe dopo aver scritto, titoli e `ref`
   sono già giusti ma sito, ricerca e tile sono vecchi. Si ripara con:

   ```bash
   docker exec php-<APP_NAME> php artisan forestas:clean-track-titles --republish
   ```

## Controllare

- **Un nuovo `--dry-run`** dà 0 codici, 0 titoli e 0 `ref`. Se resta un `ref` da scrivere, un job già
  in esecuzione ha rimesso quello vecchio: si rilancia il command.
- **Le code in Horizon** si svuotano: 618 tracce ripubblicate insieme sono un job per traccia, più le
  tile una volta sola per tutta l'app.
- **Il sito** mostra i titoli nuovi dal primo rinnovo della sua copia delle tracce, o subito con
  «Aggiorna ora».
- **I vecchi indirizzi** rimandano a quelli senza codice. Su dev, prima di passare a UAT:

  ```bash
  curl -sI https://wp.forestas.dev.maphub.it/sentiero/sos-nibberos-monte-rasu-g-602e/ | grep -iE '^HTTP|^location'
  ```

  Deve rispondere `301` verso `https://wp.forestas.dev.maphub.it/sentiero/sos-nibberos-monte-rasu/`.
  Se risponde `404`, non si passa agli altri ambienti.

Le tracce 130 e 406 finiscono con lo stesso titolo, e così la 1 e la 197: le distingue il `ref`.

## Tornare indietro

Il command non rimette i valori di prima da solo. Questo script li legge dal file del lancio: toglie
dal registro i codici aggiunti, rimette titoli e `ref`, ripubblica le tracce. Provato sulla copia di
produzione: nessuna differenza rispetto a prima del lancio.

- **Un titolo corretto in Nova dopo il lancio** torna anche lui al valore di prima.
- **Togliere un codice cancella anche le righe del registro catastale** agganciate a quel codice: si
  ricreano rileggendo il foglio ([registro-catastale.md](../knowledge/registro-catastale.md)).
- **Finché resta il codice nuovo dell'applicazione**, la prima modifica al codice di una traccia nel
  registro riscrive il suo `ref`.

```bash
docker exec php-<APP_NAME> php artisan tinker --execute="$(cat <<'PHP'
$file = json_decode(file_get_contents(storage_path('app/private/track-titles/<file>.json')), true, flags: JSON_THROW_ON_ERROR);
DB::transaction(function () use ($file) {
    $codes = \Wm\WmPackage\TrailRegistry\Models\TrailRegistryCode::whereNotNull('ec_track_id')->get()
        ->filter(fn ($code) => in_array(\App\Support\TrackRegistryCode::full($code), $file['added_codes'], true));
    \Wm\WmPackage\TrailRegistry\Models\TrailRegistryCode::withoutEvents(fn () => $codes->each->delete());
    foreach ($file['tracks'] as $track) {
        DB::table('ec_tracks')->where('id', $track['id'])->update([
            'name' => json_encode($track['name'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'properties' => $track['ref'] === null
                ? DB::raw("properties - 'ref'")
                : DB::raw("jsonb_set(properties, '{ref}', to_jsonb(".DB::getPdo()->quote($track['ref']).'::text))'),
        ]);
    }
    echo "Codici tolti: {$codes->count()}, tracce rimesse: ".count($file['tracks'])."\n";
});
print_r(\App\Support\TrackPublisher::publish(array_column($file['tracks'], 'id')));
PHP
)"
```

L'ultima riga stampa gli errori di pubblicazione: `Array ( )` vuoto vuol dire che è andata bene.
