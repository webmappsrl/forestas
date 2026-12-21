---
paths:
  - "app/Nova/**"
  - "app/Providers/**"
---

# Trappole: Nova

- **Il gate blocca `Guest` *e* `Sus`** (`NovaServiceProvider::gate()`): il client SUS è un canale
  programmatico verso un ente esterno e non deve vedere il backoffice. Aggiungere un ruolo tecnico
  senza toccare il gate gli regala Nova (oc:8333)
- **Le Resource del progetto estendono quelle del package**, non le riscrivono:
  `class App extends Wm\WmPackage\Nova\App {}`. Serve a personalizzare label e campi tenendo la
  logica base nel package
- **La sezione di menu del Catasto si dichiara in `NovaServiceProvider::boot()` con la chiave
  `__('Trail registry')` e le sole voci di forestas**: il package la ritrova confrontando
  l'etichetta tradotta con `__('Trail registry')`, e ci mette davanti le proprie con
  `injectMenuSectionItems()`, solo a dominio acceso; conserva il `canSee` della sezione e la mostra
  solo se almeno una voce è visibile. Con un'altra chiave in italiano non si vede nulla (tutte e
  due diventano «Catasto», voce che fornisce il package), ma in inglese il menu mostra due sezioni.
  Una voce aggiunta lì con un `canSee` falso per tutti non si vede, e se era l'unica visibile
  sparisce l'intera sezione. Le nuove sezioni vanno dopo quella `Media`; `Tools` è cercata per nome
  dal package, rinominarla la rende invisibile (oc:8489, oc:8700, oc:8672)
- **Le altre trappole Nova del Catasto Sentieri stanno nel package**, sezione «Trappole» di
  `wm-package/docs/resources/TrailRegistry.md`: titolo di una Resource che non può essere una
  colonna enum, colonne obbligatorie dichiarate nullable, componenti Vue con render function
- **I collegamenti fra contenuti sono in sola lettura (`App\Nova\Concerns\HasMirroredRelations`,
  oc:8932), e Nova chiede il permesso anche alla Resource collegata, per ogni voce della select di
  «Attach»**: il blocco sulla Resource `EcTrack` svuotava la select anche dalla detail view
  dell'ente, dove il bottone c'era. Il trait copre ormai i soli percorsi e punti di interesse
  correlati: **gli enti ne sono usciti con oc:9158** e il campo «Enti» del sentiero si modifica,
  autorizzato da `EntePolicy` e `App\Policies\EcTrackPolicy`. Vedi
  [docs/knowledge/8566-ruoli-degli-enti-sui-sentieri.md](../../docs/knowledge/8566-ruoli-degli-enti-sui-sentieri.md)
- **Un campo `MorphToMany` o `BelongsToMany` verso `EcTrack` va reso `searchable()`**: senza, la
  select di «Attach» carica tutti i sentieri e Nova costruisce i campi della Resource per ognuno
  (22 secondi per 170 sentieri in locale; su dev e UAT sono più di 770) (oc:8566)
- I trait riusabili stanno in `app/Nova/Traits/`: `FiltersUsersByRoleTrait` (filtra gli utenti
  relatibili per ruolo), `HidesAppFromIndexTrait` (nasconde il campo `app` dall'index)
- Le policy di `Role`, `Permission` e `Tile` sono registrate in `AppServiceProvider::boot()`; le
  policy progetto-specifiche si aggiungono lì con `Gate::policy(...)`
- **Senza una policy registrata Nova autorizza chiunque entri**: con oc:9158 se ne sono trovate
  tre famiglie scoperte — layer, feature collection e tassonomie — che un `EcEditor` poteva
  creare e cancellare. Le policy esistevano nel package ma non le registrava nessuno: prima di
  dare per buono che un modello sia protetto, cerca la sua `Gate::policy()`
- **Un modello con il trait `Searchable` fa passare la ricerca della sua Resource Nova per Scout**:
  Nova lo attiva da sé (`Resource::usesScout()`), e `$search` viene ignorato; senza indice la ricerca
  va in 500 e i campi non indicizzati non si trovano più. Le Resource di forestas che non estendono
  quelle del package devono dichiarare `usesScout()` falso, come `AbstractEcResource` (oc:8965)
