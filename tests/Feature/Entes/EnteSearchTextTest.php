<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Models\Ente;
use App\Services\EnteSearchTextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcPoi;
use Wm\WmPackage\Models\EcTrack as WmEcTrack;

/*
 * Il testo degli enti nella ricerca di percorsi e POI (oc:9228): quali enti contano e come si
 * scrivono i loro nomi.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->app1 = App::factory()->createQuietly();
});

function searchTextTrack(): EcTrack
{
    // La factory crea il modello del package: qui serve quello dello shard.
    $created = WmEcTrack::factory()->createQuietly(['osmid' => null, 'app_id' => test()->app1->id, 'properties' => ['ref' => 'TEST']]);

    return EcTrack::findOrFail($created->id);
}

function searchTextPoi(): EcPoi
{
    return EcPoi::factory()->createQuietly(['app_id' => test()->app1->id, 'properties' => ['forestas' => []]]);
}

function searchTextEnte(array|string $name, array $properties = []): Ente
{
    static $next = 0;
    $next++;

    return Ente::createQuietly([
        'sardegnasentieri_id' => "search-text-{$next}",
        'name' => is_string($name) ? ['it' => $name] : $name,
        'properties' => $properties,
    ]);
}

function searchTextLink(Ente $ente, EcTrack|EcPoi $content, string $role): void
{
    DB::table('enteables')->insert([
        'ente_id' => $ente->id,
        'enteable_id' => $content->id,
        'enteable_type' => $content::class,
        'ruolo' => $role,
    ]);
}

it('mette nel testo del percorso solo gli enti gestori, una volta sola', function () {
    $track = searchTextTrack();
    $manager = searchTextEnte(['it' => 'Comune di Esterzili', 'en' => 'Comune di Esterzili']);
    searchTextLink($manager, $track, 'gestore');
    searchTextLink($manager, $track, 'manutentore');
    searchTextLink(searchTextEnte('CAI Nuoro'), $track, 'rilevatore');
    searchTextLink(searchTextEnte('Delegato'), $track, 'custode');

    expect(app(EnteSearchTextService::class)->forTrack($track->id))->toBe('Comune di Esterzili');
});

it('esclude gli enti spariti da Drupal', function () {
    $track = searchTextTrack();
    searchTextLink(searchTextEnte('Comune di Esterzili', ['forestas' => ['deleted_from_source' => true]]), $track, 'gestore');

    expect(app(EnteSearchTextService::class)->forTrack($track->id))->toBe('');
});

it('scrive anche la sigla senza punti', function (string $name, string $expected) {
    $track = searchTextTrack();
    searchTextLink(searchTextEnte($name), $track, 'gestore');

    expect(app(EnteSearchTextService::class)->forTrack($track->id))->toBe($expected);
})->with([
    'agenzia' => ['Agenzia Fo.Re.S.T.A.S. (ex Ente Foreste Sardegna)', 'Agenzia Fo.Re.S.T.A.S. (ex Ente Foreste Sardegna) FoReSTAS'],
    'associazione' => ['O.d.V. Villaggio Normann', 'O.d.V. Villaggio Normann OdV'],
    'accenti e apostrofi' => ["Unità di Sant'Antonio", "Unità di Sant'Antonio"],
    'spazi doppi' => ['Monte Linas,  Ente foreste', 'Monte Linas, Ente foreste'],
]);

it('dà al POI gli enti collegati direttamente e i gestori dei suoi percorsi', function () {
    $poi = searchTextPoi();
    $other = searchTextPoi();
    $first = searchTextTrack();
    $second = searchTextTrack();
    foreach ([$first, $second] as $track) {
        DB::table('ec_poi_ec_track')->insert(['ec_poi_id' => $poi->id, 'ec_track_id' => $track->id]);
    }

    $direct = searchTextEnte(['it' => 'Comune di Bolotana', 'en' => 'Municipality of Bolotana']);
    $manager = searchTextEnte('Comune di Esterzili');
    searchTextLink($direct, $poi, 'operatore');
    searchTextLink($manager, $first, 'gestore');
    searchTextLink($manager, $second, 'gestore');
    searchTextLink(searchTextEnte('CAI Nuoro'), $second, 'rilevatore');

    // `name` è jsonb, che ordina le chiavi: `en` viene prima di `it`. Al plugin l'ordine non importa.
    expect(app(EnteSearchTextService::class)->forPois([$poi->id, $other->id]))->toBe([
        $poi->id => '{en:Municipality of Bolotana,it:Comune di Bolotana} {it:Comune di Esterzili}',
    ]);
});

it('non dà al POI i gestori dei percorsi spariti da Drupal', function () {
    $poi = searchTextPoi();
    $track = searchTextTrack();
    $track->forceFill(['properties' => ['forestas' => ['deleted_from_source' => true]]])->saveQuietly();
    DB::table('ec_poi_ec_track')->insert(['ec_poi_id' => $poi->id, 'ec_track_id' => $track->id]);
    searchTextLink(searchTextEnte('Comune di Esterzili'), $track, 'gestore');

    expect(app(EnteSearchTextService::class)->forPois([$poi->id]))->toBe([]);
});

it('aggiunge i gestori al documento di ricerca del percorso senza togliere il resto', function () {
    $track = searchTextTrack();
    $before = $track->toSearchableArray();

    searchTextLink(searchTextEnte('Comune di Esterzili'), $track, 'gestore');
    $after = $track->toSearchableArray();

    expect($after['searchable'])->toBe(trim($before['searchable']).' Comune di Esterzili')
        ->and(Arr::except($after, 'searchable'))->toEqual(Arr::except($before, 'searchable'));
});
