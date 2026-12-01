# Note di lavorazione — oc:9077

## Decisioni

- **La risposta di Forestas vale più della delibera.** Deciso dal dev il 1° dicembre 2026:
  «applichiamo le modifiche richieste che hanno piu valore della delibera». Riguarda cinque
  etichette e l'inversione dei due estremi della percorribilità.
- **Il tid 4871 va su `walkability-status-1`.** La mail di Forestas scrive, su quella riga, il
  valore 1 accanto alla chiave `walkability-status-0`, e usa la stessa chiave anche per «Non
  percorribile». È un refuso: al punto 2 della stessa mail l'1 è «non verificato». Il dev ha
  deciso il 1° dicembre 2026 di non chiedere conferma a Forestas e di tenere questa lettura.
- **`MoveValidationStatusToTermsCommand` tocca solo l'identificativo invertito.** I suoi valori
  (`in_pre_accatastamento`, `validato`, `certificato`) sono quelli della vecchia colonna
  `stato_validazione`, non i tid del portale, e la mail di Forestas non parla di loro: la scala
  prudente dell'accatastamento non si applica lì, e i tre restano al 6. È un comando una tantum,
  già passato ovunque.
- **Lo 0 della percorribilità, nella scheda PDF, non è grigio.** `STATUS_COLORS` lasciava `ink-3`
  al livello 0 perché lì il dato non c'era; ora sulla percorribilità lo 0 è «Non percorribile», e
  una costante a parte (`WALKABILITY_COLORS`) gli dà il rosso. Sull'accatastamento lo 0 resta
  grigio: lì vuol dire «non ancora catalogato».
- **La fascia della percorribilità si riempie quando lo stato c'è**, non quando il valore è
  maggiore di zero: la condizione `$level > 0` avrebbe nascosto il nome e la data di un sentiero
  dichiarato non percorribile.

## Follow-up

- Allineare il child WordPress (oc:9076): i testi degli stati e i badge.
- Rifare l'import in locale e rileggere la distribuzione sulle due scale.
