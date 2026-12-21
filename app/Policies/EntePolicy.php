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
 * Due rami, in OR:
 *
 * - il **permesso** `manage-entes`, che al rilascio hanno i ruoli che già entravano in Nova, così
 *   nessuno perde quello che aveva. `Administrator` ed `Editor` — noi e Forestas — passano di qui;
 * - l'**associazione**: chi è assegnato a quell'ente lo apre e lo salva, perché quell'ente è il
 *   suo. È la strada del `Technician`, che il permesso non ce l'ha.
 *
 * Il ramo del permesso non è un di più. Oggi l'`Ente` è aperto a tutti: mettere in OR la sola
 * associazione toglierebbe diritti invece di aggiungerne, al contrario dell'ambito `App`, dove il
 * ramo di base (`ownsApp()`) è già restrittivo.
 *
 * Collegare e scollegare i sentieri di un ente rientra nella modifica dell'ente: è una modifica
 * dell'ente, non della traccia.
 */
class EntePolicy
{
    public const PERMISSION = 'manage-entes';

    /** Chi gestisce l'anagrafica di tutti gli enti. */
    private function manages(Authenticatable $user): bool
    {
        return method_exists($user, 'can') && $user->can(self::PERMISSION);
    }

    /** Chi gestisce tutti gli enti, oppure è assegnato a questo. */
    private function managesOrIsAssigned(Authenticatable $user, Ente $ente): bool
    {
        if ($this->manages($user)) {
            return true;
        }

        return method_exists($user, 'isAssignedTo') && $user->isAssignedTo($ente);
    }

    /**
     * La lista resta aperta: chi non ha il permesso ci trova i soli enti a cui è assegnato, e il
     * filtro è nella Resource (`App\Nova\Ente::indexQuery()`). Negare qui farebbe sparire la voce
     * di menu anche a chi un ente ce l'ha.
     */
    public function viewAny(Authenticatable $user): bool
    {
        return true;
    }

    public function view(Authenticatable $user, Ente $ente): bool
    {
        return $this->managesOrIsAssigned($user, $ente);
    }

    public function create(Authenticatable $user): bool
    {
        return $this->manages($user);
    }

    public function update(Authenticatable $user, Ente $ente): bool
    {
        return $this->managesOrIsAssigned($user, $ente);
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
     * Assegnare un utente a questo ente, e staccarlo.
     *
     * Nova chiede il permesso alla policy del modello che porta la relazione, cioè a questa: se
     * questi tre metodi mancassero autorizzerebbe chiunque veda l'ente, e un assegnato potrebbe
     * assegnare altri al proprio.
     *
     * Vale `manage-entes`, lo stesso permesso che governa l'ente: chi gestisce gli enti ci mette
     * le persone. Non `manage-assignments` del package, che riguarda gli ambiti del package:
     * l'`Ente` è di forestas e qui il package non c'entra.
     */
    public function attachAnyUser(Authenticatable $user): bool
    {
        return $this->manages($user);
    }

    public function attachUser(Authenticatable $user, Ente $ente, Authenticatable $assignee): bool
    {
        return $this->attachAnyUser($user);
    }

    public function detachUser(Authenticatable $user, Ente $ente, Authenticatable $assignee): bool
    {
        return $this->attachAnyUser($user);
    }
}
