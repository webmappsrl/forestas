<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Models\Ente;
use App\Models\User;
use App\Nova\EcTrack as EcTrackResource;
use App\Services\ForestasRolesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Http\Requests\ResourceIndexRequest;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcPoi as WmEcPoi;
use Wm\WmPackage\Models\EcTrack as WmEcTrack;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Services\RolesAndPermissionsService;

/**
 * Le colonne delle index di EcTrack, EcPoi, Layer ed Ente, con le richieste che fa Nova dal browser
 * (oc:9223): solo quelle scelte e nell'ordine scelto, mentre detail view, form e filtri non cambiano.
 */
uses(RefreshDatabase::class);

/** Le colonne attese; un campo traducibile è indicato con l'attribute che contiene. */
const INDEX_COLUMNS = [
    'ec-tracks' => ['id', 'name', 'properties->ref', 'validation_status', 'forestas_survey_date', 'properties->forestas->updated_at'],
    'ec-pois' => ['id', 'name', 'properties->forestas->codice', 'properties->forestas->updated_at'],
    'layers' => ['id', 'In Home', 'name', 'rank', 'default', 'layer-features', 'layer-features'],
    'entes' => ['id', 'name', 'tipo_ente'],
];

/** I campi tolti dalle index, che devono restare nella detail view. */
const HIDDEN_FROM_INDEX = [
    'ec-tracks' => [
        'forestas_registry_code', 'app', 'user', 'properties->sardegnasentieri_id', 'properties->forestas->source_id',
        'properties->forestas->url', 'properties->forestas->created_at', 'properties->dem_data->round_trip',
        'properties->dem_data->duration_forward_bike', 'properties->dem_data->duration_backward_bike',
        'properties->dem_data->duration_forward_hiking', 'properties->dem_data->duration_backward_hiking',
    ],
    'ec-pois' => [
        'app', 'user', 'properties->out_source_feature_id', 'properties->show_image_on_map', 'global',
        'properties->contact_email', 'properties->contact_phone', 'properties->opening_hours',
        'properties->addr_locality', 'properties->addr_housenumber', 'properties->addr_complete',
        'properties->forestas->url', 'properties->forestas->created_at',
    ],
    'layers' => ['appOwner', 'layerOwner', 'logo'],
    'entes' => ['sardegnasentieri_id', 'pagina_web'],
];

beforeEach(function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms');
    RolesAndPermissionsService::seedDatabase();
    ForestasRolesService::seed();
    $app = App::factory()->createQuietly();

    $admin = User::factory()->create();
    $admin->assignRole('Administrator');
    $this->actingAs($admin);

    $this->track = WmEcTrack::factory()->createQuietly([
        'app_id' => $app->id,
        'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((9.7 40.5 0, 9.8 40.5 0))', 4326)"),
    ]);
    $this->poi = WmEcPoi::factory()->createQuietly(['app_id' => $app->id]);
    $this->ente = Ente::create(['sardegnasentieri_id' => 'index-columns', 'name' => ['it' => 'Ente'], 'properties' => []]);
    $this->ids = [
        'ec-tracks' => $this->track->id,
        'ec-pois' => $this->poi->id,
        'layers' => Layer::factory()->createQuietly(['app_id' => $app->id])->id,
        'entes' => $this->ente->id,
    ];
});

/**
 * @param  array<int, array<string, mixed>>  $fields
 * @return list<string>
 */
function indexColumnKeys(array $fields): array
{
    return array_map(fn (array $field) => match (true) {
        isset($field['fields'][0]['attribute']) => preg_replace('/^translations_(.+)_[a-z]{2}$/', '$1', $field['fields'][0]['attribute']),
        $field['attribute'] === 'ComputedField' => $field['name'],
        $field['component'] === 'layer-features' => 'layer-features',
        default => $field['attribute'],
    }, $fields);
}

it('shows only the chosen columns, in the chosen order', function (string $resource) {
    $fields = $this->getJson("/nova-api/{$resource}")->assertOk()->json('resources.0.fields');

    expect(indexColumnKeys($fields))->toBe(INDEX_COLUMNS[$resource]);
})->with(array_keys(INDEX_COLUMNS));

it('shows the code of the registry and not the one from Drupal', function () {
    DB::table('ec_tracks')->where('id', $this->track->id)->update([
        'forestas_registry_code' => 'G-511',
        'properties' => json_encode(['ref' => 'T-511']),
    ]);

    $fields = collect($this->getJson('/nova-api/ec-tracks')->assertOk()->json('resources.0.fields'));

    expect($fields->where('name', 'Codice')->pluck('value')->all())->toBe(['T-511']);
});

it('keeps the hidden fields in the detail view', function (string $resource) {
    // La detail view del sentiero chiede le quote al servizio DEM.
    Http::fake(['*' => Http::response([
        'type' => 'Feature',
        'geometry' => ['type' => 'LineString', 'coordinates' => [[9.7, 40.5, 100], [9.8, 40.5, 120]]],
        'properties' => [],
    ])]);

    $body = $this->getJson("/nova-api/{$resource}/{$this->ids[$resource]}")->assertOk()->json('resource.fields');

    expect(array_column($body, 'attribute'))->toContain(...HIDDEN_FROM_INDEX[$resource]);
})->with(array_keys(HIDDEN_FROM_INDEX));

it('keeps the app field in the creation form', function (string $resource, string $attribute) {
    $fields = $this->getJson("/nova-api/{$resource}/creation-fields")->assertOk()->json('fields');

    expect(array_column($fields, 'attribute'))->toContain($attribute);
})->with([['ec-tracks', 'app'], ['ec-pois', 'app'], ['layers', 'appOwner']]);

it('keeps the app filter of the POIs, which comes from a hidden field', function () {
    $filters = $this->getJson('/nova-api/ec-pois/filters')->assertOk()->json();

    expect(json_encode($filters))->toContain('"app"');
});

it('shows the same columns in the relations, plus the role of the ente', function () {
    DB::table('enteables')->insert([
        'ente_id' => $this->ente->id,
        'enteable_id' => $this->track->id,
        'enteable_type' => EcTrack::class,
        'ruolo' => 'gestore',
    ]);

    $tracks = $this->getJson("/nova-api/ec-tracks?viaResource=entes&viaResourceId={$this->ente->id}&viaRelationship=ecTracksGestore&relationshipType=morphToMany")
        ->assertOk()->json('resources.0.fields');
    $entes = $this->getJson("/nova-api/entes?viaResource=ec-tracks&viaResourceId={$this->track->id}&viaRelationship=enti&relationshipType=morphToMany")
        ->assertOk()->json('resources.0.fields');

    expect(indexColumnKeys($tracks))->toBe(INDEX_COLUMNS['ec-tracks'])
        ->and(indexColumnKeys($entes))->toBe([...INDEX_COLUMNS['entes'], 'ruolo']);
});

it('builds the fields of a row as many times as Nova does on its own', function () {
    // Una volta per le colonne e una per l'anteprima. Ogni volta in più costa decine di query per
    // riga: con `fieldsForIndex()` erano tre.
    $resource = new class(EcTrack::find($this->track->id)) extends EcTrackResource
    {
        public int $builds = 0;

        public function fields(NovaRequest $request): array
        {
            $this->builds++;

            return parent::fields($request);
        }
    };

    $request = ResourceIndexRequest::create('/nova-api/ec-tracks', 'GET');
    $request->setUserResolver(fn () => auth()->user());

    $resource->indexFields($request);
    $resource->previewFieldsCount($request);

    expect($resource->builds)->toBe(2);
});
