<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;
use Wm\WmPackage\Services\StorageService;

/**
 * Lo storage del package, con gli enti nel testo di ricerca dei POI (oc:9228).
 *
 * Il `searchable` dei POI lo calcola il package con il proprio modello, quindi forestas non può
 * estenderlo come fa per i percorsi. Interviene quando `pois.geojson` si salva: `App::BuildPoisGeojson()`
 * chiama `StorageService::make()`, che passa dal container, e `AppServiceProvider` registra questa classe.
 */
class ForestasStorageService extends StorageService
{
    public function storePois(int $appId, string $contents): string|false
    {
        return parent::storePois($appId, $this->withEntes($contents));
    }

    /**
     * Aggiunge gli enti al `searchable` di ogni POI. Se qualcosa non riesce il contenuto resta quello
     * del package: senza gli enti la ricerca perde qualche risultato, senza il file la mappa e il sito
     * perdono i POI.
     */
    private function withEntes(string $contents): string
    {
        try {
            // Oggetti e non array: un `{}` riletto come array tornerebbe `[]`.
            $collection = json_decode($contents, false, flags: JSON_THROW_ON_ERROR);
            $texts = app(EnteSearchTextService::class)->forPois($this->poiIds($collection->features));

            foreach ($collection->features as $feature) {
                $text = $texts[(int) ($feature->properties->id ?? 0)] ?? '';
                if ($text !== '') {
                    $feature->properties->searchable = trim(($feature->properties->searchable ?? '').' '.$text);
                }
            }

            return json_encode($collection, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            Log::error("Enti non aggiunti al testo di ricerca dei POI, pois.geojson è scritto senza: {$e->getMessage()}");

            return $contents;
        }
    }

    /**
     * @param  array<int, object>  $features
     * @return list<int>
     */
    private function poiIds(array $features): array
    {
        return array_values(array_filter(array_map(
            fn (object $feature): int => (int) ($feature->properties->id ?? 0),
            $features
        )));
    }
}
