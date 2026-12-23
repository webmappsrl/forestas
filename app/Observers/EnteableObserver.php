<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\EcTrack;
use App\Models\Ente;
use App\Models\Enteable;
use App\Support\EnteSearchPublisher;

/**
 * Aggiorna la ricerca quando un percorso riceve o perde un ente gestore (oc:9228). Gli altri ruoli non
 * entrano nella ricerca dei percorsi. Nova passa da qui sia dal percorso sia dall'ente, perché le due
 * relazioni usano il pivot `Enteable`; l'import scrive con query dirette e rigenera tutto alla fine.
 */
class EnteableObserver
{
    public function created(Enteable $link): void
    {
        $this->refresh($link, [$link->getAttribute('ruolo')]);
    }

    public function updated(Enteable $link): void
    {
        // In `updated` l'originale non è ancora allineato: è il ruolo di prima del salvataggio.
        $this->refresh($link, [$link->getRawOriginal('ruolo'), $link->getAttribute('ruolo')]);
    }

    public function deleted(Enteable $link): void
    {
        $this->refresh($link, [$link->getAttribute('ruolo')]);
    }

    /** @param  list<string|null>  $roles */
    private function refresh(Enteable $link, array $roles): void
    {
        if ($link->getAttribute('enteable_type') === EcTrack::class && in_array(Ente::MANAGER_ROLE, $roles, true)) {
            EnteSearchPublisher::publish([(int) $link->getAttribute('enteable_id')]);
        }
    }
}
