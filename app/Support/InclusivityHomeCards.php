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
 * `trails-for-everyone` nasce accanto.
 *
 * Anche il logo «Sardegna Sentieri per tutti» va con il nome: stava sulla card di
 * `accessible-trails` e passa a quella nuova, che altrimenti sarebbe un riquadro vuoto. La card di
 * `accessible-trails` resta senza `image_url`, e il package ci mette la foto dell'attività.
 */
class InclusivityHomeCards
{
    /** Il nome di `accessible-trails` fino a oc:9216. */
    private const OLD_TITLE = 'Sentieri per tutti';

    /** Il file del logo «Sardegna Sentieri per tutti», caricato a mano nella HOME di ogni ambiente. */
    private const LOGO_FILE = 'sentieri-per-tutti-card.png';

    /**
     * @param  array<string, mixed>  $home  `config_home` decodificato
     * @param  list<string>  $withImage  gli identifier delle attività che hanno un'immagine propria
     * @return array<string, mixed> identico se non c'è niente da fare
     */
    public static function apply(array $home, array $withImage = []): array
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

        return self::moveLogo($home, array_keys($carousels), $withImage);
    }

    /**
     * Sposta il logo solo su una card senza immagine, né sua né dell'attività: una scelta della
     * redazione resta. Se `accessible-trails` non ha una foto da mostrare al suo posto, lo tengono
     * tutte e due.
     *
     * @param  array<string, mixed>  $home
     * @param  list<int|string>  $carousels
     * @param  list<string>  $withImage
     * @return array<string, mixed>
     */
    private static function moveLogo(array $home, array $carousels, array $withImage): array
    {
        $source = null;
        $target = null;
        foreach ($carousels as $box) {
            foreach ($home['HOME'][$box]['items'] as $index => $card) {
                $image = trim((string) ($card['image_url'] ?? ''));
                if (($card['res'] ?? null) === InclusivityActivities::ACCESSIBLE && basename($image) === self::LOGO_FILE) {
                    $source ??= [$box, $index, $image];
                }
                if (($card['res'] ?? null) === InclusivityActivities::FOR_EVERYONE && $image === '') {
                    $target ??= [$box, $index];
                }
            }
        }

        if ($source === null || $target === null || in_array(InclusivityActivities::FOR_EVERYONE, $withImage, true)) {
            return $home;
        }

        $home['HOME'][$target[0]]['items'][$target[1]]['image_url'] = $source[2];
        if (in_array(InclusivityActivities::ACCESSIBLE, $withImage, true)) {
            $home['HOME'][$source[0]]['items'][$source[1]]['image_url'] = '';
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
