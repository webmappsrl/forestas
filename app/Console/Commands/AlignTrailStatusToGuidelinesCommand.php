<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EcTrack;
use Illuminate\Console\Command;
use Wm\WmPackage\TrailRegistry\Enums\TrailStatusEventSource;
use Wm\WmPackage\TrailRegistry\Services\TrailStatusService;
use Wm\WmPackage\TrailRegistry\Services\WalkabilityService;

/**
 * Porta i sentieri gia' importati sulle due scale delle Linee guida regionali (oc:9074).
 *
 * Dopo oc:8989 i sentieri che in Drupal portavano un valore di terreno hanno l'accatastamento
 * «Non verificato», perche' allora si leggeva quel tid come un dato che non diceva nulla sulla
 * pratica. Sono invece sentieri **gia' a catasto**: il §5.1.1 dell'Allegato I li mette al valore
 * 6, «Tracciato completo e gestito». Lo stesso vale per chi porta
 * `validation-status-pre-registration`, un valore che nella delibera non esiste: erano i sentieri
 * del tid Drupal «In verifica o Manutenzione», che da adesso danno accatastamento 6 e
 * percorribilita' 3.
 *
 * **Serve solo dove il database non viene rifatto.** Su dev e su UAT il rilancio dell'import con
 * `--reset` produce lo stesso risultato passando dalla mappa dei tid, che e' la strada normale.
 *
 * E' rilanciabile: un sentiero gia' sulle scale nuove non viene toccato, e nessun evento di
 * storia nasce due volte. Dopo serve un reindex, perche' il cambio dei termini non sveglia
 * Elasticsearch da se' su tutte le tracce.
 */
class AlignTrailStatusToGuidelinesCommand extends Command
{
    protected $signature = 'sardegnasentieri:align-trail-status
        {--dry-run : Stampa cosa farebbe senza scrivere}';

    protected $description = 'Porta accatastamento e percorribilità dei sentieri già importati sulle scale della delibera';

    /** «Tracciato completo e gestito»: il valore dei sentieri già a catasto. */
    private const REGISTERED = 'validation-status-6';

    /** «Non ancora catalogato»: il valore che oc:8989 scriveva sui sentieri di terreno. */
    private const NOT_CATALOGUED = 'validation-status-0';

    /** Il termine che la delibera non ha, da cui si viene spostati. */
    private const PRE_REGISTRATION = 'validation-status-pre-registration';

    /** «Parzialmente percorribile / in manutenzione»: dove finisce chi era in pre-accatastamento. */
    private const UNDER_MAINTENANCE = 'walkability-status-3';

    /** «Sconosciuta / non verificato»: non dice nulla sul terreno, quindi non prova niente sulla pratica. */
    private const UNKNOWN_WALKABILITY = 'walkability-status-0';

    public function handle(WalkabilityService $walkability, TrailStatusService $status): int
    {
        $dry = (bool) $this->option('dry-run');

        $registered = 0;
        $maintenance = 0;

        EcTrack::query()->chunkById(200, function ($tracks) use ($walkability, $status, $dry, &$registered, &$maintenance) {
            foreach ($tracks as $track) {
                $validation = $track->term('validation-status')?->identifier;

                // Il sentiero che portava «In pre-accatastamento o manutenzione»: la delibera lo
                // legge come un sentiero a catasto con un problema sul terreno.
                $current = $walkability->current($track)?->identifier;

                if ($validation === self::PRE_REGISTRATION) {
                    if (! $dry) {
                        $status->set($track, 'validation-status', self::REGISTERED, null, null, TrailStatusEventSource::Migration);
                        // Una percorribilità già inserita non si sovrascrive: quella del tid
                        // Drupal è il valore di partenza, non una correzione di ciò che un
                        // operatore ha rilevato dopo.
                        if ($current === null || $current === self::UNKNOWN_WALKABILITY) {
                            $walkability->set($track, self::UNDER_MAINTENANCE, null, null, TrailStatusEventSource::Migration);
                        }
                    }
                    $maintenance++;

                    continue;
                }

                // Si promuove **solo** chi e' rimasto a «Non ancora catalogato» con una
                // percorribilita' dichiarata: e' la firma dei sentieri che oc:8989 aveva lasciato
                // li', perche' quel passaggio scriveva proprio quel valore. Un sentiero con una
                // pratica gia' dichiarata (2, 5, …) non si tocca: la sua percorribilita' puo'
                // venire da un operatore che l'ha inserita dal tab Stato di Nova, e questo
                // comando non ha un inverso.
                if ($validation !== self::NOT_CATALOGUED) {
                    continue;
                }

                if ($current === null || $current === self::UNKNOWN_WALKABILITY) {
                    continue;
                }

                if (! $dry) {
                    $status->set($track, 'validation-status', self::REGISTERED, null, null, TrailStatusEventSource::Migration);
                }
                $registered++;
            }
        });

        $this->info(($dry ? '[dry-run] ' : '')."Portati all'accatastamento 6: {$registered}. Spostati da pre-accatastamento: {$maintenance}.");

        if (! $dry) {
            $this->warn('Serve un reindex (scout:import o il prossimo import) perché la ricerca veda i nuovi termini.');
        }

        return self::SUCCESS;
    }
}
