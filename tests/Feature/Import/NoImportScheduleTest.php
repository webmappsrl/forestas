<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;

/**
 * Nessun ambiente importa più da Sardegna Sentieri per conto suo (oc:9139). Drupal viene
 * dismesso e forestas diventa la sorgente del dato: un import che riparte da solo
 * riscriverebbe sopra il lavoro fatto nella piattaforma, e il troncamento porterebbe via
 * anche ciò che da Drupal non viene — la storia dei cambi di stato dei codici e le istanze
 * di accatastamento, che cadono in cascata.
 *
 * Il test gira con l'interruttore `SARDEGNASENTIERI_DAILY_RESET` sia acceso sia spento,
 * perché prima il valore sceglieva fra due regimi — reset notturno e import orario — e
 * nessuno dei due deve tornare. Qui si guarda `routes/console.php`: i job schedulati dal
 * package non lo riguardano.
 */

/**
 * Ricarica `routes/console.php` su uno scheduler vuoto e restituisce gli eventi che registra.
 *
 * @return array<int, Event>
 */
function consoleRouteEvents(bool $reset): array
{
    $value = $reset ? 'true' : 'false';
    $_SERVER['SARDEGNASENTIERI_DAILY_RESET'] = $value;
    $_ENV['SARDEGNASENTIERI_DAILY_RESET'] = $value;

    $schedule = new Schedule;
    ScheduleFacade::swap($schedule);

    require base_path('routes/console.php');

    return $schedule->events();
}

afterEach(function () {
    unset($_SERVER['SARDEGNASENTIERI_DAILY_RESET'], $_ENV['SARDEGNASENTIERI_DAILY_RESET']);
});

it('non pianifica nessun import da Sardegna Sentieri', function (bool $reset) {
    $scheduled = collect(consoleRouteEvents($reset))
        ->filter(fn ($event) => str_contains((string) $event->command, 'sardegnasentieri:'))
        ->map(fn ($event) => (string) $event->command)
        ->values()
        ->all();

    expect($scheduled)->toBe([]);
})->with([
    'con l\'interruttore del reset acceso' => [true],
    'con l\'interruttore del reset spento' => [false],
]);

it('non pianifica la rigenerazione del config.json', function (bool $reset) {
    $scheduled = collect(consoleRouteEvents($reset))
        ->first(fn ($event) => $event instanceof CallbackEvent && $event->description === UpdateAppConfigJob::class);

    expect($scheduled)->toBeNull();
})->with([
    'con l\'interruttore del reset acceso' => [true],
    'con l\'interruttore del reset spento' => [false],
]);
