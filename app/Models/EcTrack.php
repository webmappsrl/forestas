<?php

declare(strict_types=1);

namespace App\Models;

use App\Console\Commands\ConfigureTaxonomyTermsCommand;
use App\Services\EnteSearchTextService;
use App\Support\ForestasTrackDetail;
use App\Support\InclusivityScore;
use App\Support\TrackRegistryCode;
use App\Support\WarningPoi;
use App\Support\WebsiteDetailUrl;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Wm\WmPackage\Database\Factories\EcTrackFactory;
use Wm\WmPackage\Models\EcPoi as WmEcPoi;
use Wm\WmPackage\Models\EcPoiEcTrack;
use Wm\WmPackage\Models\EcTrack as WmEcTrack;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\TaxonomyPoiType;
use Wm\WmPackage\Models\TaxonomyTerm;

/**
 * @property Carbon|null $forestas_survey_date
 * @property int|null $forestas_inclusivity_physical
 * @property int|null $forestas_inclusivity_aids
 * @property int|null $forestas_inclusivity_digital
 */
class EcTrack extends WmEcTrack
{
    /**
     * `HasPackageFactory` del package ricava la factory dal namespace della classe chiamante
     * (`src/Traits/HasPackageFactory.php`): da qui cercherebbe `App\Database\Factories\
     * EcTrackFactory`, che non esiste. La factory e' quella del package.
     */
    protected static function newFactory(): EcTrackFactory
    {
        return EcTrackFactory::new();
    }

    /**
     * Identifier della famiglia dello stato di validazione (oc:8932): era la colonna
     * `stato_validazione`. Si legge con `$track->term(self::VALIDATION_STATUS_TAXONOMY)`.
     */
    public const VALIDATION_STATUS_TAXONOMY = 'validation-status';

    /**
     * Il testo della voce di `related_url` che porta alla pagina della traccia sul sito (oc:9240): lo
     * stesso che aveva su Geohub. La app lo mostra così com'è, senza tradurlo.
     */
    public const WEBSITE_LINK_LABEL = 'Scheda completa';

    /**
     * L'identifier del termine dello stato di validazione, come attributo del modello.
     *
     * Serve a Nova: un `Select` con `displayUsingLabels()` legge l'attributo del modello e
     * ignora il `resolveUsing()` del campo (`Field::resolveForDisplay()`), quindi senza questo
     * accessore la scheda mostrava sempre un trattino anche con il termine assegnato. Scriverlo
     * non fa niente: il valore vive in `taxonomy_termables`, e a salvarlo e' il `fillUsing()`
     * del campo (oc:8932).
     */
    public function getValidationStatusAttribute(): ?string
    {
        return $this->exists ? $this->term(self::VALIDATION_STATUS_TAXONOMY)?->identifier : null;
    }

    /**
     * Gli stati di validazione che si possono scegliere, nell'ordine dei dati; vuoto se la
     * famiglia non esiste ancora. Li usa il campo «Stato validazione» della Resource EcTrack
     * (oc:8988: prima stavano nel filtro dello stato, sostituito da `TaxonomyTermFilter`).
     *
     * Solo gli stati che il comando dei termini dichiara: un termine rimasto in tabella da una
     * configurazione precedente — i due di terreno usciti da questa famiglia (oc:8989) —
     * comparirebbe fra le scelte, e chi lo sceglie rimette un sentiero in uno stato che non esiste
     * più. Il filtro invece li propone tutti: servono a trovare le tracce che li hanno ancora.
     *
     * @return Collection<int, TaxonomyTerm>
     */
    public static function validationStatusTerms(): Collection
    {
        $family = TaxonomyTerm::query()->taxonomies()
            ->where('identifier', self::VALIDATION_STATUS_TAXONOMY)
            ->first();

        if ($family === null) {
            return collect();
        }

        $declared = ConfigureTaxonomyTermsCommand::termIdentifiersOf(self::VALIDATION_STATUS_TAXONOMY);

        return $family->children()->get()
            ->filter(fn (TaxonomyTerm $term) => in_array($term->identifier, $declared, true))
            ->values();
    }

    /**
     * Chiavi di `properties.forestas` che si compilano a mano in Nova: l'import le conserva.
     */
    public const MANUAL_FORESTAS_KEYS = [
        'inclusivity_independent_use',
        'inclusivity_assistance',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->translatable = array_merge($this->translatable ?? [], [
            'properties->forestas->info_utili',
        ]);
    }

    protected $fillable = [
        'name',
        'geometry',
        'app_id',
        'properties',
        'user_id',
        'osmid',
        'forestas_registry_code',
        'forestas_survey_date',
        'forestas_inclusivity_physical',
        'forestas_inclusivity_aids',
        'forestas_inclusivity_digital',
    ];

    /**
     * I POI correlati con il modello di forestas invece di quello del package, che non saprebbe
     * trattare gli avvisi (`EcPoi::resolveShowImageOnMap()`, oc:9231). Il resto è la relazione del
     * package: stesso pivot, stesso ordine.
     */
    public function ecPois(): BelongsToMany
    {
        return $this->belongsToMany(EcPoi::class, 'ec_poi_ec_track', 'ec_track_id', 'ec_poi_id')
            ->using(EcPoiEcTrack::class)
            ->withPivot('order')
            ->orderByPivot('order');
    }

    /** La mappa della traccia in Nova, con gli avvisi disegnati come triangoli rossi (oc:9231). */
    public function getFeatureCollectionMap(): array
    {
        $map = parent::getFeatureCollectionMap();

        foreach ($map['features'] as &$feature) {
            if (WarningPoi::type($feature['properties'] ?? []) !== null) {
                // Sopra gli altri punti: un avviso sta spesso a pochi metri dal POI di cui parla.
                $feature['properties']['pointZIndex'] = 1;
            }
        }

        return $map;
    }

    /** Un avviso si disegna come tale anche quando ha altri type. */
    protected function mapPoiType(WmEcPoi $poi): ?TaxonomyPoiType
    {
        /** @var Collection<int, TaxonomyPoiType> $types */
        $types = $poi->taxonomyPoiTypes;

        return $types->firstWhere('identifier', WarningPoi::IDENTIFIER) ?? parent::mapPoiType($poi);
    }

    /** Rosso per gli avvisi, come sull'app: vale finché il type «Avvertenze» non ha un `color` suo. */
    protected function defaultMapPoiColor(?TaxonomyPoiType $type): string
    {
        return $type?->identifier === WarningPoi::IDENTIFIER ? WarningPoi::COLOR : parent::defaultMapPoiColor($type);
    }

    /**
     * Il dettaglio pubblico della traccia con il `forestas` costruito in uscita
     * (`ForestasTrackDetail`, oc:8959) al posto di quello salvato nel DB, che ha anche id di Drupal
     * e chiavi interne dell'import.
     *
     * Codice del registro, data del rilievo e inclusività stanno dentro `forestas` e non più piatti
     * in `properties` («i dati propri di Forestas restano sotto forestas»): per questo non c'è più
     * `geojsonFlatProperties()`, che li ri-esponeva fuori (oc:8910) e che il file su AWS non ha mai
     * usato finché `EC_TRACK_MODEL` puntava al modello del package.
     */
    public function getDetailGeojson(): ?array
    {
        $geojson = parent::getDetailGeojson();
        if (! is_array($geojson) || ! isset($geojson['properties']) || ! is_array($geojson['properties'])) {
            return $geojson;
        }

        $forestas = ForestasTrackDetail::build($this);
        // Vuoto resta un oggetto: un array PHP vuoto diventerebbe `[]` in JSON.
        $geojson['properties']['forestas'] = $forestas === [] ? new \stdClass : $forestas;
        // Il nid di Drupal esce dentro `forestas` (`ForestasTrackDetail`), come nei POI.
        unset($geojson['properties']['sardegnasentieri_id']);
        $layerName = $this->typologyLayerName();
        if ($layerName !== null) {
            $geojson['properties']['layer_name'] = $layerName;
        }
        $relatedUrl = $this->withWebsiteLink($geojson['properties']['related_url'] ?? null);
        if ($relatedUrl !== null) {
            $geojson['properties']['related_url'] = $relatedUrl;
        }

        return $geojson;
    }

    /**
     * `related_url` con in cima il link alla pagina della traccia sul sito (oc:9240), che app e webapp
     * mostrano fra i «Link utili».
     *
     * È calcolato in uscita e non salvato: dipende solo dall'id e dal dominio del sito, e vale così
     * anche per le tracce create in Nova. Anche il sito legge `related_url`, e lì la voce è un link alla
     * pagina stessa: è previsto un filtro in `wp-forestas` (`docs/howto/link-alla-scheda-sul-sito.md`).
     *
     * Gli indirizzi senza etichetta (una lista o una stringa) prendono sé stessi come etichetta, come
     * li mostra già la app; i testi vuoti si scartano. Si unisce con `+` e non con `array_merge()`, che rinumererebbe
     * un'etichetta di sole cifre.
     *
     * @param  mixed  $relatedUrl  `related_url` salvato nella traccia
     * @return mixed lo stesso valore se il sito non è configurato
     */
    private function withWebsiteLink(mixed $relatedUrl): mixed
    {
        $url = WebsiteDetailUrl::for('track', $this->getKey());
        if ($url === null) {
            return $relatedUrl;
        }

        $links = is_string($relatedUrl) ? [$relatedUrl] : $relatedUrl;
        if (! is_array($links)) {
            $links = [];
        }
        if (array_is_list($links)) {
            $links = array_filter(array_map('trim', array_filter($links, 'is_string')));
            $links = array_combine($links, $links);
        }

        return [self::WEBSITE_LINK_LABEL => $url] + $links;
    }

    /**
     * Il nome, in tutte le lingue, del layer di appartenenza della traccia (oc:8959): quello di
     * tipologia, filtrato da un termine di «Tipo percorso» («Cammini di Sardegna», «Itinerari»,
     * «Sentieri»), non quelli delle aree né «Sentieri Accessibili», che filtra per inclusività. Il
     * WordPress lo mostra accanto al tipo nella scheda di una tappa. Oggi i cammini stanno tutti in
     * «Cammini di Sardegna»; quando ogni cammino avrà il suo layer la regola va rivista.
     *
     * @return array<string, string>|null
     */
    private function typologyLayerName(): ?array
    {
        /** @var Layer $layer */
        foreach ($this->associatedLayers()->with('taxonomyTerms')->orderBy('layers.id')->get() as $layer) {
            if ($layer->terms('route-type')->isNotEmpty()) {
                return $layer->getTranslations('name');
            }
        }

        return null;
    }

    /**
     * Aggiunge punteggio e classe di inclusività: derivati, non in colonna. Se i tre valori non
     * sono tutti presenti le chiavi restano null (sentiero non misurato).
     *
     * Aggiunge anche `sardegnasentieri_id`, l'id del nodo Drupal (oc:8959), che nel dettaglio
     * della traccia sta in `forestas.sardegnasentieri_id`: è la chiave stabile con cui il WordPress
     * aggancia segnalazioni e recensioni, perché l'id dello shard su dev e UAT cambia a ogni reset
     * notturno. Nell'indice è piatto come gli altri campi, perché il `_source` non ha `forestas`.
     *
     * E il codice completo del Catasto (oc:9160): il `ref` ha solo area e numero. Dentro `searchable`
     * da solo non basta: Elasticsearch lo spezza ai trattini e «Z-SS-G-602E» non si trova. Serve anche
     * un campo suo, `registry_code`, con la forma minuscola accanto a quella maiuscola perché lì il
     * confronto distingue maiuscole e minuscole.
     *
     * E in `searchable` le varianti del `ref` senza trattino, area o lettera finale (oc:9253) e i nomi
     * degli enti gestori (oc:9228).
     */
    public function toSearchableArray()
    {
        $inclusivity = InclusivityScore::for($this);
        $code = TrackRegistryCode::activeFor((int) $this->id);
        $fullCode = $code === null ? null : TrackRegistryCode::full($code);
        $document = parent::toSearchableArray();
        $variants = implode(' ', TrackRegistryCode::searchVariants($document['ref'] ?? null));
        $managers = app(EnteSearchTextService::class)->forTrack((int) $this->id);

        return array_merge($document, [
            'registry_code' => $fullCode === null ? null : [$fullCode, mb_strtolower($fullCode)],
            'searchable' => implode(' ', array_filter([trim((string) $document['searchable']), $fullCode, $variants, $managers])),
            'sardegnasentieri_id' => $this->properties['sardegnasentieri_id'] ?? null,
            'inclusivity_score' => $inclusivity['score'] ?? null,
            'inclusivity_class' => $inclusivity['class'] ?? null,
        ]);
    }

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'forestas_survey_date' => 'date',
            'forestas_inclusivity_physical' => 'integer',
            'forestas_inclusivity_aids' => 'integer',
            'forestas_inclusivity_digital' => 'integer',
        ]);
    }

    /**
     * Gli enti del sentiero, con il ruolo che hanno su di esso.
     *
     * L'`id` della riga serve a «Detach» (oc:9158): Nova cancella il pivot caricato da questa
     * relazione, e senza `id` `MorphPivot::delete()` cancella per ente e sentiero, cioè tutti i
     * ruoli della coppia — lo stesso ente collegato come gestore e come manutentore sparirebbe
     * da entrambi. È la ragione per cui `Ente::ecTracksWithRole()` lo chiede dall'altro lato.
     */
    public function enti(): MorphToMany
    {
        return $this->morphToMany(Ente::class, 'enteable')
            ->using(Enteable::class)
            ->withPivot(['id', 'ruolo']);
    }

    /**
     * Sentieri vicini, calcolati dalla geometria da CalculateNearbyTracksJob (oc:8932).
     * La vicinanza e' simmetrica: ogni coppia ha due righe, una per verso, quindi la relazione
     * funziona da entrambe le parti. Sola lettura: il job riscrive la tabella a ogni import.
     */
    public function relatedTracks(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'ec_track_related_tracks',
            'ec_track_id',
            'related_track_id'
        );
    }
}
