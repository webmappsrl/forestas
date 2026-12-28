# Recuperare gli avvisi di GeoHub e rifare i collegamenti per vicinanza

Due command da lanciare a mano, una volta per ambiente, dopo il deploy di oc:9231. **Prima gli avvisi, poi i
collegamenti.** Tutti e due si possono rilanciare; il secondo, se
si è interrotto, con `--republish`.

`<APP_NAME>` è il suffisso dei container dell'ambiente: `php-forestasdev` su dev, `php-forestasuat` su
UAT, `php-forestas` in produzione e in locale.

## Lanciarli

1. **Guarda cosa creerebbe il primo**, senza scrivere:

   ```bash
   docker exec php-<APP_NAME> php artisan forestas:restore-geohub-warnings --dry-run
   ```

2. **Crea i quattro avvisi**, il type «Avvertenze» e l'icona `txn-warning`:

   ```bash
   docker exec php-<APP_NAME> php artisan forestas:restore-geohub-warnings
   ```

   Se l'icona non si può aggiungere si ferma senza creare nulla. Un avviso che la redazione ha poi cancellato
   o modificato non viene ricreato né sovrascritto.
3. **Guarda quali collegamenti cambierebbero:**

   ```bash
   docker exec php-<APP_NAME> php artisan forestas:relink-proximity --dry-run
   ```

   Passa tutti i POI e tutte le tracce: conta qualche minuto. Compaiono i contenuti creati o spostati in Nova e
   poche tracce che l'import aveva collegato a tracce lontane; se l'elenco è molto più lungo, fermati e capisci
   perché.
4. **Riscrivi i collegamenti:**

   ```bash
   docker exec php-<APP_NAME> php artisan forestas:relink-proximity
   ```

   Prima di scrivere salva le due tabelle in `storage/app/private/proximity-links/`; il percorso esatto è nella
   prima riga dell'output. Per un solo elemento: `--poi=<id>` o `--track=<id>`.

   I JSON delle tracce si rigenerano alla fine. **Se il command si interrompe o segnala errori, rilancialo con
   `--republish`**: senza, al secondo giro i collegamenti risultano già a posto e i JSON restano vecchi.

## Controllare

- In Nova i quattro avvisi si trovano fra gli EC POI: due «Frana», «Vegetazione invadente», «Ponte Tibetano NON
  praticabile». Ognuno ha delle tracce collegate.
- Nell'app e nella mappa interattiva del sito compaiono come triangoli rossi, avvicinando la mappa.

## Tornare indietro

- **Gli avvisi** si cancellano da Nova, uno alla volta.
- **I collegamenti** si rimettono dalla copia salvata, che contiene le righe di `ec_poi_ec_track` e
  `ec_track_related_tracks` com'erano. Non c'è un command che lo faccia: le tabelle vanno riscritte a mano, e i
  JSON delle tracce rigenerati.
