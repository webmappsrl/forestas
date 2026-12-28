<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ProximityLinksService;
use App\Support\ProximityChange;
use App\Support\TrackPublisher;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Ricalcola i collegamenti per vicinanza dei contenuti già presenti (oc:9231).
 *
 * Da oc:9231 si ricalcolano da soli a ogni salvataggio. Il command serve per i POI e le tracce creati
 * o spostati in Nova prima, e per rifare un ricalcolo fallito (il log dice quale elemento).
 *
 * Ripubblica alla fine, e solo le tracce i cui collegamenti cambiano. Se si interrompe a metà, o se la
 * ripubblicazione fallisce, i collegamenti già riscritti al lancio dopo risultano a posto: per
 * ripubblicare comunque serve `--republish`.
 *
 * Prima di scrivere salva le due tabelle in `storage/app/private/proximity-links/`, perché i
 * collegamenti non hanno storia.
 */
class RelinkProximityCommand extends Command implements Isolatable
{
    protected $signature = 'forestas:relink-proximity
        {--dry-run : Elenca cosa cambierebbe, senza scrivere}
        {--poi=* : Solo questi POI; senza id passa tutti i POI e tutte le tracce}
        {--track=* : Solo queste tracce}
        {--republish : Ripubblica anche le tracce già a posto, dopo un lancio interrotto}';

    protected $description = 'Ricalcola i collegamenti per vicinanza fra POI e tracce già presenti';

    /** @var list<string> */
    private array $failures = [];

    /** @var array<int, true> */
    private array $toRepublish = [];

    private int $changed = 0;

    public function handle(ProximityLinksService $links): int
    {
        $write = ! $this->option('dry-run');
        $poiIds = array_map('intval', (array) $this->option('poi'));
        $trackIds = array_map('intval', (array) $this->option('track'));
        if ($poiIds === [] && $trackIds === []) {
            $poiIds = DB::table('ec_pois')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $trackIds = DB::table('ec_tracks')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        if ($write && ! $this->backup()) {
            $this->error('Copia dei collegamenti non riuscita: non ho cambiato nulla.');

            return self::FAILURE;
        }

        $this->relink('POI', $poiIds, fn (int $id) => $links->relinkPoi($id, $write));
        $this->relink('Traccia', $trackIds, fn (int $id) => $links->relinkTrack($id, $write));

        $ids = array_keys($this->toRepublish);
        sort($ids);
        $this->info("Elementi con collegamenti diversi: {$this->changed}. Tracce da ripubblicare: ".count($ids));

        if (! $write) {
            $this->warn('[dry-run] Nessuna scrittura.');
        } else {
            $this->failures = [...$this->failures, ...TrackPublisher::republishLinks($ids)];
        }

        foreach ($this->failures as $failure) {
            $this->error($failure);
        }
        if ($this->failures !== [] && $write) {
            $this->warn('Risolta la causa, rilancia con --republish.');
        }

        return $this->failures === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  list<int>  $ids
     * @param  Closure(int): ProximityChange  $relink
     */
    private function relink(string $label, array $ids, Closure $relink): void
    {
        foreach ($ids as $id) {
            try {
                $change = $relink($id);
            } catch (Throwable $e) {
                $this->failures[] = "{$label} {$id}: {$e->getMessage()}";

                continue;
            }

            if ($change->changed || $this->option('republish')) {
                $this->toRepublish += array_fill_keys($change->trackIds, true);
            }
            if ($change->changed) {
                $this->changed++;
                $this->line("{$label} {$id}: collegamenti diversi, tracce ".implode(', ', $change->trackIds));
            }
        }
    }

    private function backup(): bool
    {
        $path = 'proximity-links/'.now()->format('Ymd-His').'.json';
        $saved = Storage::disk('local')->put($path, (string) json_encode([
            'ec_poi_ec_track' => DB::table('ec_poi_ec_track')->get(),
            'ec_track_related_tracks' => DB::table('ec_track_related_tracks')->get(),
        ]));
        if ($saved) {
            $this->info("Copia dei collegamenti di prima: storage/app/private/{$path}");
        }

        return $saved;
    }
}
