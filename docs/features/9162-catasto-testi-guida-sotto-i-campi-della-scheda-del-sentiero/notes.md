> Ticket: oc:9162
> Overview approvata il 2026-12-23 · impronta `c56d5947bc283b35190e7fc3cf967ced5bf72ac5`

# Notes — Testi guida sotto i campi della scheda del sentiero

## Modifiche ai requisiti

### 2026-12-23 — Gli help vanno anche su POI ed enti
- **Requisito:** [R1](overview.md#r1)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** il dev chiarisce che voleva tutte e tre le schede. I requisiti sui testi valgono anche per loro, e cambia di conseguenza l'out of scope.
- **Scartato:** fare POI ed enti in un ticket a parte, dopo la revisione di Forestas.
- **Testo nuovo:**
  > Nei form di modifica di `EcTrack`, `EcPoi` ed `Ente` ogni campo che si può compilare ha un help, comprese le classificazioni configurate oggi e i campi definiti in `wm-package`.

### 2026-12-23 — POI ed enti escono da ciò che resta com'è
- **Requisito:** [R11](overview.md#r11)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** segue da [R1](overview.md#r1): `wm-package` resta intatto.
- **Testo nuovo:**
  > `wm-package` non si modifica, e gli help degli altri shard restano come sono. Sui POI «Mostra immagine sulla mappa» e «Globale» tengono l'help del package.

### 2026-12-23 — Niente che possa cambiare da Nova o nei dati
- **Requisito:** [R15](overview.md#r15)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** lo chiede il dev rileggendo i testi: quello di «App» diceva che Forestas ne ha una sola, e domani può averne un'altra.
- **Testo nuovo:**
  > Un help non dà per scontato un dato che si può cambiare da Nova o nel database: quante app ci sono, elenchi di valori, nomi dei termini.

## Divergenze dal piano, task per task

- **Task 1 e 2:** `TrackFieldHelp` è diventata `ResourceFieldHelp` con il task 4, che serve tre Resource.
- **Task 2:** nei test la famiglia dell'attività primaria si accende con `PrimaryActivityTaxonomyInstaller`, perché `createQuietly` salta l'observer dell'app.
- **Task 4:** i test di POI ed enti sono stati lanciati la prima volta con il codice già scritto, senza vederli fallire prima.
- **Task 3:** il form in inglese non è stato aperto nel browser; i testi inglesi li controllano i test.
- **Task 1 e 4, testi:** la review ha corretto 20 testi delle tabelle del piano, che dicevano cose incomplete o false. Fanno fede quelli in `app/Support/ResourceFieldHelp.php`. I principali: la nota di percorribilità è pubblica; le due note si salvano solo se cambia anche lo stato; stati e inclusività non si vedono per gli itinerari; sulla card comuni e complessi forestali escono come «Altre Pubbliche Istituzioni».
- **Merge di `develop` (oc:9160):** `ref` è diventato in sola lettura e «Codice catastale» esce dal registro. I due help sono stati riscritti.

## Bug trovati

- **Gli help dei campi traducibili dentro un tab non si vedevano** (Descrizione, Info utili, Messaggio avviso, Come arrivare). `TabsPanel.vue` di Nova mostra gli help solo se il campo contenitore ne ha uno non nullo, e `NovaTabTranslatable` non ce l'ha. Valeva già per il vecchio help del messaggio dell'avviso. Corretto dando al contenitore un help vuoto; lo ha trovato il controllo nel browser, non i test.

## Decisioni

- **2026-12-23 — I significati li scrive Webmapp, non Forestas.** Decisione dello scrum del 23/12/2026 (08:29), al contrario di quanto dice il ticket. **Scartato:** scrivere solo i limiti di caratteri e aspettare i testi di Forestas.
- **2026-12-23 — Testi nel codice (`lang/*.json`).** Decide il dev: se Forestas li vuole cambiare, li chiede. **Scartato:** usare la `description` delle famiglie in Nova, che coprirebbe solo le classificazioni e andrebbe caricata su ogni ambiente.
- **2026-12-23 — «Tipo di validazione» è «Stato» sotto «Validazione».** È la lettura più probabile secondo il dev, non una certezza.
- **2026-12-23 — Nessun tag aggiunto al ticket.** Decide il dev.

## Follow-up

- Una nota scritta senza cambiare lo stato si perde senza avviso (`TrailStatusService.php:71`, nel package). Ora l'help lo dice; valutare se salvarla o segnalarlo.
- Campi compilabili che non si vedono da nessuna parte: «Opening hours» e «House number» dei POI; allegati, video e geometria degli enti. Valutare se mostrarli o toglierli dal form.
- Email, telefono e indirizzo dei POI si vedono su app e webapp ma non sul sito.
- Far confermare a Forestas i significati dedotti: l'elenco è in fondo a [plan.md](plan.md#significati-da-far-confermare-a-forestas).
- «Round Trip» e le quattro durate bike e hiking si possono compilare, ma non si vedono da nessuna parte: valutare se toglierli dal form.
