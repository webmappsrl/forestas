<?php

declare(strict_types=1);

namespace App\Support;

use App\Console\Commands\ConfigureTaxonomyTermsCommand;

/**
 * Le card delle due attività dell'inclusività nella HOME dell'app (oc:9216).
 *
 * Il titolo di una card è una copia salvata in `apps.config_home`, non il nome dell'attività:
 * rinominare l'attività non basta. La card di `accessible-trails` prende il nome nuovo solo se ha
 * ancora quello vecchio, così un titolo scelto dalla redazione resta. La card di
 * `trails-for-everyone` nasce accanto, senza immagine: la prende dall'attività quando la redazione
 * ne carica una.
 */
class InclusivityHomeCards
{
    /** Il nome di `accessible-trails` fino a oc:9216. */
    private const OLD_TITLE = 'Sentieri per tutti';

    /**
     * @param  array<string, mixed>  $home  `config_home` decodificato
     * @return array<string, mixed> identico se non c'è niente da fare
     */
    public static function apply(array $home): array
    {
        $boxes = $home['HOME'] ?? null;
        if (! is_array($boxes)) {
            return $home;
        }

        $carousels = array_filter($boxes, fn ($box) => ($box['box_type'] ?? null) === 'horizontal_scroll'
            && ($box['item_type'] ?? null) === 'activities'
            && is_array($box['items'] ?? null));
        // Su tutta la HOME e non per carosello: la redazione può averla spostata in un altro.
        $hasNewCard = in_array(
            InclusivityActivities::FOR_EVERYONE,
            array_merge(...array_map(fn (array $box) => array_column($box['items'], 'res'), array_values($carousels))),
            true
        );

        foreach ($carousels as $index => $box) {
            $home['HOME'][$index]['items'] = self::applyToCards($box['items'], $hasNewCard);
        }

        return $home;
    }

    /**
     * @param  array<int, array<string, mixed>>  $cards
     * @return array<int, array<string, mixed>>
     */
    private static function applyToCards(array $cards, bool &$hasNewCard): array
    {
        $result = [];

        foreach ($cards as $card) {
            if (($card['res'] ?? null) !== InclusivityActivities::ACCESSIBLE) {
                $result[] = $card;

                continue;
            }

            $title = $card['title'] ?? null;
            $title = is_array($title) ? $title : ['it' => $title];
            if (($title['it'] ?? null) === self::OLD_TITLE) {
                $names = ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES[InclusivityActivities::ACCESSIBLE];
                // Cambia solo l'italiano: l'inglese non è cambiato, e può averlo scelto la redazione.
                $card['title'] = [...$title, 'it' => $names['it'], 'en' => $title['en'] ?? $names['en']];
            }
            $result[] = $card;

            if (! $hasNewCard) {
                $result[] = [
                    'title' => ConfigureTaxonomyTermsCommand::ACTIVITY_NAMES[InclusivityActivities::FOR_EVERYONE],
                    'res' => InclusivityActivities::FOR_EVERYONE,
                    'image_url' => '',
                ];
                $hasNewCard = true;
            }
        }

        return $result;
    }
}
