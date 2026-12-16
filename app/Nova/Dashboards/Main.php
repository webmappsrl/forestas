<?php

namespace App\Nova\Dashboards;

use App\Console\Commands\ConfigureTaxonomyTermsCommand;
use App\Nova\Cards\PlatformLinksCard;
use App\Models\EcTrack;
use Laravel\Nova\Card;
use Laravel\Nova\Dashboards\Main as Dashboard;
use Wm\WmPackage\TrailRegistry\Nova\Cards\TaxonomyDistributionCard;

class Main extends Dashboard
{
    /**
     * Get the cards for the dashboard.
     *
     * @return array<int, Card>
     */
    public function cards(): array
    {
        // Lo stato del Catasto al posto della pagina di benvenuto di Nova
        // (oc:8989). Le card vengono dal package: qui si montano soltanto.
        //
        // Nessun `canSee` per ruolo: sono numeri d'insieme, non dati di un
        // singolo contenuto, e in Nova entrano solo i ruoli che li possono
        // vedere — `Guest` e `Sus` li ferma il gate.
        return [
            // In testa: è il punto da cui si raggiungono gli altri sistemi, e chi entra nel
            // catasto ci passa prima di mettersi a lavorare (oc:9159). Sta qui e non nel menu
            // per non allungarlo ancora.
            new PlatformLinksCard,
            // La validazione prima: è l'asse della pratica catastale, quello su cui
            // Forestas lavora da anni. La percorribilità è il dato nuovo, e gli sta
            // accanto perché i due si leggono insieme (oc:8989).
            // La card del package basta: da oc:9077 il valore-indicatore sta nell'etichetta del
            // termine, quindi non c'e' piu' niente da anteporre qui.
            new TaxonomyDistributionCard(
                EcTrack::VALIDATION_STATUS_TAXONOMY,
                __('Trail validation status'),
                null,
                null,
                // Solo gli stati dichiarati: i due di terreno sono usciti da questa famiglia
                // (oc:8989) e in tabella restano finché la storia li nomina, perché le chiavi
                // esterne degli eventi sono senza cascata. Qui comparirebbero a zero.
                ConfigureTaxonomyTermsCommand::termIdentifiersOf(EcTrack::VALIDATION_STATUS_TAXONOMY),
            ),
            // La percorribilita' non esclude piu' nessuno stato dall'elenco: la card del package
            // teneva fuori «non si sa» perche' era la maggioranza schiacciante, ma dopo oc:9077
            // ogni sentiero importato ha un valore dichiarato e il suo identifier non e' piu'
            // quello che l'esclusione cercava.
            new TaxonomyDistributionCard(
                (string) config('wm-package.features.trail_registry.walkability_taxonomy', 'walkability-status'),
                __('Trail walkability'),
            ),
        ];
    }
}
