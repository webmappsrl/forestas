<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\EcTrack;
use App\Support\InclusivityActivities;
use Illuminate\Support\Facades\DB;
use Throwable;
use Wm\WmPackage\Jobs\Pbf\DispatcherAppPbfsDebouncedJob;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyActivityable;

/**
 * Applica a una traccia la regola di `InclusivityActivities` e pubblica le tracce cambiate
 * (oc:9216). Lo usano la Resource Nova `EcTrack`, a ogni salvataggio, e il command
 * `forestas:align-inclusivity-activities`. `publish()` serve anche a `TrackPublisher` (oc:9160).
 */
class InclusivityActivitiesService
{
    /** La finestra per cui `DispatcherAppPbfsDebouncedJob` è pensato: vedi il suo docblock. */
    private const TILES_DELAY_MINUTES = 5;

    /**
     * Quali delle due attività ha la traccia nel database, in ordine alfabetico.
     *
     * @return list<string>
     */
    public function assignedTo(EcTrack $track): array
    {
        return $track->taxonomyActivities()
            ->whereIn('identifier', InclusivityActivities::identifiers())
            ->pluck('identifier')
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Cosa manca e cosa è di troppo sulla traccia, senza scrivere.
     *
     * Un'attività che non esiste ancora si salta: fra il deploy e il lancio del command
     * «Sentieri per tutti» non c'è, e una traccia si deve poter salvare lo stesso. Il command, che la
     * crea, passa `$onlyExisting` falso per sapere prima chi la riceverà.
     *
     * @return array{added: list<string>, removed: list<string>}
     */
    public function changesFor(EcTrack $track, bool $onlyExisting = true): array
    {
        $assignable = $onlyExisting
            ? TaxonomyActivity::query()->whereIn('identifier', InclusivityActivities::identifiers())->pluck('identifier')->all()
            : InclusivityActivities::identifiers();
        $assigned = $this->assignedTo($track);

        $added = [];
        $removed = [];
        foreach (InclusivityActivities::expectedFor($track) as $identifier => $expected) {
            $has = in_array($identifier, $assigned, true);
            if ($expected && ! $has && in_array($identifier, $assignable, true)) {
                $added[] = $identifier;
            }
            if (! $expected && $has) {
                $removed[] = $identifier;
            }
        }

        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * Allinea la traccia. Non pubblica: chi chiama decide quando, con `publish()`.
     *
     * Senza eventi sul pivot: l'observer serve ai layer che filtrano per attività, e nessun layer
     * di Forestas filtra su queste due.
     *
     * @return array{added: list<string>, removed: list<string>} cosa è cambiato
     */
    public function align(EcTrack $track): array
    {
        $changes = $this->changesFor($track);
        if ($changes['added'] === [] && $changes['removed'] === []) {
            return $changes;
        }

        $ids = TaxonomyActivity::query()
            ->whereIn('identifier', InclusivityActivities::identifiers())
            ->pluck('id', 'identifier');

        TaxonomyActivityable::withoutEvents(function () use ($track, $changes, $ids) {
            if ($changes['removed'] !== []) {
                $track->taxonomyActivities()->detach($ids->only($changes['removed'])->values()->all());
            }
            if ($changes['added'] !== []) {
                $track->taxonomyActivities()->attach($ids->only($changes['added'])->values()->all());
            }
        });
        $track->unsetRelation('taxonomyActivities');

        return $changes;
    }

    /**
     * Porta le tracce a lista, dettaglio, mappa e filtro «Attività».
     *
     * `updated_at` si scrive a mano perché il pivot non lo tocca, e app ed export incrementali
     * scelgono con quella data le tracce da riscaricare. Le tile portano le attività e si
     * rigenerano per l'app intera, una volta sola per più salvataggi vicini. L'`icons.json` non si
     * riscrive: assegnare un'attività non aggiunge icone.
     *
     * @param  list<int>  $trackIds
     * @param  bool  $withConfig  falso se il `config.json` lo riscrive chi chiama
     * @return list<string> gli errori; vuoto se è andato tutto bene
     */
    public function publish(array $trackIds, bool $withConfig = true): array
    {
        if ($trackIds === []) {
            return [];
        }

        DB::table('ec_tracks')->whereIn('id', $trackIds)->update(['updated_at' => now()]);
        $failures = [];
        $appIds = [];

        foreach (EcTrack::query()->whereIn('id', $trackIds)->orderBy('id')->lazyById(100) as $track) {
            $appIds[(int) $track->app_id] = true;
            try {
                UniqueUpdateEcTrackAwsJob::dispatch($track);
                $track->searchable();
            } catch (Throwable $e) {
                $failures[] = "traccia {$track->id}: {$e->getMessage()}";
            }
        }

        foreach (array_filter(array_keys($appIds)) as $appId) {
            try {
                DispatcherAppPbfsDebouncedJob::dispatch($appId)->delay(now()->addMinutes(self::TILES_DELAY_MINUTES));
                if ($withConfig) {
                    UpdateAppConfigJob::dispatch($appId);
                }
            } catch (Throwable $e) {
                $failures[] = "app {$appId}: {$e->getMessage()}";
            }
        }

        return $failures;
    }
}
