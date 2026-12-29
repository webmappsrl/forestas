<?php

declare(strict_types=1);

namespace App\Support;

/**
 * L'indirizzo della pagina di dettaglio di una traccia o di un POI sul sito WordPress.
 *
 * È `<forestas.website_url>/?wmwp_detail=track|poi&wmwp_id=<id>`: il plugin del sito lo risolve nella
 * pagina di dettaglio, che non cambia se l'elemento viene rinominato e c'è anche per quelli creati in
 * Nova. Non si usa `properties.forestas.url`: è l'indirizzo di Drupal, che resta per i redirect dal
 * vecchio sito (oc:9018).
 *
 * Lo usano il QR code delle schede PDF (`ForestasPrintSheet`) e la voce «Scheda completa» della app
 * (`App\Models\EcTrack`).
 */
final class WebsiteDetailUrl
{
    /**
     * @param  'track'|'poi'  $detail
     * @return string|null null senza id, o se il dominio non è configurato o non è http(s)
     */
    public static function for(string $detail, mixed $id): ?string
    {
        $base = rtrim(trim((string) config('forestas.website_url')), '/');
        if ($id === null || ! preg_match('#^https?://[^\s/$.?\#][^\s/?\#]*$#i', $base)) {
            return null;
        }

        return $base.'/?'.http_build_query(['wmwp_detail' => $detail, 'wmwp_id' => $id]);
    }
}
