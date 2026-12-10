<?php

declare(strict_types=1);

namespace App\Dto\Import;

use App\Dto\Api\ApiTrackResponse;

readonly class ForestasTrackData
{
    public function __construct(
        public string $source_id,
        public array $allegati,
        public array $video,
        public array $gpx,
        public ?string $url,
        public ?string $created_at,
        public ?string $updated_at,
        public array $zona_geografica,
        public ?string $codice,
        public ?string $data_rilievo,
        public ?array $info_utili,
        public bool $skip_dem_jobs = true,
        public ?string $url_en = null,
    ) {}

    public static function fromApiResponse(int $externalId, ApiTrackResponse $response): self
    {
        return new self(
            source_id: (string) $externalId,
            allegati: $response->allegati,
            video: $response->video,
            gpx: $response->gpx,
            url: $response->url,
            created_at: $response->created_at,
            updated_at: $response->updated_at,
            zona_geografica: $response->taxonomies->zona_geografica,
            codice: $response->codice,
            data_rilievo: $response->data_rilievo,
            info_utili: $response->info_utili,
            url_en: $response->url_en,
        );
    }

    public function toArray(): array
    {
        return [
            'source_id' => $this->source_id,
            'allegati' => self::listToAssoc($this->allegati),
            'video' => self::listToAssoc($this->video),
            'gpx' => self::listToAssoc($this->gpx),
            'url' => $this->url,
            // Solo se c'è (oc:9105), come nei POI, il cui `forestas` salvato finisce così com'è
            // in `pois.geojson`. L'import sostituisce `forestas` per intero, quindi un alias
            // inglese sparito non resta.
            ...($this->url_en === null ? [] : ['url_en' => $this->url_en]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'zona_geografica' => self::listToAssoc($this->zona_geografica),
            'info_utili' => $this->info_utili,
            'skip_dem_jobs' => $this->skip_dem_jobs,
        ];
    }

    /**
     * @param  list<mixed>  $list
     * @return array<string, mixed>
     */
    private static function listToAssoc(array $list): array
    {
        if (empty($list)) {
            return [];
        }

        $result = [];
        foreach ($list as $i => $value) {
            $result[(string) $i] = $value;
        }

        return $result;
    }
}
