<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\SignageCodeExceptions;
use App\Support\TrackPublisher;
use App\Support\TrackRegistryCode;
use App\Support\TrackTitleCode;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Wm\WmPackage\TrailRegistry\Enums\TrailCodeOrigin;
use Wm\WmPackage\TrailRegistry\Enums\TrailCodeStatus;
use Wm\WmPackage\TrailRegistry\Models\TrailRegistryCode;
use Wm\WmPackage\TrailRegistry\TrailRegistryClasses;

/**
 * Toglie il codice del Catasto dai titoli delle tracce e lo scrive nel `ref` (oc:9160).
 *
 * I redattori scrivevano il codice in fondo al titolo, «Sos Nibberos - Monte Rasu (G 602E)», in ogni
 * lingua. Il codice sta nel registro (`trail_registry_codes`): qui si toglie dal titolo solo se
 * numero e variante sono quelli del registro, e nel `ref` si copiano area e numero. Un titolo che
 * finisce con un altro codice non si tocca e compare nell'elenco finale, da controllare a mano.
 *
 * Prima dei titoli entrano nel registro le 8 tracce con i cartelli sbagliati
 * (`SignageCodeExceptions`): si scrivono direttamente, perché il registro rifiuta un codice di un
 * settore in cui il sentiero non passa.
 *
 * Si lancia una volta per ambiente, dopo il deploy, prima con `--dry-run`. I valori di prima restano
 * in `storage/app/private/track-titles/`. Rilanciato non cambia nulla: da lì in poi il `ref` lo tiene
 * aggiornato `TrailRegistryCodeObserver`.
 */
class CleanTrackTitlesCommand extends Command implements Isolatable
{
    protected $signature = 'forestas:clean-track-titles
        {--dry-run : Mostra cosa cambierebbe, senza scrivere}
        {--republish : Ripubblica tutte le tracce con un codice, senza modificarle}';

    protected $description = 'Toglie dai titoli delle tracce il codice del Catasto e lo scrive nel ref';

    public function handle(): int
    {
        $codes = $this->activeCodes();
        if ($this->option('republish')) {
            if ($this->option('dry-run')) {
                $this->info("[dry-run] Tracce da ripubblicare: {$codes->count()}");

                return self::SUCCESS;
            }

            return $this->publish($codes->keys()->all());
        }

        $newCodes = $this->missingExceptions($codes);
        $codes = $codes->union($newCodes);
        [$changes, $toReview] = $this->changesFor($codes);

        if ($this->option('dry-run')) {
            $this->warn('[dry-run] Nessuna scrittura.');
            $this->showChanges($changes, $newCodes);
            $this->showTitlesToReview($toReview);

            return self::SUCCESS;
        }

        if ($changes === [] && $newCodes->isEmpty()) {
            $this->info('Niente da cambiare: titoli e ref sono già a posto.');
            $this->line('Se un lancio precedente si è interrotto prima della fine: php artisan forestas:clean-track-titles --republish');
            $this->showTitlesToReview($toReview);

            return self::SUCCESS;
        }

        if (! $this->savePreviousValues($changes, $newCodes)) {
            return self::FAILURE;
        }

        $this->apply($changes, $newCodes);
        $this->info("Codici aggiunti al registro: {$newCodes->count()}");
        $this->info('Titoli puliti: '.$this->countTitles($changes));
        $this->info('Ref scritti: '.$this->countRefs($changes));

        // Tutte, non solo le modificate: anche le altre devono ricevere il campo di ricerca e il
        // «Codice catastale» letti dal registro.
        $result = $this->publish($codes->keys()->all());
        $this->showTitlesToReview($toReview);

        return $result;
    }

    /** @return Collection<int, TrailRegistryCode> il codice di ogni traccia che ne ha uno, per id di traccia */
    private function activeCodes(): Collection
    {
        return TrailRegistryClasses::code()::query()
            ->whereNotNull('ec_track_id')
            ->whereIn('status', TrailCodeStatus::active())
            ->orderBy('ec_track_id')
            ->get()
            ->keyBy('ec_track_id')
            ->toBase();
    }

    /**
     * Le righe da aggiungere al registro per le tracce con i cartelli sbagliati, non ancora salvate.
     * Una traccia che ha già un codice si lascia stare: lo ha ricevuto dal registro, o da un lancio
     * precedente.
     *
     * @param  Collection<int, TrailRegistryCode>  $codes
     * @return Collection<int, TrailRegistryCode>
     */
    private function missingExceptions(Collection $codes): Collection
    {
        $tracks = DB::table('ec_tracks')
            ->whereIn(DB::raw("properties->>'sardegnasentieri_id'"), array_map(strval(...), array_keys(SignageCodeExceptions::CODES)))
            ->get(['id', DB::raw("properties->>'sardegnasentieri_id' AS nid")])
            ->keyBy('nid');

        $missing = collect();
        foreach (SignageCodeExceptions::CODES as $nid => [$fullCode]) {
            $trackId = $tracks->get($nid)?->id;
            if ($trackId === null) {
                $this->warn("{$fullCode}: nessuna traccia con nid {$nid}");

                continue;
            }
            if ($codes->has($trackId)) {
                continue;
            }

            $columns = TrackRegistryCode::columns($fullCode);
            $owner = TrailRegistryClasses::code()::query()->where($columns)->whereIn('status', TrailCodeStatus::active())->first();
            if ($owner !== null) {
                $holder = $owner->ec_track_id === null ? "dell'istanza {$owner->trail_application_id}" : "della traccia {$owner->ec_track_id}";
                $this->warn("{$fullCode} è già {$holder}: la traccia {$trackId} resta senza codice");

                continue;
            }

            $class = TrailRegistryClasses::code();
            $missing[$trackId] = new $class([
                ...$columns,
                'status' => TrailCodeStatus::Assigned,
                'origin' => TrailCodeOrigin::Nome,
                'taxonomy_where_id' => $this->sectorId($columns),
                'ec_track_id' => $trackId,
            ]);
        }

        return $missing;
    }

    /**
     * Il settore nominato dal codice, cercato per `full_code` perché l'id cambia fra gli ambienti.
     *
     * @param  array{region: string, province: string, area: string, sector: string, number: int, variant: string}  $columns
     */
    private function sectorId(array $columns): ?int
    {
        return DB::table('taxonomy_wheres')
            ->where(DB::raw("properties->>'source'"), 'osm2cai')
            ->where(DB::raw("properties->>'full_code'"), $columns['region'].$columns['province'].$columns['area'].$columns['sector'])
            ->value('id');
    }

    /**
     * Cosa cambia su ogni traccia, senza scrivere, e i titoli che finiscono con un codice diverso da
     * quello del registro.
     *
     * @param  Collection<int, TrailRegistryCode>  $codes
     * @return array{0: list<array{id: int, nid: ?string, raw_name: string, name: array<string, ?string>, titles: array<string, string>, ref: ?string, new_ref: string}>, 1: list<array{int, string, string, string}>}
     */
    private function changesFor(Collection $codes): array
    {
        $tracks = DB::table('ec_tracks')
            ->whereIn('id', $codes->keys())
            ->orderBy('id')
            ->get(['id', 'name', DB::raw("properties->>'ref' AS ref"), DB::raw("properties->>'sardegnasentieri_id' AS nid")]);

        $changes = [];
        $toReview = [];
        foreach ($tracks as $track) {
            $code = $codes[$track->id];
            $name = json_decode($track->name, true, flags: JSON_THROW_ON_ERROR);
            $titles = [];
            foreach ($name as $locale => $title) {
                $clean = TrackTitleCode::strip((string) $title, $code->sector.$code->label);
                if ($clean !== null) {
                    $titles[$locale] = $clean;
                } elseif (TrackTitleCode::endsWithCode((string) $title)) {
                    $toReview[] = [(int) $track->id, $locale, $title, TrackRegistryCode::full($code)];
                }
            }

            $newRef = TrackRegistryCode::short($code);
            if ($titles !== [] || $track->ref !== $newRef) {
                $changes[] = [
                    'id' => (int) $track->id,
                    'nid' => $track->nid,
                    'raw_name' => $track->name,
                    'name' => $name,
                    'titles' => $titles,
                    'ref' => $track->ref,
                    'new_ref' => $newRef,
                ];
            }
        }

        return [$changes, $toReview];
    }

    /**
     * I valori di prima, per poter tornare indietro. `storage/` non è tracciata: il file resta dopo i
     * deploy.
     */
    private function savePreviousValues(array $changes, Collection $newCodes): bool
    {
        $path = 'track-titles/'.now()->format('Y-m-d_His').'.json';
        $content = json_encode([
            'tracks' => array_map(fn (array $change) => [
                'id' => $change['id'],
                'sardegnasentieri_id' => $change['nid'],
                'name' => $change['name'],
                'ref' => $change['ref'],
            ], $changes),
            'added_codes' => $newCodes->map(TrackRegistryCode::full(...))->values()->all(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if (! Storage::disk('local')->put($path, $content)) {
            $this->error("Valori di prima non salvati in {$path}: nessuna modifica fatta.");

            return false;
        }

        $this->info('Valori di prima salvati in '.Storage::disk('local')->path($path));

        return true;
    }

    /**
     * Codici, titoli e `ref` insieme o niente. I codici si salvano senza eventi: l'observer
     * ripubblicherebbe le tracce una per una, prima dei titoli.
     */
    private function apply(array $changes, Collection $newCodes): void
    {
        DB::transaction(function () use ($changes, $newCodes) {
            TrailRegistryCode::withoutEvents(fn () => $newCodes->each->save());

            foreach ($changes as $change) {
                if ($change['titles'] !== []) {
                    $this->writeTitles($change);
                }
                TrackRegistryCode::syncRef($change['id']);
            }
        });
    }

    /** Scrive solo se il titolo è ancora quello letto: una modifica fatta in Nova nel frattempo non si perde. */
    private function writeTitles(array $change): void
    {
        $written = DB::table('ec_tracks')
            ->where('id', $change['id'])
            ->where('name', $change['raw_name'])
            ->update(['name' => json_encode([...$change['name'], ...$change['titles']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);

        if ($written === 0) {
            throw new RuntimeException("Il titolo della traccia {$change['id']} è cambiato durante il lancio: nessuna modifica fatta, rilanciare.");
        }
    }

    /** @param  list<int>  $trackIds */
    private function publish(array $trackIds): int
    {
        $failures = TrackPublisher::publish($trackIds);
        if ($failures !== []) {
            $this->error('Pubblicazione non riuscita: '.implode('; ', $failures));
            $this->line('Si ripara con: php artisan forestas:clean-track-titles --republish');
            Log::error('forestas:clean-track-titles: pubblicazione non riuscita', ['failures' => $failures]);

            return self::FAILURE;
        }

        $this->info('Tracce ripubblicate: '.count($trackIds));

        return self::SUCCESS;
    }

    private function showChanges(array $changes, Collection $newCodes): void
    {
        foreach ($changes as $change) {
            foreach ($change['titles'] as $locale => $title) {
                $this->line("{$change['id']} {$locale}: {$change['name'][$locale]} → {$title}");
            }
            if ($change['ref'] !== $change['new_ref']) {
                $this->line("{$change['id']} ref: ".($change['ref'] ?? '(vuoto)')." → {$change['new_ref']}");
            }
        }

        $this->info("Codici da aggiungere al registro: {$newCodes->count()}");
        $this->info('Titoli da pulire: '.$this->countTitles($changes));
        $this->info('Ref da scrivere: '.$this->countRefs($changes));
    }

    private function showTitlesToReview(array $toReview): void
    {
        if ($toReview === []) {
            return;
        }

        $this->warn('Titoli da controllare a mano: '.count($toReview));
        $this->table(['Traccia', 'Lingua', 'Titolo', 'Codice nel registro'], $toReview);
    }

    private function countTitles(array $changes): string
    {
        $titles = array_sum(array_map(fn (array $change) => count($change['titles']), $changes));
        $tracks = count(array_filter($changes, fn (array $change) => $change['titles'] !== []));

        return "{$titles} su {$tracks} tracce";
    }

    private function countRefs(array $changes): int
    {
        return count(array_filter($changes, fn (array $change) => $change['ref'] !== $change['new_ref']));
    }
}
