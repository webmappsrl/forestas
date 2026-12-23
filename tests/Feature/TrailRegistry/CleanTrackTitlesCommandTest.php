<?php

declare(strict_types=1);

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\EcTrack;
use App\Support\TrackRegistryCode;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack as PackageEcTrack;
use Wm\WmPackage\TrailRegistry\Enums\TrailCodeOrigin;
use Wm\WmPackage\TrailRegistry\Enums\TrailCodeStatus;
use Wm\WmPackage\TrailRegistry\Models\TrailApplication;
use Wm\WmPackage\TrailRegistry\Models\TrailRegistryAnomaly;
use Wm\WmPackage\TrailRegistry\Models\TrailRegistryCode;

/*
 * `forestas:clean-track-titles` (oc:9160): toglie il codice del Catasto dai titoli e lo scrive nel
 * `ref`, comprese le 8 tracce con i cartelli sbagliati.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    Storage::fake('local');
    $this->registryApp = App::factory()->createQuietly();
});

/** @param  array<string, string>  $name */
function titledTrack(array $name, ?string $fullCode = null, array $properties = []): EcTrack
{
    $created = PackageEcTrack::factory()->createQuietly([
        'app_id' => test()->registryApp->id,
        'osmid' => null,
        'name' => $name,
        'properties' => $properties,
    ]);
    if ($fullCode !== null) {
        trailRegistryCode($created->id, $fullCode);
    }

    return EcTrack::findOrFail($created->id);
}

function savedTitles(): array
{
    $files = Storage::disk('local')->files('track-titles');
    expect($files)->toHaveCount(1);

    return [$files[0], json_decode(Storage::disk('local')->get($files[0]), true)];
}

it('pulisce i titoli in ogni lingua e scrive il ref', function () {
    $track = titledTrack(
        ['it' => 'Sos Nibberos - Monte Rasu (G 602E)', 'en' => 'Sos Nibberos - Monte Rasu (Trail G 602E)', 'de' => 'Sos Nibberos'],
        'Z-SS-G-602E',
        ['ref' => '602E', 'from' => ['it' => 'Bono']],
    );

    $this->artisan('forestas:clean-track-titles')
        ->expectsOutputToContain('Titoli puliti: 2 su 1 tracce')
        ->expectsOutputToContain('Ref scritti: 1')
        ->assertSuccessful();

    expect($track->fresh()->getTranslations('name'))
        ->toBe(['it' => 'Sos Nibberos - Monte Rasu', 'en' => 'Sos Nibberos - Monte Rasu', 'de' => 'Sos Nibberos'])
        ->and($track->fresh()->properties)->toEqual(['ref' => 'G-602E', 'from' => ['it' => 'Bono']]);
    Bus::assertDispatched(UniqueUpdateEcTrackAwsJob::class);
});

it('elenca i titoli che non può pulire e non li tocca', function () {
    $track = titledTrack(['it' => 'Nolau', 'en' => 'Nolau T-513'], 'Z-OR-T-513C');

    $this->artisan('forestas:clean-track-titles')
        ->expectsOutputToContain('Titoli da controllare a mano: 1')
        ->expectsTable(['Traccia', 'Lingua', 'Titolo', 'Codice nel registro'], [[$track->id, 'en', 'Nolau T-513', 'Z-OR-T-513C']])
        ->assertSuccessful();

    expect($track->fresh()->getTranslation('name', 'en'))->toBe('Nolau T-513');
});

it('non tocca le tracce senza codice nel registro', function () {
    $track = titledTrack(['it' => 'Cammino di Santu Jacu (100)'], null, ['ref' => '100']);

    $this->artisan('forestas:clean-track-titles')->assertSuccessful();

    expect($track->fresh()->getTranslation('name', 'it'))->toBe('Cammino di Santu Jacu (100)')
        ->and($track->fresh()->properties['ref'])->toBe('100');
});

it('non scrive nulla con --dry-run', function () {
    $track = titledTrack(['it' => 'Monte Rasu (G 602E)'], 'Z-SS-G-602E', ['ref' => '602E']);
    $exception = titledTrack(['it' => 'Da Gutturu Abis a Scoveri (D 132)'], null, ['sardegnasentieri_id' => '2246', 'ref' => 'D-132']);

    $this->artisan('forestas:clean-track-titles', ['--dry-run' => true])
        ->expectsOutputToContain('Monte Rasu (G 602E) → Monte Rasu')
        ->expectsOutputToContain('602E → G-602E')
        // L'eccezione conta come già nel registro.
        ->expectsOutputToContain('Titoli da pulire: 2 su 2 tracce')
        ->expectsOutputToContain('Codici da aggiungere al registro: 1')
        ->assertSuccessful();

    expect($track->fresh()->getTranslation('name', 'it'))->toBe('Monte Rasu (G 602E)')
        ->and($track->fresh()->properties['ref'])->toBe('602E')
        ->and(TrailRegistryCode::where('ec_track_id', $exception->id)->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
    Bus::assertNothingDispatched();
});

it('non pubblica con --dry-run e --republish insieme', function () {
    titledTrack(['it' => 'Monte Rasu'], 'Z-SS-G-602E', ['ref' => 'G-602E']);

    $this->artisan('forestas:clean-track-titles', ['--dry-run' => true, '--republish' => true])
        ->expectsOutputToContain('Tracce da ripubblicare: 1')
        ->assertSuccessful();

    Bus::assertNothingDispatched();
});

it('dice come ripubblicare quando non c\'è niente da cambiare', function () {
    // Un lancio interrotto dopo le modifiche lascia titoli giusti e ricerca vecchia.
    titledTrack(['it' => 'Monte Rasu'], 'Z-SS-G-602E', ['ref' => 'G-602E']);

    $this->artisan('forestas:clean-track-titles')
        ->expectsOutputToContain('forestas:clean-track-titles --republish')
        ->assertSuccessful();
});

it('si ferma senza modificare nulla se un titolo cambia durante il lancio', function () {
    $sectorTrack = titledTrack(['it' => 'Da Gutturu Abis a Scoveri (D 132)'], null, ['sardegnasentieri_id' => '2246']);
    $track = titledTrack(['it' => 'Monte Rasu (G 602E)'], 'Z-SS-G-602E', ['ref' => '602E']);
    $disk = Mockery::mock(Filesystem::class);
    // Il file si scrive dopo la lettura e prima delle modifiche: qui un redattore salva in Nova.
    $disk->shouldReceive('put')->andReturnUsing(function () use ($track) {
        DB::table('ec_tracks')->where('id', $track->id)->update(['name' => json_encode(['it' => 'Monte Rasu, nuovo (G 602E)'])]);

        return true;
    });
    $disk->shouldReceive('path')->andReturnArg(0);
    Storage::set('local', $disk);

    expect(fn () => $this->artisan('forestas:clean-track-titles')->run())->toThrow(RuntimeException::class, "traccia {$track->id}");

    expect($track->fresh()->getTranslation('name', 'it'))->toBe('Monte Rasu, nuovo (G 602E)')
        ->and($track->fresh()->properties['ref'])->toBe('602E')
        ->and($sectorTrack->fresh()->getTranslation('name', 'it'))->toBe('Da Gutturu Abis a Scoveri (D 132)')
        ->and(TrailRegistryCode::where('ec_track_id', $sectorTrack->id)->exists())->toBeFalse();
    Bus::assertNothingDispatched();
});

it('rilanciato non cambia nulla e non ripubblica', function () {
    titledTrack(['it' => 'Su Cantaru - b. 111-111A - Luittu - b. 111-111A (G 111A)'], 'Z-SS-G-111A');
    $this->artisan('forestas:clean-track-titles')->assertSuccessful();
    $dispatched = Bus::dispatched(UniqueUpdateEcTrackAwsJob::class)->count();
    $after = EcTrack::query()->orderBy('id')->get(['id', 'name', 'properties', 'updated_at'])->toArray();

    $this->artisan('forestas:clean-track-titles')->expectsOutputToContain('Niente da cambiare')->assertSuccessful();

    expect(EcTrack::query()->orderBy('id')->get(['id', 'name', 'properties', 'updated_at'])->toArray())->toBe($after)
        ->and(Bus::dispatched(UniqueUpdateEcTrackAwsJob::class)->count())->toBe($dispatched)
        ->and(Storage::disk('local')->files('track-titles'))->toHaveCount(1);
});

it('salva titoli e ref di prima in un file con data e ora', function () {
    $this->travelTo('2026-12-23 11:30:05');
    $changed = titledTrack(['it' => 'Monte Rasu (G 602E)', 'en' => 'Monte Rasu'], 'Z-SS-G-602E', ['ref' => '602E', 'sardegnasentieri_id' => '2580']);
    titledTrack(['it' => 'Già a posto'], 'Z-SS-G-603', ['ref' => 'G-603']);

    $this->artisan('forestas:clean-track-titles')->assertSuccessful();

    [$file, $saved] = savedTitles();
    expect($file)->toBe('track-titles/2026-12-23_113005.json')
        ->and($saved)->toBe([
            'tracks' => [[
                'id' => $changed->id,
                'sardegnasentieri_id' => '2580',
                'name' => ['it' => 'Monte Rasu (G 602E)', 'en' => 'Monte Rasu'],
                'ref' => '602E',
            ]],
            'added_codes' => [],
        ]);
});

it('non modifica nulla se il file con i valori di prima non si scrive', function () {
    $track = titledTrack(['it' => 'Monte Rasu (G 602E)'], 'Z-SS-G-602E', ['ref' => '602E']);
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')->andReturn(false);
    Storage::set('local', $disk);

    $this->artisan('forestas:clean-track-titles')->assertFailed();

    expect($track->fresh()->getTranslation('name', 'it'))->toBe('Monte Rasu (G 602E)')
        ->and($track->fresh()->properties['ref'])->toBe('602E');
    Bus::assertNothingDispatched();
});

it('aggiunge al registro le eccezioni e pulisce anche i loro titoli', function () {
    $sectorId = trailRegistrySector('ZSUD1', 'POLYGON((0 0, 0 1, 1 1, 1 0, 0 0))');
    $track = titledTrack(['it' => 'Da Gutturu Abis a Scoveri (D 132)'], null, ['sardegnasentieri_id' => '2246', 'ref' => 'D-132']);
    TrailRegistryAnomaly::create(['ec_track_id' => $track->id, 'type' => 'settore_discordante', 'source' => 'import', 'context' => ['raw_code' => 'D-132'], 'created_at' => now()]);

    $this->artisan('forestas:clean-track-titles')
        ->expectsOutputToContain('Codici aggiunti al registro: 1')
        ->assertSuccessful();

    $code = TrailRegistryCode::where('ec_track_id', $track->id)->sole();
    expect($code->code)->toBe('ZSUD132')
        ->and($code->status)->toBe(TrailCodeStatus::Assigned)
        ->and($code->origin)->toBe(TrailCodeOrigin::Nome)
        ->and($code->taxonomy_where_id)->toBe($sectorId)
        ->and($track->fresh()->getTranslation('name', 'it'))->toBe('Da Gutturu Abis a Scoveri')
        ->and($track->fresh()->properties['ref'])->toBe('D-132')
        // L'errore è nei cartelli e resta: l'anomalia non si toglie.
        ->and(TrailRegistryAnomaly::where('ec_track_id', $track->id)->count())->toBe(1)
        ->and(savedTitles()[1]['added_codes'])->toBe(['Z-SU-D-132']);
});

it('salta un\'eccezione il cui codice è già di un\'altra traccia, e lo dice', function () {
    $owner = titledTrack(['it' => 'Sentiero nuovo'], 'Z-SU-D-132', ['ref' => 'D-132']);
    $track = titledTrack(['it' => 'Da Gutturu Abis a Scoveri (D 132)'], null, ['sardegnasentieri_id' => '2246', 'ref' => 'D-132']);

    $this->artisan('forestas:clean-track-titles')
        ->expectsOutputToContain("Z-SU-D-132 è già della traccia {$owner->id}: la traccia {$track->id} resta senza codice")
        ->assertSuccessful();

    expect(TrailRegistryCode::where('ec_track_id', $track->id)->exists())->toBeFalse()
        ->and($track->fresh()->getTranslation('name', 'it'))->toBe('Da Gutturu Abis a Scoveri (D 132)');
});

it('salta un\'eccezione il cui codice è riservato a un\'istanza, e lo dice', function () {
    $track = titledTrack(['it' => 'Da Gutturu Abis a Scoveri (D 132)'], null, ['sardegnasentieri_id' => '2246', 'ref' => 'D-132']);
    $application = TrailApplication::factory()->create();
    TrailRegistryCode::withoutEvents(fn () => TrailRegistryCode::create([
        ...TrackRegistryCode::columns('Z-SU-D-132'),
        'status' => TrailCodeStatus::Reserved,
        'trail_application_id' => $application->id,
    ]));

    $this->artisan('forestas:clean-track-titles')
        ->expectsOutputToContain("Z-SU-D-132 è già dell'istanza {$application->id}: la traccia {$track->id} resta senza codice")
        ->assertSuccessful();

    expect(TrailRegistryCode::where('ec_track_id', $track->id)->exists())->toBeFalse();
});

it('lascia stare un\'eccezione che ha già un codice', function () {
    $track = titledTrack(['it' => 'Da Gutturu Abis a Scoveri'], 'Z-SU-D-319', ['sardegnasentieri_id' => '2246', 'ref' => 'D-319']);

    $this->artisan('forestas:clean-track-titles')->expectsOutputToContain('Niente da cambiare')->assertSuccessful();

    expect(TrailRegistryCode::where('ec_track_id', $track->id)->sole()->code)->toBe('ZSUD319');
});

it('continua se una traccia dell\'elenco non esiste, e lo dice', function () {
    $track = titledTrack(['it' => 'Monte Rasu (G 602E)'], 'Z-SS-G-602E');

    $this->artisan('forestas:clean-track-titles')
        ->expectsOutputToContain('Z-SU-D-132: nessuna traccia con nid 2246')
        ->assertSuccessful();

    expect($track->fresh()->getTranslation('name', 'it'))->toBe('Monte Rasu');
});

it('ripubblica tutte le tracce con un codice, anche quelle già a posto', function () {
    $changed = titledTrack(['it' => 'Monte Rasu (G 602E)'], 'Z-SS-G-602E');
    $untouched = titledTrack(['it' => 'Già a posto'], 'Z-SS-G-603', ['ref' => 'G-603']);
    titledTrack(['it' => 'Senza codice']);

    $this->artisan('forestas:clean-track-titles')->assertSuccessful();

    expect(Bus::dispatched(UniqueUpdateEcTrackAwsJob::class)->map(fn ($job) => $job->uniqueId())->sort()->values()->all())
        ->toBe(["unique-update-ectrack-aws-{$changed->id}", "unique-update-ectrack-aws-{$untouched->id}"]);
});

it('esce con errore se la pubblicazione fallisce, e si ripara con --republish', function () {
    $track = titledTrack(['it' => 'Monte Rasu (G 602E)'], 'Z-SS-G-602E');
    $engine = Mockery::mock(Engine::class);
    $engine->shouldReceive('update')->once()->andThrow(new RuntimeException('Elasticsearch non risponde'));
    $engine->shouldReceive('update')->once();
    app()->singleton(EngineManager::class, fn ($app) => new EngineManager($app));
    app(EngineManager::class)->extend('failing', fn () => $engine);
    config(['scout.driver' => 'failing']);

    $this->artisan('forestas:clean-track-titles')
        ->expectsOutputToContain('Elasticsearch non risponde')
        ->expectsOutputToContain('forestas:clean-track-titles --republish')
        ->assertFailed();
    expect($track->fresh()->getTranslation('name', 'it'))->toBe('Monte Rasu');

    $this->artisan('forestas:clean-track-titles', ['--republish' => true])
        ->expectsOutputToContain('Tracce ripubblicate: 1')
        ->assertSuccessful();
});
