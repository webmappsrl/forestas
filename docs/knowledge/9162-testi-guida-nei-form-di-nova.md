# Testi guida nei form di Nova

> Lavoro d'origine: oc:9162. Artefatti in
> `docs/features/9162-catasto-testi-guida-sotto-i-campi-della-scheda-del-sentiero/`.

## Come funziona oggi

- **Ogni campo dei form di `EcTrack`, `EcPoi` ed `Ente` ha un help**: cosa scrivere, dove si vede il
  valore (sito, PDF, app e webapp, ricerca) e il limite, se c'è. I testi stanno in
  `App\Support\ResourceFieldHelp` (`trackTexts()`, `poiTexts()`, `enteTexts()`), per attributo del
  campo, con le traduzioni in `lang/*.json`.
- **Si applicano alla fine di `fields()`**, con `ResourceFieldHelp::apply()`: valgono così anche per i
  campi definiti nel package, che non cambia. Un `->help()` scritto sul singolo campo viene coperto,
  se l'attributo è nell'elenco.
- **Chi aggiunge o toglie un campo aggiorna l'elenco**: `ResourceFieldHelpTest` fallisce se un campo
  del form è senza help o se un testo è rimasto senza campo. Una famiglia di classificazione creata da
  Nova resta senza help, senza errori.
- **Chi sposta un dato** sul sito, nel PDF o nell'app corregge anche il suo help: nessun test se ne
  accorge.

## Regole per i testi

- Al massimo 160 caratteri, in italiano e in inglese, senza tag: Nova li stampa come HTML.
- Limiti e intervalli arrivano dalla costante o dalla configurazione che li applica, mai scritti a
  mano.
- **Niente che si possa cambiare da Nova o nel database**: quante app ci sono, elenchi di valori, nomi
  dei termini (decisione del dev, 23/12/2026).

## Trappole

- **Nova non mostra l'help** nella detail view, sugli `Heading`, sulle relazioni `BelongsToMany` e
  `MorphToMany` e nei campi interni di foto e Blocchi Dettaglio: la spiegazione va nell'help del campo che li contiene.
- **Dentro un tab l'help di un campo traducibile non si vede** se il contenitore `NovaTabTranslatable`
  ha `helpText` nullo (`TabsPanel.vue`): `apply()` gli mette una stringa vuota.
- **La nota di percorribilità è pubblica** (sito e PDF), e una nota scritta senza cambiare lo stato non
  viene salvata (`TrailStatusService` del package): gli help lo dicono.

## Perché così

- **I significati li ha scritti Webmapp**, deducendoli da nomi e codice; Forestas li rivede e chiede le
  correzioni (scrum del 23/12/2026).
- **Testi nel codice e non nella `description` delle famiglie in Nova**: quella coprirebbe solo le
  classificazioni, e andrebbe caricata su ogni ambiente.
