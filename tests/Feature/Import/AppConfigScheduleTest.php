<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;

/**
 * Con il reset notturno il `config.json` dell'App si rigenera alle 08:00 (oc:9105): durante
 * l'import gli observer del package lo scrivono più volte, anche a metà, e una copia scritta a
 * metà può avere fra i filtri una sola attività.
 */

/**
 * Ricarica `routes/console.php` su uno scheduler vuoto, con l'interruttore del reset acceso o
 * spento, e restituisce l'evento che accoda `UpdateAppConfigJob`, se c'è.
 */
function appConfigEvent(bool $reset): ?CallbackEvent
{
    $value = $reset ? 'true' : 'false';
    $_SERVER['SARDEGNASENTIERI_DAILY_RESET'] = $value;
    $_ENV['SARDEGNASENTIERI_DAILY_RESET'] = $value;

    $schedule = new Schedule;
    ScheduleFacade::swap($schedule);

    require base_path('routes/console.php');

    $event = collect($schedule->events())
        ->first(fn ($event) => $event instanceof CallbackEvent && $event->description === UpdateAppConfigJob::class);

    return $event instanceof CallbackEvent ? $event : null;
}

afterEach(function () {
    unset($_SERVER['SARDEGNASENTIERI_DAILY_RESET'], $_ENV['SARDEGNASENTIERI_DAILY_RESET']);
});

it('con il reset notturno rigenera il config.json ogni giorno alle 08:00', function () {
    $event = appConfigEvent(reset: true);

    // L'evento non si esegue qui: il job tiene il lock di unicità su Redis.
    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 8 * * *');
});

it('senza il reset notturno non pianifica la rigenerazione', function () {
    expect(appConfigEvent(reset: false))->toBeNull();
});
