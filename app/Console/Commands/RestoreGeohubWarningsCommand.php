<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\RelinkProximityJob;
use App\Models\EcPoi;
use App\Services\Import\SardegnaSentieriImportService;
use App\Services\InclusivityIconSet;
use App\Support\WarningPoi;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\TaxonomyPoiType;
use Wm\WmPackage\Models\TaxonomyPoiTypeable;
use Wm\WmPackage\Services\AppIconsService;
use Wm\WmPackage\Services\AppPoiOutputsService;
use Wm\WmPackage\Services\Models\EcPoiService;

/**
 * Riporta in Forestas i quattro avvisi puntuali che la redazione aveva su GeoHub (oc:9231).
 *
 * Su Drupal non c'erano, quindi l'import non li ha portati. I dati sono scritti qui, letti da GeoHub
 * il 28/12/2026: il command non chiama nessun servizio per averli. Un quinto POI con lo stesso type,
 * «Ponte tibetano sul rio Nuluttu», in Forestas c'è già e non si tocca: che il ponte non è
 * praticabile lo dice il 106278.
 *
 * Crea anche ciò che serve a mostrarli: l'icona nel set dello shard e il poi type «Avvertenze».
 *
 * Si può rilanciare. Gli id già riportati restano in `properties.restored_geohub_ids` del type, che
 * non esce verso app e sito: un avviso che la redazione ha cancellato perché risolto non ricompare, e
 * uno modificato resta com'è. Se si cancella il type l'elenco si perde.
 */
class RestoreGeohubWarningsCommand extends Command implements Isolatable
{
    protected $signature = 'forestas:restore-geohub-warnings
        {--dry-run : Elenca cosa creerebbe, senza scrivere}';

    protected $description = 'Riporta i quattro avvisi puntuali che la redazione aveva su GeoHub';

    private const NAME = ['it' => 'Avvertenze', 'en' => 'Warnings'];

    /** @var array<int, array{name: string, lon: float, lat: float, description: string}> */
    private const WARNINGS = [
        105639 => [
            'name' => 'Frana',
            'lon' => 8.379731923,
            'lat' => 39.374565946,
            'description' => 'Presenti delle piccole frane sul sentiero D 301 nei pressi della spiaggia di Cala Domestica',
        ],
        106276 => [
            'name' => 'Frana',
            'lon' => 8.903535,
            'lat' => 39.191115,
            'description' => 'Presenti frane, pietrame instabile e tratti esposti',
        ],
        105640 => [
            'name' => 'Vegetazione invadente',
            'lon' => 8.967131,
            'lat' => 40.176165,
            'description' => 'Alcuni tratti risultano non praticabili per la crescita della vegetazione',
        ],
        106278 => [
            'name' => 'Ponte Tibetano NON praticabile',
            'lon' => 9.261345863,
            'lat' => 39.780046602,
            'description' => 'Evitare i periodi di piena del Rio Nuluttu: non essendo attraversabile tramite il ponte tibetano, è possibile guadarlo solo con poca acqua',
        ],
    ];

    public function handle(InclusivityIconSet $iconSet): int
    {
        $type = $this->existingType();
        $missing = array_diff_key(self::WARNINGS, array_flip($this->restoredIds($type)));

        $this->info($type === null ? 'Type «Avvertenze»: da creare' : "Type «Avvertenze»: c'è già (id {$type->id})");
        foreach ($missing as $geohubId => $warning) {
            $this->line("Da creare: {$warning['name']} (GeoHub {$geohubId}) — {$warning['description']}");
        }
        $this->info('Avvisi da creare: '.count($missing));

        try {
            if ($this->option('dry-run')) {
                $this->info('Icone da aggiungere: '.(implode(', ', $iconSet->missing([WarningPoi::ICON])) ?: 'nessuna'));
                $this->warn('[dry-run] Nessuna scrittura.');

                return self::SUCCESS;
            }

            // Prima di tutto: senza il disegno gli avvisi uscirebbero senza triangolo.
            $iconSet->addMissing([WarningPoi::ICON]);
        } catch (RuntimeException $e) {
            $this->error("{$e->getMessage()}. Nessun avviso creato.");

            return self::FAILURE;
        }

        $app = App::findOrFail(SardegnaSentieriImportService::IMPORT_APP_ID);
        $pois = DB::transaction(fn () => $this->restore($app, $missing));
        $this->publish($app);

        foreach ($pois as $poi) {
            $this->line("Creato: POI {$poi->id}, {$poi->getTranslation('name', 'it')}");
        }

        return self::SUCCESS;
    }

    /** Anche quello che la redazione avesse creato in Nova, dove l'identifier nasce dal nome. */
    private function existingType(): ?TaxonomyPoiType
    {
        return TaxonomyPoiType::where('identifier', WarningPoi::IDENTIFIER)->first()
            ?? TaxonomyPoiType::where('identifier', 'avvertenze')->first();
    }

    /** @return list<int> */
    private function restoredIds(?TaxonomyPoiType $type): array
    {
        return array_values(array_unique([
            ...array_map('intval', $type->properties['restored_geohub_ids'] ?? []),
            ...EcPoi::query()->whereNotNull('properties->geohub_id')->pluck('properties')
                ->map(fn (array $properties) => (int) $properties['geohub_id'])->all(),
        ]));
    }

    /**
     * Senza eventi: job e file partono in `publish()`, dopo il commit e una volta sola.
     *
     * @param  array<int, array{name: string, lon: float, lat: float, description: string}>  $warnings
     * @return Collection<int, EcPoi>
     */
    private function restore(App $app, array $warnings): Collection
    {
        $type = $this->existingType() ?? new TaxonomyPoiType(['name' => self::NAME]);
        $type->identifier = WarningPoi::IDENTIFIER;
        $type->setAttribute('icon', $type->getAttribute('icon') ?: WarningPoi::ICON);
        $restored = array_unique([...$this->restoredIds($type), ...array_keys($warnings)]);
        sort($restored);
        $type->properties = [...($type->properties ?? []), 'restored_geohub_ids' => $restored];
        $type->saveQuietly();

        // L'autore è quello degli altri POI: serve a chi filtra i contenuti per utente.
        $authorId = EcPoi::query()->where('app_id', $app->id)->whereNotNull('user_id')
            ->groupBy('user_id')->orderByRaw('count(*) DESC')->value('user_id') ?? $app->user_id;

        return collect($warnings)->map(function (array $warning, int $geohubId) use ($app, $authorId, $type): EcPoi {
            $poi = new EcPoi([
                'name' => ['it' => $warning['name']],
                'app_id' => $app->id,
                'user_id' => $authorId,
                'global' => true,
                'properties' => ['geohub_id' => $geohubId, 'description' => ['it' => $warning['description']]],
                'geometry' => "SRID=4326;POINT Z({$warning['lon']} {$warning['lat']} 0)",
            ]);
            $poi->saveQuietly();
            TaxonomyPoiTypeable::withoutEvents(fn () => $poi->taxonomyPoiTypes()->attach($type->id));

            return $poi->fresh();
        })->values();
    }

    /**
     * Passa tutti i POI con `geohub_id`, cioè gli avvisi recuperati ancora presenti, non solo i nuovi: così
     * un lancio interrotto dopo averli creati si completa rilanciandolo. Per quelli già a posto i job non cambiano nulla.
     */
    private function publish(App $app): void
    {
        foreach (EcPoi::query()->whereNotNull('properties->geohub_id')->orderBy('id')->get() as $poi) {
            EcPoiService::make()->updateDataChain($poi);
            RelinkProximityJob::dispatch('poi', (int) $poi->id);
        }

        AppIconsService::make()->writeIconsOnAws((int) $app->id);
        AppPoiOutputsService::make()->dispatchRegeneration((int) $app->id);
    }
}
