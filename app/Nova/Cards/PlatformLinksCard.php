<?php

declare(strict_types=1);

namespace App\Nova\Cards;

use Wm\WmPackage\Nova\Cards\ApiLinksCard\LinksCard;

/**
 * I collegamenti agli altri pezzi della piattaforma Sardegna Sentieri, sulla dashboard di Nova
 * (oc:9159): il sito Drupal dismesso, la web app e il sito WordPress.
 *
 * Dopo la migrazione del 15/12/2026 il cliente ha quattro indirizzi da ricordare e nessun punto da
 * cui partire: entra nel catasto per lavorare, e da lì raggiunge gli altri.
 */
class PlatformLinksCard extends LinksCard
{
    /**
     * Nova mostra sulla dashboard solo le card con `onlyOnDetail` a `false`
     * (`ResolvesCards::availableCards()`): la classe madre ce l'ha a `true` perché nasce per le
     * detail view, e senza questa riga la card non comparirebbe, in silenzio.
     */
    public $onlyOnDetail = false;

    /**
     * Come le due card delle distribuzioni: tre card da `1/3` riempiono esattamente le 12 colonne
     * della griglia di Nova (`CardWrapper.vue`), quindi la dashboard sta su una riga sola.
     */
    public $width = '1/3';

    public function __construct()
    {
        $links = $this->configuredLinks();

        // Nessuna intestazione: i tre bottoni si leggono da sé, e qualunque parola li
        // qualificasse — esterni, ambienti, sistemi — sarebbe una classificazione che non serve.
        // La stringa vuota è diversa da nessun titolo: quella farebbe ripiegare il componente del
        // package su «API Links».
        parent::__construct($links, '');

        // Senza nemmeno un indirizzo configurato la card non si mostra affatto: un elenco vuoto
        // lascerebbe comunque il riquadro, con il titolo e niente dentro.
        $this->canSee(fn () => $links !== []);
    }

    /**
     * Un indirizzo non configurato non diventa un collegamento: meglio una voce in meno che una
     * che non porta da nessuna parte. Il controllo è sulla stringa ripulita, perché una variabile
     * presente e vuota nel `.env` vale `''` e non `null`.
     *
     * @return array<int, array{label: string, url: string}>
     */
    private function configuredLinks(): array
    {
        // L'ordine dell'elenco è quello in cui i bottoni appaiono: la web app sta in fondo.
        $labels = [
            'legacy' => __('Legacy site (read only)'),
            'website' => __('Website'),
            'webapp' => __('Webapp'),
        ];

        $links = [];
        foreach ($labels as $key => $label) {
            $url = trim((string) config("forestas.links.{$key}"));
            if ($url !== '') {
                $links[] = ['label' => $label, 'url' => $url];
            }
        }

        return $links;
    }
}
