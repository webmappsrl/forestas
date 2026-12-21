<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\UniqueUpdateEcTrackAwsJob;
use App\Models\EcTrack;
use App\Support\DeletedFromSource;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use Wm\WmPackage\Jobs\Pbf\DispatcherAppPbfsDebouncedJob;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;
use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyActivityable;
use Wm\WmPackage\Services\AppIconsService;
use Wm\WmPackage\Services\Models\EcTrackService;

/**
 * Dà l'attività «Alte vie» (`high-routes`) ai sentieri che superano i 1000 m (oc:9182).
 *
 * Su Drupal «Alte vie» era un termine di `tipologia_sentieri` (tid 4825), che il 30/11 è confluito
 * in «Escursionismo». Il cliente l'ha chiesta di nuovo come filtro: «tutti i percorsi che
 * oltrepassano i 1000 m». Allo scrum del 21/12 si è deciso di farne un'attività dello shard,
 * assegnata una volta da questo command con una regola fissa, che Forestas poi corregge a mano.
 *
 * La regola: tipo di percorso Sentiero (`route-type-trail`) e quota massima del DEM
 * (`properties.dem_data.ele_max`) maggiore di 1000. Itinerari e cammini restano fuori, come su
 * Drupal, dove «Alte vie» c'era solo sui sentieri.
 *
 * Il command aggiunge e non toglie: non tocca le altre attività della traccia, e non toglie
 * «Alte vie» a chi l'ha ricevuta a mano anche sotto i 1000 m. Rilanciato subito non cambia nulla;
 * **dopo le correzioni di Forestas non va rilanciato**, perché ridarebbe «Alte vie» ai sentieri
 * oltre i 1000 m da cui è stata tolta a mano. I sentieri spariti da Drupal restano fuori.
 * L'attività nasce solo se c'è almeno un sentiero a cui darla, e senza `properties.source_id`:
 * è l'assenza della provenienza che la distingue dalle attività di Drupal, e che impedisce
 * all'import di toglierla.
 *
 * **Il DEM che manca lo calcola il command, un sentiero alla volta.** In produzione c'è su tutte
 * le tracce; su dev e UAT quasi su nessuna. Il servizio DEM è quello della produzione, e il
 * command lo chiama in modo sincrono: aspetta ogni risposta e fra due chiamate fa una pausa
 * (`--pause`). Un calcolo fallito non ferma gli altri; il command finisce il lavoro, elenca le
 * tracce fallite ed esce con errore, così si rilancia solo per quelle. I lanci sui tre ambienti
 * vanno uno dopo l'altro, mai insieme; `--isolated` impedisce due lanci insieme sullo stesso.
 *
 * **Si ripubblicano le tracce toccate**: quelle che ricevono «Alte vie» e quelle a cui il command
 * ha calcolato il DEM, perché le tile PBF dell'app, rigenerate per intero, portano già i valori del
 * DEM, e indice e file su AWS devono dire lo stesso. Resta un effetto sul flusso del package: con
 * `dem_data` pieno `needsDem()` è falso per i sentieri con le quote del GPX diverse da zero, e
 * aprirli in Nova non lancia più la catena DEM (geometria 3D dal DEM, pendenze). Riguarda solo dev
 * e UAT: in produzione il DEM c'è già su tutte le tracce e il command non ne calcola.
 *
 * Se la pubblicazione fallisce a metà, un nuovo lancio non la ripara, perché le tracce hanno già
 * l'attività: si usa `--republish`, che ripubblica tutte le tracce con «Alte vie».
 */
class AssignHighRoutesCommand extends Command implements Isolatable
{
    protected $signature = 'forestas:assign-high-routes
        {--dry-run : Elenca cosa farebbe, senza scrivere e senza chiamare il servizio DEM}
        {--republish : Ripubblica tutte le tracce con «Alte vie», senza calcolare né assegnare}
        {--pause=1000 : Millisecondi di attesa fra due chiamate al servizio DEM}';

    protected $description = 'Dà «Alte vie» ai sentieri con quota massima oltre i 1000 m';

    public const IDENTIFIER = 'high-routes';

    public const MIN_ELE_MAX = 1000;

    public const ROUTE_TYPE = 'route-type-trail';

    /**
     * La quota massima del DEM come numero, o NULL se manca o non è un numero: confrontata come
     * testo, '998' sarebbe maggiore di '1000'. Il CASE evita il cast di un valore non numerico.
     */
    private const ELE_MAX_SQL = "CASE WHEN (properties->'dem_data'->>'ele_max') ~ '^-?[0-9]+(\\.[0-9]+)?$' "
        ."THEN (properties->'dem_data'->>'ele_max')::numeric END";

    public function handle(): int
    {
        if ($this->option('dry-run')) {
            return $this->dryRun();
        }
        if ($this->option('republish')) {
            return $this->republish();
        }

        $dem = $this->computeMissingDem(max(0, (int) $this->option('pause')));

        // Senza sentieri da assegnare l'attività non nasce: sarebbe un'opzione vuota nel filtro di Nova.
        $assigned = $this->eligible()->exists() ? $this->assign($this->ensureActivity()) : collect();

        $touched = array_values(array_unique([
            ...$assigned->map(fn (EcTrack $track) => (int) $track->id)->all(),
            ...$dem['computed'],
        ]));
        $published = $this->publish($touched);

        $this->info("Sentieri con «Alte vie» assegnata in questo lancio: {$assigned->count()}");
        $this->info('DEM calcolati: '.count($dem['computed']));
        if ($dem['failed'] !== []) {
            $this->error('DEM non calcolati, tracce da rilanciare: '.implode(', ', $dem['failed']));
        }

        return $dem['failed'] === [] && $published ? self::SUCCESS : self::FAILURE;
    }

    /** Ripubblica tutte le tracce con «Alte vie», anche quelle date a mano. */
    private function republish(): int
    {
        $ids = EcTrack::query()
            ->whereHas(
                'taxonomyActivities',
                fn (Builder $query) => $query->where('taxonomy_activities.identifier', self::IDENTIFIER)
            )
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->info('Tracce con «Alte vie» da ripubblicare: '.count($ids));

        return $this->publish($ids) ? self::SUCCESS : self::FAILURE;
    }

    private function dryRun(): int
    {
        $this->warn('[dry-run] Nessuna scrittura e nessuna chiamata al servizio DEM.');

        $eligible = $this->eligible()->orderBy('id')->get(['id', 'name']);
        foreach ($eligible as $track) {
            $this->line($this->trackLine($track));
        }

        $this->info("Sentieri che riceverebbero «Alte vie» fra quelli con il DEM: {$eligible->count()}");
        $this->info('Sentieri senza DEM da calcolare: '.$this->withoutDem()->count());

        return self::SUCCESS;
    }

    /**
     * Le tracce con tipo di percorso Sentiero.
     *
     * @return Builder<EcTrack>
     */
    private function trails(): Builder
    {
        return EcTrack::query()
            ->whereHas(
                'taxonomyTerms',
                fn (Builder $query) => $query->where('taxonomy_terms.identifier', self::ROUTE_TYPE)
            )
            ->whereRaw(DeletedFromSource::notDeletedSql('ec_tracks'));
    }

    /**
     * I sentieri oltre la soglia che non hanno ancora «Alte vie».
     *
     * @return Builder<EcTrack>
     */
    private function eligible(): Builder
    {
        return $this->trails()
            ->whereRaw(self::ELE_MAX_SQL.' > ?', [self::MIN_ELE_MAX])
            ->whereDoesntHave(
                'taxonomyActivities',
                fn (Builder $query) => $query->where('taxonomy_activities.identifier', self::IDENTIFIER)
            );
    }

    /**
     * I sentieri senza una quota massima del DEM utilizzabile.
     *
     * @return Builder<EcTrack>
     */
    private function withoutDem(): Builder
    {
        return $this->trails()->whereRaw(self::ELE_MAX_SQL.' IS NULL');
    }

    /**
     * Calcola il DEM dei sentieri che non ce l'hanno, uno alla volta, aspettando ogni risposta.
     *
     * Scrive solo `properties.dem_data`, con `jsonb_set`: `EcTrackService::updateDemData()`
     * salverebbe tutte le `properties` lette prima della chiamata, cancellando le modifiche fatte
     * alla traccia nel frattempo. Una risposta senza `ele_max` conta come fallita: senza quota la
     * regola non si può applicare.
     *
     * Non ripubblica la traccia: lo fa `publish()` per tutte le tracce toccate.
     *
     * @return array{computed: list<int>, failed: list<int>}
     */
    private function computeMissingDem(int $pauseMs): array
    {
        $ids = $this->withoutDem()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return ['computed' => [], 'failed' => []];
        }

        $this->info('Sentieri senza DEM da calcolare: '.count($ids));
        $service = app(EcTrackService::class);
        $computed = [];
        $failed = [];

        foreach ($ids as $index => $id) {
            if ($index > 0 && $pauseMs > 0) {
                usleep($pauseMs * 1000);
            }

            try {
                $geojson = EcTrack::query()->findOrFail($id)->getGeojson();
                if ($geojson === null) {
                    throw new RuntimeException('la traccia non ha una geometria');
                }
                $response = $service->fetchDemTechData($geojson);
                $demData = $service->normalizeDemData($response['properties'] ?? []);
                if (! is_numeric($demData['ele_max'] ?? null)) {
                    throw new RuntimeException('la risposta del servizio DEM non ha ele_max');
                }

                // Una traccia con le `properties` vuote le ha salvate come array JSON (`[]`), su
                // cui `jsonb_set` non può aggiungere una chiave: si parte da un oggetto vuoto.
                DB::update(
                    "UPDATE ec_tracks SET properties = jsonb_set(
                        CASE WHEN properties IS NULL OR properties = '[]'::jsonb THEN '{}'::jsonb ELSE properties END,
                        '{dem_data}', ?::jsonb
                    ) WHERE id = ?",
                    [json_encode($demData, JSON_THROW_ON_ERROR), $id]
                );
                $computed[] = $id;
                $this->line('DEM '.($index + 1).'/'.count($ids).": traccia {$id}, quota massima {$demData['ele_max']} m");
            } catch (Throwable $e) {
                $failed[] = $id;
                $this->warn("DEM non calcolato per la traccia {$id}: {$e->getMessage()}");
                Log::warning('forestas:assign-high-routes: DEM non calcolato', ['track_id' => $id, 'error' => $e->getMessage()]);
            }
        }

        return ['computed' => $computed, 'failed' => $failed];
    }

    /**
     * L'attività, creata se manca con i nomi e l'icona di `ConfigureTaxonomyTermsCommand`. Una riga
     * che esiste già non si tocca: i nomi li riallinea il comando di configurazione.
     */
    private function ensureActivity(): TaxonomyActivity
    {
        $activity = TaxonomyActivity::firstOrNew(['identifier' => self::IDENTIFIER]);
        if ($activity->exists) {
            return $activity;
        }

        foreach (ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES[self::IDENTIFIER] as $locale => $name) {
            $activity->setTranslation('name', $locale, $name);
        }
        // setAttribute() e non `->icon =`: la proprietà non è dichiarata sul modello del package.
        $activity->setAttribute('icon', ConfigureTaxonomyTermsCommand::ACTIVITY_ICONS[self::IDENTIFIER]);
        $activity->saveQuietly();

        $this->info('Creata l\'attività «Alte vie» ('.self::IDENTIFIER.').');

        return $activity;
    }

    /**
     * Dà l'attività ai sentieri di `eligible()` e restituisce quelli toccati in questo lancio.
     *
     * Senza eventi sul pivot: l'observer riscriverebbe le icone dell'app su AWS a ogni riga. La
     * pubblicazione delle tracce toccate si fa una volta, dopo.
     *
     * Non serve `RecalculateSardegnaSentieriLayersJob`, che la regola dell'import chiede a chi
     * scrive attività fuori dal batch: nessun layer filtra su «Alte vie», perché
     * `sardegnasentieri:configure-layers` lega i layer ai termini del tipo di percorso. Un layer che
     * un giorno filtrasse su questa attività andrebbe ricalcolato.
     *
     * @return Collection<int, EcTrack>
     */
    private function assign(TaxonomyActivity $activity): Collection
    {
        $tracks = $this->eligible()->orderBy('id')->get();

        TaxonomyActivityable::withoutEvents(function () use ($tracks, $activity) {
            foreach ($tracks as $track) {
                $track->taxonomyActivities()->syncWithoutDetaching([$activity->id]);
            }
        });

        foreach ($tracks as $track) {
            $this->line($this->trackLine($track));
        }
        Log::info('forestas:assign-high-routes', ['assigned' => $tracks->pluck('id')->all()]);

        return $tracks;
    }

    /**
     * Porta le tracce toccate a lista, dettaglio, mappa e filtri dell'app. Ritorna falso se un
     * passo non è riuscito: gli altri vanno avanti, e il riepilogo li elenca.
     *
     * Prima `updated_at`: le app e gli export incrementali scelgono con quella data le tracce da
     * riscaricare, e né il pivot senza eventi né `jsonb_set` la toccano. Poi, per traccia, indice
     * Elasticsearch e file su AWS. Per app, una volta: le tile PBF, che portano le attività e su cui
     * la mappa dell'app filtra le linee; il `config.json`, dove nasce l'opzione del filtro;
     * l'`icons.json`, che altrimenti non avrebbe l'icona della nuova attività. Le tile si
     * rigenerano per l'app intera e non traccia per traccia: `GenerateEcTrackPBFBatch` accoda le
     * tile dallo zoom 7 al 14 del riquadro di ogni traccia, e sentieri vicini rigenererebbero molte
     * volte le stesse. È il job che parte anche quando si riordinano i layer.
     *
     * Il sito WordPress mostra le tracce dal primo rinnovo della sua copia: lo shard non lo può
     * far partire.
     *
     * @param  list<int>  $ids
     */
    private function publish(array $ids): bool
    {
        if ($ids === []) {
            return true;
        }

        DB::table('ec_tracks')->whereIn('id', $ids)->update(['updated_at' => now()]);
        $tracks = EcTrack::query()->whereIn('id', $ids)->orderBy('id')->get();
        $failures = [];

        foreach ($tracks as $track) {
            try {
                $track->searchable();
                UniqueUpdateEcTrackAwsJob::dispatch($track);
            } catch (Throwable $e) {
                $failures[] = "traccia {$track->id}: {$e->getMessage()}";
            }
        }

        $icons = app(AppIconsService::class);
        foreach ($tracks->pluck('app_id')->filter()->unique() as $appId) {
            $appId = (int) $appId;
            $steps = [
                'tile PBF' => function () use ($appId) {
                    DispatcherAppPbfsDebouncedJob::dispatch($appId);
                },
                'config.json' => function () use ($appId) {
                    UpdateAppConfigJob::dispatch($appId);
                },
                'icons.json' => function () use ($icons, $appId) {
                    $icons->writeIconsOnAws($appId);
                },
            ];
            foreach ($steps as $what => $step) {
                try {
                    $step();
                } catch (Throwable $e) {
                    $failures[] = "{$what} dell'app {$appId}: {$e->getMessage()}";
                }
            }
        }

        if ($failures !== []) {
            $this->error('Pubblicazione non riuscita: '.implode('; ', $failures));
            $this->line('Si ripara con: php artisan forestas:assign-high-routes --republish');
            Log::error('forestas:assign-high-routes: pubblicazione non riuscita', ['failures' => $failures]);

            return false;
        }

        $this->info("Tracce ripubblicate: {$tracks->count()}. Accodati file AWS, tile PBF e config.json; icons.json riscritto.");
        $this->warn('Sul sito compaiono al prossimo rinnovo della copia delle tracce, o subito con «Aggiorna ora».');

        return true;
    }

    private function trackLine(EcTrack $track): string
    {
        return "Alte vie a: {$track->id} ".$track->getTranslation('name', 'it', false);
    }
}
