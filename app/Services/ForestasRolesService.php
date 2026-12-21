<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * I permessi che esistono solo su forestas (oc:9158).
 *
 * Il package ha il suo `RolesAndPermissionsService`, che conosce i ruoli e i permessi dei
 * modelli del package — fra questi `EcEditor`, il ruolo dei sette sportelli del sentiero, che è
 * lì perché il caso vale per ogni shard. Qui sta ciò che riguarda modelli di forestas: un
 * permesso vive dove vive il modello che governa, e l'`Ente` è di forestas.
 *
 * È un punto solo perché serve in due momenti diversi, e devono dire la stessa cosa:
 *
 * - le migration, che allineano un database che esiste già;
 * - i test, dove il database parte vuoto e le migration girano prima che i ruoli esistano —
 *   i ruoli li crea il seeder del package, non una migration, quindi una migration che cerca
 *   «il ruolo Editor» lì non trova niente e non aggancia nulla.
 *
 * Tutto idempotente: si può richiamare quante volte si vuole.
 */
class ForestasRolesService
{
    /** L'anagrafica degli enti, che è un modello di forestas. */
    public const MANAGE_ENTES = 'manage-entes';

    /**
     * I ruoli che gestiscono tutti gli enti: l'`Administrator`, che fa tutto, e l'`Editor`, che
     * è Forestas, owner dell'app.
     *
     * Fuori restano il `Validator`, che valida gli UGC e di anagrafiche non si occupa, e il
     * `Contributor`, il ruolo degli autori dei contenuti importati, che in Nova non ha niente da
     * fare. Entrambi lo avevano nella prima stesura per non togliere niente a nessuno nel
     * passaggio, ma di utenti con quei ruoli non ne esiste nemmeno uno.
     *
     * `EcEditor` resta fuori di proposito — ai suoi enti ci arriva per assegnazione.
     */
    public const MANAGE_ENTES_ROLES = ['Administrator', 'Editor'];

    /**
     * I permessi del package che su questo shard vanno anche all'`Editor`.
     *
     * L'`Editor` è Forestas, il committente: crea i propri tecnici e li assegna, senza passare
     * da noi. I permessi restano del package, dove vivono i modelli che governano; qui si decide
     * soltanto a chi darli su forestas.
     */
    public const EDITOR_EXTRA_PERMISSIONS = [
        'manage-assignments',
        'view_user',
        'create_user',
        'edit_user',
        'delete_user',
    ];

    public static function seed(): void
    {
        self::ensurePermission(self::MANAGE_ENTES);

        foreach (self::MANAGE_ENTES_ROLES as $role) {
            self::give($role, [self::MANAGE_ENTES]);
        }

        self::give('Editor', self::EDITOR_EXTRA_PERMISSIONS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private static function ensurePermission(string $name): void
    {
        DB::table('permissions')->insertOrIgnore([
            'name' => $name,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private static function give(string $role, array $permissions): void
    {
        $roleId = DB::table('roles')->where('name', $role)->where('guard_name', 'web')->value('id');

        if ($roleId === null) {
            return;
        }

        foreach ($permissions as $permission) {
            // Il permesso si crea qui se manca, anche quando è del package: la migration del
            // package porta un timestamp generato alla pubblicazione, quindi gira **dopo** questa
            // di forestas, e cercare un permesso che non esiste ancora significherebbe non
            // agganciarlo a nessuno — è già successo con `view-action-log` (oc:9158). Scriverlo
            // due volte non fa danno: stesso nome, stesso guard, `insertOrIgnore`.
            self::ensurePermission($permission);

            $permissionId = DB::table('permissions')
                ->where('name', $permission)
                ->where('guard_name', 'web')
                ->value('id');

            if ($permissionId === null) {
                continue;
            }

            DB::table('role_has_permissions')->insertOrIgnore([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }
    }
}
