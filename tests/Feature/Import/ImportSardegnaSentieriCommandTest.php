<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Import\SardegnaSentieriImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\Layer;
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
