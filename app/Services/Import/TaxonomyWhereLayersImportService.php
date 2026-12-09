<?php

declare(strict_types=1);

namespace App\Services\Import;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Wm\WmPackage\Models\App;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\TaxonomyWhere;
use Wm\WmPackage\Services\GeometryComputationService;

class TaxonomyWhereLayersImportService
{
    private const CONFIG_URL = 'https://wmfe.s3.eu-central-1.amazonaws.com/geohub/conf/32.json';

    /** Fonte delle aree catastali: la usano anche il filtro Nova e l'action delle catastali. */
    public const SOURCE_KEY = 'geohub_conf_32';

    /**
     * Fonte delle aree geografiche (oc:9001): distinta da quella delle catastali, così sito e app
     * distinguono i due insiemi con un dato e non dal nome.
     */
    public const GEOGRAPHIC_AREAS_SOURCE_KEY = 'geohub_conf_32_geographic_areas';

    /**
     * Media di Geohub: `properties.url` è l'indirizzo della foto originale, mentre `32.json`
     * indica quasi sempre la miniatura 400×200 (oc:9105).
     */
    private const GEOHUB_MEDIA_URL = 'https://geohub.webmapp.it/api/ec/media/';

    /**
     * Foto originali già chieste a Geohub in questo giro, per id del media: più aree possono
     * avere la stessa foto. Si svuota a ogni `import()`, perché il service vive quanto il worker.
     *
     * @var array<string, string|null>
     */
    private array $originalImageUrls = [];

    /** Geojson di Geohub per ogni fonte: i poligoni portano il `layer_id` del layer in `32.json`. */
    private const GEOJSON_URLS = [
        self::SOURCE_KEY => 'https://geohub.webmapp.it/api/export/taxonomy/geojson/32/AreeCatastaliconLayers.geojson',
        self::GEOGRAPHIC_AREAS_SOURCE_KEY => 'https://geohub.webmapp.it/api/export/taxonomy/geojson/32/AreeGeograficheConLayers.geojson',
    ];

    /**
     * @return array{
     *   created:int,
     *   updated:int,
     *   skipped_missing_layer_id:int,
     *   skipped_missing_match:int,
     *   skipped_invalid_geometry:int,
     *   errors:int,
     *   synced_tracks:int
     * }
     */
    public function import(?int $appId = null, string $sourceKey = self::SOURCE_KEY): array
    {
        $geojsonUrl = self::GEOJSON_URLS[$sourceKey]
            ?? throw new \InvalidArgumentException("Fonte delle aree sconosciuta: {$sourceKey}");

        $counters = [
            'created' => 0,
            'updated' => 0,
            'skipped_missing_layer_id' => 0,
            'skipped_missing_match' => 0,
            'skipped_invalid_geometry' => 0,
            'errors' => 0,
            'synced_tracks' => 0,
        ];

        $geojson = $this->fetchJson($geojsonUrl);
        $config = $this->fetchJson(self::CONFIG_URL);
        $layersById = $this->indexLayersById($config['MAP']['layers'] ?? []);
        $features = $geojson['features'] ?? [];

        $appUserId = $this->resolveAppUserId($appId);
        $this->originalImageUrls = [];

        foreach ($features as $feature) {
            if (! is_array($feature)) {
                $counters['errors']++;

                continue;
            }

            $layerId = $feature['properties']['layer_id'] ?? null;
            if ($layerId === null || $layerId === '') {
                $counters['skipped_missing_layer_id']++;

                continue;
            }

            $externalLayerId = (string) $layerId;
            $layer = $layersById[$externalLayerId] ?? null;
            if (! is_array($layer)) {
                $counters['skipped_missing_match']++;

                continue;
            }

            $geometry = $feature['geometry'] ?? null;
            if (! is_array($geometry)) {
                $counters['skipped_invalid_geometry']++;

                continue;
            }

            $name = $this->extractTranslatedName($layer['title'] ?? null)
                ?? $this->extractTranslatedName($layer['name'] ?? null)
                ?? ['it' => $externalLayerId, 'en' => $externalLayerId];

            $featureImage = is_string($layer['feature_image'] ?? null) ? $layer['feature_image'] : null;
            $originalImage = $this->originalImageUrl($featureImage);

            $propertiesPayload = array_filter([
                'source' => $sourceKey,
                'external_layer_id' => $externalLayerId,
                // Backward-friendly alias in case old data/scripts already read "layer_id".
                'layer_id' => $externalLayerId,
                'title' => $layer['title'] ?? null,
                'subtitle' => $layer['subtitle'] ?? null,
                'description' => $layer['description'] ?? null,
                // L'originale di Geohub; se Geohub non lo dà, la foto indicata da `32.json` (oc:9105).
                'feature_image' => $originalImage ?? $layer['feature_image'] ?? null,
                'layer_name' => $layer['name'] ?? null,
            ], static fn ($value) => $value !== null);

            try {
                // Una transazione per area: se PostGIS rifiuta la geometria, l'area non resta
                // creata senza geometria, e l'errore non aborta la transazione di chi chiama
                // (Postgres 25P02), che farebbe fallire anche il ricollegamento delle tracce (oc:9001).
                [$outcome, $taxonomyWhere] = DB::transaction(function () use ($sourceKey, $externalLayerId, $name, $propertiesPayload, $appUserId, $geometry): array {
                    $taxonomyWhere = $this->findExisting($sourceKey, $externalLayerId);
                    if ($taxonomyWhere) {
                        $taxonomyWhere->update([
                            'name' => $name,
                            'properties' => array_merge($taxonomyWhere->properties ?? [], $propertiesPayload),
                        ]);
                        $outcome = 'updated';
                    } else {
                        $taxonomyWhere = TaxonomyWhere::create([
                            'name' => $name,
                            'properties' => $propertiesPayload,
                        ]);
                        $outcome = 'created';
                    }

                    $this->assignTaxonomyUser($taxonomyWhere, $appUserId);
                    $this->updateGeometry($taxonomyWhere->id, $geometry);

                    return [$outcome, $taxonomyWhere];
                });
                $counters[$outcome]++;

                // Fuori dalla transazione dell'area: lo scaricamento non la tiene aperta, e un suo
                // errore lascia la foto di oggi senza toccare l'area. Con l'action Nova delle
                // catastali resta comunque dentro la transazione dell'action.
                if ($originalImage !== null) {
                    $this->syncLayerImages($taxonomyWhere, $originalImage);
                }
            } catch (\Throwable $e) {
                // Senza questa riga l'area mancava dallo shard e l'import finiva senza errori: nel
                // giro notturno nessuno guarda i contatori (oc:9001).
                Log::channel('import')->error('Area non importata', [
                    'source' => $sourceKey,
                    'layer_id' => $externalLayerId,
                    'name' => $name['it'] ?? reset($name),
                    'error' => $e->getMessage(),
                ]);
                $counters['errors']++;
            }
        }

        // Chiamata su tutti i sentieri: un sentiero senza intersezioni locali conserva
        // il taxonomy_where che aveva, invece di vederlo azzerato (wm-package oc:8487).
        $counters['synced_tracks'] = GeometryComputationService::make()->syncTaxonomyWhere(
            config('wm-package.ec_track_model', EcTrack::class)
        );

        Log::channel('import')->info('Import delle aree completato', ['source' => $sourceKey] + $counters);

        return $counters;
    }

    /**
     * L'indirizzo della foto originale su Geohub, dall'id del media scritto nell'indirizzo che
     * dà `32.json`: `EcMedia/Resize/400x200/<id>_400x200.jpg`, o già `EcMedia/<id>.jpg`. Un nome
     * senza id (in `32.json` ce ne sono) non fa chiamate. Null se Geohub non risponde o non lo
     * dà: l'area tiene la foto di `32.json`.
     */
    private function originalImageUrl(?string $featureImage): ?string
    {
        if ($featureImage === null || ! preg_match('#/EcMedia/(?:Resize/\d+x\d+/)?(\d+)(?:_\d+x\d+)?\.[a-z]+$#i', $featureImage, $matches)) {
            return null;
        }

        $mediaId = $matches[1];
        if (array_key_exists($mediaId, $this->originalImageUrls)) {
            return $this->originalImageUrls[$mediaId];
        }

        $url = null;
        try {
            $response = Http::timeout(10)->get(self::GEOHUB_MEDIA_URL.$mediaId);
            $candidate = $response->successful() ? $response->json('properties.url') : null;
            $url = is_string($candidate) && trim($candidate) !== '' ? trim($candidate) : null;
            $reason = $response->successful() ? 'risposta senza properties.url' : "HTTP {$response->status()}";
        } catch (\Throwable $e) {
            $reason = $e->getMessage();
        }

        if ($url === null) {
            Log::channel('import')->warning('Foto originale dell\'area non trovata su Geohub: resta quella di 32.json', [
                'media_id' => $mediaId,
                'feature_image' => $featureImage,
                'reason' => $reason,
            ]);
        }

        return $this->originalImageUrls[$mediaId] = $url;
    }

    /**
     * La foto dei layer collegati all'area diventa l'originale (oc:9105). Il media ha la forma
     * di `LayerService::syncFeatureImageFromTaxonomyWhere()` del package, con cui nascono i layer
     * dalle aree: collection `default`, nome `feature_image_<id area>` e l'indirizzo d'origine in
     * `source_feature_image_url`, che dice se la foto è già quella.
     *
     * Si toccano solo le foto nate dall'area (`source_taxonomy_where_id`): un layer con davanti una
     * foto caricata a mano in Nova resta com'è, perché è quella che `config.json` mostra e l'ha
     * scelta un operatore (sui layer catastali 1–3 del DB locale è così). La foto nuova prende il
     * posto di quella vecchia, che si cancella solo dopo lo scaricamento: un errore lascia la foto
     * di oggi.
     */
    private function syncLayerImages(TaxonomyWhere $taxonomyWhere, string $imageUrl): void
    {
        $layers = Layer::query()
            ->whereHas('taxonomyWheres', fn ($query) => $query->whereKey($taxonomyWhere->id))
            ->get();

        foreach ($layers as $layer) {
            $first = $layer->getFirstMedia('default');
            if ($first !== null && ! $this->isAreaImage($first, $taxonomyWhere)) {
                continue;
            }
            if ($first?->getCustomProperty('source_feature_image_url') === $imageUrl) {
                continue;
            }

            try {
                $media = $layer->addMediaFromUrl($imageUrl)
                    ->usingName('feature_image_'.$taxonomyWhere->id)
                    ->usingFileName('feature-image-'.$taxonomyWhere->id.'-'.Str::random(6).'.jpg')
                    ->withCustomProperties([
                        'source_feature_image_url' => $imageUrl,
                        'source_taxonomy_where_id' => $taxonomyWhere->id,
                    ])
                    ->toMediaCollection('default');

                if ($first !== null) {
                    $media->order_column = $first->order_column;
                    $media->save();
                }

                $layer->media()
                    ->where('collection_name', 'default')
                    ->whereKeyNot($media->getKey())
                    ->get()
                    ->filter(fn (Media $old) => $this->isAreaImage($old, $taxonomyWhere))
                    ->each(fn (Media $old) => $old->delete());
            } catch (\Throwable $e) {
                Log::channel('import')->warning('Foto dell\'area non aggiornata nel layer: resta quella di oggi', [
                    'taxonomy_where_id' => $taxonomyWhere->id,
                    'layer_id' => $layer->id,
                    'feature_image' => $imageUrl,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /** Una foto che il layer ha preso dall'area, non una caricata a mano in Nova. */
    private function isAreaImage(Media $media, TaxonomyWhere $taxonomyWhere): bool
    {
        return (string) $media->getCustomProperty('source_taxonomy_where_id') === (string) $taxonomyWhere->id;
    }

    private function fetchJson(string $url): array
    {
        $response = Http::timeout(60)->get($url);
        if (! $response->successful()) {
            throw new \RuntimeException("Errore HTTP {$response->status()} su {$url}");
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new \RuntimeException("Payload JSON non valido su {$url}");
        }

        return $json;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function indexLayersById(mixed $layers): array
    {
        $indexed = [];
        if (! is_array($layers)) {
            return $indexed;
        }

        foreach ($layers as $layer) {
            if (! is_array($layer)) {
                continue;
            }

            $id = $layer['id'] ?? null;
            if ($id === null || $id === '') {
                continue;
            }

            $indexed[(string) $id] = $layer;
        }

        return $indexed;
    }

    private function findExisting(string $sourceKey, string $externalLayerId): ?TaxonomyWhere
    {
        return TaxonomyWhere::query()
            ->whereRaw(
                "(properties->>'source' = ?) AND ((properties->>'external_layer_id' = ?) OR (properties->>'layer_id' = ?))",
                [$sourceKey, $externalLayerId, $externalLayerId]
            )
            ->first();
    }

    /**
     * @param  array<string, mixed>  $geometry
     */
    private function updateGeometry(int $taxonomyWhereId, array $geometry): void
    {
        $geometryJson = json_encode($geometry, JSON_UNESCAPED_UNICODE);
        if ($geometryJson === false) {
            throw new \RuntimeException('Impossibile serializzare la geometria.');
        }

        DB::statement(
            'UPDATE taxonomy_wheres SET geometry = ST_GeomFromGeoJSON(?) WHERE id = ?',
            [$geometryJson, $taxonomyWhereId]
        );
    }

    /**
     * @return array<string, string>|null
     */
    private function extractTranslatedName(mixed $value): ?array
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return null;
            }

            // Some upstream payloads contain JSON serialized as string.
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $normalized = $this->normalizeTranslations($decoded);
                if ($normalized !== []) {
                    return $normalized;
                }
            }

            return ['it' => $trimmed, 'en' => $trimmed];
        }

        if (is_array($value)) {
            $normalized = $this->normalizeTranslations($value);
            if ($normalized !== []) {
                return $normalized;
            }
        }

        return null;
    }

    /**
     * @param  array<mixed>  $value
     * @return array<string, string>
     */
    private function normalizeTranslations(array $value): array
    {
        $normalized = [];
        foreach (['it', 'en', 'de', 'fr', 'es'] as $lang) {
            if (isset($value[$lang]) && is_string($value[$lang]) && trim($value[$lang]) !== '') {
                $normalized[$lang] = trim($value[$lang]);
            }
        }

        if ($normalized === []) {
            foreach ($value as $candidate) {
                if (is_string($candidate) && trim($candidate) !== '') {
                    $label = trim($candidate);
                    $normalized['it'] = $label;
                    $normalized['en'] = $label;
                    break;
                }
            }
        }

        if (isset($normalized['it']) && ! isset($normalized['en'])) {
            $normalized['en'] = $normalized['it'];
        }
        if (isset($normalized['en']) && ! isset($normalized['it'])) {
            $normalized['it'] = $normalized['en'];
        }

        return $normalized;
    }

    private function resolveAppUserId(?int $appId): ?int
    {
        $app = null;

        if ($appId !== null) {
            $app = App::query()->find($appId);
        } elseif (App::query()->count() === 1) {
            $app = App::query()->first();
        }

        if (! $app instanceof App || empty($app->user_id)) {
            return null;
        }

        return (int) $app->user_id;
    }

    private function assignTaxonomyUser(TaxonomyWhere $taxonomyWhere, ?int $userId): void
    {
        if ($userId === null || ! Schema::hasColumn($taxonomyWhere->getTable(), 'user_id')) {
            return;
        }

        $taxonomyWhere->forceFill(['user_id' => $userId])->saveQuietly();
    }
}
