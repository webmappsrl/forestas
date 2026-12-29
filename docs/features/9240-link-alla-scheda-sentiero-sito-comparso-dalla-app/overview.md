> Ticket: oc:9240
> Stato: chiusa il 2026-12-29 · approvata il 2026-12-29

# Link alla scheda-sentiero (sito) comparso dalla app

## Cosa cambia

Nel dettaglio di una traccia, la app mostra di nuovo fra i «Link utili» la voce «Scheda completa», che
apre la pagina della stessa traccia sul sito WordPress. La voce c'è su ogni traccia senza che nessuno la
inserisca, comprese quelle create in Nova. Sulle tracce già pubblicate compare dopo aver rigenerato i loro file.

## Perché

Il cliente la chiede nel ticket: «come era nella precedente versione». Nella app 32 di Geohub la voce
esisteva perché l'import la salvava in `related_url` (`{"Scheda completa": "https://www.sardegnasentieri.it/…"}`).
Forestas importa da Drupal e non da Geohub, quindi la voce non è mai arrivata. Allo scrum del 28/12/2026
(09:03) si è detto che va creata in automatico.

## Punto di partenza

- La app mostra ogni voce di `properties.related_url` sotto «Link utili», con l'icona a globo: la chiave è il
  testo, non tradotto, il valore è l'indirizzo (`wm-core`, `related-urls.component.ts`). Il frontend non va
  toccato.
- Su UAT 75 tracce su 776 hanno link in `related_url`, inseriti a mano o importati; nessuna ha un link al sito
  nuovo.
- `ForestasPrintSheet::link()` ([ForestasPrintSheet.php](../../../app/Support/ForestasPrintSheet.php)) costruisce
  già l'indirizzo della pagina per il QR code delle schede PDF: `<sito>/?wmwp_detail=track&wmwp_id=<id>`, da
  `FORESTAS_WEBSITE_URL`. Provato in produzione il 29/12/2026: la traccia 326 arriva alla sua pagina, un id
  inesistente dà 404.
- `UpdateEcTrackAwsJob` scrive due file per traccia: `tracks/<id>.json`, che leggono app e webapp di produzione
  e di UAT, e `tracks/v1/<id>.json`, che leggono il sito e la app di dev. La webapp passerà a `v1` a breve
  (dev, 29/12/2026).
- Il sito mostra ogni voce di `related_url` sotto «Collegamenti», senza filtri
  (`wp-forestas/themes/forestas-child/wp-package/track.php`).

## Requisiti

- <a id="r1"></a>**R1** — Il JSON di ogni traccia ha in `related_url` la voce «Scheda completa», con l'indirizzo
  `<sito>/?wmwp_detail=track&wmwp_id=<id>`.
  - Verifica: [TrackWebsiteLinkTest.php](../../../tests/Feature/EcTrack/TrackWebsiteLinkTest.php) › `mette Scheda completa nel file`
- <a id="r2"></a>**R2** — La voce è identica nei due file, `tracks/<id>.json` e `tracks/v1/<id>.json`: la app e la
  webapp la mostrano prima e dopo il passaggio a `v1`.
  - Verifica: [TrackWebsiteLinkTest.php](../../../tests/Feature/EcTrack/TrackWebsiteLinkTest.php) › `mette Scheda completa nel file` (dataset «senza versione» e «v1»)
- <a id="r3"></a>**R3** — La voce è la prima di `related_url`; gli altri link della traccia restano, con lo stesso
  testo, lo stesso indirizzo e lo stesso ordine.
  - Verifica: [TrackWebsiteLinkTest.php](../../../tests/Feature/EcTrack/TrackWebsiteLinkTest.php) › `la mette in cima e lascia gli altri link`
  - Verifica: [TrackWebsiteLinkTest.php](../../../tests/Feature/EcTrack/TrackWebsiteLinkTest.php) › `non rinumera un`
- <a id="r4"></a>**R4** — La voce è calcolata quando si scrive il file: `related_url` nel DB e il campo «Related
  URL» in Nova non cambiano.
  - Verifica: [TrackWebsiteLinkTest.php](../../../tests/Feature/EcTrack/TrackWebsiteLinkTest.php) › `non scrive la voce nel DB`
- <a id="r5"></a>**R5** — «Scheda completa» compare una volta sola: se la traccia ha già una voce con quel testo,
  vale l'indirizzo calcolato.
  - Verifica: [TrackWebsiteLinkTest.php](../../../tests/Feature/EcTrack/TrackWebsiteLinkTest.php) › `esce una volta sola`
- <a id="r6"></a>**R6** — Se `FORESTAS_WEBSITE_URL` manca o non è un indirizzo http(s), la voce non esce e il file si
  scrive lo stesso.
  - Verifica: [TrackWebsiteLinkTest.php](../../../tests/Feature/EcTrack/TrackWebsiteLinkTest.php) › `senza sito configurato lascia related_url`
  - Verifica: [WebsiteDetailUrlTest.php](../../../tests/Feature/WebsiteDetailUrlTest.php) › `non dà un indirizzo se il sito non è configurato o non è http(s)`
- <a id="r7"></a>**R7** — L'indirizzo della pagina si costruisce in un punto solo, usato sia dalla voce sia dal QR
  code; QR code e indirizzo stampati nelle schede PDF non cambiano.
  - Verifica: [ForestasPrintOverrideTest.php](../../../tests/Feature/Print/ForestasPrintOverrideTest.php) › `rimanda alla pagina del sito per numero dell`
  - Verifica: [ForestasPrintOverrideTest.php](../../../tests/Feature/Print/ForestasPrintOverrideTest.php) › `non mette il rimando al sito se il dominio non è configurato o non è http(s)`
- <a id="r8"></a>**R8** — Tutta la modifica sta in forestas: niente in `wm-package`, `wp-forestas` e frontend.
  - Verifica: a mano — agente, 2026-12-29: `git diff --name-only` del branch non contiene file di `wm-package` e `wp-forestas`
- <a id="r9"></a>**R9** — Una procedura scritta dice cosa controllare prima del rilascio (`FORESTAS_WEBSITE_URL` e, in
  produzione, il filtro sul sito), come rigenerare i file delle tracce già pubblicate, come controllare il
  risultato e come tornare indietro, che richiede di rigenerarli di nuovo.
  - Verifica: [link-alla-scheda-sul-sito.md](../../howto/link-alla-scheda-sul-sito.md) › `Tornare indietro`

## Rischi

- **Finché il sito non ha il filtro, la pagina di ogni traccia mostra un link a sé stessa** sotto
  «Collegamenti». Accettato dal dev il 29/12/2026 per dev e UAT: il filtro lo fa Rubens dopo, in
  `wp-forestas`, e questo lavoro **non va in produzione prima del filtro**. Il controllo è nella procedura di
  [R9](#r9).
- **Il codice avanza `develop` → `uat` → `main` in fast-forward**: dopo il merge, nessun altro lavoro arriva in
  produzione senza portarsi dietro anche questo. Finché manca il filtro, un rilascio in produzione porta il
  link superfluo sul sito.
- **Una traccia appena creata dà 404 sul sito finché il sito non rinnova la sua copia delle tracce.** Vale già
  per il QR code delle schede PDF. Il 29/12/2026, in produzione, 39 tracce su 39 provate a campione arrivano a una
  pagina.
- **Il dominio del sito finisce scritto in ogni file**: se cambia, oltre al `.env` vanno rigenerati i file.
- **`FORESTAS_WEBSITE_URL` vuota su un ambiente** fa mancare la voce senza errori: la procedura di
  [R9](#r9) la fa controllare per prima cosa.

## Out of scope

- La segnalazione dei problemi sul sentiero («ALTRO ADDENDUM» del ticket): ha già ticket dedicati.
- Il filtro sul sito, in `wp-forestas`: lo fa Rubens, prima della produzione.
- Il passaggio della webapp a `v1`: lo fa il dev nel frontend.
- Il link nella scheda dei POI.
- La traduzione del testo e dell'indirizzo: la app mostra il testo così com'è, e il link apre la pagina nella
  lingua predefinita del sito.

## Moduli toccati

Tutti in forestas:

- `app/Models/EcTrack.php` — la voce in `related_url`, nel dettaglio pubblico
- `app/Support/WebsiteDetailUrl.php` — nuova: costruisce l'indirizzo della pagina sul sito
- `app/Support/ForestasPrintSheet.php` — il QR code usa la classe nuova
- `config/forestas.php`, `.env-example`, `.env-deploy` — i commenti di `FORESTAS_WEBSITE_URL`
- `tests/Feature/EcTrack/TrackWebsiteLinkTest.php`, `tests/Feature/WebsiteDetailUrlTest.php` — nuovi
- `docs/howto/link-alla-scheda-sul-sito.md` (nuova), `docs/howto/deploy-automatico.md`
- `docs/knowledge/dettaglio-della-traccia-dati-forestas.md`, `docs/knowledge/8982-stampa-delle-schede-pdf.md`,
  `CLAUDE.md`
