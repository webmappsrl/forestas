<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EcTrack;
use App\Models\Ente;
use App\Support\DeletedFromSource;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Wm\WmPackage\Models\EcPoi;

/**
 * Il testo degli enti che entra nella ricerca di percorsi e POI (oc:9228): cercando «Comune di
 * Esterzili» escono anche i percorsi che gestisce e i POI legati a lui o a quei percorsi.
 *
 * Di un percorso contano solo gli enti gestori. Di un POI contano gli enti collegati direttamente,
 * con qualsiasi ruolo, e i gestori dei percorsi a cui è associato. Un ente sparito da Drupal non
 * conta mai, e nemmeno una riga di `enteables` rimasta senza il suo ente.
 *
 * I due formati sono diversi perché li leggono due ricerche diverse. L'analyzer dell'indice dei
 * percorsi legge `{it:Comune` come una parola sola, `it:comune`: lì i nomi vanno scritti semplici.
 * Il plugin del sito, che cerca i POI in `pois.geojson`, legge solo i gruppi `{it:…,en:…}`.
 */
class EnteSearchTextService
{
    /** Una sigla con i punti: almeno due gruppi di una o due lettere, come `Fo.Re.S.T.A.S.`. */
    private const DOTTED_ACRONYM = '/(?<![\p{L}.])(?:\p{L}{1,2}\.){2,}\p{L}{0,2}(?!\p{L})/u';

    /** I nomi dei gestori del percorso in tutte le lingue, o una stringa vuota. */
    public function forTrack(int $trackId): string
    {
        $managers = DB::table('enteables')
            ->select('ente_id')
            ->where('enteable_type', EcTrack::class)
            ->where('enteable_id', $trackId)
            ->where('ruolo', Ente::MANAGER_ROLE);

        return Ente::query()->active()->whereIn('id', $managers)->orderBy('id')->get()
            ->flatMap(fn (Ente $ente): array => array_values($this->names($ente)))
            ->unique()
            ->implode(' ');
    }

    /**
     * I gruppi `{it:…,en:…}` degli enti di ogni POI; i POI senza enti non compaiono.
     *
     * @param  list<int>  $poiIds
     * @return array<int, string>
     */
    public function forPois(array $poiIds): array
    {
        $throughTracks = DB::table('ec_poi_ec_track')
            ->join('ec_tracks', 'ec_tracks.id', '=', 'ec_poi_ec_track.ec_track_id')
            ->join('enteables', fn (JoinClause $join) => $join
                ->on('enteables.enteable_id', '=', 'ec_tracks.id')
                ->where('enteables.enteable_type', EcTrack::class)
                ->where('enteables.ruolo', Ente::MANAGER_ROLE))
            ->whereIn('ec_poi_ec_track.ec_poi_id', $poiIds)
            ->whereRaw(DeletedFromSource::notDeletedSql('ec_tracks'))
            ->select('ec_poi_ec_track.ec_poi_id as poi_id', 'enteables.ente_id');

        // `union` toglie i doppioni: lo stesso ente può arrivare al POI da più percorsi.
        $links = DB::table('enteables')
            ->where('enteable_type', EcPoi::class)
            ->whereIn('enteable_id', $poiIds)
            ->select('enteable_id as poi_id', 'ente_id')
            ->union($throughTracks)
            ->get();

        $groups = Ente::query()->active()->whereIn('id', $links->pluck('ente_id')->unique())->get()
            ->mapWithKeys(fn (Ente $ente): array => [(int) $ente->id => $this->translationGroup($ente)])
            ->filter();

        $texts = [];
        foreach ($links->sortBy('ente_id') as $link) {
            if ($groups->has((int) $link->ente_id)) {
                $texts[(int) $link->poi_id][] = $groups->get((int) $link->ente_id);
            }
        }

        return array_map(fn (array $parts): string => implode(' ', $parts), $texts);
    }

    private function translationGroup(Ente $ente): string
    {
        $parts = [];
        foreach ($this->names($ente) as $locale => $name) {
            $parts[] = "{$locale}:{$name}";
        }

        return $parts === [] ? '' : '{'.implode(',', $parts).'}';
    }

    /**
     * Il nome dell'ente per lingua, pronto per la ricerca.
     *
     * @return array<string, string>
     */
    private function names(Ente $ente): array
    {
        return array_filter(array_map(
            fn (mixed $name): string => $this->searchableName((string) $name),
            $ente->getTranslations('name')
        ));
    }

    /**
     * Senza i caratteri che romperebbero i gruppi `{it:…}`, e con le sigle scritte anche senza punti:
     * chi cerca «Forestas» deve trovare «Agenzia Fo.Re.S.T.A.S.».
     */
    private function searchableName(string $name): string
    {
        $name = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', str_replace(['"', '\\', '{', '}'], '', $name)));
        preg_match_all(self::DOTTED_ACRONYM, $name, $matches);
        $acronyms = array_map(fn (string $acronym): string => str_replace('.', '', $acronym), $matches[0]);

        return implode(' ', [$name, ...array_unique($acronyms)]);
    }
}
