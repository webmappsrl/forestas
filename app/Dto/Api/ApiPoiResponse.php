<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class ApiPoiResponse
{
    public function __construct(
        public string $id,
        /** @var array<string, string> Translatable {it: ..., en: ...} */
        public array $name,
        /** @var array<string, string>|null */
        public ?array $description,
        public ?string $addr_locality,
        public ?string $codice,
        /** @var list<array{uri: string, title: string}> Collegamenti esterni */
        public array $collegamenti,
        /** @var array<string, string>|null {it: [HTML], en: [HTML]} */
        public ?array $come_arrivare,
        public ?string $url,
        public ?string $updated_at,
        /** @var list<float> [lon, lat] or [lon, lat, ele] */
        public array $coordinates,
        public ApiTaxonomiesData $taxonomies,
        public ?ApiSardegnaImageData $immaginePrincipale,
        /** @var list<ApiSardegnaImageData> */
        public array $galleria,
        /** @var list<string> */
        public array $allegati,
        /** @var list<string> */
        public array $video,
        /** @var list<string> */
        public array $poi_correlati,
        /** @var array<string, mixed>|null */
        public ?array $ente_istituzione_societa,
        /** @var list<array{url: string, title: string}> Allegati da copiare nella media library, con il titolo di Drupal */
        public array $attachmentFiles = [],
        /** @var list<array{url: string, title: string}> Video caricati su Drupal (non quelli di YouTube) */
        public array $uploadedVideos = [],
        public ?string $created_at = null,
        /** @var list<string> nid dei percorsi citati da `field_sentieri_collegati` */
        public array $sentieri_collegati = [],
        /** @var list<string> nid degli itinerari citati da `field_itinerari_correlati` */
        public array $itinerari_correlati = [],
        /** Indirizzo completo della pagina inglese su Drupal, con `/en` (oc:9105) */
        public ?string $url_en = null,
    ) {}

    /**
     * Parse a GeoJSON Feature returned by GET /poi/{id}?_format=json
     *
     * @param  array<string, mixed>  $feature
     */
    public static function fromJson(array $feature): self
    {
        $props = $feature['properties'] ?? [];
        $coords = $feature['geometry']['coordinates'] ?? [];

        $galleria = [];
        if (isset($props['galleria']) && is_array($props['galleria'])) {
            foreach ($props['galleria'] as $row) {
                $img = ApiSardegnaImageData::tryFromMixed($row);
                if ($img !== null) {
                    $galleria[] = $img;
                }
            }
        }

        return new self(
            id: (string) ($props['id'] ?? ''),
            name: is_array($props['name'] ?? null) ? $props['name'] : ['it' => (string) ($props['name'] ?? '')],
            description: isset($props['description']) && is_array($props['description']) ? $props['description'] : null,
            addr_locality: self::optionalString($props['addr_locality'] ?? null),
            codice: self::optionalString($props['codice'] ?? null),
            collegamenti: is_array($props['collegamenti'] ?? null) ? array_values($props['collegamenti']) : [],
            come_arrivare: isset($props['come_arrivare']) && is_array($props['come_arrivare']) ? array_map(fn ($v) => is_array($v) ? implode('', $v) : (string) $v, $props['come_arrivare']) : null,
            url: self::optionalString($props['url'] ?? null),
            updated_at: isset($props['updated_at']) ? (string) $props['updated_at'] : null,
            coordinates: is_array($coords) ? array_values(array_map('floatval', $coords)) : [],
            taxonomies: ApiTaxonomiesData::fromArray(is_array($props['taxonomies'] ?? null) ? $props['taxonomies'] : []),
            immaginePrincipale: ApiSardegnaImageData::tryFromMixed($props['immagine_principale'] ?? null),
            galleria: $galleria,
            allegati: is_array($props['allegati'] ?? null) ? array_values($props['allegati']) : [],
            video: is_array($props['video'] ?? null) ? array_values($props['video']) : [],
            poi_correlati: is_array($props['poi_correlati'] ?? null) ? array_values(array_map('strval', $props['poi_correlati'])) : [],
            ente_istituzione_societa: isset($props['ente_istituzione_societa']) && is_array($props['ente_istituzione_societa']) ? $props['ente_istituzione_societa'] : null,
            attachmentFiles: self::namedFiles($props['attachment_files'] ?? null),
            uploadedVideos: self::namedFiles($props['uploaded_videos'] ?? null),
            created_at: isset($props['created_at']) ? (string) $props['created_at'] : null,
            sentieri_collegati: is_array($props['sentieri_collegati'] ?? null) ? array_values(array_map('strval', $props['sentieri_collegati'])) : [],
            itinerari_correlati: is_array($props['itinerari_correlati'] ?? null) ? array_values(array_map('strval', $props['itinerari_correlati'])) : [],
            url_en: self::optionalString($props['url_en'] ?? null),
        );
    }

    /**
     * Drupal a volte invia stringhe strutturate come array: non fare cast a (string).
     */
    private static function optionalString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_string($value) ? $value : null;
    }

    /**
     * @return list<array{url: string, title: string}>
     */
    private static function namedFiles(mixed $rows): array
    {
        $files = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && is_string($row['url'] ?? null)) {
                $files[] = ['url' => $row['url'], 'title' => (string) ($row['title'] ?? '')];
            }
        }

        return $files;
    }
}
