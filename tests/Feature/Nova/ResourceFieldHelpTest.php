<?php

declare(strict_types=1);

use App\Models\EcPoi;
use App\Models\EcTrack;
use App\Models\Ente;
use App\Nova\EcPoi as EcPoiResource;
use App\Nova\EcTrack as EcTrackResource;
use App\Nova\Ente as EnteResource;
use App\Services\Import\SardegnaSentieriImportService;
use App\Support\ForestasPrintSheet;
use App\Support\ResourceFieldHelp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kongulov\NovaTabTranslatable\NovaTabTranslatable;
use Laravel\Nova\Fields\BelongsToMany;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\Heading;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\MorphToMany;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Panel;
use Laravel\Nova\Resource;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\TaxonomyTerm;
use Wm\WmPackage\Nova\Fields\Images as WmImages;
use Wm\WmPackage\TrailRegistry\Services\PrimaryActivityTaxonomyInstaller;

uses(RefreshDatabase::class);

/**
 * I testi guida sotto i campi dei form di EcTrack, EcPoi ed Ente (oc:9162).
 *
 * I campi del form come li vede chi compila: panel e tab aperti, e al posto di ogni campo
 * traducibile le sue copie, una per lingua, che sono quelle disegnate. Restano fuori i campi su
 * cui Nova non mostra l'help.
 *
 * @return list<Field>
 */
function helpFormFields(Resource $resource): array
{
    $flatten = function (iterable $fields) use (&$flatten): array {
        $flat = [];
        foreach ($fields as $field) {
            if ($field instanceof Panel) {
                $flat = [...$flat, ...$flatten($field->data)];
            } elseif ($field instanceof NovaTabTranslatable) {
                $flat = [...$flat, ...($field->showOnUpdate ? $flatten($field->data) : [])];
            } else {
                $flat[] = $field;
            }
        }

        return $flat;
    };

    $withoutHelp = [ID::class, Heading::class, BelongsToMany::class, MorphToMany::class];

    return array_values(array_filter(
        $flatten($resource->fields(NovaRequest::create('/nova-api/x', 'GET'))),
        fn ($field) => $field->showOnUpdate && ! in_array($field::class, $withoutHelp, true)
    ));
}

/**
 * @param  'track'|'poi'|'ente'  $kind
 * @return array<string, string>
 */
function helpTexts(string $kind): array
{
    return match ($kind) {
        'track' => ResourceFieldHelp::trackTexts(),
        'poi' => ResourceFieldHelp::poiTexts(),
        'ente' => ResourceFieldHelp::enteTexts(),
    };
}

/** L'attributo scritto nell'elenco: senza prefisso e lingua delle copie traducibili. */
function helpAttribute(Field $field): string
{
    return preg_replace('/^translations_(.+)_[a-z]{2}$/', '$1', $field->attribute);
}

beforeEach(function () {
    // L'app serve prima del comando, che le accende le classificazioni (oc:8910).
    App::factory()->createQuietly(['id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
    // `createQuietly` salta l'observer che accende le famiglie di sistema sull'app.
    app(PrimaryActivityTaxonomyInstaller::class)->install();
    // Il pannello «Proprietà» c'è solo se `properties` non è vuoto.
    $this->track = EcTrack::factory()->createQuietly([
        'osmid' => null,
        'app_id' => SardegnaSentieriImportService::IMPORT_APP_ID,
        'properties' => ['ref' => 'Z-101'],
    ]);
    $this->resources = [
        'track' => new EcTrackResource($this->track),
        'poi' => new EcPoiResource(new EcPoi),
        'ente' => new EnteResource(new Ente),
    ];
});

it('tiene ogni help entro 160 caratteri e lo traduce', function (string $kind) {
    app()->setLocale('en');
    $english = helpTexts($kind);
    app()->setLocale('it');
    $italian = helpTexts($kind);

    expect($italian)->not->toBeEmpty()
        ->and(array_keys($italian))->toBe(array_keys($english));
    foreach ($italian as $attribute => $text) {
        expect(mb_strlen($text))->toBeLessThanOrEqual(160, $attribute)
            ->and(mb_strlen($english[$attribute]))->toBeLessThanOrEqual(160, $attribute)
            ->and($text === $english[$attribute])->toBeFalse("{$attribute}: manca la traduzione italiana")
            ->and($text.$english[$attribute])->not->toMatch('/:(min|max)\b/', $attribute);
    }
})->with(['track', 'poi', 'ente']);

it('prende limiti e intervalli dalla loro fonte', function () {
    app()->setLocale('it');
    config(['forestas.inclusivity_ranges.physical' => ['min' => 7, 'max' => 77]]);
    $track = ResourceFieldHelp::trackTexts();

    expect($track['forestas_inclusivity_physical'])->toContain('Da 7 a 77')
        ->and($track['properties->forestas->inclusivity_independent_use'])
        ->toContain('Massimo '.EcTrackResource::INCLUSIVITY_TEXT_MAX_LENGTH.' caratteri')
        ->and(ResourceFieldHelp::poiTexts()['default'])->toContain('al massimo '.ForestasPrintSheet::POI_PHOTOS.' foto')
        ->and(ResourceFieldHelp::enteTexts()['slug'])->toContain('Massimo '.EnteResource::SLUG_MAX_LENGTH.' caratteri');
});

it('mette un help su ogni campo del form', function (string $kind) {
    $missing = array_filter(helpFormFields($this->resources[$kind]), fn ($field) => blank($field->helpText));

    expect(array_values(array_map(fn ($field) => $field->attribute, $missing)))->toBe([]);
})->with(['track', 'poi', 'ente']);

it('non ha help rimasti senza campo', function (string $kind) {
    $attributes = array_map(helpAttribute(...), helpFormFields($this->resources[$kind]));

    expect(array_values(array_diff(array_keys(helpTexts($kind)), $attributes)))->toBe([]);
})->with(['track', 'poi', 'ente']);

it('mostra sotto ogni campo il testo del suo attributo', function (string $kind, array $fromPackage) {
    $texts = helpTexts($kind);
    $outsideList = [];
    foreach (helpFormFields($this->resources[$kind]) as $field) {
        $text = $texts[helpAttribute($field)] ?? null;
        if ($text === null) {
            $outsideList[] = $field->attribute;

            continue;
        }
        expect($field->helpText)->toStartWith($text);
    }

    // Una voce tolta dall'elenco lascerebbe in vista l'help del package, se il campo ne ha uno.
    expect($outsideList)->toEqualCanonicalizing($fromPackage);
})->with([
    ['track', []],
    ['poi', ['properties->show_image_on_map', 'global']],
    ['ente', []],
]);

it('avvisa chi compila di quello che dal form non si capisce', function () {
    app()->setLocale('it');
    $texts = ResourceFieldHelp::trackTexts();

    expect($texts['walkability_note'])->toContain('È pubblica')->toContain('solo se cambi anche lo stato')
        ->and($texts['validation_note'])->toContain('solo se cambi anche lo stato')
        ->and($texts['validation_status'])->toContain('«Percorribilità»')
        ->and($texts['walkability_status'])->toContain('«Validazione»')
        ->and($texts['properties->manual_data->distance'])->toContain('In km')->toContain('sostituisce il valore calcolato')
        ->and($texts['properties->dem_data->round_trip'])->toContain('lo sovrascrive')
        ->and($texts['properties->taxonomy_where'])->toContain('la sovrascrive')
        ->and($texts['forestas_inclusivity_physical'])->toContain('tutti e tre i punteggi');

    // Avviso in un punto, avviso sull'intero sentiero e rischi fissi sono tre cose diverse (oc:9231).
    expect(ResourceFieldHelp::poiTexts()['legacy_taxonomy_poi_types'])->toContain('«Avvertenze»')
        ->toContain('in questo punto')->toContain('avvisi generali e rischi fissi vanno nella traccia');
});

it('lascia senza help una famiglia creata da Nova', function () {
    TaxonomyTerm::create(['identifier' => 'tassonomia-nuova', 'name' => ['it' => 'Nuova']]);
    // Senza app il form mostra tutte le famiglie, anche quelle non ancora accese.
    $field = collect(helpFormFields(new EcTrackResource(new EcTrack)))->firstWhere('attribute', 'taxonomy_tassonomia_nuova');

    expect($field)->not->toBeNull()
        ->and($field->helpText)->toBeNull();
});

it('tiene una volta sola l\'avviso sul ritaglio delle foto', function (string $kind) {
    app()->setLocale('it');
    $field = collect(helpFormFields($this->resources[$kind]))->firstWhere('attribute', 'default');

    expect($field->helpText)->toStartWith(helpTexts($kind)['default'])
        ->and(substr_count($field->helpText, __(WmImages::CROP_WARNING)))->toBe(1);
})->with(['track', 'poi', 'ente']);

it('tiene gli help dei POI che scrive il package', function () {
    app()->setLocale('en');
    $fields = collect(helpFormFields($this->resources['poi']))->keyBy('attribute');

    expect($fields['global']->helpText)->toBe('Indicates if the POI is global and visible always on the map')
        ->and($fields['properties->show_image_on_map']->helpText)->toStartWith('Show the feature image on the track map');
});

it('fa mostrare gli help dei campi traducibili anche dentro un tab', function (string $kind) {
    // Dentro un tab Nova mostra gli help solo se il contenitore ne ha uno non nullo
    // (`TabsPanel.vue`: `:show-help-text="field.helpText != null"`).
    $containers = function (iterable $fields) use (&$containers): array {
        $found = [];
        foreach ($fields as $field) {
            if ($field instanceof Panel) {
                $found = [...$found, ...$containers($field->data)];
            } elseif ($field instanceof NovaTabTranslatable) {
                $found[] = $field;
            }
        }

        return $found;
    };
    $translatable = $containers($this->resources[$kind]->fields(NovaRequest::create('/nova-api/x', 'GET')));

    expect($translatable)->not->toBeEmpty();
    foreach ($translatable as $field) {
        expect($field->helpText)->not->toBeNull();
    }
})->with(['track', 'poi', 'ente']);
