> Ticket: oc:9080
> Stato: approvata il 2026-12-02

# Le immagini delle tassonomie si caricano a mano, ma su Drupal ci sono già

## Cosa cambia

Le tassonomie di `taxonomy_terms` prendono l'immagine dalla copia del database Drupal, dove esiste.
Un comando nuovo, `sardegnasentieri:import-taxonomy-images`, legge il termine corrispondente su
Drupal, ricava l'URL pubblico del file e lo carica come media del termine. L'import lo chiama a
ogni giro, e si può lanciare da solo quando la redazione cambia un'immagine.

## Perché

oc:9080 ha dato alle tassonomie la capacità di avere un'immagine, ma caricarla resta un lavoro a
mano, da rifare su ogni ambiente. Le immagini però esistono già alla fonte: sulla homepage di
sardegnasentieri.it i due caroselli sono fatti di termini di tassonomia, ognuno con la sua foto.

## Punto di partenza

- `ConfigureTaxonomyTermsCommand` crea famiglie e termini da un elenco scritto nel codice, e
  conserva il term id di Drupal in `properties->source->drupal_tid`. Gira a ogni import
  (`ImportSardegnaSentieriCommand:203`) e **non** dipende dalla copia Drupal.
- `SardegnaSentieriImportService::termsByDrupalTid()` è la mappa tid → termine, usata per associare
  i termini ai sentieri. Nessuno però legge gli attributi del termine dalla sorgente.
- `DrupalValues::fileUrl()` converte `public://…` nell'URL pubblico, codificando ogni segmento.
- `SardegnaSentieriMediaSyncService` scarica un'immagine con `addMediaFromUrl()` e riconosce
  dall'URL quelle già prese.
- Verificato sulla copia del 2026-12-02: `tipologia_itinerari` 9 termini su 9 con immagine
  (12,4 MB), `tipologia_sentieri` 9 su 9 (1,6 MB), `zona_geografica` 34 su 34, `tipologia_poi`
  19 su 21, `tipologia_da_sapere` 8 su 9.

## Requisiti

- <a id="r1"></a>**R1** — Un comando `sardegnasentieri:import-taxonomy-images` carica sui termini di
  `taxonomy_terms` l'immagine del termine corrispondente su Drupal, dove esiste, nella collection
  `default` usata dai caroselli.
- <a id="r2"></a>**R2** — Il comando copre le famiglie dei due caroselli della homepage,
  `itinerary-type` e `route-type`. Le altre famiglie di Drupal con immagini restano fuori, e
  aggiungerne una è una riga di configurazione, non codice nuovo.
- <a id="r3"></a>**R3** — Il comando è idempotente: un'immagine già caricata non si riscarica, e
  rilanciarlo non produce doppioni né media cancellati e ricreati.
- <a id="r4"></a>**R4** — `ImportSardegnaSentieriCommand` lo chiama a ogni import, dopo
  `configure-taxonomy-terms`. Se la copia Drupal non è raggiungibile il comando esce con un
  avviso e **non** fa fallire l'import.
- <a id="r5"></a>**R5** — Le icone non si importano: su Drupal non sono collegate ai termini. Per
  le attività l'icona si sceglie nel campo `icon` che già esiste.

## Rischi

Da compilare dopo la challenge.

## Out of scope

- Le immagini di `zona_geografica`, `tipologia_poi` e `tipologia_da_sapere`: la struttura le
  prevede, ma entrano solo quando qualcuno le chiede.
- La creazione automatica del box `horizontal_scroll` nella home: `config_home` resta una scelta
  di chi configura l'app.
- L'icona delle attività, che va concordata e scelta a mano.

## Moduli toccati

Previsti: un comando nuovo in `app/Console/Commands/`, un service che legge i termini dalla copia
Drupal in `app/Services/Import/Source/`, la chiamata in `ImportSardegnaSentieriCommand`, i test.
