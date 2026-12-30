# Pagina «Media» dei contenuti in Nova (`EcMedia`)

> Lavoro d'origine: oc:9234. Artefatti in `docs/features/9234-gestione-media-library-su-laravel/`.

## Come funziona oggi

- **Che cosa mostra**: le foto della collection `default` di tracce, POI, enti e layer, dalla più recente, con anteprima,
  didascalia e link al contenuto. Restano fuori documenti, loghi, icone e le foto il cui contenuto non
  esiste più. La regola è una sola, `PhotoLibraryService::scopeToPhotos()`.
- **Dove si trova una foto**: «Usata in» è il contenuto a cui appartiene, «Stessa foto anche in» sono quelli che ne hanno una
  copia. Nei form il contenuto si sceglie con «Tipo di contenuto» e «Usa in».
- **Chi la apre**: Administrator ed Editor (`App\Policies\EcMediaPolicy`). L'Editor aggiunge, assegna e cancella solo sui
  contenuti che può già modificare.
- **La voce «Media» della sezione «Admin» è un'altra cosa** (`App\Nova\Media`): stesso modello, ma con i dati tecnici di tutti i file; nel menu la vedono solo gli Administrator.
  `EcMediaPolicy` sta sulla Resource (`$policy`) e non sul modello, quindi i permessi di «Media» non cambiano.
- **Crea Media**: una o più foto insieme, su un contenuto obbligatorio, con didascalia, autore e crediti facoltativi che
  valgono per tutte. Al massimo 19 per volta, perché PHP ne accetta 20 e scarta le altre in silenzio, e
  20 MB ciascuna; il totale dell'invio non può superare il `post_max_size` di PHP (64 MB). A salvare è `EcMedia::fill()`, che passa da Spatie: il form di «Media» non carica alcun file.
- **Assegna a…**: copia la foto su un altro contenuto con didascalia, autore e crediti, ma senza le chiavi
  dell'import. Le due foto sono poi indipendenti. Se il contenuto ha già la stessa foto, se
  il file manca o supera i 20 MB, non la copia e dice perché.
- **Cancellare**: una foto alla volta; il file non si recupera e le copie restano.
- **Copertina**: è la prima foto del contenuto. Quelle aggiunte o assegnate vanno in fondo, quindi non la cambiano;
  cancellandola, la successiva prende il suo posto, e la detail view lo dice.
- **Ritaglio e dati di una foto già caricata si modificano dal contenuto**, con il link «Modifica dati e ritaglio» della detail view.
- **App e sito si aggiornano da soli** dopo ogni operazione (`PhotoLibraryService::publishContent()`): file e indice della
  traccia, `pois.geojson`, indice degli enti, `config.json` per i layer. Le modifiche non compaiono però nel log della traccia o del POI.

## Perché così

- **«Stessa foto» vuol dire stesso nome di file e stessa dimensione**: fra originale e copia non c'è un collegamento.
  Una copia ritagliata non si riconosce più, e due foto diverse con nome e dimensione uguali
  risulterebbero la stessa. Per questo non c'è un «cancella ovunque».
- **Il contenuto si carica dalle classi di `CONTENT_MODELS`, non da `$media->model`**: la morphMap del package restituisce le
  classi del package, senza gli observer di forestas.
- **`publishContent()` serve** perché gli observer dei media coprono solo la prima foto delle tracce e i layer, e per i layer
  il job può partire prima del commit, quando il caricamento è lento.

## Come ci siamo arrivati

- **Riusare la voce «Media» di «Admin»**: scartato, mescola le foto con PDF, GPX e icone e non ha anteprime.
- **Foto in archivio senza contenuto**: scartato, `media` richiede un contenuto e ogni uso creerebbe un'altra copia.
- **Ritaglio e dati modificabili da qui**: scartato, il cropper lavora sul form del contenuto e le copie sono
  comunque indipendenti (decisione del dev, 29/12/2026).
