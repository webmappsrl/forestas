<?php

namespace App\Policies;

use App\Models\Ente;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * L'anagrafica degli enti (oc:9158).
 *
 * Senza questa policy Nova autorizzava chiunque: misurato prima di scriverla, ogni utente
 * risultava `update=true` e `delete=true` su qualunque ente, compreso il client programmatico
 * `Sus`. Con i sette tecnici nominali sarebbe diventato sette persone che possono riscrivere o
 * cancellare la scheda di qualsiasi ente.
 *
 * **Scrivere un ente è del solo permesso `manage-entes`**, che hanno `Administrator` ed `Editor`
 * — noi e Forestas, owner dell'app. Leggere invece lo può chiunque entri in Nova: un tecnico che
 * collega un ente a un sentiero deve sapere chi è quell'ente, e i contatti di un ente pubblico
 * non sono un dato riservato.
 *
 * Cambia R5 dell'overview, che dava la modifica anche a chi fosse assegnato all'ente: quella
 * assegnazione non esiste più, un utente non si collega a un ente. L'unico collegamento è fra
 * sentiero ed ente, nella pivot `enteables` (la voce è in `notes.md`, «Modifiche ai requisiti»).
 *
 * Collegare e scollegare i sentieri dell'ente resta a chi ha il permesso, ma non per via di
 * `update()`: Nova per le relazioni chiede ability a sé, e servono i metodi `attachAnyEcTrack`,
 * `attachEcTrack` e `detachEcTrack` qui sotto. Dal lato del sentiero lo stesso collegamento lo
 * governa `App\Policies\EcTrackPolicy`, dove può farlo chi quel sentiero lo modifica.
 */
class EntePolicy
{
    public const PERMISSION = 'manage-entes';

    /** Chi gestisce l'anagrafica di tutti gli enti. */
    private function manages(Authenticatable $user): bool
    {
        return method_exists($user, 'can') && $user->can(self::PERMISSION);
    }

    /** L'anagrafica si legge: la lista e la scheda sono aperte a chi entra in Nova. */
    public function viewAny(Authenticatable $user): bool
    {
        return true;
    }

    public function view(Authenticatable $user, Ente $ente): bool
    {
        return true;
    }

    public function create(Authenticatable $user): bool
    {
        return $this->manages($user);
    }

    /** Scrivere l'anagrafica è di chi gestisce gli enti: è un dato condiviso da tutto lo shard. */
    public function update(Authenticatable $user, Ente $ente): bool
    {
        return $this->manages($user);
    }

    /**
     * Cancellare un ente resta a chi li gestisce tutti: l'`Editor` è Forestas, il committente, e
     * la decisione è sua. All'assegnato no — un ente cancellato torna al prossimo import, ma i
     * collegamenti ai sentieri in `enteables` e gli utenti assegnati non tornano.
     */
    public function delete(Authenticatable $user, Ente $ente): bool
    {
        return $this->manages($user);
    }

    public function restore(Authenticatable $user, Ente $ente): bool
    {
        return $this->manages($user);
    }

    public function forceDelete(Authenticatable $user, Ente $ente): bool
    {
        return false;
    }

    public function replicate(Authenticatable $user, Ente $ente): bool
    {
        return false;
    }

    /**
     * Collegare e scollegare i sentieri dell'ente: i sei campi `MorphToMany` verso `EcTrack`
     * della Resource (gestore, manutentore, rilevatore, operatore, complesso forestale, custode).
     *
     * Non passano da `update()`: Nova per le relazioni chiede ability a sé, e senza questi tre
     * metodi li avrebbe autorizzati a chiunque veda l'ente, cioè a chiunque entri in Nova.
     */
    public function attachAnyEcTrack(Authenticatable $user): bool
    {
        return $this->manages($user);
    }

    public function attachEcTrack(Authenticatable $user, Ente $ente, $track): bool
    {
        return $this->manages($user);
    }

    public function detachEcTrack(Authenticatable $user, Ente $ente, $track): bool
    {
        return $this->manages($user);
    }

    /**
     * Quello che questa policy non nomina è negato.
     *
     * È l'opposto del default: Nova, quando la policy non ha il metodo dell'ability,
     * **autorizza** (`vendor/laravel/nova/src/Authorizable.php:277`), ed è il buco da cui sono
     * passati prima l'ente senza policy e poi l'attach dei sentieri. Nova e `Gate` scelgono con
     * `is_callable`, non con `method_exists`: un `__call` basta a far credere a entrambi che il
     * metodo ci sia, e a farsi rispondere di no.
     *
     * Vale solo qui. La stessa inversione sulle policy del package chiuderebbe in un colpo, su
     * ogni shard, tutte le ability che quelle policy non nominano: è una regola da valutare una
     * per una, in un ticket suo.
     */
    public function __call(string $ability, array $arguments): bool
    {
        return false;
    }
}
