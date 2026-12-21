<?php

use App\Services\ForestasRolesService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Il permesso sull'anagrafica degli enti, e i permessi in più dell'`Editor` su forestas
     * (oc:9158).
     *
     * I tre ruoli del catasto, come li ha definiti il dev:
     *
     * - `Administrator` — noi, può tutto;
     * - `Editor` — Forestas, il committente: gestisce contenuti ed enti, crea i tecnici e li
     *   assegna agli enti. È il «quasi admin»: non tocca ruoli e permessi;
     * - `EcEditor` — i sette sportelli del sentiero. Lavora sui contenuti e sugli enti a cui è
     *   assegnato, e su nient'altro.
     *
     * Tutti e tre vengono dal package e qui non si toccano: questa migrazione allarga soltanto i
     * permessi dell'`Editor` su questo shard e aggiunge `manage-entes`, che è di forestas perché
     * l'`Ente` è di forestas — un permesso vive dove vive il modello che governa.
     *
     * Il contenuto sta in `ForestasRolesService`, che serve anche ai test: lì il database parte
     * vuoto e le migration girano prima che i ruoli esistano — li crea il seeder del package,
     * non una migration — quindi una migration che cercasse «il ruolo Editor» non troverebbe
     * niente e non aggancerebbe nulla.
     */
    public function up(): void
    {
        ForestasRolesService::seed();
    }

    public function down(): void
    {
        // Volutamente vuota, come `add_editor_role` e `add_contributor_role`: togliere un
        // permesso già assegnato farebbe saltare i vincoli su `role_has_permissions`.
    }
};
