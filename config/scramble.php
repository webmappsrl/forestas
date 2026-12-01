<?php

return [
    /*
     * Which routes to document. String or array form; use Scramble::routes() for custom selection.
     *
     * 'api_path' => [
     *     'include' => 'api',
     *     'exclude' => ['api/internal'],
     * ],
     *
     * Without *, patterns match path segments (api matches api and api/users, not apiary).
     * With *, Str::is is used (e.g. api/v*).
     *
     * One static include → default server is /{include} and paths are stripped (/users).
     * Multiple includes or wildcards → server defaults to / and paths stay full (/api/users).
     * Override with `servers`, or use Scramble::registerApi() for separate bases.
     */
    // Wildcard invece di 'api': con un include statico Scramble sposta il
    // prefisso nel server e lascia i path senza `/api`. Con il wildcard i path
    // restano completi, cosi' il documento e' leggibile anche senza il
    // riquadro del server (oc:8333).
    'api_path' => 'api/*',

    /*
     * Your API domain. By default, app domain is used. This is also a part of the default API routes
     * matcher, so when implementing your own, make sure you use this config if needed.
     */
    'api_domain' => null,

    /*
     * The path where your OpenAPI specification will be exported.
     */
    'export_path' => 'api.json',

    /*
     * Cache configuration for the generated OpenAPI document.
     *
     * Use `scramble:cache` to warm the cache and `scramble:clear` to invalidate it.
     */
    'cache' => [
        'key' => 'scramble.openapi',
        'store' => 'file',
    ],

    'info' => [
        /*
         * API version.
         */
        'version' => env('API_VERSION', '1.0.0'),

        /*
         * Description rendered on the home page of the API documentation (`/docs/api`).
         */
        // {APP_URL} diventa l'indirizzo dell'ambiente su cui gira la pagina (locale, dev, UAT).
        'description' => str_replace('{APP_URL}', rtrim((string) env('APP_URL', ''), '/'), <<<'MARKDOWN'
        API di integrazione tra il **Catasto Sentieri** di Forestas e lo **Sportello Unico Sentieri** (SUS)
        della Regione Sardegna.

        ## A cosa serve

        Il SUS e' lo sportello pubblico dove viene presentata l'istanza; il Catasto Sentieri e' il
        proprietario del dato. Queste API sostituiscono il passaggio manuale delle informazioni fra i due
        sistemi, che oggi richiederebbe di reinserire a mano ogni istanza raccolta dal SUS e, all'inverso,
        ogni comunicazione di manutenzione.

        Sono previsti due procedimenti:

        - **Procedura 02 — proposta di nuovo sentiero.** L'istante carica la traccia GPX e i dati
          sul SUS. Prima della conclusione dell'istruttoria e' prevista una fase di **pre-validazione**,
          in cui il Catasto restituisce una scheda del sentiero — anche cartografica — utile a chi
          propone, a chi istruisce e a chi valuta. In quella fase il Catasto **assegna o blocca un
          numero di sentiero provvisorio**, che diventa definitivo solo a istruttoria conclusa.
        - **Procedura 05 — comunicazione di manutenzione.** Il SUS identifica il soggetto manutentore
          e lo collega ai sentieri di sua competenza.

        Il Catasto riceve aggiornamenti anche da variazioni d'ufficio, indipendenti dalle istanze SUS.

        ## Cosa c'e' oggi

        Oltre agli endpoint di autenticazione e di verifica della connessione, il canale ha le
        chiamate con cui il SUS porta nel Catasto una domanda di accatastamento (procedura 02) e ne
        segue l'esito:

        1. `POST {BASE_URL}/trail-applications` — crea la domanda con i dati del modulo e il file del
           tracciato, e restituisce l'`id` e i dati tecnici calcolati dal tracciato;
        2. `POST {BASE_URL}/trail-applications/{id}/attachments` — carica un allegato, uno per chiamata;
        3. `POST {BASE_URL}/trail-applications/{id}/confirm` — dichiara conclusa la compilazione e
           trasmette la domanda all'istruttoria;
        4. `GET {BASE_URL}/trail-applications/{id}` — legge la domanda: i dati dichiarati come il
           Catasto li ha registrati, gli allegati caricati, a che punto e', i dati tecnici e, a domanda
           approvata, il numero del sentiero.

        `{BASE_URL}` e' `{APP_URL}/api/v1/sus`.

        **Le chiamate che modificano una domanda rispondono solo com'e' andata l'azione; per leggerla
        c'e' una sola chiamata, la 4.** Non cambia nulla e si puo' ripetere quante volte si vuole: e'
        quella da usare per seguire una domanda nel tempo. Il numero del sentiero compare li', e solo
        a domanda approvata: durante l'istruttoria puo' ancora cambiare.

        ## Come avviene la comunicazione, passo per passo

        Il SUS chiama e il Catasto risponde: il Catasto non chiama mai il SUS. Per sapere come
        procede una domanda dopo la trasmissione, il SUS la rilegge con la chiamata 4.

        ```mermaid
        sequenceDiagram
            autonumber
            participant SUS as SUS (portale della Regione)
            participant API as Catasto Sentieri (queste API)
            participant FOR as Istruttore Forestas

            SUS->>API: POST /auth/login con le credenziali del client
            API-->>SUS: 200 access_token, valido 60 minuti

            Note over SUS,API: Fase 1 - apertura della domanda
            SUS->>API: POST /trail-applications con reference, name e il file del tracciato
            alt riferimento nuovo e tracciato leggibile
                API-->>SUS: 201 id, dem_data, dem_status
                Note right of API: la domanda nasce in compilazione (under_compilation)<br/>con il numero del sentiero già riservato, non mostrato
            else riferimento già usato
                API-->>SUS: 422 error e id della domanda che esiste già
                Note right of API: nessuna seconda domanda:<br/>si riprende da quell'id
            else tracciato illeggibile
                API-->>SUS: 422 errori campo per campo, nessuna domanda creata
            end

            Note over SUS,API: Fase 2 - compilazione, quante chiamate servono
            loop finché il modulo non è completo
                SUS->>API: POST /trail-applications/id con _method=PATCH e i campi che cambiano
                API-->>SUS: 200 id, dem_status
            end

            Note over SUS,API: Fase 3 - allegati, uno per chiamata
            loop per ogni documento e fotografia
                SUS->>API: POST /trail-applications/id/attachments
                API-->>SUS: 201 collection e count
            end

            Note over SUS,API: Fase 4 - trasmissione
            SUS->>API: POST /trail-applications/id/confirm
            alt fascicolo completo e valido
                API-->>SUS: 200 status under_review, already_confirmed false
                Note right of API: da qui la domanda non accetta più modifiche né allegati
            else manca qualcosa o qualcosa non va
                API-->>SUS: 422 error, missing (cosa manca) e invalid (cosa non va)
                Note right of API: la domanda resta in compilazione:<br/>si corregge e si richiama confirm
            end

            Note over API,FOR: Fase 5 - istruttoria, fuori da queste API
            FOR->>API: approva o respinge la domanda

            Note over SUS,API: Fase 6 - lettura dello stato, ripetibile
            loop finché serve seguire la domanda
                SUS->>API: GET /trail-applications/id
                API-->>SUS: 200 submitted_data, approved_data solo se approvata, attachments, status, dem_data, code solo se approvata, closure_reason se respinta o annullata
            end
        ```

        | Passo | Il SUS chiede | Il Catasto risponde |
        |---|---|---|
        | Accesso | `POST /auth/login` | `200` con il token; alla scadenza si rinnova con `POST /auth/refresh` |
        | 1. Apertura | `POST /trail-applications` con `reference`, `name` e il file del tracciato | `201` con `id`, `dem_data` e `dem_status`. Se il calcolo dei dati tecnici non e' ancora pronto, `dem_status` e' `processing` e i dati si leggono dopo con la chiamata 6. Con un riferimento gia' usato, `422` con l'`id` della domanda che esiste gia': non ne nasce una seconda. Con un tracciato illeggibile, `422` e nessuna domanda creata |
        | 2. Compilazione | `POST /trail-applications/{id}` con `_method=PATCH` e i campi che cambiano, quante volte serve | `200` con `id` e `dem_status`. Con un campo non valido, `422` con gli errori campo per campo e **nessuna scrittura**, nemmeno dei campi corretti della stessa chiamata. Dopo la trasmissione, `409` |
        | 3. Allegati | `POST /trail-applications/{id}/attachments`, un file per chiamata | `201` con la `collection` e quanti file contiene. Un documento caricato di nuovo sostituisce il precedente. Dopo la trasmissione, `409` |
        | 4. Trasmissione | `POST /trail-applications/{id}/confirm` | `200` con `status` `under_review`. Se il fascicolo non si puo' chiudere, `422` con `missing` (cosa manca) e `invalid` (cosa c'e' ma non va bene), e la domanda resta in compilazione. Ripetuta su una domanda gia' trasmessa risponde di nuovo `200`, con `already_confirmed` a `true` |
        | 4b. Annullamento | `POST /trail-applications/{id}/cancel`, al posto della trasmissione | `200` con `status` `cancelled`: la pratica si e' chiusa dalla vostra parte e non arrivera' mai all'istruttoria. Il numero del registro che la domanda aveva prenotato torna libero. Ripetuta su una domanda gia' annullata risponde di nuovo `200`, con `already_cancelled` a `true`. Su una domanda gia' trasmessa o decisa, `409` |
        | 5. Istruttoria | — | L'istruttore Forestas approva o respinge la domanda nel Catasto: non passa da queste API |
        | 6. Lettura | `GET /trail-applications/{id}`, quante volte serve | `200` con i dati dichiarati come il Catasto li ha registrati (`submitted_data`), le scelte di Forestas in istruttoria (`approved_data`, `null` finche' la domanda non e' approvata), quanti allegati ci sono per `collection` (`attachments`), lo `status`, i dati tecnici, il numero del sentiero (`code`) solo a domanda approvata e il motivo della chiusura (`closure_reason`) a domanda respinta o annullata |

        ### La domanda si puo' chiudere prima di trasmetterla

        Una pratica puo' chiudersi dalla parte di chi l'ha presentata senza mai
        arrivare all'istruttoria: il richiedente la ritira, viene dichiarata non
        procedibile, oppure l'istruttoria dello sportello da' esito negativo. In
        quei casi la domanda aperta nel Catasto resterebbe per sempre in
        compilazione, e con lei resterebbe prenotato il numero del registro.

        `POST /trail-applications/{id}/cancel` la chiude: lo `status` passa a
        **`cancelled`**, il numero torna disponibile, e da quel momento la
        domanda non accetta piu' modifiche, allegati ne' la trasmissione. Resta
        leggibile con la chiamata 6, come traccia di quello che e' successo.

        Si annulla **solo prima della trasmissione**. Dopo la conferma la
        domanda e' nello spazio di Forestas, e da li' la chiudono
        l'approvazione o il respingimento: una chiamata su una domanda gia'
        trasmessa, approvata o respinta risponde `409` e non scrive nulla.

        Il corpo puo' portare `closure_reason`, il motivo, ed e' **facoltativo**:
        a differenza del respingimento di Forestas, che deve dire al richiedente
        cosa correggere, qui la pratica e' chiusa anche dalla vostra parte.

        **Da `cancelled` non si torna indietro**, e non c'e' una riapertura: il
        numero e' gia' tornato disponibile e puo' essere stato preso da
        un'altra domanda.

        **Il `reference` resta legato alla domanda annullata**, perche' e'
        univoco. Una creazione con quel riferimento continuera' quindi a
        rispondere `422` con l'`id` di questa domanda, su cui pero' non si puo'
        piu' fare niente: il testo dell'errore lo dice, e una pratica nuova
        nasce con un riferimento nuovo.

        ### Il motivo della chiusura si chiama ora `closure_reason`

        Il campo che portava il motivo del respingimento si chiamava
        `rejection_reason`: ora si chiama **`closure_reason`** e vale per
        entrambe le chiusure, il respingimento deciso da Forestas e
        l'annullamento deciso da voi. Chi ha deciso lo dice gia' lo `status`,
        quindi il campo e' uno solo.

        Il nome nuovo vale **in lettura e in ingresso**: nella chiamata di
        collaudo con cui si fa respingere una domanda, il campo del corpo si
        chiama anch'esso `closure_reason`, ed e' obbligatorio come prima. Una
        chiamata che manda ancora il nome vecchio riceve `422`.

        ### La domanda si apre con poco e si completa in piu' riprese

        L'apertura chiede tre cose soltanto: il **riferimento** della pratica presso il SUS
        (`reference`), il **nome** e il **file del tracciato**. Nessun campo del modulo e'
        obbligatorio li': si mandano quando si hanno, con una o piu' chiamate di compilazione.
        A pretendere il modulo completo e' la trasmissione.

        «Facoltativo» riguarda il *quando*, non il *come*: un campo mandato deve sempre valere
        qualcosa di ammesso, altrimenti la chiamata viene rifiutata.

        **Una domanda per `reference`.** Due domande non possono avere lo stesso riferimento, e
        richiamare l'apertura con uno gia' usato non ne crea una seconda: la risposta e' `422` e
        porta l'`id` di quella che esiste. E' cosi' che si riprende dopo un timeout di rete — se
        non si sa se la prima chiamata sia arrivata, si richiama con lo stesso `reference` e si
        ottiene l'identificatore della domanda nata.

        E' il comportamento che la bozza IETF `Idempotency-Key` descrive per una risorsa che non
        confronta il contenuto delle richieste:
        <https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/>. Qui la
        chiave non identifica la chiamata ma la pratica, e per questo viaggia come campo del
        modulo e non come header.

        ### La compilazione: cosa cambia e cosa resta

        La chiamata 2 segue **RFC 7396 (JSON Merge Patch)**: un campo non mandato resta com'era,
        un campo mandato sostituisce, un campo mandato **senza valore** cancella, e una lista si
        sostituisce per intero — per cambiare un soggetto gestore si rimanda l'intera lista dei
        gestori. Lo stesso vale per `difficulty`, che si rimanda tutta insieme.

        Due scostamenti dalla lettera della RFC, e vengono entrambi dal formato della chiamata,
        che e' `multipart/form-data` perche' puo' portare il file del tracciato:

        - **si cancella con il campo vuoto, non con `null`**, che in multipart non esiste;
        - **`difficulty` si sostituisce per intero** invece di fondersi chiave per chiave: una
          difficolta' si dichiara tutta insieme, come le attivita' a cui si riferisce.

        **Un campo obbligatorio gia' compilato non si puo' svuotare**: un valore sbagliato si
        corregge mandandone uno nuovo. Lo stesso campo, se non e' mai stato compilato, puo'
        essere mandato vuoto senza errore: serve a chi rimanda l'intero modulo con dentro anche i
        campi ancora da riempire.

        **Tre campi si mandano insieme:** `activities`, `primary_activity` e `difficulty`.
        L'attivita' primaria deve essere una di quelle proposte e le difficolta' devono parlare
        delle stesse attivita', quindi cambiarne uno solo lasciando gli altri com'erano darebbe
        una combinazione incoerente. Mandandoli nella stessa chiamata non c'e' un ordine da
        rispettare, e si possono correggere in qualunque momento.

        **Il verbo.** La chiamata si fa con `POST` aggiungendo al modulo un campo `_method` con
        valore `PATCH`. Non e' un vezzo: la chiamata puo' portare il file del tracciato, e un
        `PATCH` con `multipart/form-data` non e' letto da tutte le versioni di PHP su cui gira
        questo servizio. Il campo `_method` e' il meccanismo con cui il framework riconosce il
        verbo vero.

        **Il tracciato** si sostituisce mandando `geometry` come all'apertura. Quando si fa, i
        dati tecnici vengono rifatti da capo — `dem_status` dice se sono gia' pronti — e il
        numero del sentiero viene rivisto: se il tracciato nuovo cade in un altro settore, quello
        riservato viene liberato e se ne riserva un altro. Quel numero non esce mai da queste API
        prima dell'approvazione, quindi la sostituzione non ha conseguenze per chi integra.

        ### Cosa propone il SUS e cosa decide Forestas: `submitted_data` e `approved_data`

        La lettura (chiamata 4) porta due blocchi di dati che non vanno confusi:

        | Chiave | Cos'e' | Quando c'e' |
        |---|---|---|
        | `submitted_data` | **Cio' che il SUS ha proposto**: i campi dichiarati, come il Catasto li ha registrati. Cambia a ogni modifica finche' la domanda e' in compilazione, e dalla trasmissione in poi non cambia piu'. | Sempre |
        | `approved_data` | **Cio' che Forestas ha deciso in istruttoria**: le scelte dell'istruttore all'approvazione. | Solo a domanda approvata: in ogni altro stato e' `null` |

        Le due cose **possono differire**. L'istruttore puo' confermare quanto proposto oppure
        cambiarlo: per esempio il SUS propone `activities` = `["hiking","mtb"]` con `primary_activity`
        = `hiking`, e Forestas approva solo `hiking`, oppure sceglie un'altra attivita' primaria.
        Per mostrare all'utente l'esito di una domanda approvata la fonte e' `approved_data`, non
        `submitted_data`.

        Quando `approved_data` c'e' e' un oggetto con quattro chiavi:

        | Chiave | Contenuto |
        |---|---|
        | `activities` | gli identificativi delle attivita' confermate |
        | `difficulty` | oggetto che porta, per ogni scala di difficolta', il livello scelto; la chiave e' l'identificativo della scala (per esempio `hiking-difficulty`), **non** l'identificativo dell'attivita' (`hiking`) che si usa invece nella proposta |
        | `primary_activity` | l'identificativo dell'attivita' primaria |
        | `approved_at` | il momento dell'approvazione, in ISO 8601 con scarto orario |

        Le chiavi di `difficulty` sono gli identificativi delle sei scale, che **non coincidono** con
        quelli delle attivita'. Il livello e' uno dei valori gia' elencati per quella scala nella
        sezione «I livelli di difficolta' ammessi»:

        | Scala (chiave di `difficulty`) | Attivita' che la usano | Livelli |
        |---|---|---|
        | `hiking-difficulty` | `hiking`, `trekking` | `T` · `E` · `EE` · `EEA` |
        | `mtb-difficulty` | `mtb` | `TC` · `MC` · `BC` · `OC` · `EC` |
        | `horse-difficulty` | `horse` | `easy` · `medium` · `hard` |
        | `inclusivity-difficulty` | `accessible-trails` | `AT` · `AE` · `AEE` |
        | `nordic-walking-difficulty` | `nordic-walking` | `easy` · `medium` · `hard` |
        | `educational-trails-difficulty` | `educational-trails` | `easy` · `medium` · `hard` |

        Attenzione a `accessible-trails`: la sua scala si chiama `inclusivity-difficulty`, non
        `accessible-trails-difficulty`, e il nome non si ricava dall'attivita'. `hiking` e `trekking`
        condividono `hiking-difficulty`: in `approved_data` ne esce una sola chiave.

        `null` **non e' un errore**: significa che nessuna decisione e' ancora definitiva (domanda in
        compilazione, in istruttoria o respinta). Una domanda approvata puo' avere `activities` vuoto,
        `difficulty` vuoto (`{}`) e `primary_activity` a `null`: e' una decisione presa, non un dato
        mancante. `approved_data` e' `null` anche per una domanda approvata prima che le decisioni
        venissero registrate: in quel caso il dato non esiste e `submitted_data` e' l'unico
        riferimento.

        ## Gli strumenti di prova

        Questa pagina permette di provare il canale per intero senza scrivere codice. In basso a
        sinistra c'e' il pulsante **Strumenti di prova**: aprendolo compare un riquadro con i passi di
        una domanda, nell'ordine in cui il SUS li fa.

        Prima di tutto si fa il login: da **Auth → Login**, nel pannello di prova della chiamata, con
        le credenziali del client. Il token restituito viene usato da solo da tutti i pulsanti e da
        tutte le prove di questa pagina; la riga in alto a destra dice se e' attivo.

        1. **Prova una domanda completa** — crea una domanda con valori di prova e il tracciato di
           prova (chiamata 1). L'`id` restituito finisce da solo nel campo «id della domanda».
        2. **Scarica il tracciato di prova (GPX)** — e' il file usato al passo 1: cade in un settore del
           catasto, quindi la creazione lo accetta. Serve anche per le vostre prove interne.
        3. **Carica gli allegati obbligatori** — carica un file di prova per ciascuno dei quattro
           allegati che servono a trasmettere: relazione (`report`), tabella dati
           (`trail_data_sheet`), la prima fotografia (`photo_1`) e il piano di manutenzione
           (`maintenance_plan`) — chiamata 2, ripetuta quattro volte.
        4. **Trasmetti** — chiude la compilazione (chiamata 3). Senza il passo 3 risponde `422` con
           l'elenco di cio' che manca: e' un buon modo per vedere quell'errore.

        I passi 1, 3 e 4 sono chiamate vere di queste API, le stesse descritte qui sotto: quello che
        fanno i pulsanti si puo' rifare con il proprio codice. In ogni momento la chiamata 4, dal suo
        pannello di prova, mostra la domanda: i dati dichiarati, gli allegati, lo stato.

        MARKDOWN.((bool) env('SUS_TEST_TOOLS_ENABLED', false) ? <<<'MARKDOWN'
        ### Approvare o respingere una domanda per prova

        Su questo ambiente il riquadro ha anche **Approva** e **Respingi**, con il campo del motivo.
        Decidono una domanda trasmessa (`under_review`) come farebbe l'istruttore Forestas, cosi' si
        possono provare da soli tutti gli esiti della chiamata 4 — il numero del sentiero a domanda
        approvata, il motivo a domanda respinta — e il `409` di una conferma fatta dopo la decisione.
        **Non fanno parte di queste API** e non esistono in esercizio.

        MARKDOWN : '').<<<'MARKDOWN'
        ## Gli allegati

        Si caricano con la chiamata 2, uno per chiamata, indicando in `collection` dove va il file.
        La traccia non e' fra questi: viaggia con la creazione, nel campo `geometry`.

        | Campo del format | `collection` | Formati ammessi dal format | Serve per trasmettere |
        |---|---|---|---|
        | 67 — Relazione descrittiva | `report` | solo PDF | si' |
        | 68 — Traccia GPS | — (si manda con la creazione, in `geometry`). Per le prove: [tracciato-di-prova.gpx]({APP_URL}/docs/sus/tracciato-di-prova.gpx) | GPX o GeoJSON | si' |
        | 69 — Tabella dati sentiero | `trail_data_sheet` | solo ZIP | si' |
        | 70 — Documentazione fotografica | `photo_1`, `photo_2`, `photo_3`, `photo_4`, `photo_5` | immagini, una per `collection` | si' per `photo_1`, no per le altre quattro |
        | 71 — Eventuali autorizzazioni | `authorizations` | PDF oppure ZIP | no |
        | 72 — Piano di manutenzione | `maintenance_plan` | PDF oppure ZIP | si' |

        Il limite del format e' di 5 MB per file. Un allegato caricato di nuovo nella stessa
        `collection` sostituisce il precedente: vale per tutti, fotografie comprese. Se una
        fotografia e' venuta male e va rifatta, si rimanda sulla sua `collection` — per cambiare la
        terza, `collection=photo_3` — e prende il posto di quella di prima, senza toccare le altre.

        **La `collection` `photos` non esiste piu'.** Le fotografie del campo 70 erano un gruppo
        unico che si poteva solo riempire: una fotografia gia' caricata non si poteva sostituire.
        Ora sono cinque `collection` distinte, una per fotografia, cosi' ciascuna si rimanda come
        ogni altro allegato. Una chiamata con `collection=photos` riceve `422`. Le fotografie
        restano al massimo cinque, perche' cinque sono le `collection`.

        **Questa soluzione cambia quanto concordato a voce.** Nel confronto del 23 novembre 2026 era
        stato detto che le fotografie si sarebbero potute solo aggiungere, e che la sostituzione di
        una fotografia venuta male sarebbe rimasta a carico del sistema di origine, che avrebbe
        inviato al Catasto solo materiale gia' filtrato. Il caso d'uso sollevato in quella sede —
        l'istruttore che chiede di rifare una sola delle cinque fotografie — e' pero' concreto e
        ricorrente, e scaricarlo a monte era un ripiego dovuto a un limite tecnico di queste API, non
        una scelta. Il limite e' stato tolto: ciascuna fotografia si rimanda per conto suo, e il
        materiale gia' trasmesso resta correggibile finche' la domanda e' in compilazione.

        **I formati e il limite di 5 MB il Catasto oggi non li controlla ancora**: accetta qualunque
        file. Vanno rispettati comunque, perche' il controllo verra' aggiunto e da quel momento un file
        fuori formato sara' rifiutato.

        ## I valori ammessi dei campi a scelta chiusa

        Questi campi accettano solo uno degli identificativi elencati qui sotto. Si manda
        l'identificativo, mai l'etichetta: un valore diverso e' rifiutato con `422`, anche quando
        la frase italiana corrispondente e' quella giusta. L'etichetta e' il testo che l'operatore
        legge nel Catasto, e serve qui solo a far capire cosa significa l'identificativo.

        ### Campo 38 — `existing_signage`, stato della segnaletica pre-esistente

        | Identificativo | Etichetta |
        |---|---|
        | `good_condition` | c'e' ed e' in buono stato |
        | `dilapidated` | c'e' ed e' fatiscente |
        | `absent` | non c'e' |

        ### Campo 36 — `activities`, le attivita' proposte

        Lista, almeno una voce. Le tre del format sono `trekking`, `mtb` e `horse`; le altre
        quattro il Catasto le gestisce e il format non le prevede, ma sono accettate.

        | Identificativo | Etichetta |
        |---|---|
        | `trekking` | Trekking |
        | `hiking` | Escursionismo |
        | `mtb` | Mountain bike |
        | `horse` | Equitazione |
        | `accessible-trails` | Percorsi accessibili |
        | `nordic-walking` | Nordic Walking |
        | `educational-trails` | Sentiero didattico |

        Il campo 37 (`difficulty`) ha una sezione propria piu' avanti, perche' i suoi valori
        dipendono dall'attivita'.

        ### L'attivita' primaria — `primary_activity`

        **Obbligatorio.** Fra le attivita' proposte in `activities`, dice qual e' quella principale del
        sentiero: una sola. Il format non lo numera: e' un campo aggiunto dal Catasto.

        - Il valore e' l'identificativo di una delle sette attivita' della tabella qui sopra:
          `trekking`, `hiking`, `mtb`, `horse`, `accessible-trails`, `nordic-walking`,
          `educational-trails`.
        - **Deve essere una delle attivita' dichiarate in `activities`.** Con
          `activities` = `["hiking","mtb"]` vale `hiking` oppure `mtb`; `horse` e' rifiutato anche
          se e' un'attivita' valida, perche' non e' fra quelle proposte.
        - Se manca, se non e' uno dei sette valori o se non e' fra le attivita' dichiarate, la
          creazione risponde `422` indicando `primary_activity`.
        - E' una proposta: Forestas puo' confermarla o cambiarla in istruttoria. Il valore deciso si
          legge in `approved_data`, quello inviato resta in `submitted_data` (vedi la sezione sopra).

        Con `curl`: `-F primary_activity=hiking`.

        ### Campo 45 — `themes`, i tematismi

        Lista di identifier, facoltativa: zero, uno o piu'. Si manda l'identifier, mai l'etichetta —
        l'etichetta e' il testo che l'utente legge mentre compila, e la colonna qui sotto serve solo
        a far capire cosa significhi ciascun identifier. Un valore fuori da questo elenco fa
        rispondere `422`.

        | Identificativo | Etichetta |
        |---|---|
        | `history-archaeology` | Storia e archeologia |
        | `mining-geology` | Miniere e geologia |
        | `transhumance` | Transumanza e pastorizia |
        | `spirituality` | Fede e spiritualita' |
        | `woods-forests` | Boschi e foreste |
        | `flora-fauna` | Flora e fauna |
        | `waters` | Acque: fiumi, sorgenti e cascate |
        | `sea-coast` | Mare e coste |
        | `villages` | Borghi e centri storici |
        | `rural-landscape` | Paesaggio agrario e tradizioni rurali |

        Con `curl`: `-F themes='["spirituality","waters"]'`.

        ## Gli stati del sentiero: accatastamento e percorribilita'

        Ogni sentiero del Catasto porta due classificazioni distinte: lo **stato di
        accatastamento**, da 0 a 6, dice a che punto e' la pratica catastale; il **livello di
        percorribilita'**, da 0 a 5, dice in che stato e' il terreno. Sono indipendenti: un
        sentiero puo' essere pienamente accatastato e temporaneamente non percorribile.

        Le due scale sono quelle dell'**Allegato I al Regolamento tecnico regionale** — *Modalita'
        semplificate di inserimento di un cammino nel Catasto regionale sentieri. Linee guida
        regionali e procedure di validazione* — allegato alla **Delib.G.R. n. 40/40 del 29 luglio
        2026**, paragrafi **5.1.1** (rispetto alla validazione catastale) e **5.1.2** (rispetto
        alla percorribilita'). Il documento:
        https://delibere.regione.sardegna.it/api/assets/d532a985-946e-4625-95aa-eec7608e3857

        Nelle risposte di queste API i due stati viaggiano come **identificativo**, per esempio
        `validation-status-6`: l'identificativo termina con il valore-indicatore fissato da Forestas,
        quindi il numero si legge direttamente dalla sua ultima parte.

        Le descrizioni qui sotto sono quelle che l'Agenzia Forestas ha fissato il 30 novembre 2026
        rileggendo il documento: dove si discostano dal testo della delibera — i valori 2, 3 e 4
        dell'accatastamento, e i valori 0, 1 e 2 della percorribilita', dove lo **0 e' «non
        percorribile»** e il **non verificato e' l'1** — vale questa lettura, che e' quella del
        Catasto.

        ### Stato di accatastamento — paragrafo 5.1.1

        | Valore | Identificativo | Descrizione |
        |---|---|---|
        | `0` | `validation-status-0` | Non ancora catalogato: non e' ancora recensito come cammino o sentiero |
        | `1` | `validation-status-1` | In fase di accreditamento, primo accatastamento: ha ottenuto un riconoscimento, ma la trasmissione degli allegati non e' completa |
        | `2` | `validation-status-2` | In fase di controllo, prima validazione o revisione: l'iter e' avviato con la documentazione minima, oppure uno stato precedente ha subito un *downgrade* |
        | `3` | `validation-status-3` | Accreditamento parziale: le verifiche documentali sono state fatte solo in parte |
        | `4` | `validation-status-4` | Iter di accatastamento completato: tutti i requisiti di pre-accatastamento sono soddisfatti e il cammino e' inserito nel catasto regionale |
        | `5` | `validation-status-5` | Tracciato validato tappa per tappa, con un roadbook ben definito anche nei punti tappa |
        | `6` | `validation-status-6` | Tracciato completo e gestito: gestione consolidata, soggetto gestore e piano manutenzioni operativo, percorribile in tutte le tappe |

        ### Livello di percorribilita' — paragrafo 5.1.2

        | Valore | Identificativo | Descrizione |
        |---|---|---|
        | `0` | `walkability-status-0` | Non percorribile: traccia nota, ma indisponibilita' temporanea o tracciato non percorribile |
        | `1` | `walkability-status-1` | Non verificato: la percorribilita' e' sconosciuta o non attestabile, il percorso non e' stato rilevato sul campo |
        | `2` | `walkability-status-2` | Verifiche necessarie o in corso: sono in corso le prime verifiche di percorribilita', o sono subentrate modifiche progettuali |
        | `3` | `walkability-status-3` | Parzialmente percorribile o in manutenzione: nessuno o solo alcuni tratti soddisfano i requisiti minimi, o sono in corso verifiche per problemi di manutenzione o eventi straordinari |
        | `4` | `walkability-status-4` | Tracciato percorribile: ha superato la fase di accatastamento ed e' percorribile, con la segnaletica in opera |
        | `5` | `walkability-status-5` | Tracciato controllato, con un roadbook ben definito anche nei punti tappa: i dati sono conformi allo standard e verificati di recente dal soggetto gestore |

        Un sentiero importato dal portale riceve sempre tutt'e due gli stati; un sentiero creato
        altrove puo' non avere ancora la percorribilita', e in quel caso il valore e' vuoto — che
        non e' lo stesso dello `0`, che dichiara il sentiero non percorribile.

        ## I soggetti del sentiero

        Il format chiede chi gestisce, chi rileva, chi manutiene e chi fa da custode del sentiero.
        Fino alla versione precedente di queste API ciascun ruolo era una scelta fra categorie —
        il richiedente, i comuni selezionati, un altro soggetto giuridico, Forestas, a seconda del
        ruolo — che non diceva *chi* fossero quei soggetti ne' quanti. Forestas ha chiesto i soggetti veri,
        perche' per ciascun ruolo possono essercene piu' d'uno: il gestore, per esempio, e' sempre
        almeno un comune, ma se il sentiero ne attraversa diversi i gestori sono i comuni toccati,
        ed eventualmente Forestas o il CAI.

        Ogni ruolo e' quindi una **lista di soggetti**, e ogni soggetto e' un oggetto con tre
        chiavi:

        | Chiave | Cosa contiene |
        |---|---|
        | `subject` | `organization` se e' un ente, `person` se e' una persona fisica |
        | `name` | la denominazione dell'ente. Per una `person` non si manda |
        | `email` | il recapito dell'ente. Per una `person` non si manda |

        I quattro campi, con il numero del campo del format da cui ciascuno proviene:

        | Campo | Numero nel format | Quanti soggetti |
        |---|---|---|
        | `managing_subjects` | 47 — *Soggetto gestore* | almeno uno |
        | `surveying_subjects` | 49 — *Soggetto rilevatore* | almeno uno |
        | `maintaining_subjects` | 53 — *Soggetto manutentore* | almeno uno |
        | `keeping_subjects` | 58 — *Soggetto custode* | **facoltativo**: zero o piu' |

        Il custode e' l'unico ruolo che puo' non esserci: la sua lista puo' essere vuota, oppure il
        campo puo' non essere passato affatto. Gli altri tre, se mancano o arrivano con la lista
        vuota, fanno rispondere `422`.

        **`name` ed `email` dipendono da `subject`.** Per un `organization` sono obbligatori
        entrambi, e la e-mail deve essere un indirizzo valido. Per una `person` **non si mandano**:
        un soggetto che li porta valorizzati fa rispondere `422`. Il vincolo viene dalla CR, che
        *«esclude la trasmissione di dati di persone fisiche al Catasto»*, e finche' non c'e' una
        decisione formale del titolare del trattamento quei dati non vanno trasmessi in nessuna
        forma. Il controllo si applica a ogni soggetto per conto suo: in una lista con un ente e un
        privato, i due campi sono chiesti all'ente e rifiutati al privato. Un privato si manda
        cosi', e basta:

        ```json
        "surveying_subjects": [ { "subject": "person" } ]
        ```

        **Un segnaposto non e' una via d'uscita.** Un valore convenzionale al posto del dato vero —
        una stringa come «campo oscurato per motivi di privacy» — e' un valore come un altro e
        riceve lo stesso `422`. L'informazione che serve al Catasto e' che quel ruolo e' coperto da
        un privato, e la dice gia' `subject`. Valgono come l'assenza del campo soltanto `null` e la
        stringa vuota.

        **Dove si recupera il dato del privato.** Resta sul SUS. La domanda porta il `reference`
        passato alla creazione — il riferimento con cui la pratica e' identificata presso chi la
        consegna, che l'operatore vede sulla domanda come «External reference» —, ed e' con quello
        che si risale alla persona quando serve, in istruttoria o dopo l'approvazione.

        Di conseguenza **i privati di uno stesso ruolo arrivano senza nulla che li distingua fra
        loro**: due rilevatori privati sono due elementi identici della lista. Non e' un dato
        perso per sbaglio, ed e' bene non contare sulla posizione nella lista come se fosse un
        identificativo: una modifica che rimanda un ruolo ne sostituisce la lista intera.

        **Il codice fiscale non viene piu' richiesto.** Il campo 55 del format (*CF altro soggetto
        manutentore*) esce dallo scambio: per distinguere un ente da un privato basta `subject`, e
        un dato personale in meno e' un dato personale in meno da custodire.

        **Il richiedente non va passato.** Il Catasto ha gia' il suo campo e non lo conserva fra i
        soggetti.

        **Almeno uno dei gestori deve essere un comune**: e' un vincolo che vale per la domanda, ma
        non lo controlla il Catasto, che riceve denominazioni e non sa quali di esse siano comuni.
        Che quei comuni siano davvero fra quelli attraversati dal tracciato lo verifica Forestas in
        istruttoria, sulla geometria.

        **Gli errori dicono quale soggetto.** Se un soggetto e' rifiutato, la chiave dell'errore
        porta il ruolo e la posizione nella lista, **contata da zero**: con tre gestori, un errore
        sul terzo arriva come `managing_subjects.2.email`.

        Esempio:

        ```json
        "managing_subjects": [
          { "name": "Comune di Oliena",     "email": "protocollo@comune.oliena.example.it", "subject": "organization" },
          { "name": "CAI Sezione di Nuoro", "email": "nuoro@cai.example.it",                "subject": "organization" }
        ],
        "surveying_subjects":   [ { "subject": "person" } ],
        "maintaining_subjects": [ { "name": "Forestas", "email": "protocollo@forestas.example.it", "subject": "organization" } ],
        "keeping_subjects":     []
        ```

        ## Campi e valori concordati

        Il canale accetta **solo i campi elencati in questa pagina**, con i valori che ciascuno
        ammette. Un campo che non riconosce non viene ignorato ne' conservato in silenzio: la
        creazione risponde `422` e l'errore porta il nome del campo.

        | Cosa arriva | Cosa risponde |
        |---|---|
        | un campo non previsto, o un refuso in un nome | `422` — «Il campo … non è previsto da questa API.» |
        | una chiave non prevista dentro un soggetto | `422` — «La chiave … non è prevista. Le chiavi concordate sono: name, email, subject.» |
        | un valore fuori dall'elenco di un campo a scelta chiusa | `422` — «Il valore di … non è fra quelli concordati: …» |
        | il `name` o la `email` di un soggetto `person` | `422` — «Il nome e la e-mail di un soggetto `person` non si trasmettono al Catasto: ometti il campo e recupera il dato dal SUS con il riferimento della pratica.» |
        | un testo piu' lungo del consentito | `422` — i toponimi e le denominazioni dei soggetti arrivano a 255 caratteri, gli itinerari sovrapposti a 600 |

        E' una scelta deliberata, e cambia rispetto alla versione precedente di queste API, che un
        campo sconosciuto lo accettava e lo conservava. Un campo sbagliato — per esempio un nome
        scritto male — finiva cosi' nel verbale senza che nessuno se ne accorgesse, e il campo vero
        risultava mancante alla conferma. Meglio una risposta che lo dice subito.

        **Ne segue che un campo nuovo va concordato prima di essere inviato**: il Catasto lo
        dichiara e lo documenta qui, e solo dopo il sistema di origine puo' mandarlo. Finche' non e'
        in questa pagina, inviarlo fa fallire la creazione.

        I parametri nella query string e i file sotto una chiave non prevista non fanno fallire la
        chiamata — non fanno parte del modulo — ma non vengono conservati.

        ## Quando un campo diventa obbligatorio

        **Obbligatorio significa «prima della trasmissione», non «subito».** I campi del modulo si
        consegnano quando si hanno: apertura e compilazione guardano la forma di cio' che
        ricevono, e a pretendere che ci sia tutto e' la trasmissione. Un campo obbligatorio non
        ancora compilato non fa fallire una chiamata; lo fa fallire se e' mandato con un valore
        che il modulo non ammette.

        Alcuni campi sono obbligatori solo in base al valore di un altro, e quelli valgono anche
        dentro una singola consegna, perche' riguardano la forma di cio' che arriva:

        | Se... | ...allora sono obbligatori |
        |---|---|
        | un soggetto ha `subject` uguale a `organization` | il suo `name` e la sua `email`, che deve essere un indirizzo valido |
        | un soggetto ha `subject` uguale a `person` | nessuno dei due: `name` ed `email` sono rifiutati |

        **Una lista mandata a meta' e' sempre un errore.** Non dire niente di `managing_subjects`
        e' lecito — si consegnera' dopo —, mandarla con dentro un ente senza `name` o senza `email`
        no. Un privato senza quei campi non e' un soggetto incompleto: e' la sua forma giusta.

        C'e' poi un vincolo fra i valori di due campi: `primary_activity` deve essere una delle
        attivita' dichiarate in `activities` (campo 36). Per questo i due campi, insieme a
        `difficulty`, si mandano nella stessa chiamata: il dettaglio e' nella sezione del campo
        36. Se la combinazione non torna, la risposta e' `422` indicando `primary_activity`.

        Alla trasmissione il fascicolo viene guardato tutto insieme, ed e' li' che emergono i
        vincoli fra campi consegnati in momenti diversi: la risposta `422` distingue `missing`,
        cosa manca, da `invalid`, cosa c'e' ma non va bene.

        ## Un esempio completo

        Le stesse chiamate del diagramma, con `curl`. I valori sono di prova; `{BASE_URL}` e' quello
        indicato sopra. Il tracciato e' [tracciato-di-prova.gpx]({APP_URL}/docs/sus/tracciato-di-prova.gpx):
        cade in un settore del catasto, quindi la creazione lo accetta, mentre un tracciato fuori da
        ogni settore riceve `422`. Va bene anche per le vostre prove interne. Le richieste con file vanno in `multipart/form-data` (l'opzione `-F` di
        `curl`): i campi strutturati, come `activities` e `difficulty`, viaggiano come stringa JSON.

        ```bash
        BASE_URL={APP_URL}/api/v1/sus

        # Accesso: il token vale 60 minuti
        TOKEN=$(curl -s -X POST "$BASE_URL/auth/login" -H 'Accept: application/json' \
          -F email=<email del client> -F password=<password del client> | jq -r .access_token)

        # 1. Apertura: tre campi, risponde 201 con id, dem_data e dem_status.
        #    Con un reference gia' usato risponde 422 con l'id di quella esistente.
        curl -X POST "$BASE_URL/trail-applications" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
          -F reference='FORES_02/2026/000123' \
          -F name='Sentiero del Monte Arcosu' \
          -F geometry=@tracciato-di-prova.gpx

        # 2. Compilazione: quante chiamate servono, anche un campo per volta.
        #    I tre campi legati viaggiano insieme.
        curl -X POST "$BASE_URL/trail-applications/42" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
          -F _method=PATCH \
          -F from='Case Marganai' -F to='Punta Perda Liana' \
          -F distance=12.5 -F ascent=640 \
          -F duration_forward=240 -F duration_backward=200 \
          -F existing_signage=good_condition \
          -F last_survey_date=2026-10-20 -F maintenance_frequency_months=12

        curl -X POST "$BASE_URL/trail-applications/42" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
          -F _method=PATCH \
          -F activities='["hiking","mtb"]' \
          -F primary_activity=hiking \
          -F difficulty='{"hiking":"EE"}'

        curl -X POST "$BASE_URL/trail-applications/42" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
          -F _method=PATCH \
          -F managing_subjects='[{"name":"Comune di Domusnovas","email":"protocollo@comune.example.it","subject":"organization"}]' \
          -F surveying_subjects='[{"subject":"person"}]' \
          -F maintaining_subjects='[{"name":"Forestas","email":"protocollo@forestas.example.it","subject":"organization"}]'

        # Una correzione: si rimanda solo il campo che cambia.
        # L'ultima riga cancella il valore di overlapping_routes.
        curl -X POST "$BASE_URL/trail-applications/42" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
          -F _method=PATCH \
          -F distance=13.2 \
          -F overlapping_routes=

        # 3. Allegati: uno per chiamata, ciascuno risponde 201
        curl -X POST "$BASE_URL/trail-applications/42/attachments" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
          -F collection=report -F file=@relazione.pdf
        curl -X POST "$BASE_URL/trail-applications/42/attachments" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
          -F collection=trail_data_sheet -F file=@tabella-dati.zip
        curl -X POST "$BASE_URL/trail-applications/42/attachments" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
          -F collection=photo_1 -F file=@foto-1.jpg
        curl -X POST "$BASE_URL/trail-applications/42/attachments" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
          -F collection=maintenance_plan -F file=@piano-manutenzione.pdf

        # 4. Trasmissione: 200 se completa e valida, 422 con missing e invalid
        curl -X POST "$BASE_URL/trail-applications/42/confirm" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

        # 6. Lettura: si puo' ripetere quante volte serve
        curl "$BASE_URL/trail-applications/42" \
          -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
        ```

        `42` sta per l'`id` restituito dalla creazione. Gli stessi passi si fanno dai pulsanti in alto
        a destra in questa pagina: «Prova una domanda completa» esegue la creazione con questi valori e
        mette l'`id` nel campo sotto, «Carica gli allegati obbligatori» carica un file di prova per
        ciascuno dei quattro allegati che servono a trasmettere — `report`, `trail_data_sheet`,
        `photo_1` e `maintenance_plan` — «Trasmetti» chiude la compilazione.

        **La specifica completa in formato OpenAPI** e' qui: [{APP_URL}/docs/api/sus.json]({APP_URL}/docs/api/sus.json). Si importa
        in Postman o Insomnia per avere tutte le chiamate pronte, oppure si usa per generare il codice
        del client.

        ### Le percorribilita' hanno nomi diversi da quelli del format

        Il campo 36 del format elenca tre percorribilita' — «trek», «MTB», «Ippo» — ma in questa API
        si scrivono con gli identificatori che il Catasto usa per le attivita': rispettivamente
        `trekking`, `mtb` e `horse`. Il campo `activities` ne accetta altri quattro, che il Catasto
        gestisce e il format non prevede: `hiking`, `accessible-trails`, `nordic-walking`,
        `educational-trails`. Un valore fuori da questi sette e' rifiutato con `422`.

        ### I livelli di difficolta' ammessi, attivita' per attivita'

        Il campo 37 (`difficulty`) e' un **oggetto** `attivita' -> livello`, non una lista, e porta
        una chiave solo per le attivita' indicate in `activities`. Ogni attivita' ha la sua scala, e
        un livello di un'altra scala e' rifiutato con `422`:

        Dove la scala ha una sigla ufficiale l'identificativo e' la sigla stessa, maiuscola, ed e'
        anche l'etichetta che si legge nel Catasto:

        | Attivita' | Identificativi |
        |---|---|
        | `trekking`, `hiking` — scala CAI | `T` · `E` · `EE` · `EEA` |
        | `mtb` | `TC` · `MC` · `BC` · `OC` · `EC` |
        | `accessible-trails` | `AT` · `AE` · `AEE` |

        Dove invece l'etichetta e' una parola italiana, l'identificativo e' un codice inglese
        minuscolo: l'etichetta e' un testo che si puo' rinominare dal pannello, e il valore
        scambiato deve restare stabile.

        **Equitazione** (`horse`):

        | Identificativo | Etichetta |
        |---|---|
        | `easy` | Facile |
        | `medium` | Medio |
        | `hard` | Difficile |

        **Nordic walking** (`nordic-walking`) e **sentieri didattici** (`educational-trails`):

        | Identificativo | Etichetta |
        |---|---|
        | `easy` | Facile |
        | `medium` | Medio |
        | `hard` | Impegnativo |

        Il terzo gradino si chiama «Difficile» sull'equitazione e «Impegnativo» sulle altre due: sono
        la stessa posizione nella scala, e `hard` le copre entrambe.

        `trekking` e `hiking` hanno la stessa scala ma restano due giudizi distinti: lo stesso
        sentiero puo' essere `E` per il trekking e `EEA` per l'escursionismo.

        **Finche' la domanda e' in compilazione, si corregge.** I campi si cambiano con la
        chiamata 2, il tracciato compreso; dalla trasmissione in poi la domanda e' chiusa e non
        accetta piu' modifiche.

        ## Il format

        I campi della domanda sono quelli del format concordato al tavolo tecnico, il foglio
        «Format istanza accatastamento V» del file
        [SUS-EVO_ANALOGHI_FORES_02_Format_Istanza accatastamento_VALIDATA_221026](https://drive.google.com/file/d/1xlzZ8ND3gmLGRjKWXsIjmaLE51semeGI/view).
        Nella documentazione ogni parametro riporta il suo numero di campo, nella forma «campo 29 del
        format — *Origine (da)*»: il numero e' quello della colonna «N. campo».

        **Le unita' non sono quelle del format.** Il format chiede la lunghezza in metri e i tempi di
        percorrenza nel formato `ORE:MINUTI`; nel payload di questa API la lunghezza (`distance`)
        viaggia in **chilometri con un decimale** e i tempi (`duration_forward`, `duration_backward`)
        in **minuti interi**.

        ## Come si accede

        L'accesso e' riservato al client SUS, che riceve credenziali dedicate. Con quelle ottiene un
        token (`POST /api/v1/sus/auth/login`) e lo invia su ogni chiamata successiva nell'header
        `Authorization: Bearer <token>`.

        Il token dura `expires_in` secondi (60 minuti). Alla scadenza si rinnova con
        `POST /api/v1/sus/auth/refresh`, entro 14 giorni dall'emissione; oltre quel termine va rifatto il
        login.

        Il client puo' usare **esclusivamente** gli endpoint documentati qui: ogni altra route della
        piattaforma risponde `403`. Il login e' limitato a 100 tentativi al minuto per indirizzo IP.

        ## Contatti

        Per segnalazioni tecniche sull'integrazione: **Webmapp**, supporto tecnico del Catasto
        Sentieri — `info@webmapp.it`. Le credenziali del client non vanno mai inviate su questo
        canale.

        ## Ambienti

        Le prove di connessione si effettuano sull'ambiente di collaudo (UAT), con credenziali distinte
        da quelle di esercizio. L'URL di base e' `{APP_URL}/api/v1/sus`.

        ### Il collaudo si azzera ogni notte

        **Ogni giorno alle 06:00, ora italiana, il database del collaudo viene svuotato e ricaricato
        da capo, e le domande create vengono cancellate.** Una domanda creata il pomeriggio la
        mattina dopo non esiste piu': le chiamate sul suo `id` rispondono `404`. Una prova va quindi
        svolta per intero — creazione, allegati, conferma — nella stessa giornata.
        MARKDOWN),
    ],

    'ui' => [
        'title' => 'Catasto Sentieri — API SUS',
    ],

    /*
     * Load Scramble's development tools on documentation pages. An explicit
     * SCRAMBLE_DEV_TOOLS value takes precedence over APP_DEBUG.
     */
    'dev_tools' => [
        'enabled' => env('SCRAMBLE_DEV_TOOLS', env('APP_DEBUG', false)),
    ],

    'renderer' => 'elements',

    'renderers' => [
        /*
         * Stoplight Elements config options: https://docs.stoplight.io/docs/elements/b074dc47b2826-elements-configuration-options
         */
        'elements' => [
            'view' => 'scramble::docs',
            'theme' => 'light',
            'hideTryIt' => false,
            'hideSchemas' => false,
            'logo' => '',
            'tryItCredentialsPolicy' => 'include',
            'layout' => 'responsive',
            'router' => 'hash',
        ],
        /*
         * Scalar API reference config options: https://scalar.com/products/api-references/configuration
         */
        'scalar' => [
            'view' => 'scramble::scalar',
            'cdn' => 'https://cdn.jsdelivr.net/npm/@scalar/api-reference',
            'theme' => 'laravel',
            'proxyUrl' => 'https://proxy.scalar.com',
            'darkMode' => false,
            'showDeveloperTools' => 'never',
            'agent' => ['disabled' => true],
            'credentials' => 'include',
        ],
    ],

    /*
     * The list of servers of the API. By default, when `null`, server URL will be created from
     * `scramble.api_path` and `scramble.api_domain` config variables. When providing an array, you
     * will need to specify the local server URL manually (if needed).
     *
     * Example of non-default config (final URLs are generated using Laravel `url` helper):
     *
     * ```php
     * 'servers' => [
     *     'Live' => 'api',
     *     'Prod' => 'https://scramble.dedoc.co/api',
     * ],
     * ```
     */
    'servers' => null,

    /**
     * Determines how Scramble stores the descriptions of enum cases.
     * Available options:
     * - 'description' – Case descriptions are stored as the enum schema's description using table formatting.
     * - 'extension' – Case descriptions are stored in the `x-enumDescriptions` enum schema extension.
     *
     *    @see https://redocly.com/docs-legacy/api-reference-docs/specification-extensions/x-enum-descriptions
     * - false - Case descriptions are ignored.
     */
    'enum_cases_description_strategy' => 'description',

    /**
     * Determines how Scramble stores the names of enum cases.
     * Available options:
     * - 'names' – Case names are stored in the `x-enumNames` enum schema extension.
     * - 'varnames' - Case names are stored in the `x-enum-varnames` enum schema extension.
     * - false - Case names are not stored.
     */
    'enum_cases_names_strategy' => false,

    /**
     * When Scramble encounters deep objects in query parameters, it flattens the parameters so the generated
     * OpenAPI document correctly describes the API. Flattening deep query parameters is relevant until
     * OpenAPI 3.2 is released and query string structure can be described properly.
     *
     * For example, this nested validation rule describes the object with `bar` property:
     * `['foo.bar' => ['required', 'int']]`.
     *
     * When `flatten_deep_query_parameters` is `true`, Scramble will document the parameter like so:
     * `{"name":"foo[bar]", "schema":{"type":"int"}, "required":true}`.
     *
     * When `flatten_deep_query_parameters` is `false`, Scramble will document the parameter like so:
     *  `{"name":"foo", "schema": {"type":"object", "properties":{"bar":{"type": "int"}}, "required": ["bar"]}, "required":true}`.
     */
    'flatten_deep_query_parameters' => true,

    'middleware' => [
        // RestrictedDocsAccess rimosso (oc:8333): fuori da `local` bloccherebbe
        // l'accesso alla documentazione, che deve essere raggiungibile da
        // Engineering su UAT. La pagina espone solo la struttura delle API:
        // gli endpoint restano protetti dal token. Stessa scelta di orchestrator.
        'web',
    ],

    'extensions' => [],

    /*
     * Automatically document API security (OpenAPI `security` / `securitySchemes`) based on route
     * middleware.
     *
     * Disabled by default. Uncomment the line below to enable `MiddlewareAuthSecurityStrategy`.
     * When at least one documented route uses middleware matching the configured patterns (by default
     * `auth` and `auth:*`), bearer auth is applied globally. Routes without matching middleware are
     * marked as public (`security: []`).
     *
     * Set to `null` explicitly to disable. If you already configure security manually via
     * `afterOpenApiGenerated` / `extendOpenApi`, keep this disabled to avoid duplicate schemes.
     *
     * Customize with a class-string or [class, options]:
     *
     * 'security_strategy' => [
     *     \Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy::class,
     *     [
     *         'middleware' => ['auth', 'auth:*'],
     *         'scheme' => \Dedoc\Scramble\Support\Generator\SecurityScheme::http('bearer'),
     *     ],
     * ],
     */
    // 'security_strategy' => \Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy::class,
    'security_strategy' => null,
];
