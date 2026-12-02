<?php

declare(strict_types=1);

use App\Models\EcTrack;
use App\Models\Ente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack as WmEcTrack;

/**
 * Le sei relazioni per ruolo dell'ente (oc:8566): ognuna scrive il proprio ruolo quando si collega
 * un sentiero, mostra solo i sentieri con quel ruolo, e cancellando il collegamento toglie solo la
 * riga di quel ruolo.
 */
uses(RefreshDatabase::class);

/** Le relazioni per ruolo di Ente e il valore che scrivono in `enteables.ruolo`. */
const KEEPER_TEST_RELATIONS = [
    'ecTracksGestore' => 'gestore',
    'ecTracksManutentore' => 'manutentore',
    'ecTracksRilevatore' => 'rilevatore',
    'ecTracksOperatore' => 'operatore',
    'ecTracksComplessoForestale' => 'complesso_forestale',
    'ecTracksKeeper' => 'custode',
];

beforeEach(function () {
    App::factory()->createQuietly();
});

function keeperTestTrack(): WmEcTrack
{
    // properties sempre oggetto, come nei dati veri.
    return WmEcTrack::factory()->createQuietly([
        'properties' => ['ref' => 'TEST'],
        'geometry' => DB::raw("ST_GeomFromText('MULTILINESTRING Z((9.7 40.5 0, 9.8 40.5 0))', 4326)"),
    ]);
}

function keeperTestEnte(): Ente
{
    static $next = 0;
    $next++;

    return Ente::create(['sardegnasentieri_id' => "keeper-test-{$next}", 'name' => ['it' => "Ente {$next}"], 'properties' => []]);
}

/** I ruoli delle righe di `enteables` dell'ente, in ordine alfabetico. */
function keeperTestRoles(Ente $ente): array
{
    return DB::table('enteables')->where('ente_id', $ente->id)->orderBy('ruolo')->pluck('ruolo')->all();
}

it('scrive con attach il ruolo del campo e mostra il sentiero solo lì', function (string $relation, string $role) {
    $ente = keeperTestEnte();
    $track = keeperTestTrack();

    $ente->{$relation}()->attach($track->id);

    expect(keeperTestRoles($ente))->toBe([$role]);
    foreach (array_keys(KEEPER_TEST_RELATIONS) as $other) {
        expect($ente->{$other}()->pluck('ec_tracks.id')->all())->toBe($other === $relation ? [$track->id] : []);
    }
})->with(array_map(null, array_keys(KEEPER_TEST_RELATIONS), KEEPER_TEST_RELATIONS));

it('cancellando il pivot di un ruolo lascia gli altri ruoli della coppia', function () {
    $ente = keeperTestEnte();
    $track = keeperTestTrack();
    foreach (['gestore', 'complesso_forestale'] as $role) {
        DB::table('enteables')->insert([
            'ente_id' => $ente->id,
            'enteable_id' => $track->id,
            'enteable_type' => EcTrack::class,
            'ruolo' => $role,
        ]);
    }

    // È ciò che fa «Detach» di Nova: cancella il pivot caricato dalla relazione del campo.
    $ente->ecTracksGestore()->first()->getRelation('pivot')->delete();

    expect(keeperTestRoles($ente))->toBe(['complesso_forestale']);
});
