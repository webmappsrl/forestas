<?php

namespace App\Services\Import;

use Wm\WmPackage\Models\TaxonomyActivity;
use Wm\WmPackage\Models\TaxonomyTerm;

/**
 * Carica sulle tassonomie l'immagine che il termine corrispondente ha su Sardegna Sentieri
 * (oc:9080).
 *
 * I dati arrivano da `SardegnaSentieriSource::getTaxonomy()`, cioè dalla stessa astrazione che usa
 * tutto l'import: una query propria sulla copia Drupal sarebbe un giro in più e, soprattutto,
 * sfuggirebbe alla fonte finta dei test, che finirebbero a scaricare dal sito vero (oc:8900).
 *
 * Due destinazioni, perché il legame con Drupal è scritto in due modi diversi:
 * - i termini di `taxonomy_terms` dichiarano il term id in `properties->source->drupal_tid`;
 * - le `TaxonomyActivity` si riconoscono dal `geohub_identifier` del termine Drupal, e più
 *   termini confluiscono nella stessa attività — nove per sette.
 *
 * La decisione di cosa caricare è separata dal caricamento, così si verifica senza toccare la
 * rete. L'URL è la chiave: un'immagine già presa da quell'indirizzo non si riscarica.
 */
class TaxonomyImageImporter
{
    /** La chiave con cui l'import marca un media preso da Sardegna Sentieri. */
    public const SOURCE_URL_PROPERTY = 'sardegnasentieri_source_url';

    public const COLLECTION = 'default';

    /**
     * I vocabolari Drupal dei termini di `taxonomy_terms`.
     *
     * @return list<string>
     */
    public function vocabularies(): array
    {
        return (array) config('forestas.sardegnasentieri.taxonomy_image_vocabularies', []);
    }

    /**
     * I vocabolari Drupal delle attività.
     *
     * @return list<string>
     */
    public function activityVocabularies(): array
    {
        return (array) config('forestas.sardegnasentieri.activity_image_vocabularies', []);
    }

    /**
     * Le immagini da caricare sui termini di `taxonomy_terms`.
     *
     * @param  array<int|string, array<string, mixed>>  $taxonomy  come lo dà `getTaxonomy()`
     * @return list<array{term: TaxonomyTerm, url: string}>
     */
    public function pending(array $taxonomy): array
    {
        $byUrl = [];

        foreach ($taxonomy as $tid => $row) {
            $url = $row['image_url'] ?? null;
            if (is_string($url) && $url !== '') {
                $byUrl[(string) $tid] = $url;
            }
        }

        if ($byUrl === []) {
            return [];
        }

        $terms = TaxonomyTerm::query()
            ->with('media')
            ->get()
            ->filter(fn (TaxonomyTerm $term) => isset($term->properties['source']['drupal_tid']))
            ->keyBy(fn (TaxonomyTerm $term) => (string) $term->properties['source']['drupal_tid']);

        $pending = [];

        foreach ($byUrl as $tid => $url) {
            $term = $terms->get($tid);

            if ($term === null || $this->alreadyTaken($term, $url)) {
                continue;
            }

            $pending[] = ['term' => $term, 'url' => $url];
        }

        return $pending;
    }

    /**
     * Le immagini da caricare sulle `TaxonomyActivity`.
     *
     * Quando più termini Drupal confluiscono nella stessa attività, vince quello il cui **nome**
     * coincide con l'identifier — «Hiking» per `hiking`, «Trekking» per `trekking` — e altrimenti
     * il primo per term id. Il nome è la scelta della redazione, e dice quale dei due termini è
     * davvero quell'attività.
     *
     * @param  array<int|string, array<string, mixed>>  $taxonomy  come lo dà `getTaxonomy()`
     * @return list<array{term: TaxonomyActivity, url: string}>
     */
    public function pendingActivities(array $taxonomy): array
    {
        $byIdentifier = [];

        foreach ($taxonomy as $tid => $row) {
            $identifier = $row['geohub_identifier'] ?? null;
            $url = $row['image_url'] ?? null;

            if (! is_string($identifier) || $identifier === '' || ! is_string($url) || $url === '') {
                continue;
            }

            $byIdentifier[$identifier][] = [
                'tid' => (int) $tid,
                'name' => $this->firstName($row['name'] ?? null),
                'url' => $url,
            ];
        }

        if ($byIdentifier === []) {
            return [];
        }

        $activities = TaxonomyActivity::query()
            ->whereIn('identifier', array_keys($byIdentifier))
            ->with('media')
            ->get()
            ->keyBy('identifier');

        $pending = [];

        foreach ($byIdentifier as $identifier => $candidates) {
            $activity = $activities->get($identifier);
            if ($activity === null) {
                continue;
            }

            usort($candidates, fn ($a, $b) => $a['tid'] <=> $b['tid']);
            $chosen = $this->chooseByName($candidates, $identifier);

            if ($this->alreadyTaken($activity, $chosen['url'])) {
                continue;
            }

            $pending[] = ['term' => $activity, 'url' => $chosen['url']];
        }

        return $pending;
    }

    /**
     * Carica l'immagine sulla tassonomia, che è un `TaxonomyTerm` o una `TaxonomyActivity`: le due
     * vivono in tabelle diverse ma hanno entrambe i media. Il media porta l'URL di provenienza,
     * che al giro successivo lo fa riconoscere come già preso.
     */
    public function import(TaxonomyTerm|TaxonomyActivity $term, string $url): void
    {
        $term->addMediaFromUrl($url)
            ->withCustomProperties([self::SOURCE_URL_PROPERTY => $url])
            ->toMediaCollection(self::COLLECTION);
    }

    /**
     * @param  list<array{tid: int, name: string, url: string}>  $candidates
     * @return array{tid: int, name: string, url: string}
     */
    private function chooseByName(array $candidates, string $identifier): array
    {
        foreach ($candidates as $candidate) {
            if ($this->normalizeName($candidate['name']) === $identifier) {
                return $candidate;
            }
        }

        return $candidates[0];
    }

    /**
     * Il nome del termine, in qualunque lingua: serve solo per il confronto con l'identifier.
     */
    private function firstName(mixed $name): string
    {
        if (is_string($name)) {
            return $name;
        }

        foreach (is_array($name) ? $name : [] as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function normalizeName(string $name): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($name)) ?? '', '-');
    }

    private function alreadyTaken(object $term, string $url): bool
    {
        return $term->getMedia(self::COLLECTION)
            ->contains(fn ($media) => ($media->custom_properties[self::SOURCE_URL_PROPERTY] ?? null) === $url);
    }
}
