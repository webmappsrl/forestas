<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Un avviso puntuale (oc:9231): un POI con il type «Avvertenze», come una frana o un ponte chiuso.
 *
 * È diverso dall'avviso testuale sull'intera traccia (`not_accessible`) e dalle «Avvertenze» fra le
 * tassonomie della traccia, che sono i rischi fissi del sentiero.
 *
 * Il colore non si salva sul POI, che resterebbe rosso anche dopo aver tolto il type: per app e sito si
 * aggiunge mentre il POI esce, nella mappa di Nova lo dà `EcTrack::defaultMapPoiColor()`.
 */
final class WarningPoi
{
    /** L'identifier del poi type. Quello delle avvertenze fisse è in un'altra tabella, `taxonomy_terms`. */
    public const IDENTIFIER = 'warnings';

    public const ICON = 'txn-warning';

    /** Il frontend riconosce questo valore esatto e disegna l'icona sul cerchio rosso. */
    public const COLOR = '#ff0000';

    /**
     * Le properties di un avviso, con il colore e il suo type al primo posto: la mappa disegna l'icona
     * di `taxonomy.poi_type`, che altrimenti è il primo type del POI. Un POI normale resta identico.
     *
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    public static function decorate(array $properties): array
    {
        $type = self::type($properties);
        if ($type === null) {
            return $properties;
        }

        $properties['color'] = self::COLOR;
        $properties['taxonomy']['poi_type'] = $type;

        return $properties;
    }

    /**
     * Il type «Avvertenze» fra quelli del POI, com'è nelle properties in uscita.
     *
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>|null
     */
    public static function type(array $properties): ?array
    {
        foreach ($properties['taxonomy']['poi_types'] ?? [] as $type) {
            if (($type['identifier'] ?? null) === self::IDENTIFIER) {
                return $type;
            }
        }

        return null;
    }
}
