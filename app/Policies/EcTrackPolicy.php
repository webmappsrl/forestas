<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Ente;
use App\Models\User;
use Wm\WmPackage\Models\EcTrack;
use Wm\WmPackage\Policies\EcTrackPolicy as BaseEcTrackPolicy;
use Wm\WmPackage\Services\RolesAndPermissionsService;

/**
 * Il sentiero su forestas: la policy del package, più gli enti collegati (oc:9158).
 *
 * Il package non conosce l'`Ente`, che è un modello di forestas, quindi non sa nulla del campo
 * «Enti» della detail view del sentiero. Senza questi tre metodi Nova autorizzerebbe chiunque
 * veda il sentiero a collegare e scollegare enti: quando la policy non ha il metodo
 * dell'ability, il suo default è «sì» (`vendor/laravel/nova/src/Authorizable.php:277`).
 *
 * Tutto il resto — chi vede, crea, modifica e cancella un sentiero — resta del package.
 */
class EcTrackPolicy extends BaseEcTrackPolicy
{
    /**
     * Collegare e scollegare gli enti del sentiero: può farlo chi quel sentiero lo modifica.
     *
     * È il diritto dello sportello del sentiero, che sui propri sentieri lavora e sa quali enti
     * li gestiscono; l'anagrafica dell'ente resta di chi ha `manage-entes`, qui si tocca solo il
     * collegamento. `canEditApp()` è lo stesso metodo di `update()`: il permesso sulle tracce
     * EC più l'ambito dell'app.
     */
    public function attachAnyEnte(User $user, EcTrack $ecTrack): bool
    {
        return $user->canEditApp($ecTrack->app_id, RolesAndPermissionsService::MANAGE_EC_TRACKS);
    }

    public function attachEnte(User $user, EcTrack $ecTrack, Ente $ente): bool
    {
        return $this->attachAnyEnte($user, $ecTrack);
    }

    public function detachEnte(User $user, EcTrack $ecTrack, Ente $ente): bool
    {
        return $this->attachAnyEnte($user, $ecTrack);
    }
}
