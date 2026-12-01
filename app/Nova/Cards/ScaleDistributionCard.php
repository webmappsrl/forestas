<?php

namespace App\Nova\Cards;

use Wm\WmPackage\TrailRegistry\Nova\Cards\TaxonomyDistributionCard;

/**
 * La distribuzione di una famiglia le cui etichette stanno su una scala numerata: davanti a
 * ciascuna compare il valore-indicatore, come sul sito e sulla scheda di stampa (oc:9077).
 *
 * Vale per le due scale del sentiero — accatastamento da 0 a 6, percorribilita' da 0 a 5 — dove
 * l'identifier del termine finisce con quel numero. E' una card di forestas e non del package
 * perche' solo qui il suffisso dell'identifier *e'* il valore della delibera: altrove e' un nome
 * parlante, e il numero non esisterebbe.
 */
class ScaleDistributionCard extends TaxonomyDistributionCard
{
    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $payload = parent::jsonSerialize();

        if (! is_array($payload['slices'] ?? null)) {
            return $payload;
        }

        $payload['slices'] = array_map(static function (array $slice): array {
            $value = self::valueOf((string) ($slice['identifier'] ?? ''));

            if ($value !== null) {
                $slice['label'] = $value.' · '.$slice['label'];
            }

            return $slice;
        }, $payload['slices']);

        return $payload;
    }

    /**
     * Il valore-indicatore in fondo all'identifier, per esempio `4` da `validation-status-4`.
     * Un identifier che non finisce con un numero — un termine rimasto da una configurazione
     * precedente — non ne ha, e la sua etichetta resta com'e'.
     */
    private static function valueOf(string $identifier): ?string
    {
        return preg_match('/-(\d+)$/', $identifier, $matches) === 1 ? $matches[1] : null;
    }
}
