<?php

declare(strict_types=1);

namespace App\Observers;

use App\Jobs\RelinkProximityJob;
use App\Support\TrackPublisher;
use App\Support\TrackRegistryCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use Wm\WmPackage\TrailRegistry\Models\TrailRegistryCode;

/**
 * Tiene il `ref` della traccia uguale al codice che ha nel registro del Catasto (oc:9160): quando
 * una traccia riceve, cambia o perde un codice il `ref` cambia, e la traccia si ripubblica.
 *
 * Il `ref` si scrive subito, dentro la transazione di chi ha cambiato il registro. La pubblicazione
 * parte dopo il commit, perché i job rileggono la traccia dal database, e un suo errore finisce nel
 * log: l'approvazione di un'istanza non deve fallire perché la ricerca non risponde.
 */
class TrailRegistryCodeObserver
{
    /** Le colonne che, cambiando, cambiano il codice di una traccia. */
    private const CODE_COLUMNS = ['region', 'province', 'area', 'sector', 'number', 'variant', 'status', 'ec_track_id'];

    public function saved(TrailRegistryCode $code): void
    {
        // In `saved` l'originale non è ancora allineato: `isDirty()` dice cosa ha cambiato il salvataggio.
        $this->syncTracksOf($code, $code->isDirty(self::CODE_COLUMNS));

        // Approvando un'istanza il Catasto crea la traccia senza eventi del modello: i suoi
        // collegamenti per vicinanza si calcolano da qui (oc:9231). Un codice registrato dall'import non ha
        // istanza: quei collegamenti li calcola l'import alla fine.
        if ($code->trail_application_id !== null && $code->ec_track_id !== null && $code->isDirty('ec_track_id')) {
            dispatch(RelinkProximityJob::forTrack((int) $code->ec_track_id))->afterCommit();
        }
    }

    public function deleted(TrailRegistryCode $code): void
    {
        $this->syncTracksOf($code, true);
    }

    /**
     * @param  bool  $codeChanged  Il codice completo può cambiare senza che cambi il `ref`, per esempio nella
     *                             provincia: «Codice catastale» e ricerca lo usano, e si ripubblica lo stesso.
     */
    private function syncTracksOf(TrailRegistryCode $code, bool $codeChanged): void
    {
        // La traccia di prima del salvataggio e quella di adesso.
        $trackIds = array_unique(array_filter([
            (int) $code->getRawOriginal('ec_track_id'),
            (int) $code->ec_track_id,
        ]));
        $toPublish = array_values(array_filter(
            $trackIds,
            fn (int $trackId) => TrackRegistryCode::syncRef($trackId) || $codeChanged
        ));

        if ($toPublish !== []) {
            DB::afterCommit(fn () => $this->publish($toPublish));
        }
    }

    /** @param  list<int>  $trackIds */
    private function publish(array $trackIds): void
    {
        try {
            $failures = TrackPublisher::publish($trackIds);
        } catch (Throwable $e) {
            $failures = [$e->getMessage()];
        }

        if ($failures !== []) {
            Log::error('Codice del Catasto cambiato, ma la traccia non è stata ripubblicata', [
                'track_ids' => $trackIds,
                'failures' => $failures,
            ]);
        }
    }
}
