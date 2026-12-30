> Ticket: oc:9234
> Overview approvata il 2026-12-29 · impronta `f9e0b2c22bb9f1e009bf5ae09f7ebb0bf7f576a3`

# Notes — Gestione media library su Laravel

## Modifiche ai requisiti

### 2026-12-29 — la voce si chiama «Media», non «Foto»
- **Requisito:** [R1](overview.md#r1)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** nome chiesto dal dev dopo aver visto la pagina. Gli Administrator vedono due voci «Media», una in «Admin» e una
  in «EC»; nel codice la Resource è `EcMedia`, con indirizzo `ec-media`.
- **Testo nuovo:**
  > Nel menu di Nova, sezione «EC», subito dopo i layer, c'è la voce «Media», visibile ad Administrator ed Editor. Gli altri ruoli
  > non vedono la voce e non aprono la pagina nemmeno dall'indirizzo.

### 2026-12-29 — le foto si aggiungono da un form di creazione
- **Requisito:** [R7](overview.md#r7)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** aggiungere foto deve somigliare alla creazione della voce «Media» di «Admin», con i campi utili all'Editor.
- **Scartato:** contenuto facoltativo, con un archivio di foto non assegnate: il dev ha confermato che per ora è obbligatorio.
- **Testo nuovo:**
  > Dal pulsante «Crea Media» si aggiungono una o più foto scegliendo il contenuto a cui legarle: una traccia, un POI,
  > un ente o un layer. Senza contenuto non si salva. Nel form si possono scrivere didascalia, autore e crediti, che
  > valgono per tutte le foto caricate insieme.

### 2026-12-29 — didascalia, autore e crediti si scrivono anche da qui, ma solo creando la foto
- **Requisito:** [R17](overview.md#r17)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** conseguenza dei campi che il dev ha chiesto nel form di creazione.
- **Testo nuovo:**
  > Dalla nuova pagina non si modificano ritaglio, didascalia, autore e crediti di una foto già caricata: la detail
  > view ha un link che apre in modifica il contenuto della foto.

### 2026-12-29 — limiti di numero e dimensione nel caricamento
- **Requisito:** [R7](overview.md#r7)
- **Effetto:** modificato
- **Decide:** agente
- **Perché:** PHP accetta 20 file per invio e scarta gli altri senza avviso; Spatie rifiuta i file oltre 20 MB.
- **Testo nuovo:**
  > Dal pulsante «Crea Media» si aggiungono una o più foto, al massimo 19 per volta e 20 MB ciascuna, scegliendo il
  > contenuto a cui legarle: una traccia, un POI, un ente o un layer. Senza contenuto non si salva. Nel form si possono
  > scrivere didascalia, autore e crediti, che valgono per tutte le foto caricate insieme.

### 2026-12-29 — «Assegna a…» rifiuta le foto che non può copiare
- **Requisito:** [R10](overview.md#r10)
- **Effetto:** modificato
- **Decide:** agente
- **Perché:** senza il controllo nasceva una copia vuota; oltre 20 MB Spatie non copia.
- **Testo nuovo:**
  > La action «Assegna a…» crea una copia della foto su un altro contenuto, con didascalia, autore e crediti e senza le
  > chiavi dell'import. La copia è indipendente dall'originale. Se il file manca o supera i 20 MB, non crea la copia e dice perché.

### 2026-12-29 — avviso diverso quando la copertina è l'unica foto
- **Requisito:** [R19](overview.md#r19)
- **Effetto:** modificato
- **Decide:** agente
- **Perché:** l'avviso parlava di una foto successiva anche quando non c'è.
- **Testo nuovo:**
  > Index e detail view segnano le foto che sono copertina. Prima della cancellazione di una copertina, la detail view
  > avvisa che la foto successiva prende il suo posto oppure, se è l'unica, che il contenuto resta senza foto.

## Divergenze dal piano, task per task

### Task 1: regole della library
Aggiunti `isOnlyPhoto()`, per l'avviso sulla copertina, e `contentName()`, che ripiega sul nome italiano: con Nova in inglese
quasi tutti i contenuti uscivano come «#id». Tolto `isCover()`: lo usavano solo i test, la Resource legge `is_cover`.

### Task 2: Resource, policy e voce di menu
- I file sono `EcMedia`, `EcMediaPolicy` e `EcMediaContentTypeFilter`, non `Photo*`: vedi la modifica al nome.
- `EcMediaPolicy::runAction()` chiede `view`, non solo il ruolo: altrimenti con un id scritto a mano si potrebbe assegnare un PDF.
- La voce di menu sta dopo i layer, non dopo gli enti (richiesta del dev).

### Task 3: pubblicazione e cancellazione
- La Resource è `EcMedia` e il test `EcMediaDeleteTest`.
- `publishContent()` pubblica anche i layer: il job accodato dall'observer del package può partire prima del commit.

### Task 4: aggiungere foto
- La action `AddPhotos` è diventata il form di creazione (`EcMedia::fieldsForCreate()` e `EcMedia::fill()`): `addPhotos()` riceve
  anche didascalia, autore e crediti.
- `editableContentOptions()` restituisce chiavi `tipo:id`, non `id`: cambiando tipo Nova teneva il contenuto con lo stesso id.
- Se una foto non si salva, `addPhotos()` cancella anche i file di quelle già scritte.
- Prova nel browser del 2026-12-29, fatta dal dev in locale: riuscita, quindi il ripiego con cinque campi file non serve.

### Task 5: «Assegna a…»
La Resource è `EcMedia`. `assignPhoto()` controlla prima che il file esista, e la action rifiuta anche i file oltre 20 MB.

## Bug trovati

- **Con lo storage spento il form dava un errore 500** («Disk named `wmfe` cannot be accessed»). Il disco è quello
  dell'ambiente (`MEDIA_DISK`): in locale era fermo il container `minio-forestas`. Ora il form dice che lo storage non
  risponde e non salva nulla.
- **Con il nome `EcMedia` Nova la prendeva come Resource predefinita del modello `Media`** al posto di `App\Nova\Media`,
  perché viene prima in ordine alfabetico. `NovaServiceProvider::boot()` fissa quella giusta; lo controlla
  `EcMediaResourceTest`.
- **`multiple()` del campo ebess non fa nulla:** la finestra avrebbe accettato una foto sola. `PhotoUpload` imposta
  `multiple` con `withMeta()`.
- **Dalla revisione finale, corretti con un test ciascuno:**
  - «Assegna a…» su una foto senza file sul disco creava una copia vuota e rispondeva «Foto assegnata»;
  - cambiando il tipo di contenuto, Nova selezionava da sola il contenuto con lo stesso id o il primo dell'elenco: ora il
    valore è `tipo:id` e il campo si svuota;
  - una foto oltre il limite dava «Si possono caricare solo immagini» o un errore 500: ora il messaggio dice il limite;
  - oltre 20 file PHP scarta quelli in più senza avviso: ora se ne accettano al massimo 19 per volta;
  - l'avviso sulla copertina parlava di una foto successiva anche quando la foto è l'unica.
- **Dalla review del 2026-12-29 (`wm-review-ticket`), corretti con un test ciascuno:**
  - se una foto di un invio non si salvava, i file di quelle già scritte restavano sullo storage;
  - con un caricamento lento su un layer senza foto, il `config.json` poteva restare senza la nuova immagine.

## Decisioni

- 2026-12-30: il campo «Contenuto» si chiama «Usata in» nella index e nella detail view, dove sta subito sopra «Stessa foto
  anche in», e «Usa in» nei form «Crea Media» e «Assegna a…». Osservazione di Giuseppe Bonfanti nello scrum del 30/12/2026: il
  nome era fuorviante e i due campi dicono la stessa cosa. I nomi li ha scelti il dev; i requisiti non cambiano.

## Follow-up

- 2026-12-29: aggiunte e cancellazioni da «Media» non compaiono nel log della traccia o del POI, e con più foto nel registro
  di Nova c'è una riga sola, per l'ultima.
- 2026-12-29: se lo storage non risponde, la cancellazione risulta riuscita ma il file resta: Spatie registra l'errore nel log e prosegue.
- 2026-12-29: il pulsante «Add New Media» del campo ebess è in inglese anche con Nova in italiano, qui e nei form
  dei contenuti.
- 2026-12-29: nel DB locale 15 foto superano i 20 MB: «Assegna a…» le rifiuta con un messaggio.

- 2026-12-29: nel DB locale 51 foto puntano a un contenuto che non esiste più (48 di POI, 3 di tracce). La nuova
  pagina le esclude; recuperarle o ripulirle è un lavoro a parte.
