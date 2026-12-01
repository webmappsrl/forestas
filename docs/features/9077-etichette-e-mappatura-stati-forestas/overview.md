# Etichette e mappatura degli stati del sentiero secondo le correzioni di Forestas

**Stato:** in lavorazione — oc:9077, tag `[SUS][FORESTAS][2026][SECONDA-REVISIONE]`.

## Cosa cambia

Le etichette delle due classificazioni del sentiero e la mappatura dagli stati del portale Drupal
passano dal testo della delibera alla versione corretta da Forestas. Gli identificativi restano
quelli già in uso (`validation-status-0`…`-6` e `walkability-status-0`…`-5`): cambiano i testi di
cinque termini e tutte e sette le righe della mappa dell'import.

## Perché

Il 30 novembre 2026 Alessio Saba (Agenzia Forestas, Direzione Generale) ha risposto alla richiesta
di conferma sulla mappatura mandata lo stesso giorno, correggendo etichette e corrispondenze e
premettendo il criterio: «nel nuovo sito/catasto avremo due valori - sulla cui trasposizione (vedi
punto 3) vorrei tenermi prudente (ossia: non mettere in gioco, se non necessario, i valori più
elevati della nuova tassonomia...poi con nostra successiva revisione editoriale, aggiusteremo il
tiro)». Dove la risposta diverge dal testo della delibera, vale la risposta di Forestas: lo ha
deciso il dev il 1° dicembre 2026 — «applichiamo le modifiche richieste che hanno piu valore della
delibera».

## Punto di partenza

Lo stato lasciato da [oc:9074](../9074-stati-accatastamento-percorribilita-linee-guida-res/overview.md):
due famiglie di termini con identificativo numerico, mappa dei tid Drupal in
`SardegnaSentieriImportService`, pagina delle API con le due tabelle, 763 sentieri importati in
locale con la mappa vecchia.

## Requisiti

### R1 — Le etichette dell'accatastamento seguono la correzione di Forestas

| Valore | Etichetta di oc:9074 | Etichetta nuova |
|---|---|---|
| 2 | In validazione o in revisione | In fase di controllo, prima validazione o revisione |
| 3 | Incompleta percorribilità | Accreditamento parziale (verifiche documentali parziali) |
| 4 | Iter di accatastamento completato | Iter di accatastamento completato (inserito nel catasto regionale) |

I valori 0, 1, 5 e 6 restano come sono.

**Verifica:** `ConfigureTaxonomyTermsCommandTest` legge dal termine `validation-status-3` il testo
nuovo; `ValidationStatusTest` fissa le sette etichette del campo Nova.

### R2 — Le etichette della percorribilità seguono la correzione, inversione di 0 e 1 compresa

| Valore | Etichetta di oc:9074 (dalla delibera) | Etichetta nuova |
|---|---|---|
| 0 | Sconosciuta / non verificato | Non percorribile |
| 1 | Non percorribile | Non verificato (percorribilità sconosciuta o non attestabile) |
| 2 | In revisione | Verifiche necessarie o in corso |

L'inversione ribalta il significato dello `0`, che da «non dichiarata» diventa un giudizio
negativo esplicito. Ne discendono tre conseguenze nel codice: `WalkabilityInconsistencyService`
cerca l'anomalia sull'`1` e non più sullo `0`; la scheda PDF colora lo `0` di rosso e riempie la
fascia anche a quel valore, invece di scrivere «Dato non ancora disponibile»; i due comandi di
migrazione una tantum scambiano gli identificativi di arrivo, e lo stesso fa la mappa `RENAMED`
dei termini che installava il package.

**Verifica:** `MissingWalkabilityTest` segnala l'`1` e non lo `0`; `ForestasPrintOverrideTest`
chiede il colore `st-1` sullo `0` e il nome del termine nella fascia.

### R3 — L'import applica la mappatura nuova

| tid | Stato Drupal | Accatastamento | Percorribilità | Mappa di oc:9074 |
|---|---|---|---|---|
| 4871 | Non verificato | 0 | 1 | 0, nessuna percorribilità |
| 4870 | Non percorribile | 0 | 0 | 6 + percorribilità 1 |
| 4869 | In revisione-validazione | 2 | 2 | 2, nessuna percorribilità |
| 4868 | In verifica o Manutenzione | 2 | 2 | 6 + percorribilità 3 |
| 4187 | Percorribile | 3 | 4 | 6 + percorribilità 4 |
| 4188 | Controllato e/o Validato | 4 | 4 | 6, nessuna percorribilità |
| 4189 | Certificato | 6 | 5 | 6, nessuna percorribilità |

Ogni stato di oggi porta anche una percorribilità: dopo l'import nessun sentiero importato resta
senza. Solo «Certificato» arriva al 6 dell'accatastamento.

**Verifica:** `WalkabilityImportTest` fissa le due mappe per intero; `ValidationStatusTest`
importa i sette tid e controlla le due classificazioni risultanti.

### R4 — La pagina delle API e le chiavi di lingua dicono la stessa cosa

Le due tabelle della sezione «Gli stati del sentiero» in `config/scramble.php` e le chiavi di
`lang/it.json` e `lang/en.json` riportano i testi nuovi; la chiave `Validation: incomplete
walkability` diventa `Validation: partial accreditation`, perché il testo non parla più di
percorribilità. La pagina dice esplicitamente dove la lettura di Forestas si discosta dal
documento.

**Verifica:** `/docs/api/sus` non contiene più nessuna delle etichette vecchie.

## Rischi

- **Un refuso nella risposta di Forestas sul tid 4871.** La tabella della mappatura scrive, per
  «Non verificato», il valore 1 con accanto la chiave `walkability-status-0`, e usa la stessa
  chiave anche per «Non percorribile». Con la numerazione corretta al punto 2 della stessa mail,
  dove 1 è «non verificato», la lettura coerente è `walkability-status-1`: è quella adottata qui,
  e va confermata a Forestas.
- **Un database già allineato a oc:9074 cambia significato ai sentieri sullo 0 e sull'1 della
  percorribilità**, perché i termini restano e cambia il nome. Si riallinea con l'import, come
  sempre; in locale e su UAT non è un problema, su un database che non venisse reimportato lo
  sarebbe.
- **Il sito WordPress** (oc:9076, non ancora partito) mostra le etichette: vanno allineate lì
  prima del rilascio.

## Out of scope

- I sentieri già in database si riallineano con l'import: nessun comando di correzione.
- La «successiva revisione editoriale» annunciata da Forestas.
- `MoveValidationStatusToTermsCommand`, comando una tantum per la vecchia colonna
  `stato_validazione`: tocca solo l'identificativo invertito della percorribilità, non la scala
  prudente dell'accatastamento, perché i suoi valori legacy non sono i tid del portale.

## Moduli toccati

`app/Console/Commands/ConfigureTaxonomyTermsCommand.php`,
`app/Console/Commands/MoveWalkabilityFromValidationCommand.php`,
`app/Console/Commands/MoveValidationStatusToTermsCommand.php`,
`app/Services/Import/SardegnaSentieriImportService.php`,
`app/Services/TrailRegistry/WalkabilityInconsistencyService.php`,
`app/Support/ForestasPrintSheet.php`, `config/scramble.php`, `lang/it.json`, `lang/en.json`,
i test corrispondenti, `docs/knowledge/classificazioni-e-inclusivita.md`.
