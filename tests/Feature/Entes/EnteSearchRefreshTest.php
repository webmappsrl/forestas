<?php

declare(strict_types=1);

use App\Jobs\ReindexTracksJob;
use App\Jobs\UniqueBuildAppPoisGeojsonJob;
use App\Models\EcTrack;
use App\Models\Ente;
use App\Support\EnteSearchPublisher;
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcPoi;
use Wm\WmPackage\Models\EcTrack as WmEcTrack;

/*
 * La ricerca per ente segue le modifiche fatte in Nova (oc:9228): chi collega, stacca, cambia ruolo,
 * rinomina o cancella un ente accoda il reindex dei percorsi e la riscrittura di pois.geojson.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->app1 = App::factory()->createQuietly();
    $this->track = refreshTrack();
    $this->ente = Ente::createQuietly([
        'sardegnasentieri_id' => 'refresh-1',
        'name' => ['it' => 'Comune di Esterzili'],
        'description' => ['it' => 'Prima'],
        'properties' => [],
    ]);
});

function refreshTrack(): EcTrack
{
    // La factory crea il modello del package: qui serve quello dello shard.
    $created = WmEcTrack::factory()->createQuietly(['osmid' => null, 'app_id' => test()->app1->id, 'properties' => []]);

    return EcTrack::findOrFail($created->id);
}

/** Un collegamento già presente: scritto nel database, non accoda nulla. */
function refreshLink(string $role, EcTrack|EcPoi|null $content = null): void
{
    $content ??= test()->track;
    DB::table('enteables')->insert([
        'ente_id' => test()->ente->id, 'enteable_id' => $content->id, 'enteable_type' => $content::class, 'ruolo' => $role,
    ]);
}

function expectRefreshOf(EcTrack $track): void
{
    Bus::assertDispatchedTimes(ReindexTracksJob::class, 1);
    Bus::assertDispatched(ReindexTracksJob::class, fn (ReindexTracksJob $job): bool => $job->trackIds === [$track->id]);
    Bus::assertDispatchedTimes(UniqueBuildAppPoisGeojsonJob::class, 1);
}

function expectNoRefresh(): void
{
    Bus::assertNotDispatched(ReindexTracksJob::class);
    Bus::assertNotDispatched(UniqueBuildAppPoisGeojsonJob::class);
}

it('aggiorna la ricerca quando si collega un gestore dal percorso', function () {
    $this->track->enti()->attach($this->ente->id, ['ruolo' => 'gestore']);

    expectRefreshOf($this->track);
});

it('aggiorna la ricerca quando si collega un gestore dall\'ente', function () {
    $this->ente->ecTracksGestore()->attach($this->track->id);

    expectRefreshOf($this->track);
});

it('aggiorna la ricerca quando si stacca un gestore', function () {
    refreshLink('gestore');

    // È ciò che fa «Detach» di Nova: cancella il pivot caricato dalla relazione del campo.
    $this->ente->ecTracksGestore()->first()->getRelation('pivot')->delete();

    expectRefreshOf($this->track);
});

it('aggiorna la ricerca quando il ruolo diventa gestore o smette di esserlo', function (string $before, string $after) {
    refreshLink($before);

    $this->track->enti()->first()->getRelation('pivot')->forceFill(['ruolo' => $after])->save();

    expectRefreshOf($this->track);
})->with([['gestore', 'manutentore'], ['manutentore', 'gestore']]);

it('non fa nulla per gli altri ruoli', function () {
    $this->ente->ecTracksManutentore()->attach($this->track->id);
    $this->track->enti()->first()->getRelation('pivot')->forceFill(['ruolo' => 'rilevatore'])->save();
    $this->ente->ecTracksRilevatore()->first()->getRelation('pivot')->delete();

    expect(DB::table('enteables')->count())->toBe(0);
    expectNoRefresh();
});

it('aggiorna percorsi e POI quando un ente cambia nome', function () {
    refreshLink('gestore');
    refreshLink('manutentore', refreshTrack());

    $this->ente->update(['name' => ['it' => 'Nome nuovo']]);

    expectRefreshOf($this->track);
});

it('non fa nulla quando di un ente cambia solo la descrizione', function () {
    refreshLink('gestore');

    $this->ente->update(['description' => ['it' => 'Dopo']]);

    expectNoRefresh();
});

it('aggiorna percorsi e POI quando un ente si cancella', function () {
    refreshLink('gestore');

    $this->ente->delete();

    expectRefreshOf($this->track);
});

it('riscrive il file anche per un ente che ha solo POI diretti', function () {
    refreshLink('operatore', EcPoi::factory()->createQuietly(['app_id' => $this->app1->id, 'osmid' => null]));

    $this->ente->update(['name' => ['it' => 'Nome nuovo']]);

    Bus::assertNotDispatched(ReindexTracksJob::class);
    Bus::assertDispatchedTimes(UniqueBuildAppPoisGeojsonJob::class, 1);
});

it('non fa nulla per un ente senza collegamenti', function () {
    $this->ente->update(['name' => ['it' => 'Nome nuovo']]);

    expectNoRefresh();
});

it('aspetta il commit prima di accodare', function () {
    DB::transaction(function () {
        $this->ente->ecTracksGestore()->attach($this->track->id);
        expectNoRefresh();
    });

    expectRefreshOf($this->track);
});

it('divide i percorsi in gruppi da 50', function () {
    EnteSearchPublisher::publish(range(1, 51));

    Bus::assertDispatchedTimes(ReindexTracksJob::class, 2);
});

it('non fa fallire il salvataggio se Redis non risponde', function () {
    refreshLink('gestore');
    $log = Log::spy();
    config(['cache.stores.redis' => ['driver' => 'missing']]);
    Cache::forgetDriver('redis');

    $this->ente->update(['name' => ['it' => 'Nome nuovo']]);

    expect($this->ente->fresh()->getTranslation('name', 'it'))->toBe('Nome nuovo');
    $log->shouldHaveReceived('error')->once();
});

it('reindicizza i percorsi con il documento di forestas', function () {
    refreshLink('gestore');
    $engine = Mockery::mock(Engine::class);
    $engine->shouldReceive('update')->once()->withArgs(
        fn ($tracks): bool => $tracks->count() === 1 && str_ends_with($tracks->first()->toSearchableArray()['searchable'], ' Comune di Esterzili')
    );
    $this->mock(EngineManager::class)->shouldReceive('engine')->andReturn($engine);

    // Il secondo id non esiste: un percorso cancellato nel frattempo non ferma gli altri.
    (new ReindexTracksJob([$this->track->id, $this->track->id + 1000]))->handle();
});

it('tiene in attesa una sola riscrittura del file per app', function () {
    UniqueBuildAppPoisGeojsonJob::dispatch(1);
    UniqueBuildAppPoisGeojsonJob::dispatch(1);
    UniqueBuildAppPoisGeojsonJob::dispatch(2);

    Bus::assertDispatchedTimes(UniqueBuildAppPoisGeojsonJob::class, 2);
});

it('accoda una nuova riscrittura se la precedente è già partita', function () {
    $ran = 0;
    // Il lock si libera quando il job parte, non quando finisce: lo si vede dall'interno di `handle()`.
    $job = new class(1) extends UniqueBuildAppPoisGeojsonJob
    {
        public static ?Closure $during = null;

        public function handle(): void
        {
            (self::$during)();
        }
    };
    $lock = new UniqueLock(Cache::store('redis'));
    $job::$during = function () use ($lock, $job, &$ran) {
        $ran++;
        expect($lock->acquire($job))->toBeTrue();
    };

    expect($lock->acquire($job))->toBeTrue();
    $handler = app(CallQueuedHandler::class);
    $queueJob = new SyncJob(app(), '{}', 'sync', 'default');
    (fn () => $this->dispatchThroughMiddleware($queueJob, $job->setJob($queueJob)))->call($handler);

    expect($ran)->toBe(1);
});

it('libera il posto quando la riscrittura fallisce senza essere partita', function () {
    UniqueBuildAppPoisGeojsonJob::dispatch(1);
    (new UniqueBuildAppPoisGeojsonJob(1))->failed(new RuntimeException('attempted too many times'));
    UniqueBuildAppPoisGeojsonJob::dispatch(1);

    Bus::assertDispatchedTimes(UniqueBuildAppPoisGeojsonJob::class, 2);
});

it('non fa girare insieme due riscritture dello stesso file', function () {
    $first = (new UniqueBuildAppPoisGeojsonJob(1))->middleware()[0];
    $other = (new UniqueBuildAppPoisGeojsonJob(2))->middleware()[0];

    expect($first)->toBeInstanceOf(WithoutOverlapping::class)
        ->and($first->key)->not->toBe($other->key)
        // Aspetta il suo turno invece di fallire, e il lock scade dopo il timeout del job.
        ->and($first->releaseAfter)->toBe(10)
        ->and($first->expiresAfter)->toBeGreaterThan((new UniqueBuildAppPoisGeojsonJob(1))->timeout)
        ->and((new UniqueBuildAppPoisGeojsonJob(1))->tries)->toBe(25);
});
