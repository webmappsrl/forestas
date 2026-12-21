<?php

namespace App\Policies;

use App\Models\User;
use Wm\WmPackage\Policies\UserPolicy as BaseUserPolicy;

/**
 * La policy degli utenti di forestas: quella del package, più gli enti (oc:9158).
 *
 * Il package conosce le app e non gli enti, che sono di forestas: senza questi tre metodi Nova
 * negherebbe l'assegnazione dalla scheda dell'utente, dove il campo «Assigned entes» esiste.
 *
 * Gli stessi tre metodi stanno su `EntePolicy`, perché l'operazione si può fare dai due lati e
 * Nova guarda la policy del lato da cui parte, e come là il diritto è `manage-entes`: chi governa
 * l'anagrafica degli enti decide anche chi ci lavora sopra.
 */
class UserPolicy extends BaseUserPolicy
{
    public function attachAnyEnte(User $user, User $model): bool
    {
        return $user->can(EntePolicy::PERMISSION);
    }

    public function attachEnte(User $user, User $model, $ente): bool
    {
        return $user->can(EntePolicy::PERMISSION);
    }

    public function detachEnte(User $user, User $model, $ente): bool
    {
        return $user->can(EntePolicy::PERMISSION);
    }
}
