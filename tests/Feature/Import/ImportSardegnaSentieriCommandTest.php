<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Import\SardegnaSentieriImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\Media;
use Wm\WmPackage\Models\Report;
use Wm\WmPackage\Models\TaxonomyActivity;

/**
 * Il layer agganciato a un'attività che non esiste più resterebbe vuoto in silenzio: l'import
 * orario riallinea i layer ai termini a ogni giro (oc:8910, oc:9086).
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Editor', 'guard_name' => 'web']);
    $user = User::firstOrCreate(['email' => 'forestas@webmapp.it'], ['name' => 'Sardegna Sentieri', 'password' => bcrypt('secret')]);
    $user->assignRole('Editor');
    App::withoutEvents(fn () => App::query()->create([
        'id' => SardegnaSentieriImportService::IMPORT_APP_ID, 'name' => 'Sardegna Sentieri',
        'sku' => 'it.webmapp.sardegnasentieri', 'customer_name' => 'forestas', 'user_id' => $user->id,
    ]));
    Artisan::command('wm:backup-run {--only-db} {--disable-notifications}', fn () => 0);
    Bus::fake();
});

it('non lascia layer agganciati alle attività tolte', function () {
    $this->artisan('sardegnasentieri:configure-taxonomy-terms')->assertSuccessful();

    $trail = TaxonomyActivity::query()->create(['identifier' => 'trail', 'name' => ['it' => 'Sentiero']]);
    $layer = Layer::factory()->createQuietly([
        'name' => ['it' => 'Sentieri'],
        'app_id' => SardegnaSentieriImportService::IMPORT_APP_ID,
    ]);
    $layer->taxonomyActivities()->attach($trail->id);

    fakeSardegnaSentieriSource([], []);

    // Import orario: niente `--reset`.
    $this->artisan('sardegnasentieri:import')->assertSuccessful();

    expect(DB::table('taxonomy_activityables')
        ->where('taxonomy_activity_id', $trail->id)->count())->toBe(0);
    expect($layer->fresh()->taxonomyTerms->pluck('identifier')->all())->toContain('route-type-trail');
});

// Senza la factory: la sua definizione crea sempre un'App nuova, che qui avrebbe l'id dell'App dell'import.
function createReportForResetTest(array $attributes): Report
{
    return Report::query()->create($attributes + [
        'form_id' => 'segnalazione',
        'form_schema' => ['id' => 'segnalazione', 'fields' => []],
        'data' => ['email' => 'qualcuno@example.org'],
    ]);
}

it('con il reset notturno svuota le segnalazioni insieme ai loro allegati', function () {
    $disk = config('wm-media-library.disk_name');
    Storage::fake($disk);

    $track = EcTrack::factory()->createQuietly();
    $report = createReportForResetTest([
        'app_id' => SardegnaSentieriImportService::IMPORT_APP_ID,
        'reportable_type' => $track->getMorphClass(),
        'reportable_id' => $track->id,
    ]);
    $media = $report->addMedia(UploadedFile::fake()->image('frana.jpg'))->toMediaCollection('default', $disk);
    $path = $media->getPathRelativeToRoot();

    // Senza contenuto: il reset svuota l'intera tabella, non solo le segnalazioni dei sentieri.
    $orphan = createReportForResetTest(['app_id' => SardegnaSentieriImportService::IMPORT_APP_ID]);
    $orphanMedia = $orphan->addMedia(UploadedFile::fake()->image('sentiero.jpg'))->toMediaCollection('default', $disk);
    $orphanPath = $orphanMedia->getPathRelativeToRoot();
    Storage::disk($disk)->assertExists($orphanPath);
    Storage::disk($disk)->assertExists($path);

    fakeSardegnaSentieriSource([], []);
    $this->artisan('sardegnasentieri:import', ['--reset' => true])->assertSuccessful();

    expect(DB::table('reports')->count())->toBe(0);
    expect(Media::query()->where('model_type', (new Report)->getMorphClass())->count())->toBe(0);
    Storage::disk($disk)->assertMissing($path);
    Storage::disk($disk)->assertMissing($orphanPath);

    // L'id riparte da capo: una segnalazione nuova non eredita gli allegati di quella vecchia.
    $newTrack = EcTrack::factory()->createQuietly();
    $newReport = createReportForResetTest([
        'app_id' => SardegnaSentieriImportService::IMPORT_APP_ID,
        'reportable_type' => $newTrack->getMorphClass(),
        'reportable_id' => $newTrack->id,
    ]);
    expect($newReport->id)->toBe(1)
        ->and($newReport->getMedia('default'))->toHaveCount(0);
});
