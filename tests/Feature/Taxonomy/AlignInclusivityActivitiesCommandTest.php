<?php

declare(strict_types=1);

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyTerm;
use Wm\WmPackage\Services\Models\MediaService;
use Wm\WmPackage\Services\StorageService;

/*
 * `forestas:align-inclusivity-activities` (oc:9216): nomi, attività nuova, tracce e card della HOME.
 */

uses(RefreshDatabase::class);

const ALIGN_COMMAND = 'forestas:align-inclusivity-activities';

beforeEach(function () {
    fakeInclusivityPublishing();
    Queue::fake();
    resetIconSetMemory();
    putIconSet();
    createInclusivityTaxonomies();

    // Lo stato di prima di oc:9216: un'attività sola, con il nome vecchio anche nell'attività primaria.
    $oldName = ['it' => 'Sentieri per tutti', 'en' => 'Accessible trails'];
    $this->accessible = TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::create(['identifier' => 'accessible-trails', 'name' => $oldName, 'icon' => 'txn-disability-motor']));
    // Le migration del Catasto possono averla già creata.
    $family = TaxonomyTerm::firstOrCreate(['identifier' => 'primary-activity'], ['name' => ['it' => 'Attività primaria']]);
    $this->primary = TaxonomyTerm::updateOrCreate(['identifier' => 'primary-activity-accessible-trails'], ['parent_id' => $family->id, 'name' => $oldName]);

    $this->home = ['HOME' => [['box_type' => 'horizontal_scroll', 'item_type' => 'activities', 'items' => [
        ['title' => $oldName, 'res' => 'accessible-trails', 'image_url' => 'https://example.org/card.png'],
    ]]]];
    $this->mainApp = App::factory()->createQuietly();
    DB::table('apps')->where('id', $this->mainApp->id)->update(['config_home' => json_encode($this->home)]);
});

/** Lo stato delle tabelle che il command può toccare. */
function alignSnapshot(): string
{
    return json_encode([
        DB::table('taxonomy_activities')->orderBy('id')->get(),
        DB::table('taxonomy_activityables')->orderBy('id')->get(),
        DB::table('taxonomy_terms')->orderBy('id')->get(),
        DB::table('apps')->orderBy('id')->get(['id', 'config_home']),
        DB::table('ec_tracks')->orderBy('id')->get(['id', 'updated_at']),
    ]);
}

function alignTrack(array $scores = [null, null, null], ?string $term = null, bool $accessible = false)
{
    $track = inclusivityTrack($scores, $term, ['app_id' => test()->mainApp->id]);
    if ($accessible) {
        $track->taxonomyActivities()->attach(test()->accessible->id, ['duration_forward' => 90, 'duration_backward' => 80]);
    }

    return $track;
}

/**
 * Riparte da un bus vuoto. Con il bus finto i job non girano mai e i lock di quelli unici restano
 * presi: senza liberarli un secondo lancio sembrerebbe non pubblicare niente.
 */
function alignForgetDispatched(): void
{
    // Lo store `redis` dei test è un array (`tests/TestCase.php`): ricrearlo lo svuota.
    Cache::forgetDriver('redis');
    fakeInclusivityPublishing();
}

/**
 * Raccoglie le righe che il command scrive nel log, senza sostituire il logger.
 *
 * @return ArrayObject<int, MessageLogged>
 */
function alignLogEntries(): ArrayObject
{
    $entries = new ArrayObject;
    Log::listen(function (MessageLogged $entry) use ($entries) {
        if (str_starts_with($entry->message, ALIGN_COMMAND)) {
            $entries->append($entry);
        }
    });

    return $entries;
}

/** L'`icons.json` che legge il frontend: solo le icone in uso. */
function alignAppIconsPath(int $appId): string
{
    return app(StorageService::class)->getShardBasePath($appId).'icons.json';
}

/** @return list<int> gli id delle tracce mandate su AWS */
function alignPublishedIds(): array
{
    return Bus::dispatched(UniqueUpdateEcTrackAwsJob::class)
        ->map(fn ($job) => (fn () => $this->ecTrack->id)->call($job))->sort()->values()->all();
}

it("rinomina accessible-trails, anche nel termine dell'attività primaria", function () {
    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    $name = ['it' => 'Sentieri accessibili', 'en' => 'Accessible trails'];
    expect($this->accessible->fresh()->getTranslations('name'))->toEqual($name)
        ->and($this->primary->fresh()->getTranslations('name'))->toEqual($name);
});

it('crea trails-for-everyone con la sua icona e senza termine di attività primaria', function () {
    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    $activity = TaxonomyActivity::where('identifier', 'trails-for-everyone')->sole();
    expect($activity->getTranslations('name'))->toBe(['it' => 'Sentieri per tutti', 'en' => 'Trails for everyone'])
        ->and($activity->getAttribute('icon'))->toBe('txn-trails-for-everyone')
        ->and(TaxonomyTerm::where('identifier', 'primary-activity-trails-for-everyone')->exists())->toBeFalse();
});

it("non tocca l'icona scelta in Nova", function () {
    $this->artisan(ALIGN_COMMAND)->assertSuccessful();
    DB::table('taxonomy_activities')->where('identifier', 'trails-for-everyone')->update(['icon' => 'txn-groups']);

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    expect(TaxonomyActivity::where('identifier', 'trails-for-everyone')->value('icon'))->toBe('txn-groups');
});

it("aggiunge le icone al set e porta quella usata nell'icons.json di ogni app", function () {
    $other = App::factory()->createQuietly();

    $this->artisan(ALIGN_COMMAND)
        ->expectsOutputToContain('Icone da aggiungere al set: txn-trails-for-everyone, txn-trails-for-everyone-alt, txn-disability-motor')
        ->assertSuccessful();

    expect(array_column(json_decode(Storage::disk('wmfe')->get(iconSetPath()), true)['selection'], 'name'))
        ->toBe(['txn-hiking', 'txn-trails-for-everyone', 'txn-trails-for-everyone-alt', 'txn-disability-motor']);
    foreach ([$this->mainApp->id, $other->id] as $id) {
        expect(array_keys(json_decode(Storage::disk('wmfe')->get(alignAppIconsPath($id)), true)))->toEqualCanonicalizing(['txn-trails-for-everyone', 'txn-disability-motor']);
    }
});

it("dà l'icona a un'attività che c'era già senza, e ne ripubblica le tracce", function () {
    $track = alignTrack(term: 'inclusivity-difficulty-AE', accessible: true);
    $this->artisan(ALIGN_COMMAND)->assertSuccessful();
    DB::table('taxonomy_activities')->where('id', $this->accessible->id)->update(['icon' => null]);
    alignForgetDispatched();

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    expect($this->accessible->fresh()->getAttribute('icon'))->toBe('txn-disability-motor')
        ->and(alignPublishedIds())->toBe([$track->id]);
});

it("se il set manca fa il resto, lascia l'attività senza icona ed esce con errore", function () {
    Storage::disk('wmfe')->delete(iconSetPath());
    Storage::disk('wmfe')->put(alignAppIconsPath($this->mainApp->id), 'di prima');
    $receives = alignTrack([33, 20, 16]);

    $this->artisan(ALIGN_COMMAND)->expectsOutputToContain('Set di icone')->assertFailed();

    expect(TaxonomyActivity::where('identifier', 'trails-for-everyone')->sole()->getAttribute('icon'))->toBeNull()
        ->and(trackActivityIdentifiers($receives))->toBe(['trails-for-everyone'])
        ->and(Storage::disk('wmfe')->get(alignAppIconsPath($this->mainApp->id)))->toBe('di prima');
});

it('allinea le tracce ai dati di inclusività', function () {
    $receives = alignTrack([33, 20, 16]);
    $loses = alignTrack(accessible: true);
    $keeps = alignTrack(term: 'inclusivity-difficulty-AE', accessible: true);

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    expect(trackActivityIdentifiers($receives))->toBe(['trails-for-everyone'])
        ->and(trackActivityIdentifiers($loses))->toBe([])
        ->and(trackActivityIdentifiers($keeps))->toBe(['accessible-trails']);
});

it('col rinomino ripubblica anche le tracce che non cambiano attività', function () {
    $keeps = alignTrack(term: 'inclusivity-difficulty-AE', accessible: true);
    $primaryOnly = alignTrack();
    $primaryOnly->taxonomyTerms()->attach($this->primary->id);
    alignTrack();

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    expect(alignPublishedIds())->toBe([$keeps->id, $primaryOnly->id]);
});

it('rilanciato non cambia e non ripubblica nessuna traccia', function () {
    alignTrack([33, 20, 16], 'inclusivity-disabilities-physical');
    $this->artisan(ALIGN_COMMAND)->assertSuccessful();
    // Una data vecchia: due lanci nello stesso secondo nasconderebbero una ripubblicazione.
    DB::table('ec_tracks')->update(['updated_at' => '2026-01-01 00:00:00']);
    $before = alignSnapshot();
    alignForgetDispatched();

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    expect(alignSnapshot())->toBe($before)
        ->and(alignPublishedIds())->toBe([]);
});

it('riscrive il config.json di ogni app una volta, anche senza cambiamenti', function () {
    alignTrack([33, 20, 16]);
    App::factory()->createQuietly();
    $this->artisan(ALIGN_COMMAND)->assertSuccessful();
    Bus::assertDispatchedTimes(UpdateAppConfigJob::class, App::count());
    alignForgetDispatched();

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    Bus::assertDispatchedTimes(UpdateAppConfigJob::class, App::count());
});

it('aggiorna le card della HOME di ogni app', function () {
    $other = App::factory()->createQuietly();
    DB::table('apps')->where('id', $other->id)->update(['config_home' => json_encode($this->home)]);

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    foreach ([$this->mainApp->id, $other->id] as $id) {
        $home = json_decode(DB::table('apps')->where('id', $id)->value('config_home'), true);
        expect(array_column($home['HOME'][0]['items'], 'res'))->toBe(['accessible-trails', 'trails-for-everyone'])
            ->and($home['HOME'][0]['items'][0]['title']['it'])->toBe('Sentieri accessibili');
    }
});

it('sposta il logo sulla card nuova se «Sentieri accessibili» ha una foto con la miniatura', function (bool $withThumbnail) {
    $logo = 'https://example.org/media/7/sentieri-per-tutti-card.png';
    $this->home['HOME'][0]['items'][0]['image_url'] = $logo;
    DB::table('apps')->where('id', $this->mainApp->id)->update(['config_home' => json_encode($this->home)]);
    DB::table('media')->insert([
        'model_type' => $this->accessible->getMorphClass(), 'model_id' => $this->accessible->id, 'uuid' => (string) Str::uuid(),
        'app_id' => $this->mainApp->id, 'collection_name' => 'default', 'name' => 'foto', 'file_name' => 'foto.jpg', 'mime_type' => 'image/jpeg', 'disk' => 'wmfe',
        'conversions_disk' => 'wmfe', 'size' => 1, 'geometry' => DB::raw("ST_GeomFromText('POINT Z (9 40 0)', 4326)"), 'manipulations' => '[]', 'custom_properties' => '[]', 'responsive_images' => '[]',
        'generated_conversions' => json_encode($withThumbnail ? [MediaService::make()->thumbnailConversionName() => true] : []),
    ]);

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    $home = json_decode(DB::table('apps')->where('id', $this->mainApp->id)->value('config_home'), true);
    expect(array_column($home['HOME'][0]['items'], 'image_url'))->toBe([$withThumbnail ? '' : $logo, $logo]);
})->with(['con la miniatura' => [true], 'senza la miniatura' => [false]]);

it("aggiorna la data dell'app solo se ne cambia la HOME", function () {
    // Nova confronta `updated_at` per accorgersi che un form aperto prima del lancio è vecchio.
    $old = '2026-01-01 00:00:00';
    DB::table('apps')->where('id', $this->mainApp->id)->update(['updated_at' => $old]);

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();
    expect(DB::table('apps')->where('id', $this->mainApp->id)->value('updated_at'))->toBeGreaterThan($old);

    DB::table('apps')->where('id', $this->mainApp->id)->update(['updated_at' => $old]);
    $this->artisan(ALIGN_COMMAND)->assertSuccessful();
    expect(DB::table('apps')->where('id', $this->mainApp->id)->value('updated_at'))->toBe($old);
});

it('con --skip-home allinea le tracce e lascia la HOME com\'è', function () {
    $receives = alignTrack([33, 20, 16]);
    $before = DB::table('apps')->where('id', $this->mainApp->id)->value('config_home');

    $this->artisan(ALIGN_COMMAND, ['--skip-home' => true])
        ->expectsOutputToContain('Card della HOME: non toccate (--skip-home)')
        ->assertSuccessful();

    expect(DB::table('apps')->where('id', $this->mainApp->id)->value('config_home'))->toBe($before)
        ->and(trackActivityIdentifiers($receives))->toBe(['trails-for-everyone']);
    Bus::assertDispatchedTimes(UpdateAppConfigJob::class, App::count());
});

it('ignora config_home vuoto o illeggibile', function (?string $raw) {
    DB::table('apps')->where('id', $this->mainApp->id)->update(['config_home' => $raw]);

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    expect(DB::table('apps')->where('id', $this->mainApp->id)->value('config_home'))->toBe($raw);
})->with([[null], [''], ['non è json'], ['"testo"']]);

it('con --dry-run elenca e non scrive niente', function () {
    $receives = alignTrack([33, 20, 16]);
    $loses = alignTrack(accessible: true);
    $before = alignSnapshot();
    $icons = Storage::disk('wmfe')->get(iconSetPath());
    $entries = alignLogEntries();

    $this->artisan(ALIGN_COMMAND, ['--dry-run' => true])
        ->expectsOutputToContain("riceve «Sentieri per tutti»: {$receives->id} ")
        ->expectsOutputToContain("perde «Sentieri accessibili»: {$loses->id} ")
        ->assertSuccessful();

    expect(alignSnapshot())->toBe($before)
        ->and(Storage::disk('wmfe')->get(iconSetPath()))->toBe($icons);
    Bus::assertNothingDispatched();
    expect($entries)->toHaveCount(0);
});

it('con --republish ripubblica le tracce con una delle due attività e non allinea', function () {
    $wrong = alignTrack(accessible: true);
    alignTrack([33, 20, 16]);

    $this->artisan(ALIGN_COMMAND, ['--republish' => true])->assertSuccessful();

    expect(alignPublishedIds())->toBe([$wrong->id])
        ->and(trackActivityIdentifiers($wrong))->toBe(['accessible-trails'])
        ->and(TaxonomyActivity::where('identifier', 'trails-for-everyone')->exists())->toBeFalse();
});

it("con --republish --tracks ripubblica anche le tracce che hanno perso l'attività", function () {
    $has = alignTrack(accessible: true);
    $lost = alignTrack();
    alignTrack();

    $this->artisan(ALIGN_COMMAND, ['--republish' => true, '--tracks' => "{$lost->id}, {$has->id}"])->assertSuccessful();

    expect(alignPublishedIds())->toBe([$has->id, $lost->id]);
});

it('rifiuta --tracks senza --republish o con valori che non sono id', function (array $options) {
    $this->artisan(ALIGN_COMMAND, $options)->assertFailed();

    Bus::assertNothingDispatched();
})->with([
    'senza --republish' => [['--tracks' => '1']],
    'non un id' => [['--republish' => true, '--tracks' => '1,abc']],
]);

it('con --dry-run --republish elenca le tracce e non pubblica', function () {
    $track = alignTrack(accessible: true);

    $this->artisan(ALIGN_COMMAND, ['--dry-run' => true, '--republish' => true])
        ->expectsOutputToContain("Tracce da ripubblicare: 1 ({$track->id})")
        ->assertSuccessful();

    Bus::assertNothingDispatched();
});

it('ripubblica le tracce di «Sentieri per tutti» se ne corregge il nome', function () {
    $track = alignTrack([33, 20, 16]);
    $this->artisan(ALIGN_COMMAND)->assertSuccessful();
    TaxonomyActivity::withoutEvents(fn () => TaxonomyActivity::where('identifier', 'trails-for-everyone')->sole()->setTranslation('name', 'it', 'Altro nome')->save());
    alignForgetDispatched();

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    expect(alignPublishedIds())->toBe([$track->id]);
});

it('registra nel log quanto serve a tornare indietro', function () {
    $receives = alignTrack([33, 20, 16]);
    $loses = alignTrack(accessible: true);
    $rawHome = DB::table('apps')->where('id', $this->mainApp->id)->value('config_home');
    $entries = alignLogEntries();

    $this->artisan(ALIGN_COMMAND)->assertSuccessful();

    expect($entries)->toHaveCount(2)
        ->and($entries[1]->context)->toBe(['published' => [$receives->id, $loses->id]])
        ->and($entries[0]->context)->toBe([
            'added' => ['trails-for-everyone' => [$receives->id]],
            'removed' => ['accessible-trails' => [
                ['track_id' => $loses->id, 'duration_forward' => 90, 'duration_backward' => 80],
            ]],
            'config_home' => [$this->mainApp->id => $rawHome],
        ]);
});

it('esce con errore se la pubblicazione fallisce e dà il comando per ripararla, con chi ha perso', function () {
    $loses = alignTrack(accessible: true);
    config(['scout.driver' => 'inesistente']);

    $this->artisan(ALIGN_COMMAND)
        ->expectsOutputToContain(ALIGN_COMMAND." --republish --tracks={$loses->id}")
        ->assertFailed();
});
