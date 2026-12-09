<?php

use App\Services\RegistroCatastale\RegistroCatastaleReadException;
use App\Services\RegistroCatastale\RegistroCatastaleSheetReader;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['forestas.registro_catastale.url' => 'https://docs.google.com/spreadsheets/d/FILE/edit']);
});

it('ricava i gid dalla pagina htmlview e scarica ogni foglio', function () {
    Http::fake([
        'docs.google.com/spreadsheets/d/FILE/htmlview*' => Http::response(file_get_contents(base_path('tests/Fixtures/registro/htmlview.html'))),
        'docs.google.com/spreadsheets/d/FILE/export*gid=0*' => Http::response(file_get_contents(base_path('tests/Fixtures/registro/sheet_registro.csv')), 200, ['Content-Type' => 'text/csv']),
        'docs.google.com/spreadsheets/d/FILE/export*gid=1001546814*' => Http::response(file_get_contents(base_path('tests/Fixtures/registro/sheet_legenda.csv')), 200, ['Content-Type' => 'text/csv']),
    ]);

    $sheets = app(RegistroCatastaleSheetReader::class)->readAll();

    expect(collect($sheets)->pluck('gid')->all())->toBe(['0', '1001546814']);
    expect($sheets[0]->rows[0][19])->toBe('Link SardegnaSENTIERI');
});

it('si ferma se la pagina non elenca nessun foglio', function () {
    Http::fake(['*htmlview*' => Http::response('<html></html>')]);

    app(RegistroCatastaleSheetReader::class)->readAll();
})->throws(RegistroCatastaleReadException::class, 'nessun foglio');

it('si ferma se nessun foglio si scarica, dicendo perché', function () {
    Http::fake([
        '*htmlview*' => Http::response(file_get_contents(base_path('tests/Fixtures/registro/htmlview.html'))),
        '*export*' => Http::response('<html>Accedi</html>', 200, ['Content-Type' => 'text/html']),
    ]);

    app(RegistroCatastaleSheetReader::class)->readAll();
})->throws(RegistroCatastaleReadException::class, 'Nessun foglio si è scaricato: Il foglio «AREA D (Cagliari+OR)» (gid 0) non è un CSV');

it('una risposta 500 su tutti i fogli diventa un errore di lettura, non un eccezione HTTP', function () {
    Sleep::fake();

    Http::fake([
        '*htmlview*' => Http::response(file_get_contents(base_path('tests/Fixtures/registro/htmlview.html'))),
        '*export*' => Http::response('errore', 500),
    ]);

    app(RegistroCatastaleSheetReader::class)->readAll();
})->throws(RegistroCatastaleReadException::class, 'ha risposto 500');

it('una pagina htmlview che risponde 500 diventa un errore di lettura', function () {
    Sleep::fake();

    Http::fake(['*htmlview*' => Http::response('errore', 500)]);

    app(RegistroCatastaleSheetReader::class)->readAll();
})->throws(RegistroCatastaleReadException::class, 'htmlview ha risposto 500');

it('un errore di connessione diventa un errore di lettura', function () {
    Sleep::fake();

    Http::fake(['*htmlview*' => fn () => throw new ConnectionException('Connection refused')]);

    app(RegistroCatastaleSheetReader::class)->readAll();
})->throws(RegistroCatastaleReadException::class, 'Connection refused');

/**
 * Il registro della fixture: «AREA D (Cagliari+OR)» (gid 0) risponde con il CSV, e «POI»
 * (gid 1001546814) con quello che si passa (oc:9105).
 */
function fakeRegistroWithBrokenSheet(mixed $broken): void
{
    Http::fake([
        'docs.google.com/spreadsheets/d/FILE/htmlview*' => Http::response(file_get_contents(base_path('tests/Fixtures/registro/htmlview.html'))),
        'docs.google.com/spreadsheets/d/FILE/export*gid=0*' => Http::response(file_get_contents(base_path('tests/Fixtures/registro/sheet_registro.csv')), 200, ['Content-Type' => 'text/csv']),
        'docs.google.com/spreadsheets/d/FILE/export*gid=1001546814*' => $broken,
    ]);
}

/**
 * Si aspetta una sola riga ERROR sul canale `import` per il foglio saltato, che contenga $reason.
 */
function expectSkippedSheetLog(string $reason): void
{
    Log::shouldReceive('channel')->with('import')->andReturnSelf();
    Log::shouldReceive('error')->once()->withArgs(fn (string $message) => str_contains($message, '[registro-catastale] Foglio saltato: ')
        && str_contains($message, $reason));
}

it('salta il foglio che risponde 400 e legge gli altri, con un ERROR nel log', function () {
    Sleep::fake();
    fakeRegistroWithBrokenSheet(Http::response('errore', 400));
    expectSkippedSheetLog('Il foglio «POI» (gid 1001546814) ha risposto 400.');

    $sheets = app(RegistroCatastaleSheetReader::class)->readAll();

    expect(collect($sheets)->pluck('gid')->all())->toBe(['0']);
});

it('salta il foglio che risponde con HTML invece del CSV', function () {
    fakeRegistroWithBrokenSheet(Http::response('<html>Accedi</html>', 200, ['Content-Type' => 'text/html']));
    expectSkippedSheetLog('Il foglio «POI» (gid 1001546814) non è un CSV');

    expect(collect(app(RegistroCatastaleSheetReader::class)->readAll())->pluck('gid')->all())->toBe(['0']);
});

it('salta il foglio con un errore di connessione', function () {
    Sleep::fake();
    fakeRegistroWithBrokenSheet(fn () => throw new ConnectionException('Connection reset'));
    expectSkippedSheetLog('Connection reset');

    expect(collect(app(RegistroCatastaleSheetReader::class)->readAll())->pluck('gid')->all())->toBe(['0']);
});
