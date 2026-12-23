> Ticket: oc:9162
> Stato: chiusa il 2026-12-23 · approvata il 2026-12-23

# Catasto: testi guida sotto i campi della scheda del sentiero

## Cosa cambia

Nei form delle Resource Nova `EcTrack`, `EcPoi` ed `Ente` ogni campo ha sotto un testo di aiuto
(`->help()`). Il testo dice cosa va scritto nel campo, dove si vede il valore e, se c'è, il limite di caratteri o
l'intervallo ammesso.

I testi li scrive Webmapp, deducendoli dal nome del campo e dal codice che ne mostra il valore.
Forestas li rivede dopo e chiede le correzioni a Webmapp.

## Perché

Nella call del 15/12/2026 Alessio Saba, di Forestas, compilando un sentiero ha detto: «mettere dei
testi guida sarebbe perfetto perché io stesso che l'ho concordato insieme a voi non mi ricordo».

Il ticket prevedeva che Webmapp scrivesse solo il limite di caratteri e che i significati
arrivassero da Forestas. Allo scrum del 23/12/2026 (08:29) si è deciso di scrivere tutto subito:
«io nel dubbio metterei tutto» e «se non gli va bene faranno una di revisione» (Giuseppe Bonfanti).
**Vale questa decisione, non il testo del ticket.**

## Punto di partenza

- Il form di `EcTrack` è composto da `app/Nova/EcTrack.php`, che estende
  `wm-package/src/Nova/EcTrack.php`. Molti campi sono definiti nel package; quelli delle
  classificazioni nascono dalle famiglie di `taxonomy_terms` nel database.
- Prima di questo lavoro avevano un help solo pochi campi: le attività, le due note di stato, il messaggio dell'avviso,
  e i nove valori manuali del tab DEM, dove l'help è la sola unità di misura («In metri»).
- Gli unici limiti di caratteri sono i `max:30` di «Fruibilità in autonomia» e «Disponibilità di
  assistenza». I tre punteggi di inclusività hanno un intervallo, letto da `config/forestas.php`.
- Nova mostra l'help solo nei form, anche sui campi in sola lettura. Non lo mostra nella detail view,
  sugli `Heading`, sulle relazioni (`EcPois`, `Percorsi vicini`, `Layers`, `Enti`) né sui campi
  didascalia, autore e crediti nella finestra di una foto.

## Requisiti

- <a id="r1"></a>**R1** — Nei form di modifica di `EcTrack`, `EcPoi` ed `Ente` ogni campo che si può compilare ha un help, comprese le classificazioni configurate oggi e i campi definiti in `wm-package`.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `mette un help su ogni campo del form`
- <a id="r2"></a>**R2** — Anche i campi in sola lettura del form hanno un help, che dice da dove arriva il valore e che non si modifica lì.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `mette un help su ogni campo del form`
- <a id="r3"></a>**R3** — Ogni help dice cosa va scritto e dove si vede il valore: sito, scheda PDF, app e webapp, ricerca. «Dove si vede» riporta solo ciò che è stato verificato nel codice.
  - Verifica: a mano — review indipendente, 2026-12-23: testi confrontati con il codice di sito, PDF, app e webapp
- <a id="r4"></a>**R4** — Dove c'è un limite di caratteri o un intervallo, l'help lo riporta, e il numero viene dalla stessa fonte della regola di validazione.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `prende limiti e intervalli dalla loro fonte`
- <a id="r5"></a>**R5** — Gli help dei tre punteggi, di «Fruibilità in autonomia» e di «Disponibilità di assistenza» dicono che il blocco «Sentiero per tutti» compare solo con tutti e tre i punteggi. Non riportano le soglie delle classi, che sono provvisorie.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `avvisa chi compila di quello che dal form non si capisce`
- <a id="r6"></a>**R6** — Gli help dei nove valori manuali del tab DEM tengono l'unità di misura e dicono che il valore scritto a mano prende il posto di quello calcolato.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `avvisa chi compila di quello che dal form non si capisce`
- <a id="r7"></a>**R7** — Gli help di «Round Trip» e delle quattro durate bike e hiking dicono che il valore è calcolato, che non si vede da nessuna parte e che un ricalcolo lo sovrascrive. Per le durate indicano il campo da usare. Anche gli help di «Tassonomia Dove» e «Geohub ID» dicono che il valore è automatico e non va modificato a mano.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `avvisa chi compila di quello che dal form non si capisce`
- <a id="r8"></a>**R8** — L'help di «Stato» sotto «Validazione» dice che riguarda la pratica nel catasto, quello di «Stato» sotto «Percorribilità» che riguarda il terreno, e ciascuno rimanda all'altro.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `avvisa chi compila di quello che dal form non si capisce`
- <a id="r9"></a>**R9** — Per foto e blocchi dettaglio, i cui campi interni non possono mostrare un help, la spiegazione sta nell'help del campo che li contiene.
  - Verifica: [ResourceFieldHelp.php](../../../app/Support/ResourceFieldHelp.php) › `properties->config_detail`
- <a id="r10"></a>**R10** — Tutti i testi sono in italiano e in inglese, in `lang/it.json` e `lang/en.json`.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `tiene ogni help entro 160 caratteri e lo traduce`
- <a id="r11"></a>**R11** — `wm-package` non si modifica, e gli help degli altri shard restano come sono. Sui POI «Mostra immagine sulla mappa» e «Globale» tengono l'help del package.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `tiene gli help dei POI che scrive il package`
- <a id="r12"></a>**R12** — Campi, ordine, regole di validazione e valori salvati non cambiano.
  - Verifica: a mano — agente, 2026-12-23: letto il diff delle tre Resource, cambiano solo gli help e due limiti diventati costanti con lo stesso valore
- <a id="r13"></a>**R13** — Una famiglia di classificazione creata in Nova dopo questo lavoro compare senza help e senza errori.
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `lascia senza help una famiglia creata da Nova`
- <a id="r14"></a>**R14** — Nessun help supera i 160 caratteri, né in italiano né in inglese. Fa eccezione l'avviso sul ritaglio che `wm-package` aggiunge da sé in coda all'help di «Immagini».
  - Verifica: [ResourceFieldHelpTest.php](../../../tests/Feature/Nova/ResourceFieldHelpTest.php) › `tiene ogni help entro 160 caratteri e lo traduce`
- <a id="r15"></a>**R15** — Un help non dà per scontato un dato che si può cambiare da Nova o nel database: quante app ci sono, elenchi di valori, nomi dei termini.
  - Verifica: a mano — agente, 2026-12-23: riletti tutti i testi, il dev ha approvato il risultato

## Rischi

- **Un significato dedotto può essere sbagliato.** È accettato: Forestas rivede i testi. I
  significati non scritti in nessun documento si elencano in `notes.md`, così la revisione parte da lì.
- **Gli help invecchiano** se sito, PDF o app spostano un dato. I testi stanno in un posto solo, così
  si trovano e si correggono insieme.
- **Un campo nuovo può restare senza help**, o un help può restare senza campo se il package rinomina
  un attributo: in tutti e due i casi non c'è nessun errore. Un test controlla entrambi i versi, e
  crea da sé le classificazioni, perché su un database vuoto quei campi non esistono.
- **Il form si allunga**: ha oltre 50 campi. Il tetto di [R14](#r14) tiene gli help su due frasi brevi.
- **Un help applicato da fuori può coprirne uno esistente** del package, come le unità del tab DEM:
  quei testi vanno ripresi in quello nuovo.

## Out of scope

- Help sulle altre Resource, come `Layer`.
- Togliere dal form i cinque campi DEM che non si vedono da nessuna parte.
- Tradurre le etichette ancora in inglese, come «Round Trip» e «Related URL».
- Rendere gli help modificabili da Nova.

## Moduli toccati

Tutti nel repo principale `forestas`:

- `app/Support/ResourceFieldHelp.php` (nuovo) — i testi, per Resource e attributo del campo, e come si applicano
- `app/Nova/EcTrack.php`, `app/Nova/EcPoi.php`, `app/Nova/Ente.php` — applicano gli help ai campi già composti
- `lang/it.json`, `lang/en.json` — i testi
- `tests/Feature/Nova/ResourceFieldHelpTest.php` (nuovo)
- `tests/Feature/Nova/InclusivityActivitiesSaveTest.php`, `tests/Feature/Nova/MediaFieldsTest.php` — confrontano il testo di due help
- `docs/knowledge/9162-testi-guida-nei-form-di-nova.md` e l'indice in `CLAUDE.md`
