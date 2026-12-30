<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Nova\EcMedia;
use App\Services\PhotoLibraryService;
use Illuminate\Database\Eloquent\Model;
use Wm\WmPackage\Models\Media;

/**
 * La pagina «Media» dei contenuti di Nova (oc:9234). È collegata alla Resource con `$policy`, non al modello: su
 * `Media` resta la `MediaPolicy` del package, che governa la voce «Media» di «Admin» e qui darebbe tutto al
 * Validator e niente all'Editor. Per questo i metodi ricevono la Resource.
 */
class EcMediaPolicy
{
    public const ROLES = ['Administrator', 'Editor'];

    public function __construct(private readonly PhotoLibraryService $library) {}

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::ROLES);
    }

    public function view(User $user, EcMedia $photo): bool
    {
        $media = $photo->model();

        return $this->viewAny($user) && $media instanceof Media && $this->library->isPhoto($media);
    }

    /** La foto si cancella se si può modificare il contenuto che la mostra. */
    public function delete(User $user, EcMedia $photo): bool
    {
        $content = $photo->model()?->getRelationValue('model');

        return $this->view($user, $photo) && $content instanceof Model && $this->library->canEditContent($user, $content);
    }

    /**
     * Senza questo metodo Nova chiede `update`, che qui è negato, e nessuna action parte. Il permesso
     * sul contenuto scelto lo controlla `PhotoLibraryService`; qui si esclude chi non apre la pagina e i
     * media fuori elenco.
     */
    public function runAction(User $user, EcMedia $photo): bool
    {
        return $this->view($user, $photo);
    }

    /** Il permesso sul contenuto scelto nel form lo controlla `PhotoLibraryService`. */
    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Ritaglio, didascalia, autore e crediti si modificano dal contenuto. */
    public function update(User $user, EcMedia $photo): bool
    {
        return false;
    }

    public function replicate(User $user, EcMedia $photo): bool
    {
        return false;
    }

    public function restore(User $user, EcMedia $photo): bool
    {
        return false;
    }

    public function forceDelete(User $user, EcMedia $photo): bool
    {
        return false;
    }
}
