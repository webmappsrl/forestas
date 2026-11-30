> Ticket: oc:9074
> Stato: approvata il 2026-11-30

# Gli stati di accatastamento e di percorribilità seguono le Linee guida regionali R.E.S.

## Cosa cambia

Le due classificazioni del sentiero — **accatastamento** e **percorribilità** — diventano quelle
dell'Allegato I alla Delib.G.R. n. 40/40 del 29.7.2026, paragrafi 5.1.1 e 5.1.2: sette stati
numerati 0-6 per l'accatastamento, sei stati 0-5 per la percorribilità, con le descrizioni del
documento regionale. Oggi sono cinque e quattro, con quattro valori mancanti e tre nomi che non
coincidono con la delibera.

Il valore-indicatore — il numero che Engineering userà sul canale SUS — è il `sort_order` del
termine: esiste già e su `validation-status` porta di fatto i numeri della delibera, con i buchi
dove mancano gli stati.

Cambiano anche gli identifier dei termini: diventano il nome della famiglia seguito dal
valore-indicatore — `validation-status-0` … `validation-status-6` e `walkability-status-0` …
`walkability-status-5`. Il valore numerico è l'unica cosa che la delibera fissa; i nomi sono
descrizioni lunghe, e accorciarle in un identifier significherebbe inventare un nome da mantenere.
Il testo descrittivo resta nell'etichetta del termine, che è quella che l'operatore vede nel
`Select` di Nova.

Cambia anche chi dichiara la scala della percorribilità: oggi la installa il package, da domani la
dichiara forestas, perché le Linee guida sono un documento della Regione Sardegna e il package è
condiviso fra shard.

## Perché

Le Linee guida regionali sono il testo che regola la Rete Escursionistica della Sardegna: finché le
due scale del catasto non coincidono con quelle, ogni valore che esce dal sistema — verso Nova,
verso la scheda PDF, verso il canale SUS — è un valore che la Regione non riconosce.

C'è anche un impegno preso: il quesito 19 del documento di Engineering è chiuso con «Confermato —
Le chiavi verranno messe in documentazione», e alla call di chiusura FORES_02 del 23/11/2026
Alessio Piccioli ha detto a Engineering che le chiavi dei due stati «sono tutte numeriche» e che
l'accatastamento «ha valori che vanno da zero a sei». Le scale pubblicate devono essere quelle.

## Punto di partenza

`validation-status` è dichiarata nello shard, in
[ConfigureTaxonomyTermsCommand.php](../../../app/Console/Commands/ConfigureTaxonomyTermsCommand.php):131-143,
con cinque termini: `unverified` 0, `under-review` 2, `pre-registration` 3, `validated` 5,
`certified` 6. Il terzo elemento della tupla è il `sort_order`, e quei numeri sono già i
valori-indicatore della delibera, con l'1 e il 4 mancanti. Il comando fa upsert per `identifier`:
un termine che esiste viene riallineato e i sentieri restano agganciati; un termine tolto
dall'elenco resta in tabella. Lo lancia l'import
([ImportSardegnaSentieriCommand.php](../../../app/Console/Commands/ImportSardegnaSentieriCommand.php):203).

`walkability-status` la installa il package, in
[WalkabilityTaxonomyInstaller.php](../../../wm-package/src/TrailRegistry/Services/WalkabilityTaxonomyInstaller.php):44-47,
con quattro termini — `unknown`, `not-walkable`, `partially-walkable`, `walkable` — il cui
`sort_order` è la posizione 0-3, non il valore della delibera. Nel package quegli identifier sono
scritti **solo** lì: il resto del codice legge la famiglia dal config
`WM_TRAIL_WALKABILITY_TAXONOMY` e i termini dal database.

L'import traduce i tid di Drupal in
[SardegnaSentieriImportService.php](../../../app/Services/Import/SardegnaSentieriImportService.php):124-148.
In Drupal le due scale sono un vocabolario solo, `stato_di_validazione`; il tid `4868` vi si chiama
«In verifica o Manutenzione» e l'import lo manda oggi sull'accatastamento, valore 3. Nel database
locale lo portano 285 sentieri su 742.

La scheda PDF ([ForestasPrintSheet.php](../../../app/Support/ForestasPrintSheet.php):58-86) duplica
le due scale a mano, con totali 5 e 4, e già oggi non coincide con il database: `validated` ha
`sort_order` 5 e la scheda stampa «4 su 5».

## Requisiti

- <a id="r1"></a>**R1** — L'accatastamento del sentiero ha sette stati, con i valori-indicatore da
  0 a 6 e le descrizioni del §5.1.1 dell'Allegato I: `validation-status-0` «Non ancora
  catalogato», `-1` «In fase di accreditamento — primo accatastamento», `-2` «In validazione o in
  revisione», `-3` «Incompleta percorribilità», `-4` «Iter di accatastamento completato», `-5`
  «Tracciato validato tappa per tappa», `-6` «Tracciato completo e gestito».
- <a id="r2"></a>**R2** — La percorribilità del sentiero ha sei stati, con i valori-indicatore da 0
  a 5 e le descrizioni del §5.1.2 dell'Allegato I: `walkability-status-0` «Sconosciuta / non
  verificato», `-1` «Non percorribile», `-2` «In revisione», `-3` «Parzialmente percorribile / in
  manutenzione», `-4` «Tracciato percorribile», `-5` «Tracciato controllato».
- <a id="r3"></a>**R3** — Il valore-indicatore di uno stato è il `sort_order` del termine. Non
  esiste un secondo campo che porti lo stesso numero.
- <a id="r4"></a>**R4** — L'import scorpora i sette tid del vocabolario Drupal
  `stato_di_validazione` nelle due famiglie così: `4871` → accatastamento 0; `4869` →
  accatastamento 2; `4188`, `4189`, `4870`, `4868` e `4187` → accatastamento 6, perché sono
  sentieri già a catasto. I tre tid che parlano del terreno portano in più la percorribilità:
  `4870` → 1, `4868` → 3, `4187` → 4. Gli altri quattro non danno percorribilità, e
  l'accatastamento è sempre valorizzato.
- <a id="r5"></a>**R5** — I termini delle due famiglie sono dichiarati in forestas. Il package
  conserva la propria scala generica di percorribilità a quattro valori, che gli altri shard
  continuano a montare.
- <a id="r6"></a>**R6** — La scheda PDF del sentiero mostra il livello dello stato leggendolo dal
  termine, su totali che seguono le due scale, e lo colora secondo le fasce dell'Allegato I: rosso
  per 0 e 1, arancione per 2 e 3, verde dal 4 in su.
- <a id="r7"></a>**R7** — La pagina delle API descrive le due scale: per ogni stato il
  valore-indicatore e la sua descrizione, e dichiara la fonte da cui vengono — l'Allegato I alla
  Delib.G.R. n. 40/40 del 29.7.2026, §5.1.1 e §5.1.2, citato per esteso, con il link al documento
  (https://delibere.regione.sardegna.it/api/assets/d532a985-946e-4625-95aa-eec7608e3857) e non con
  un numero di ticket.
- <a id="r8"></a>**R8** — La rinomina degli identifier non stacca i sentieri dal loro termine e non
  cancella lo storico di `TrailStatusEvent`: il termine conserva il proprio id, e nessun sentiero
  perde la classificazione per effetto del cambio di nome. L'unico spostamento di sentieri fra
  stati è quello di [R4](#r4).
- <a id="r9"></a>**R9** — Le descrizioni dei sei stati di percorribilità esistono in italiano e in
  inglese.
- <a id="r10"></a>**R10** — L'identifier di ogni termine delle due famiglie è il nome della
  famiglia seguito dal valore-indicatore. La fonte del valore resta il `sort_order` di
  [R3](#r3): l'identifier lo rispecchia, e un test verifica che per ogni termine delle due
  famiglie i due numeri coincidano, così che nessuno dei due possa cambiare da solo.

## Rischi

- **L'accatastamento di 497 sentieri su 742 passa a 6, «Tracciato completo e gestito».** È
  l'effetto di [R4](#r4): i tre tid che in Drupal parlano del terreno (`4870`, `4868`, `4187`)
  descrivono sentieri già a catasto, e con loro i 3 di `4188`. Nei conteggi di Nova, sul sito e
  nelle schede il valore più alto della scala diventa di gran lunga il più frequente, mentre lo 0
  scende da 224 a 15 e i valori 3 e 5 restano senza nessun sentiero. Accettato consapevolmente,
  non mitigato: è ciò che Drupal dichiara.
- **Sette dei tredici stati non hanno una sorgente in Drupal** — l'1, il 3, il 4 e il 5
  dell'accatastamento, lo 0, il 2 e il 5 della percorribilità — e l'import, che gira ogni ora,
  riscrive la classificazione ogni volta che Drupal dichiara un tid. Uno stato impostato a mano in
  Nova non sopravvive. Accettato: su dev e UAT il `--reset` rifà comunque i sentieri da zero, e la
  condizione finisce con la dismissione di Drupal, quando forestas diventa la sorgente del dato.
- **Il valore `validation-status-pre-registration` sparisce dalla scala.** Oggi lo portano 285
  sentieri, che con [R4](#r4) passano all'accatastamento 6; il termine resta in tabella, ritirato,
  senza sentieri agganciati. Nella delibera il valore 3 è «Incompleta percorribilità», che è
  un'altra cosa, quindi quell'identifier non viene riusato.
- **Lo spostamento di [R4](#r4) non ha un comando inverso** e scrive un evento di storia per ogni
  sentiero, con chiavi esterne senza cascade. Si torna indietro solo con un reimport da Drupal:
  una rete che esiste finché Drupal esiste.
- **Se il codice arriva su un ambiente e il comando di allineamento non viene lanciato**, le scale
  restano quelle vecchie senza alcun errore: la scheda stampa totali sbagliati e la pagina delle
  API descrive valori che il database non ha. Si accorge solo chi guarda. Su dev e UAT il rilancio
  dell'import con `--reset` lo include.
- **La famiglia della percorribilità aveva due dichiaratori** — la migration che chiama
  l'installer del package e il comando dello shard. Risolto modificando la migration esistente,
  non aggiungendone una nuova.

## Out of scope

- La terza tassonomia delle Linee guida, il **tipo di fruizione** (§5.1 punto 3: camminata, bici,
  ippoturismo, con i relativi livelli di difficoltà). Il ticket copre le prime due.
- La **transcodifica verso il catasto nazionale** CAI-Min.Tur. del §5.1.3.
- Se i valori debbano essere **trasmessi dal SUS al catasto** alla conclusione dell'istanza oppure
  gestiti sul catasto e riletti: il quesito 19 lo lascia aperto, e «nel frattempo restano gestiti
  sul SUS».
- Le **traduzioni inglesi delle descrizioni dell'accatastamento**: quei termini l'inglese non
  l'hanno mai avuto. La percorribilità invece ce l'ha già, e lo completa — vedi [R9](#r9).

## Moduli toccati

Previsti, tutti in **forestas** (il package non si tocca):

- `app/Console/Commands/ConfigureTaxonomyTermsCommand.php` — le due famiglie e i loro termini
- `app/Services/Import/SardegnaSentieriImportService.php` — la mappa dei tid di Drupal
- `app/Support/ForestasPrintSheet.php` — le scale della scheda PDF
- la pagina delle API (Scramble) — la descrizione delle due scale
- `lang/it.json`, `lang/en.json` — le chiavi delle etichette usate dalla scheda PDF
- `database/migrations/2026_11_16_160916_zz_2026_11_17_000002_install_walkability_taxonomy.php` —
  la migration esistente che oggi installa la scala del package
- un comando una tantum per lo spostamento di [R4](#r4), sul modello di
  `MoveWalkabilityFromValidationCommand`
- i test che citano gli identifier e le scale
