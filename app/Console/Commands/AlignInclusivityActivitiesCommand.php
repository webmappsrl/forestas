<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EcTrack;
use App\Services\InclusivityActivitiesService;
use App\Services\InclusivityIconSet;
use App\Support\InclusivityActivities;
use App\Support\InclusivityHomeCards;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyTerm;
use Wm\WmPackage\Services\AppIconsService;
use Wm\WmPackage\Services\Models\MediaService;
use Wm\WmPackage\TrailRegistry\Services\PrimaryActivityTaxonomyInstaller;

/**
 * Porta un ambiente alle due attività dell'inclusività, «Sentieri accessibili» e «Sentieri per
 * tutti» (oc:9216).
 *
 * In un lancio: aggiunge al set dello shard le icone delle due attività, rinomina
 * `accessible-trails`, crea `trails-for-everyone`, dà e toglie le due attività alle tracce secondo
 * `InclusivityActivities`, sistema le card della HOME, ripubblica le tracce toccate e riscrive
 * `config.json` e `icons.json` di ogni app. Fa solo ciò che manca: rilanciato subito, riscrive quei
 * due file e basta.
 *
 * **Quando si rilancia.** Al salvataggio in Nova le due attività si allineano da sole; il command
 * serve quando i dati cambiano per un'altra strada: dopo un import da Sardegna Sentieri, e dopo un
 * cambio delle classi in `config/forestas.php`. Nei rilanci si usa `--skip-home`: senza, una card
 * tolta dalla redazione ricompare.
 *
 * **Toglie anche le attività messe a mano** sulle tracce senza i dati che le giustificano: prima di
 * un lancio si legge l'elenco del `--dry-run`. Prima di scrivere registra nel log gli id, le durate
 * delle assegnazioni tolte e il `config_home` di prima: il pivot non ha storia, e senza quel log non
 * si torna indietro.
 *
 * Se la pubblicazione si interrompe, un nuovo lancio non la ripara, perché le tracce sono già
 * allineate: si usa `--republish`. Da solo trova le tracce che hanno una delle due attività; quelle
 * che l'hanno persa si passano con `--tracks`. In caso di errore il command stampa la riga già
 * pronta; se il processo muore, gli id sono nel log, alla voce `published`.
 */
class AlignInclusivityActivitiesCommand extends Command implements Isolatable
{
    protected $signature = 'forestas:align-inclusivity-activities
        {--dry-run : Elenca cosa cambierebbe, senza scrivere}
        {--skip-home : Non tocca le card della HOME: per i lanci successivi al primo}
        {--republish : Ripubblica le tracce con una delle due attività, senza allineare}
        {--tracks= : Con --republish, anche queste tracce: id separati da virgola}';

    protected $description = 'Allinea «Sentieri accessibili» e «Sentieri per tutti» ai dati di inclusività';

    private const CHUNK = 200;

    public function handle(InclusivityActivitiesService $service, InclusivityIconSet $iconSet): int
    {
        $extraIds = array_filter(array_map('trim', explode(',', (string) $this->option('tracks'))), fn (string $id) => $id !== '');
        if ($extraIds !== [] && (! $this->option('republish') || array_filter($extraIds, fn (string $id) => ! ctype_digit($id)) !== [])) {
            $this->error('--tracks vuole id separati da virgola e si usa solo con --republish.');

            return self::FAILURE;
        }

        if ($this->option('republish')) {
            $ids = $this->sortedIds([...$this->trackIdsWith(InclusivityActivities::identifiers()), ...array_map('intval', $extraIds)]);
            $this->info('Tracce da ripubblicare: '.count($ids).' ('.implode(', ', $ids).')');

            return $this->option('dry-run') ? self::SUCCESS : $this->finish($service, $ids, [], $this->missingIcons($iconSet) !== null);
        }

        $changes = $this->trackChanges($service);
        $homes = $this->option('skip-home') ? [] : $this->homeChanges();
        $missingIcons = $this->missingIcons($iconSet);
        $this->describe($changes, $homes, $missingIcons);

        if ($this->option('dry-run')) {
            $this->warn('[dry-run] Nessuna scrittura.');

            return self::SUCCESS;
        }

        $this->logForRollback($changes, $homes);

        $failures = [];
        try {
            $added = $iconSet->addMissing();
            if ($added !== []) {
                $this->warn('Icone aggiunte al set. Horizon tiene in memoria quello di prima: va riavviato lanciando horizon:terminate nel suo container.');
            }
            $iconsReady = true;
        } catch (Throwable $e) {
            // Il resto non dipende dalle icone: si completa, e un nuovo lancio le aggiunge.
            $failures[] = $e->getMessage();
            $iconsReady = $missingIcons === [];
        }

        $touched = DB::transaction(function () use ($service, $changes, $homes, $iconsReady, &$failures) {
            $renamed = $this->ensureActivities($iconsReady);
            $touched = [...array_keys($changes), ...$this->realignPrimaryActivity()];
            foreach (EcTrack::query()->whereIn('id', array_keys($changes))->lazyById(self::CHUNK) as $track) {
                $service->align($track);
            }
            foreach ($homes as $appId => $home) {
                if (! $this->writeHome($appId, $home)) {
                    $failures[] = "HOME dell'app {$appId}: modificata da altri durante il lancio, il command va rilanciato";
                }
            }

            return $renamed === [] ? $touched : [...$touched, ...$this->trackIdsWith($renamed)];
        });
        $touched = $this->sortedIds($touched);
        if ($touched !== []) {
            // Prima di pubblicare: se il processo muore a metà, gli id da riparare sono solo qui.
            Log::info($this->getName(), ['published' => $touched]);
        }

        return $this->finish($service, $touched, $failures, $iconsReady);
    }

    /** @return list<string>|null le icone che mancano al set, null se il set non si può usare */
    private function missingIcons(InclusivityIconSet $iconSet): ?array
    {
        try {
            return $iconSet->missing();
        } catch (RuntimeException $e) {
            $this->warn($e->getMessage());

            return null;
        }
    }

    /**
     * @param  array<int, int>  $ids
     * @return list<int>
     */
    private function sortedIds(array $ids): array
    {
        $ids = array_unique($ids);
        sort($ids);

        return $ids;
    }

    /**
     * Le tracce da cambiare. Si calcola tutto prima di scrivere, per l'elenco e per il log.
     *
     * @return array<int, array{name: string, added: list<string>, removed: list<string>}>
     */
    private function trackChanges(InclusivityActivitiesService $service): array
    {
        $changes = [];
        foreach (EcTrack::query()->lazyById(self::CHUNK) as $track) {
            $change = $service->changesFor($track, onlyExisting: false);
            if ($change['added'] !== [] || $change['removed'] !== []) {
                $changes[(int) $track->id] = ['name' => (string) $track->getTranslation('name', 'it', false), ...$change];
            }
        }

        return $changes;
    }

    /**
     * Le HOME da cambiare. Si legge il valore grezzo, per confrontarlo al momento di scrivere.
     *
     * @return array<int, array{old: string, new: string}>
     */
    private function homeChanges(): array
    {
        $homes = [];
        $withImage = $this->activitiesWithImage();
        foreach (DB::table('apps')->orderBy('id')->pluck('config_home', 'id') as $appId => $raw) {
            $home = is_string($raw) ? json_decode($raw, true) : null;
            if (! is_array($home)) {
                continue;
            }
            $updated = InclusivityHomeCards::apply($home, $withImage);
            if ($updated !== $home) {
                $homes[(int) $appId] = ['old' => $raw, 'new' => json_encode($updated, JSON_THROW_ON_ERROR)];
            }
        }

        return $homes;
    }

    /**
     * Le attività con un'immagine che la HOME sa mostrare: come `HomeTaxonomyImageResolver`, conta
     * solo se la miniatura è già stata generata.
     *
     * @return list<string>
     */
    private function activitiesWithImage(): array
    {
        $conversion = MediaService::make()->thumbnailConversionName();

        return TaxonomyActivity::query()
            ->whereIn('identifier', InclusivityActivities::identifiers())
            ->with('media')
            ->get()
            ->filter(fn (TaxonomyActivity $activity) => $activity->getFirstMedia('default')?->hasGeneratedConversion($conversion) === true)
            ->map(fn (TaxonomyActivity $activity) => (string) $activity->identifier)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{name: string, added: list<string>, removed: list<string>}>  $changes
     * @param  array<int, array{old: string, new: string}>  $homes
     * @param  list<string>|null  $missingIcons
     */
    private function describe(array $changes, array $homes, ?array $missingIcons): void
    {
        $counts = ['added' => 0, 'removed' => 0];
        foreach ($changes as $id => $change) {
            foreach (['added' => 'riceve', 'removed' => 'perde'] as $key => $verb) {
                foreach ($change[$key] as $identifier) {
                    $label = ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES[$identifier]['it'];
                    $this->line("{$verb} «{$label}»: {$id} {$change['name']}");
                    $counts[$key]++;
                }
            }
        }

        $this->info("Attività da dare: {$counts['added']}. Attività da togliere: {$counts['removed']}.");
        if ($missingIcons !== null) {
            $this->info('Icone da aggiungere al set: '.($missingIcons === [] ? 'nessuna' : implode(', ', $missingIcons)));
        }
        foreach (InclusivityActivities::identifiers() as $identifier) {
            $activity = TaxonomyActivity::query()->where('identifier', $identifier)->first();
            if ($activity === null) {
                $this->info("Attività da creare: {$identifier}");
            } elseif ($this->needsName($activity)) {
                $this->info("Attività da rinominare: {$identifier}, le tracce che la hanno si ripubblicano");
            } elseif ($this->needsIcon($activity, $missingIcons !== null)) {
                $this->info("Attività a cui dare l'icona: {$identifier}, le tracce che la hanno si ripubblicano");
            }
        }
        if ($this->option('skip-home')) {
            $this->info('Card della HOME: non toccate (--skip-home)');

            return;
        }
        $this->info('App con le card della HOME da aggiornare: '.($homes === [] ? 'nessuna' : implode(', ', array_keys($homes))));
    }

    /**
     * @param  array<int, array{name: string, added: list<string>, removed: list<string>}>  $changes
     * @param  array<int, array{old: string, new: string}>  $homes
     */
    private function logForRollback(array $changes, array $homes): void
    {
        if ($changes === [] && $homes === []) {
            return;
        }

        $added = [];
        $removed = [];
        foreach ($changes as $id => $change) {
            foreach ($change['added'] as $identifier) {
                $added[$identifier][] = $id;
            }
            foreach ($change['removed'] as $identifier) {
                $pivot = DB::table('taxonomy_activityables')
                    ->join('taxonomy_activities', 'taxonomy_activities.id', '=', 'taxonomy_activityables.taxonomy_activity_id')
                    ->where('taxonomy_activities.identifier', $identifier)
                    ->where('taxonomy_activityable_type', (new EcTrack)->getMorphClass())
                    ->where('taxonomy_activityable_id', $id)
                    ->first(['duration_forward', 'duration_backward']);
                $removed[$identifier][] = [
                    'track_id' => $id,
                    'duration_forward' => $pivot?->duration_forward,
                    'duration_backward' => $pivot?->duration_backward,
                ];
            }
        }

        Log::info($this->getName(), [
            'added' => $added,
            'removed' => $removed,
            'config_home' => array_map(fn (array $home) => $home['old'], $homes),
        ]);
    }

    /**
     * Crea le attività che mancano e riporta quelle che ci sono al nome concordato.
     *
     * Senza eventi, come `forestas:assign-high-routes`. L'icona si scrive solo se manca: una scelta in
     * Nova resta.
     *
     * @return list<string> gli identifier delle attività esistenti che hanno cambiato nome o icona
     */
    private function ensureActivities(bool $iconsReady): array
    {
        $changed = [];
        foreach (InclusivityActivities::identifiers() as $identifier) {
            $activity = TaxonomyActivity::firstOrNew(['identifier' => $identifier]);
            $needsIcon = $this->needsIcon($activity, $iconsReady);
            if ($activity->exists && ! $needsIcon && ! $this->needsName($activity)) {
                continue;
            }
            if ($activity->exists) {
                $changed[] = $identifier;
            }
            if ($needsIcon) {
                // setAttribute() e non `->icon =`: la proprietà non è dichiarata sul modello del package.
                $activity->setAttribute('icon', ConfigureTaxonomyTermsCommand::ACTIVITY_ICONS[$identifier]);
            }
            foreach (ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES[$identifier] as $locale => $name) {
                $activity->setTranslation('name', $locale, $name);
            }
            $activity->saveQuietly();
        }

        return $changed;
    }

    /** L'icona di «Sentieri per tutti» si dà solo se il set ce l'ha: un nome senza disegno non si vede. */
    private function needsIcon(TaxonomyActivity $activity, bool $iconsReady): bool
    {
        return in_array($activity->getAttribute('icon'), [null, ''], true)
            && ($iconsReady || $activity->identifier !== InclusivityActivities::FOR_EVERYONE);
    }

    private function needsName(TaxonomyActivity $activity): bool
    {
        foreach (ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES[$activity->identifier] as $locale => $name) {
            if ($activity->getTranslation('name', $locale, false) !== $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * Riallinea i nomi dei termini dell'attività primaria, che sono copie di quelli delle attività.
     *
     * @return list<int> le tracce che hanno un termine rinominato
     */
    private function realignPrimaryActivity(): array
    {
        $family = config('wm-package.features.trail_registry.primary_activity_taxonomy', 'primary-activity');
        $names = fn () => TaxonomyTerm::query()
            ->whereHas('parent', fn (Builder $query) => $query->where('identifier', $family))
            ->get()
            ->mapWithKeys(fn (TaxonomyTerm $term) => [(int) $term->id => json_encode($term->getTranslations('name'))])
            ->all();

        $before = $names();
        if (app(PrimaryActivityTaxonomyInstaller::class)->realignNames() === 0) {
            return [];
        }
        $renamed = array_keys(array_diff_assoc($names(), $before));

        return EcTrack::query()
            ->whereHas('taxonomyTerms', fn (Builder $query) => $query->whereIn('taxonomy_terms.id', $renamed))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Scrive la HOME solo se è ancora quella letta: un salvataggio dell'App in Nova fatto nel
     * frattempo non va cancellato. Stesso confronto di `UpdateAppConfigHomeLayerIdsJob`.
     *
     * `updated_at` si scrive a mano, perché qui non passa Eloquent: è il dato con cui Nova rifiuta il
     * salvataggio di un form aperto prima del lancio, che riporterebbe la HOME vecchia.
     *
     * @param  array{old: string, new: string}  $home
     */
    private function writeHome(int $appId, array $home): bool
    {
        return DB::table('apps')
            ->where('id', $appId)
            ->where('config_home', $home['old'])
            ->update(['config_home' => $home['new'], 'updated_at' => now()]) === 1;
    }

    /**
     * @param  list<string>  $identifiers
     * @return list<int>
     */
    private function trackIdsWith(array $identifiers): array
    {
        return EcTrack::query()
            ->whereHas('taxonomyActivities', fn (Builder $query) => $query->whereIn('taxonomy_activities.identifier', $identifiers))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Pubblica le tracce e, sempre, il `config.json` di ogni app, che porta il filtro «Attività» e la
     * HOME. L'`icons.json` si riscrive solo se il set si legge: senza, diventerebbe un file vuoto.
     *
     * @param  list<int>  $trackIds
     * @param  list<string>  $failures  gli errori già raccolti
     */
    private function finish(InclusivityActivitiesService $service, array $trackIds, array $failures, bool $withIcons): int
    {
        $publishFailures = $service->publish($trackIds, withConfig: false);
        foreach (App::query()->pluck('id') as $appId) {
            try {
                UpdateAppConfigJob::dispatch((int) $appId);
            } catch (Throwable $e) {
                $publishFailures[] = "config.json dell'app {$appId}: {$e->getMessage()}";
            }
            try {
                if ($withIcons) {
                    app(AppIconsService::class)->writeIconsOnAws((int) $appId);
                }
            } catch (Throwable $e) {
                $publishFailures[] = "icons.json dell'app {$appId}: {$e->getMessage()}";
            }
        }

        if ($publishFailures !== []) {
            $tracks = $trackIds === [] ? '' : ' --tracks='.implode(',', $trackIds);
            $this->line("La pubblicazione si ripara con: php artisan {$this->getName()} --republish{$tracks}");
        }
        $failures = [...$failures, ...$publishFailures];
        if ($failures !== []) {
            $this->error('Non riuscito: '.implode('; ', $failures));
            Log::error("{$this->getName()}: lancio non completato", ['failures' => $failures]);

            return self::FAILURE;
        }

        $this->info('Tracce ripubblicate: '.count($trackIds).'. config.json accodato per ogni app.');
        if ($trackIds !== []) {
            $this->warn('Sul sito compaiono al prossimo rinnovo della copia delle tracce, o subito con «Aggiorna ora».');
        }

        return self::SUCCESS;
    }
}
