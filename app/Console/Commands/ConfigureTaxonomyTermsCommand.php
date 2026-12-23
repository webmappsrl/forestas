<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyTerm;
use Wm\WmPackage\TrailRegistry\Services\PrimaryActivityTaxonomyInstaller;

/**
 * Crea le tassonomie e i termini del modello unico delle classificazioni (oc:8910).
 *
 * Senza opzioni allinea: per ogni tassonomia e ogni termine dell'elenco cerca la riga per
 * `identifier`, crea ciò che manca e riallinea nome e icona.
 * Non cambia gli id e non tocca ciò che non è nell'elenco, comprese le tassonomie create a mano da
 * Nova. Con `--fresh` svuota `taxonomy_terms` e ricrea. Con `--dry-run` stampa e non scrive.
 *
 * Si scrive con `insertOrIgnore` più rilettura, mai con `firstOrCreate` né catturando
 * l'eccezione: sotto transazione PostgreSQL una violazione di unicità aborta la transazione
 * (oc:8607).
 *
 * Ogni termine ha un identifier nostro: per le scale di difficoltà è il valore che il SUS manda
 * nel campo 37 della domanda (`mtb-difficulty-BC`, `horse-difficulty-easy`), per gli altri un
 * nome semantico. Il term id di Drupal, che prima faceva da identifier, resta in
 * `properties->source->drupal_tid`: è un dato di provenienza, e l'import ci riconosce il termine
 * quando la sorgente lo cita. Le chiavi vecchie si rinominano, vedi `RENAMED`.
 */
class ConfigureTaxonomyTermsCommand extends Command
{
    protected $signature = 'sardegnasentieri:configure-taxonomy-terms
        {--fresh : Svuota taxonomy_terms e ricrea tutto}
        {--dry-run : Stampa cosa farebbe senza scrivere}';

    protected $description = 'Crea (o allinea) le tassonomie e i termini del modello unico delle classificazioni';

    /**
     * Elenco di sistema. Termine: [nome, identifier, sort_order, icona|null, tid di Drupal|null].
     *
     * L'identifier e' il nome che diamo noi al termine, e per le scale di difficolta' e' il
     * valore che il SUS manda nel campo 37: guardando la riga si sa cosa arriva dall'API. Il tid
     * di Drupal, che prima era l'identifier, resta scritto in `properties->source->drupal_tid`:
     * serve all'import per riconoscere il termine alla fonte, ed e' un dato di provenienza, non
     * il nome della cosa. Quando Drupal verra' dismesso, sparisce senza toccare altro.
     *
     * @return list<array{identifier: string, icon?: string|null, name: string, single_choice: bool, properties?: array<string, mixed>, terms: list<array{0: string, 1: string, 2: int, 3?: string|null, 4?: int|null}>, terms_en?: array<string, string>}>
     */
    public static function taxonomies(): array
    {
        return [
            ['identifier' => 'hiking-difficulty', 'icon' => 'txn-trekking', 'name' => 'Difficoltà escursionistica', 'single_choice' => true, 'properties' => ['tab' => 'Activities', 'depends_on' => ['legacy' => 'activities', 'terms' => ['hiking']]], 'terms' => [
                ['T', 'hiking-difficulty-T', 0, null, 4066], ['E', 'hiking-difficulty-E', 1, null, 4067],
                ['EE', 'hiking-difficulty-EE', 2, null, 4068], ['EEA', 'hiking-difficulty-EEA', 3, null, 4069],
            ]],
            ['identifier' => 'mtb-difficulty', 'icon' => 'txn-mtb', 'name' => 'Difficoltà mountain bike', 'single_choice' => true, 'properties' => ['tab' => 'Activities', 'depends_on' => ['legacy' => 'activities', 'terms' => ['mtb']]], 'terms' => [
                ['TC', 'mtb-difficulty-TC', 0, null, 4908], ['MC', 'mtb-difficulty-MC', 1, null, 4909],
                ['BC', 'mtb-difficulty-BC', 2, null, 4910], ['OC', 'mtb-difficulty-OC', 3, null, 4911],
                ['EC', 'mtb-difficulty-EC', 4, null, 4912],
            ]],
            ['identifier' => 'horse-difficulty', 'icon' => 'txn-horse-riding', 'name' => 'Difficoltà equitazione', 'single_choice' => true, 'properties' => ['tab' => 'Activities', 'depends_on' => ['legacy' => 'activities', 'terms' => ['horse']]], 'terms' => [
                ['Facile', 'horse-difficulty-easy', 0, null, 4902],
                ['Medio', 'horse-difficulty-medium', 1, null, 4903],
                ['Difficile', 'horse-difficulty-hard', 2, null, 4904],
            ]],
            ['identifier' => 'nordic-walking-difficulty', 'icon' => 'txn-nordic-walking', 'name' => 'Difficoltà Nordic Walking', 'single_choice' => true, 'properties' => ['tab' => 'Activities', 'depends_on' => ['legacy' => 'activities', 'terms' => ['nordic-walking']]], 'terms' => [
                ['Facile', 'nordic-walking-difficulty-easy', 0, null, 4905],
                ['Medio', 'nordic-walking-difficulty-medium', 1, null, 4906],
                ['Impegnativo', 'nordic-walking-difficulty-hard', 2, null, 4907],
            ]],
            ['identifier' => 'soft-mobility-difficulty', 'icon' => 'txn-family', 'name' => 'Difficoltà mobilità dolce', 'single_choice' => true, 'properties' => ['tab' => 'Activities', 'depends_on' => ['legacy' => 'activities', 'terms' => ['hiking']]], 'terms' => [
                ['Facile', 'soft-mobility-difficulty-easy', 0, null, 4916],
                ['Medio', 'soft-mobility-difficulty-medium', 1, null, 4917],
                ['Difficile', 'soft-mobility-difficulty-hard', 2, null, 4918],
            ]],
            ['identifier' => 'educational-trails-difficulty', 'icon' => 'txn-environmental-education', 'name' => 'Difficoltà sentiero didattico', 'single_choice' => true, 'properties' => ['tab' => 'Activities', 'depends_on' => ['legacy' => 'activities', 'terms' => ['educational-trails']]], 'terms' => [
                ['Facile', 'educational-trails-difficulty-easy', 0],
                ['Medio', 'educational-trails-difficulty-medium', 1],
                ['Impegnativo', 'educational-trails-difficulty-hard', 2],
            ]],
            // Il tab in cui la tassonomia si mostra sulla scheda di un contenuto: è un dato, non
            // un elenco di identifier nel codice della Resource (oc:8910).
            ['identifier' => 'inclusivity-difficulty', 'icon' => 'txn-wheelchair', 'name' => 'Difficoltà di accessibilità', 'single_choice' => true, 'properties' => ['tab' => 'Inclusivity'], 'terms' => [
                ['AT', 'inclusivity-difficulty-AT', 0],
                ['AE', 'inclusivity-difficulty-AE', 1],
                ['AEE', 'inclusivity-difficulty-AEE', 2],
            ]],
            ['identifier' => 'inclusivity-disabilities', 'icon' => 'txn-mobility-disability', 'name' => 'Disabilità accolte', 'single_choice' => false, 'properties' => ['tab' => 'Inclusivity'], 'terms' => [
                // Le icone concordate con Forestas, le stesse del sito (oc:9105)
                ['Fisica e motoria', 'inclusivity-disabilities-physical', 0, 'txn-disability-motor'],
                ['Sensoriale', 'inclusivity-disabilities-sensory', 1, 'txn-disability-sensory'],
                ['Cognitiva e psichica', 'inclusivity-disabilities-cognitive', 2, 'txn-disability-cognitive'],
            ]],
            ['identifier' => 'route-type', 'name' => 'Tipo percorso', 'single_choice' => true, 'terms' => [
                ['Sentiero', 'route-type-trail', 0],
                ['Itinerario', 'route-type-itinerary', 1],
                ['Cammino', 'route-type-walk', 2],
            ]],
            // Tipo a scelta multipla: 99 nodi Drupal hanno più di una tipologia (oc:8910).
            // Nomi come in Drupal. Il termine 4728 «Cammini di Sardegna» non c'è: è `route-type-walk`.
            // Ordine per usi, dal più frequente.
            // «Tipologia itinerario» ha senso solo su un itinerario o un cammino: su un sentiero
            // il campo si nasconde e il salvataggio lo rifiuta. La regola sta qui, nei dati, e la
            // applica il package: prima era codice in app/Nova/EcTrack.php (oc:8910).
            // Il cammino c'è perché 42 dei 53 cammini hanno anche una tipologia di itinerario.
            ['identifier' => 'itinerary-type', 'name' => 'Tipologia itinerario', 'single_choice' => false, 'properties' => [
                'depends_on' => ['taxonomy' => 'route-type', 'terms' => ['route-type-itinerary', 'route-type-walk']],
            ], 'terms' => [
                ['Itinerari escursionistici di lunga percorrenza (a tappe)', 'itinerary-type-long-distance', 0, null, 4725],
                ['Itinerari tematici (proposta di visita dei territori)', 'itinerary-type-thematic', 1, null, 4727],
                ['Vicino alle Città o attorno ai Borghi', 'itinerary-type-urban', 2, null, 4731],
                ['Passeggiate Geo-Minerarie', 'itinerary-type-geomining', 3, null, 4732],
                ['Circuiti di Mountain Bike', 'itinerary-type-mtb', 4, null, 4726],
                ['Orienteering ed altro "outdoor"', 'itinerary-type-orienteering', 5, null, 4730],
                ['Vie della Transumanza', 'itinerary-type-transhumance', 6, null, 4724],
                ['Itinerari dello Spirito e altre Destinazioni', 'itinerary-type-spiritual', 7, null, 4729],
            ]],
            // Avvertenze: la tassonomia nasce qui, i termini li porta l'import. Non si
            // duplicano in questo elenco: la sorgente del dato e' Drupal, e una copia qui
            // sarebbe un derivato che prima o poi dice una cosa diversa dall'originale. Quello
            // che resta nostro e' il nome: l'import lo ricava dal nome inglese, o dalla
            // mappatura in `SardegnaSentieriImportService`, mai dal tid (oc:8910).
            ['identifier' => 'warnings', 'icon' => 'txn-alert', 'name' => 'Avvertenze', 'single_choice' => false, 'terms' => []],
            // Stato di validazione del percorso (oc:8932): era la colonna `stato_validazione` con un
            // enum. Uno stato solo per percorso. I termini hanno un identifier semantico perché
            // chi legge il dato (il semaforo del sito) lo confronta come chiave: la
            // corrispondenza con i tid di Drupal vive nell'import
            // (`SardegnaSentieriImportService::VALIDATION_STATUS_TERMS`). L'ordine è quello del
            // vecchio enum.
            ['identifier' => 'validation-status', 'name' => 'Stato validazione', 'single_choice' => true, 'properties' => ['tab' => 'Status'], 'terms' => [
                // «Non percorribile» e «Percorribile» non sono piu' qui (oc:8989):
                // parlavano del terreno, non della pratica, e sono passati alla
                // famiglia della percorribilita', che crea il package quando si
                // accende il dominio. I sentieri che li portavano li sposta
                // `sardegnasentieri:move-walkability`, da lanciare **prima** di
                // questa modifica su un database che li ha ancora.
                // I sette stati del §5.1.1 dell'Allegato I alla Delib.G.R. n. 40/40 del
                // 29.7.2026 (Linee guida regionali per la R.E.S.). Il terzo elemento e' il
                // `sort_order`, che qui *e'* il valore-indicatore del documento: l'identifier lo
                // rispecchia, e `StatusScalesTest` verifica che i due numeri non divergano.
                // Le etichette dei valori 2, 3 e 4 sono quelle corrette da Forestas il 30
                // novembre 2026 (oc:9077), che su questo punto valgono piu' del testo della
                // delibera: il 3 non parla piu' di percorribilita' ma di documentazione.
                ['Non ancora catalogato', 'validation-status-0', 0],
                ['In fase di accreditamento — primo accatastamento', 'validation-status-1', 1],
                ['In fase di controllo, prima validazione o revisione', 'validation-status-2', 2],
                ['Accreditamento parziale (verifiche documentali parziali)', 'validation-status-3', 3],
                ['Iter di accatastamento completato (inserito nel catasto regionale)', 'validation-status-4', 4],
                ['Tracciato validato tappa per tappa', 'validation-status-5', 5],
                ['Tracciato completo e gestito', 'validation-status-6', 6],
            ]],
            // Percorribilita' (oc:9074): i sei stati del §5.1.2 dell'Allegato I. La famiglia la
            // dichiara forestas e non piu' il package, perche' le Linee guida sono un documento
            // della Regione Sardegna mentre il package e' condiviso fra shard: li' resta la
            // scala generica a quattro valori di `WalkabilityTaxonomyInstaller`. Il nome della
            // famiglia deve restare quello di `wm-package.features.trail_registry.walkability_taxonomy`,
            // che e' come il dominio del Catasto la ritrova.
            // I valori 0 e 1 sono invertiti rispetto al testo della delibera, dove lo 0 e'
            // «sconosciuta o non verificata»: li ha scambiati Forestas nella risposta del 30
            // novembre 2026 (oc:9077), e vale quella. Lo 0 e' quindi un giudizio negativo
            // esplicito, non l'assenza di informazione: chi cerca «non verificato» deve puntare
            // a `walkability-status-1`.
            ['identifier' => 'walkability-status', 'name' => 'Percorribilità', 'single_choice' => true, 'terms' => [
                ['Non percorribile', 'walkability-status-0', 0, 'wm-icon-close'],
                ['Non verificato (percorribilità sconosciuta o non attestabile)', 'walkability-status-1', 1, 'wm-icon-question'],
                ['Verifiche necessarie o in corso', 'walkability-status-2', 2],
                ['Parzialmente percorribile / in manutenzione', 'walkability-status-3', 3, 'wm-icon-alert'],
                ['Tracciato percorribile', 'walkability-status-4', 4, 'wm-icon-check'],
                ['Tracciato controllato', 'walkability-status-5', 5],
            ], 'terms_en' => [
                // L'inglese della percorribilita' lo scriveva l'installer del package, e senza
                // questa mappa andrebbe perso al primo riallineamento: `align()` tocca solo le
                // lingue che gli vengono passate.
                'walkability-status-0' => 'Not walkable',
                'walkability-status-1' => 'Not verified (walkability unknown or not attestable)',
                'walkability-status-2' => 'Checks needed or in progress',
                'walkability-status-3' => 'Partially walkable / under maintenance',
                'walkability-status-4' => 'Walkable trail',
                'walkability-status-5' => 'Checked trail',
            ]],
        ];
    }

    /**
     * Gli identifier dei termini che il comando dichiara per una famiglia (oc:8989).
     *
     * È la sola fonte di verità su quali stati esistono: la tabella può contenere righe rimaste
     * da una configurazione precedente, e chi offre delle scelte all'utente deve offrire queste,
     * non quelle.
     *
     * @return list<string>
     */
    public static function termIdentifiersOf(string $taxonomyIdentifier): array
    {
        foreach (self::taxonomies() as $taxonomy) {
            if ($taxonomy['identifier'] !== $taxonomyIdentifier) {
                continue;
            }

            return array_map(fn (array $term) => $term[1], $taxonomy['terms']);
        }

        return [];
    }

    /**
     * Tassonomie di sistema ritirati, da togliere dove ancora esistono (oc:8910).
     *
     * Si cancellano solo se sono vuoti: senza termini e senza contenuti collegati. Se qualcuno
     * nel frattempo li ha riempiti, il comando avvisa e li lascia stare — un dato inserito a
     * mano non sparisce per una riga tolta da un elenco.
     *
     * @var array<int, string>
     */
    private const RETIRED = [
        // Nati vuoti e mai riempiti: «Tipo percorso» copre la stessa informazione, e per i
        // tematismi non è mai arrivato l'elenco dei valori.
        'itineraries-and-paths',
        'themes',
    ];

    /**
     * Termini ritirati: righe figlie che non devono più esistere (oc:8989).
     *
     * Diverso da `RETIRED`, che toglie intere famiglie: qui si tolgono singoli termini da una
     * famiglia che resta. I due valori di terreno sono usciti da `validation-status` quando la
     * percorribilità è diventata un dato a sé; finché restano in tabella compaiono a zero nei
     * conteggi e nei filtri, come scelte che non selezionano niente.
     *
     * Si tolgono solo se nessuno li usa più: la migrazione dei sentieri (`move-walkability`) deve
     * essere già passata. Se qualcosa li tiene, il comando lo dice e li lascia dove sono.
     *
     * @var list<string>
     */
    private const RETIRED_TERMS = [
        'validation-status-walkable',
        'validation-status-not-walkable',
        // «In pre-accatastamento o manutenzione» non ha un posto nella scala nuova: al valore 3
        // sta «Accreditamento parziale», che e' un'altra cosa. Per questo
        // non viene rinominato ma ritirato. I sentieri che lo portavano li riporta sulle scale
        // nuove l'import, che rilegge il tid da Drupal: il termine resta in tabella finche'
        // qualcuno lo usa, e `removeRetiredTerms()` lo toglie quando non lo usa piu' nessuno.
        'validation-status-pre-registration',
    ];

    /**
     * Chiavi cambiate nel tempo: vecchia => nuova (oc:8910).
     *
     * Vanno rinominate, non ricreate: `align()` cerca per identifier, quindi senza questo passo
     * nascerebbe una riga nuova accanto alla vecchia, che resterebbe lì con i suoi termini e i
     * sue relazioni. Una voce si può togliere da qui quando nessun database ha più la chiave
     * vecchia; tenerla non costa niente, perché la rinomina non trova nulla da fare.
     *
     * @var array<string, string>
     */
    private const RENAMED = [
        // Allineata all'identifier dell'attività da cui dipende, `educational-trails`.
        'educational-trail-difficulty' => 'educational-trails-difficulty',
        'educational-trail-difficulty-easy' => 'educational-trails-difficulty-easy',
        'educational-trail-difficulty-medium' => 'educational-trails-difficulty-medium',
        'educational-trail-difficulty-hard' => 'educational-trails-difficulty-hard',

        // Le scale di difficolta' sono il valore che il SUS manda nel campo 37 della domanda:
        // l'identifier e' quel valore, e il tid di Drupal — che prima faceva da identifier —
        // resta in `properties->source->drupal_tid` come dato di provenienza.
        'sardegnasentieri:tid:4066' => 'hiking-difficulty-T',
        'sardegnasentieri:tid:4067' => 'hiking-difficulty-E',
        'sardegnasentieri:tid:4068' => 'hiking-difficulty-EE',
        'sardegnasentieri:tid:4069' => 'hiking-difficulty-EEA',
        'sardegnasentieri:tid:4908' => 'mtb-difficulty-TC',
        'sardegnasentieri:tid:4909' => 'mtb-difficulty-MC',
        'sardegnasentieri:tid:4910' => 'mtb-difficulty-BC',
        'sardegnasentieri:tid:4911' => 'mtb-difficulty-OC',
        'sardegnasentieri:tid:4912' => 'mtb-difficulty-EC',
        'sardegnasentieri:tid:4902' => 'horse-difficulty-easy',
        'sardegnasentieri:tid:4903' => 'horse-difficulty-medium',
        'sardegnasentieri:tid:4904' => 'horse-difficulty-hard',
        'sardegnasentieri:tid:4905' => 'nordic-walking-difficulty-easy',
        'sardegnasentieri:tid:4906' => 'nordic-walking-difficulty-medium',
        'sardegnasentieri:tid:4907' => 'nordic-walking-difficulty-hard',
        'sardegnasentieri:tid:4916' => 'soft-mobility-difficulty-easy',
        'sardegnasentieri:tid:4917' => 'soft-mobility-difficulty-medium',
        // I gradi di accessibilita' erano gia' parlanti, ma minuscoli: ora l'identifier e' il
        // valore dell'API, che e' la sigla com'e' scritta nel format.
        'inclusivity-difficulty-at' => 'inclusivity-difficulty-AT',
        'inclusivity-difficulty-ae' => 'inclusivity-difficulty-AE',
        'inclusivity-difficulty-aee' => 'inclusivity-difficulty-AEE',

        // Tipologie di itinerario e avvertenze: il nome e' nostro, il tid resta in `properties`.
        'sardegnasentieri:tid:4725' => 'itinerary-type-long-distance',
        'sardegnasentieri:tid:4727' => 'itinerary-type-thematic',
        'sardegnasentieri:tid:4731' => 'itinerary-type-urban',
        'sardegnasentieri:tid:4732' => 'itinerary-type-geomining',
        'sardegnasentieri:tid:4726' => 'itinerary-type-mtb',
        'sardegnasentieri:tid:4730' => 'itinerary-type-orienteering',
        'sardegnasentieri:tid:4724' => 'itinerary-type-transhumance',
        'sardegnasentieri:tid:4729' => 'itinerary-type-spiritual',
        'sardegnasentieri:warning:4714' => 'warnings-slippery-rock',
        'sardegnasentieri:warning:4715' => 'warnings-water-scarcity',
        'sardegnasentieri:warning:4716' => 'warnings-wild-boar',
        'sardegnasentieri:warning:4717' => 'warnings-overgrown',
        'sardegnasentieri:warning:4718' => 'warnings-ticks',
        'sardegnasentieri:warning:4719' => 'warnings-aggressive-dogs',
        'sardegnasentieri:warning:4720' => 'warnings-fog',
        'sardegnasentieri:warning:4721' => 'warnings-lightning',
        'sardegnasentieri:warning:4722' => 'warnings-flood',
        'sardegnasentieri:warning:4723' => 'warnings-wildfire',
        'sardegnasentieri:warning:4974' => 'warnings-snow',
        'sardegnasentieri:warning:4975' => 'warnings-wind',
        'sardegnasentieri:warning:5021' => 'warnings-road-crossing',
        'sardegnasentieri:tid:4918' => 'soft-mobility-difficulty-hard',

        // Gli stati di accatastamento prendono l'identifier dal valore-indicatore del §5.1.1
        // dell'Allegato I: il numero e' l'unica cosa che la delibera fissa, le descrizioni sono
        // lunghe e un identifier accorciato sarebbe un nome nostro da mantenere. La rinomina
        // tiene l'id della riga, quindi i sentieri e la storia dei cambi di stato restano dove
        // sono. «pre-registration» non e' qui: sta in `RETIRED_TERMS`, perche' il 3 della
        // delibera vuol dire un'altra cosa.
        'validation-status-unverified' => 'validation-status-0',
        'validation-status-under-review' => 'validation-status-2',
        'validation-status-validated' => 'validation-status-5',
        'validation-status-certified' => 'validation-status-6',

        // Stessa cosa per la percorribilita': i quattro termini che installava il package
        // corrispondono ai valori 1, 0, 3 e 4 della scala, e il loro `sort_order` — che li' era
        // la posizione — lo riporta al valore-indicatore `align()`. «Sconosciuta» finisce
        // sull'1 e «non percorribile» sullo 0, perche' Forestas ha invertito i due estremi
        // (oc:9077).
        'walkability-status-unknown' => 'walkability-status-1',
        'walkability-status-not-walkable' => 'walkability-status-0',
        'walkability-status-partially-walkable' => 'walkability-status-3',
        'walkability-status-walkable' => 'walkability-status-4',
    ];

    /**
     * Le famiglie le cui etichette stanno su una scala numerata: il `sort_order` del termine e'
     * il valore-indicatore, e l'etichetta lo porta davanti (oc:9077).
     *
     * @var array<int, string>
     */
    private const NUMBERED_SCALES = ['validation-status', 'walkability-status'];

    /**
     * I nomi delle attività, in italiano e in inglese (oc:8910, oc:9086).
     *
     * Le attività vivono in `taxonomy_activities`, tabella storica che l'import di Forestas non
     * crea: questa è la fonte del loro nome. Il nome «Equitazione» per `horse` (e non «Ippovia»)
     * è voluto: un'ippovia è il percorso, non l'attività.
     *
     * Pubblica perché l'import (`SardegnaSentieriImportService`) la legge per non sovrascrivere
     * questi nomi con quelli di Drupal (oc:9086).
     *
     * @var array<string, array{it: string, en: string}>
     */
    /**
     * L'icona di ogni attività, concordata con il dev (oc:9080).
     *
     * Su Drupal le icone non sono collegate ai termini — `taxonomy_term__field_icona_termine` è
     * vuota — quindi non c'è niente da importare: la scelta sta qui, accanto ai nomi, perché è
     * della stessa natura. I valori vengono dal catalogo dell'`IconSelect`. Per quattro attività
     * l'icona è `txn-` più l'identifier, ma `educational-trails` e `accessible-trails` no: una
     * mappa esplicita si legge meglio di una regola più due deroghe.
     *
     * @var array<string, string>
     */
    public const ACTIVITY_ICONS = [
        'hiking' => 'txn-hiking',
        'trekking' => 'txn-trekking',
        'mtb' => 'txn-mtb',
        'nordic-walking' => 'txn-nordic-walking',
        // Come `horse-difficulty`: la stessa cosa ha la stessa icona ovunque.
        'horse' => 'txn-horse-riding',
        'educational-trails' => 'txn-environmental-education',
        'accessible-trails' => 'txn-disability-motor',
        // Disegno nostro: lo aggiunge al set `forestas:align-inclusivity-activities` (oc:9216).
        'trails-for-everyone' => 'txn-trails-for-everyone',
        // Montagna con la vetta in evidenza, scelta allo scrum del 21/12 (oc:9182).
        'high-routes' => 'txn-mountain',
    ];

    public const ACTIVITY_NAMES = [
        'trekking' => ['it' => 'Trekking', 'en' => 'Trekking'],
        'hiking' => ['it' => 'Escursionismo', 'en' => 'Hiking'],
        'mtb' => ['it' => 'Mountain bike', 'en' => 'Mountain bike'],
        'horse' => ['it' => 'Equitazione', 'en' => 'Horse riding'],
        // Il nome italiano è concordato con Forestas: fino a oc:9216 era «Sentieri per tutti»,
        // che ora è il nome dell'attività `trails-for-everyone`.
        'accessible-trails' => ['it' => 'Sentieri accessibili', 'en' => 'Accessible trails'],
        // La crea e la assegna `forestas:align-inclusivity-activities` (oc:9216).
        'trails-for-everyone' => ['it' => 'Sentieri per tutti', 'en' => 'Trails for everyone'],
        'nordic-walking' => ['it' => 'Nordic Walking', 'en' => 'Nordic walking'],
        // Nome italiano concordato con Forestas (oc:9105).
        'educational-trails' => ['it' => 'Sentieri didattici', 'en' => 'Educational trail'],
        // La assegna `forestas:assign-high-routes` (oc:9182).
        'high-routes' => ['it' => 'Alte vie', 'en' => 'High routes'],
    ];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $fresh = (bool) $this->option('fresh');

        if ($fresh) {
            $this->line(($dry ? '[dry-run] ' : '').'Svuoto taxonomy_terms.');
            if (! $dry) {
                DB::table('taxonomy_terms')->delete();
            }
        }

        $this->renameIdentifiers($dry);
        $this->removeRetired($dry);
        $this->removeRetiredTerms($dry);

        $created = 0;
        $updated = 0;

        foreach (self::taxonomies() as $taxonomy) {
            $taxonomyId = $this->align($taxonomy['identifier'], null, [
                'name' => $taxonomy['name'],
                'single_choice' => $taxonomy['single_choice'],
                'sort_order' => 0,
                'icon' => $taxonomy['icon'] ?? null,
                'properties' => $taxonomy['properties'] ?? null,
            ], $dry, $created, $updated);

            $numbered = in_array($taxonomy['identifier'], self::NUMBERED_SCALES, true);

            foreach ($taxonomy['terms'] as $term) {
                [$name, $identifier, $order] = $term;
                $icon = $term[3] ?? null;
                $drupalTid = $term[4] ?? null;
                $nameEn = $taxonomy['terms_en'][$identifier] ?? null;
                $this->align($identifier, $taxonomyId, [
                    'name' => $numbered ? $this->numbered($order, $name) : $name,
                    'name_en' => $numbered && $nameEn !== null ? $this->numbered($order, $nameEn) : $nameEn,
                    'single_choice' => false,
                    'sort_order' => $order,
                    'icon' => $icon,
                    'properties' => $drupalTid === null ? null : ['source' => ['drupal_tid' => $drupalTid]],
                ], $dry, $created, $updated);
            }
        }

        $this->renameActivityIdentifiers($dry);
        $this->removeRetiredActivities($dry);
        $renamed = $this->alignActivityNames($dry);
        $icons = $this->alignActivityIcons($dry);
        if ($icons > 0) {
            $this->line(($dry ? '[dry-run] ' : '')."Icone assegnate alle attività: {$icons}");
        }
        // Dopo alignActivityNames(): i termini copiano il nome che quella riga ha appena scritto.
        // Si usa realignNames() e non install(), che a ogni import riscriverebbe i legami
        // tassonomia-app di tutte le app. In dry-run non si chiama: scrive i nomi dei termini, e il dry-run non deve scrivere nulla.
        $realigned = $dry ? 0 : app(PrimaryActivityTaxonomyInstaller::class)->realignNames();
        if ($realigned > 0) {
            $this->line("Termini dell'attività primaria riallineati: {$realigned}");
        }
        $enabled = $this->enableForApps($dry);

        $this->info(($dry ? '[dry-run] ' : '')."Creati: {$created}, aggiornati: {$updated}, accesi in un'app: {$enabled}, attività rinominate: {$renamed}.");

        return self::SUCCESS;
    }

    /**
     * Toglie le tassonomie ritirate, se vuote.
     */
    private function removeRetired(bool $dry): void
    {
        foreach (self::RETIRED as $identifier) {
            $row = TaxonomyTerm::query()->where('identifier', $identifier)->first();
            if ($row === null) {
                continue;
            }

            $terms = $row->children()->count();
            $links = DB::table('taxonomy_termables')->where('parent_id', $row->id)->count();
            if ($terms > 0 || $links > 0) {
                $this->warn("Non tolgo {$identifier}: ha {$terms} termini e {$links} contenuti collegati.");

                continue;
            }

            $this->line(($dry ? '[dry-run] ' : '')."Tolgo la tassonomia ritirata {$identifier}");
            if (! $dry) {
                $row->delete();
            }
        }
    }

    /**
     * Toglie i termini ritirati, se nessuno li usa più.
     *
     * Due cose possono trattenerli: un sentiero ancora legato, e un evento di stato che li
     * nomina. Il secondo conta perché le chiavi esterne di `trail_status_events` sono senza
     * cascata: cancellare un termine che compare nella storia fallirebbe con un errore del
     * database invece che con una frase leggibile — ed è voluto che la storia non si possa
     * perdere per sbaglio.
     */
    private function removeRetiredTerms(bool $dry): void
    {
        foreach (self::RETIRED_TERMS as $identifier) {
            $row = TaxonomyTerm::query()->where('identifier', $identifier)->whereNotNull('parent_id')->first();
            if ($row === null) {
                continue;
            }

            $links = DB::table('taxonomy_termables')->where('taxonomy_term_id', $row->id)->count();
            $events = Schema::hasTable('trail_status_events')
                ? DB::table('trail_status_events')
                    ->where('from_term_id', $row->id)
                    ->orWhere('to_term_id', $row->id)
                    ->count()
                : 0;

            if ($links > 0 || $events > 0) {
                $this->warn("Non tolgo il termine {$identifier}: ha {$links} contenuti collegati e {$events} eventi di stato.");

                continue;
            }

            $this->line(($dry ? '[dry-run] ' : '')."Tolgo il termine ritirato {$identifier}");
            if (! $dry) {
                $row->delete();
            }
        }
    }

    /**
     * Applica le rinomine di chiave, prima che l'allineamento crei doppioni.
     *
     * Se la chiave nuova esiste già la vecchia si lascia stare: è il caso di un database già
     * allineato, oppure di due righe nate per strade diverse, che è una cosa da guardare a mano
     * e non da risolvere in silenzio.
     */
    private function renameIdentifiers(bool $dry): void
    {
        foreach (self::RENAMED as $old => $new) {
            $row = TaxonomyTerm::query()->where('identifier', $old)->first();
            if ($row === null) {
                continue;
            }

            if (TaxonomyTerm::query()->where('identifier', $new)->exists()) {
                $this->warn("Esistono sia {$old} sia {$new}: non rinomino, vanno unite a mano.");

                continue;
            }

            $this->line(($dry ? '[dry-run] ' : '')."Rinomino la chiave {$old} -> {$new}");
            if (! $dry) {
                $row->identifier = $new;
                $row->save();
            }
        }
    }

    /**
     * Identifier delle attività cambiati nel tempo: vecchio => nuovo.
     *
     * Le tre righe che dicono il tipo di percorso portavano il nome della sorgente e una parola
     * italiana (`sardegnasentieri:type:sentiero`). Si rinominano, non si ricreano: una riga
     * nuova accanto alla vecchia lascerebbe due attività per lo stesso concetto, e le tracce già
     * collegate alla vecchia resterebbero sulla riga sbagliata.
     *
     * Storia: fino a oc:8910 i layer «Sentieri», «Itinerari» e «Cammini di Sardegna» raccoglievano
     * le tracce proprio con queste attività, ed era la ragione forte della rinomina (una riga
     * nuova li avrebbe lasciati vuoti). Dal modello unico delle classificazioni quei layer
     * filtrano sui termini `route-type`, e oc:9086 ha tolto del tutto queste attività (le
     * cancella il comando dei termini) senza svuotare nessun layer: la dipendenza non c'è più.
     *
     * @var array<string, string>
     */
    private const RENAMED_ACTIVITIES = [
        'sardegnasentieri:type:sentiero' => 'trail',
        'sardegnasentieri:type:itinerario' => 'itinerary',
        'sardegnasentieri:cammino' => 'walk',
    ];

    /**
     * Attività da togliere, con i loro collegamenti (oc:9086, R2).
     *
     * `trail`, `itinerary` e `walk` dicevano il tipo di percorso, che ora sta nei termini della
     * famiglia `route-type`. Ci sono anche i tre identifier vecchi di `RENAMED_ACTIVITIES`: su un
     * ambiente mai rinominato esistono ancora, e `renameActivityIdentifiers()` si limita a un
     * avviso quando trova sia la vecchia sia la nuova riga.
     *
     * @var list<string>
     */
    private const RETIRED_ACTIVITIES = [
        'trail',
        'itinerary',
        'walk',
        'sardegnasentieri:type:sentiero',
        'sardegnasentieri:type:itinerario',
        'sardegnasentieri:cammino',
    ];

    /**
     * Toglie le attività del tipo di percorso insieme ai loro collegamenti (oc:9086, R2).
     *
     * Non è `removeRetired()`, che si rifiuta di cancellare davanti ai collegamenti: qui i
     * collegamenti sono proprio il duplicato da togliere. La stessa informazione vive nei termini
     * `route-type`, che l'import scrive in parallelo e che sono più corretti: è una sostituzione
     * già avvenuta, non una cancellazione rischiosa. Gira a ogni import, quindi una riga
     * ricreata altrove sparisce al giro dopo.
     */
    private function removeRetiredActivities(bool $dry): void
    {
        foreach (self::RETIRED_ACTIVITIES as $identifier) {
            $row = TaxonomyActivity::query()->where('identifier', $identifier)->first();
            if ($row === null) {
                continue;
            }

            $links = DB::table('taxonomy_activityables')->where('taxonomy_activity_id', $row->id)->count();
            $this->line(($dry ? '[dry-run] ' : '')."Tolgo l'attività {$identifier} e i suoi {$links} collegamenti");
            if (! $dry) {
                DB::table('taxonomy_activityables')->where('taxonomy_activity_id', $row->id)->delete();
                $row->delete();
            }
        }
    }

    /**
     * Rinomina le attività che hanno cambiato identifier, tenendosi le loro relazioni.
     */
    private function renameActivityIdentifiers(bool $dry): void
    {
        foreach (self::RENAMED_ACTIVITIES as $old => $new) {
            $row = TaxonomyActivity::query()->where('identifier', $old)->first();

            if ($row === null) {
                continue;
            }

            if (TaxonomyActivity::query()->where('identifier', $new)->exists()) {
                $this->warn(($dry ? '[dry-run] ' : '')."Esistono sia {$old} sia {$new}: non rinomino.");

                continue;
            }

            $this->line(($dry ? '[dry-run] ' : '')."Rinomino l'attività {$old} -> {$new}");

            if (! $dry) {
                $row->forceFill(['identifier' => $new])->save();
            }
        }
    }

    /**
     * Scrive su ogni attività il nome di `ACTIVITY_NAMES`, in italiano e in inglese.
     *
     * Non c'è più la guardia che lasciava stare un nome già scritto a mano: i nomi devono restare
     * uguali fra `taxonomy_activities`, i termini `primary-activity` e la pagina delle API, e una
     * modifica fatta in Nova spezzerebbe quell'allineamento in silenzio. Il comando gira a ogni
     * import, anche orario: una correzione fatta a mano in Nova viene riscritta entro un'ora, ed è
     * voluto. Il nome lo decide il codice.
     *
     * Ritorna le righe cambiate: quelle già a posto non si contano, così il riepilogo scende a zero.
     */
    /**
     * Scrive su ogni attività l'icona di `ACTIVITY_ICONS`, senza toccare quelle che ne hanno già
     * una.
     *
     * Qui la guardia c'è, a differenza di `alignActivityNames()`: i nomi devono restare allineati
     * fra `taxonomy_activities`, i termini `primary-activity` e la pagina delle API, e per questo
     * li decide il codice; un'icona invece non ha nessun vincolo di questo tipo, e una scelta
     * fatta in Nova non va riscritta a ogni import (oc:9080).
     *
     * Ritorna quante icone sono state assegnate.
     */
    private function alignActivityIcons(bool $dry): int
    {
        $assigned = 0;

        foreach (self::ACTIVITY_ICONS as $identifier => $icon) {
            $activity = TaxonomyActivity::query()->where('identifier', $identifier)->first();
            if ($activity === null) {
                continue;
            }

            $current = $activity->getAttribute('icon');
            if (is_string($current) && $current !== '') {
                continue;
            }

            $this->line(($dry ? '[dry-run] ' : '')."Icona dell'attività {$identifier}: {$icon}");
            $assigned++;

            if (! $dry) {
                // setAttribute() e non `->icon =`: la proprietà è del modello del package e
                // PHPStan, che su forestas è un gate in CI, non la conosce.
                $activity->setAttribute('icon', $icon);
                $activity->saveQuietly();
            }
        }

        return $assigned;
    }

    private function alignActivityNames(bool $dry): int
    {
        $renamed = 0;

        foreach (self::ACTIVITY_NAMES as $identifier => $names) {
            $activity = TaxonomyActivity::query()->where('identifier', $identifier)->first();
            if ($activity === null) {
                continue;
            }

            $current = [];
            foreach ($names as $locale => $name) {
                $current[$locale] = $activity->getTranslation('name', $locale, false);
            }
            if ($current === $names) {
                continue;
            }

            $this->line(($dry ? '[dry-run] ' : '')."Rinomino l'attività {$identifier}: \"{$current['it']}\" -> \"{$names['it']}\"");
            $renamed++;
            if (! $dry) {
                foreach ($names as $locale => $name) {
                    $activity->setTranslation('name', $locale, $name);
                }
                $activity->save();
            }
        }

        return $renamed;
    }

    /**
     * Accende le tassonomie di questo shard in tutte le sue app (oc:8910).
     *
     * Sono custom, non di sistema: nascono spenti e nessuno li accenderebbe da solo. Forestas
     * ha una sola app, ma il comando non lo dà per scontato. `syncWithoutDetaching` non tocca
     * ciò che è già acceso e non spegne niente: se qualcuno ha spento una tassonomia in Nova,
     * un rilancio del comando lo riaccende — è il prezzo di un comando che allinea.
     */
    private function enableForApps(bool $dry): int
    {
        $taxonomyIds = TaxonomyTerm::query()
            ->taxonomies()
            ->whereIn('identifier', array_column(self::taxonomies(), 'identifier'))
            ->pluck('id')
            ->all();

        $apps = App::query()->get();
        $enabled = 0;

        foreach ($apps as $app) {
            $missing = array_diff($taxonomyIds, $app->taxonomies()->pluck('taxonomy_terms.id')->all());
            if ($missing === []) {
                continue;
            }
            $this->line(($dry ? '[dry-run] ' : '').'Accendo '.count($missing)." tassonomie nell'app {$app->id}");
            $enabled += count($missing);
            if (! $dry) {
                // Sulle EC Track e non sugli EC Poi: sono scale di difficoltà, avvertenze e
                // tipi di percorso, e su un POI non vogliono dire niente. Si accende solo ciò
                // che manca: un ambito scelto dalla scheda dell'app non va riscritto da un
                // allineamento (oc:8910).
                $app->enableTaxonomiesForModel('EcTrack', $missing);
            }
        }

        return $enabled;
    }

    /**
     * @param  array{name: string, name_en?: ?string, single_choice: bool, sort_order: int, icon: ?string, properties: ?array<string, mixed>}  $attrs
     */
    /**
     * L'etichetta di uno stato su una scala numerata: «0 — Non ancora catalogato».
     *
     * Il numero lo chiede Forestas, che legge gli stati come li scrive la delibera — «metti il
     * numero dentro il label», call del 25 novembre 2026 — e li scrive cosi' anche nella tabella
     * di correzioni del 30 novembre. Qui viene dal `sort_order`, che su queste due famiglie *e'*
     * il valore-indicatore, quindi non puo' divergere dall'identifier.
     *
     * Chi mostra lo stato legge il nome e basta: il numero non si antepone una seconda volta a
     * runtime, o comparirebbe doppio.
     */
    private function numbered(int $value, string $label): string
    {
        return $value.' — '.$label;
    }

    private function align(string $identifier, ?int $parentId, array $attrs, bool $dry, int &$created, int &$updated): ?int
    {
        $existing = TaxonomyTerm::query()->where('identifier', $identifier)->first();

        if ($existing === null) {
            $this->line(($dry ? '[dry-run] ' : '').'Creo '.($parentId === null ? 'tassonomia' : 'termine')." {$identifier} ({$attrs['name']})");
            $created++;
            if ($dry) {
                return null;
            }

            $now = now();
            $names = ['it' => $attrs['name']];
            if (($attrs['name_en'] ?? null) !== null) {
                $names['en'] = $attrs['name_en'];
            }
            DB::table('taxonomy_terms')->insertOrIgnore([
                'parent_id' => $parentId,
                'identifier' => $identifier,
                'name' => json_encode($names, JSON_UNESCAPED_UNICODE),
                'icon' => $attrs['icon'],
                'sort_order' => $attrs['sort_order'],
                'single_choice' => $attrs['single_choice'],
                'properties' => $attrs['properties'] === null ? null : json_encode($attrs['properties'], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return (int) TaxonomyTerm::query()->where('identifier', $identifier)->value('id');
        }

        $current = $existing->getTranslation('name', 'it', false);
        if ($current !== $attrs['name']) {
            $this->line(($dry ? '[dry-run] ' : '')."Riallineo il nome di {$identifier}: \"{$current}\" -> \"{$attrs['name']}\"");
            $updated++;
            if (! $dry) {
                $existing->setTranslation('name', 'it', $attrs['name'])->save();
            }
        }

        // L'inglese si riallinea solo dove l'elenco lo dichiara: le altre famiglie non ce l'hanno,
        // e una stringa vuota scritta qui cancellerebbe una traduzione messa a mano.
        if (($attrs['name_en'] ?? null) !== null && $existing->getTranslation('name', 'en', false) !== $attrs['name_en']) {
            $this->line(($dry ? '[dry-run] ' : '')."Riallineo il nome inglese di {$identifier}");
            $updated++;
            if (! $dry) {
                $existing->setTranslation('name', 'en', $attrs['name_en'])->save();
            }
        }

        if ($existing->icon !== $attrs['icon']) {
            $this->line(($dry ? '[dry-run] ' : '')."Riallineo l'icona di {$identifier}: ".($existing->icon ?? 'nessuna').' -> '.($attrs['icon'] ?? 'nessuna'));
            $updated++;
            if (! $dry) {
                $existing->icon = $attrs['icon'];
                $existing->save();
            }
        }

        // Le properties di sistema (per esempio depends_on) si riallineano; quelle scritte a mano
        // su una riga che non è nell'elenco non vengono toccate, perché align() non la visita.
        if ($attrs['properties'] !== null && $existing->properties !== $attrs['properties']) {
            $this->line(($dry ? '[dry-run] ' : '')."Riallineo le properties di {$identifier}");
            $updated++;
            if (! $dry) {
                $existing->properties = $attrs['properties'];
                $existing->save();
            }
        }

        if ((bool) $existing->single_choice !== $attrs['single_choice'] || (int) $existing->sort_order !== $attrs['sort_order']) {
            $this->line(($dry ? '[dry-run] ' : '')."Riallineo scelta singola e ordine di {$identifier}");
            $updated++;
            if (! $dry) {
                $existing->single_choice = $attrs['single_choice'];
                $existing->sort_order = $attrs['sort_order'];
                $existing->save();
            }
        }

        return $existing->id;
    }
}
