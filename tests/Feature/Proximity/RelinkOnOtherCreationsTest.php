<?php

declare(strict_types=1);

use App\Jobs\RelinkProximityJob;
use App\Models\EcPoi;
use App\Models\User;
use App\Nova\Actions\UploadPoiFileWithLinks;
use App\Nova\EcPoi as EcPoiResource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Wm\WmPackage\Imports\AbstractExcelSpreadsheetImporter;
use Wm\WmPackage\Models\TaxonomyPoiType;
use Wm\WmPackage\Models\UgcPoi;
use Wm\WmPackage\Nova\Actions\ConvertUgcPoiToEcPoi;
use Wm\WmPackage\Nova\Actions\UploadPoiFile;
use Wm\WmPackage\TrailRegistry\Enums\TrailCodeStatus;
use Wm\WmPackage\TrailRegistry\Models\TrailApplication;
use Wm\WmPackage\TrailRegistry\Models\TrailRegistryCode;
use Wm\WmPackage\TrailRegistry\TrailRegistryService;

/*
 * Le creazioni che non passano dal form di Nova ricalcolano i collegamenti anche loro (oc:9231):
 * il Catasto e l'upload Excel scrivono senza eventi del modello.
 */

/** @return list<array{string, int}> */
function otherCreationRelinks(): array
{
    return Bus::dispatched(RelinkProximityJob::class)->map(fn ($job) => [$job->kind, $job->id])->unique()->values()->all();
}

it('la traccia creata approvando un\'istanza del Catasto', function () {
    Bus::fake();
    config(['wm-package.shard_name' => 'forestas']);
    proximityApp();
    trailRegistrySector('ZSSG6', 'POLYGON((0 0, 0 10, 10 10, 10 0, 0 0))');
    $application = TrailApplication::factory()->create(['name' => 'Domanda del monte']);
    DB::statement(
        'UPDATE trail_applications SET geometry = ST_GeomFromText(?, 4326) WHERE id = ?',
        ['MULTILINESTRING Z ((1 1 0, 2 2 0))', $application->id]
    );
    app(TrailRegistryService::class)->reserve($application->refresh());

    $track = app(TrailRegistryService::class)->approve($application->refresh());

    expect(otherCreationRelinks())->toBe([['track', $track->id]]);
});

it('non la traccia di cui l\'import registra il codice: quella la collega l\'import', function () {
    $track = proximityTrack('1 1 0, 2 2 0');
    Bus::fake();

    // Come `TrailRegistryService::registerExistingCode()`: con gli eventi e senza istanza.
    TrailRegistryCode::create([
        'region' => 'Z', 'province' => 'SS', 'area' => 'G', 'sector' => '6', 'number' => 10, 'variant' => '0',
        'status' => TrailCodeStatus::Assigned, 'ec_track_id' => $track->id,
    ]);

    expect(otherCreationRelinks())->toBe([]);
});

it('il POI convertito da un UGC', function () {
    $this->actingAs(User::factory()->create());
    $ugc = UgcPoi::withoutEvents(fn () => UgcPoi::factory()->create(['app_id' => proximityApp()->id, 'properties' => []]));
    Bus::fake();

    (new ConvertUgcPoiToEcPoi)->handle(new ActionFields(collect(), collect()), collect([$ugc->fresh()]));

    expect(otherCreationRelinks())->toBe([['poi', (int) $ugc->fresh()->properties['ec_poi_id']]]);
});

it('i POI creati e quelli spostati con l\'upload Excel', function () {
    $this->actingAs(User::factory()->create());
    TaxonomyPoiType::withoutEvents(fn () => TaxonomyPoiType::create(['identifier' => 'spring', 'name' => ['it' => 'Sorgente']]));
    $moved = proximityPoi('9.05 40.499');
    $untouched = proximityPoi('9.06 40.499');
    DB::table('ec_pois')->update(['updated_at' => '2020-01-01 00:00:00']);
    Bus::fake();

    $headers = array_values(AbstractExcelSpreadsheetImporter::ecPoiImportValidHeaderNames());
    $row = fn (array $values) => array_map(fn ($header) => $values[$header] ?? null, $headers);
    $sheet = new Spreadsheet;
    $sheet->getActiveSheet()->fromArray([
        $headers,
        $row(['id' => $moved->id, 'name_it' => 'Spostato', 'poi_type' => 'spring', 'lat' => 40.6, 'lng' => 9.05]),
        $row(['name_it' => 'Nuovo', 'poi_type' => 'spring', 'lat' => 40.5, 'lng' => 9.05]),
    ]);
    $path = tempnam(sys_get_temp_dir(), 'poi').'.xlsx';
    IOFactory::createWriter($sheet, 'Xlsx')->save($path);

    (new UploadPoiFileWithLinks)->handle(
        new ActionFields(collect(['file' => new UploadedFile($path, 'poi.xlsx', null, null, true)]), collect()),
        collect()
    );

    $created = (int) DB::table('ec_pois')->max('id');
    expect($created)->toBeGreaterThan($untouched->id)
        ->and(otherCreationRelinks())->toEqualCanonicalizing([['poi', $moved->id], ['poi', $created]]);
});

it('in Nova l\'upload Excel è quello che ricalcola, una volta sola e con lo stesso nome', function () {
    $uploads = array_values(array_filter(
        (new EcPoiResource(new EcPoi))->actions(app(NovaRequest::class)),
        fn ($action) => $action instanceof UploadPoiFile
    ));

    expect($uploads)->toHaveCount(1)
        ->and($uploads[0])->toBeInstanceOf(UploadPoiFileWithLinks::class)
        ->and($uploads[0]->isStandalone())->toBeTrue()
        ->and($uploads[0]->name())->toBe((new UploadPoiFile)->name());
});
