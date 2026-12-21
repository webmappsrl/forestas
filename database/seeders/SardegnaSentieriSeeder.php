<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Import\SardegnaSentieriImportService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Wm\WmPackage\Models\App;

class SardegnaSentieriSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Administrator', 'Editor', 'Validator', 'Guest'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $forestasUser = User::firstOrCreate(
            ['email' => 'forestas@webmapp.it'],
            [
                'name' => 'Sardegna Sentieri',
                'password' => Hash::make(Str::random(32)),
            ]
        );

        $adminPassword = config('forestas.admin_password');
        if (is_string($adminPassword) && $adminPassword !== '') {
            $admin = User::updateOrCreate(
                ['email' => 'team@webmapp.it'],
                [
                    'name' => 'Admin Team',
                    'password' => Hash::make($adminPassword),
                ]
            );
            $admin->syncRoles([Role::findByName('Administrator', 'web')]);
        }

        $appId = SardegnaSentieriImportService::IMPORT_APP_ID;

        if (! App::query()->whereKey($appId)->exists()) {
            App::withoutEvents(fn () => App::query()->create([
                'id' => $appId,
                'name' => 'Sardegna Sentieri',
                'sku' => 'it.webmapp.sardegnasentieri',
                'customer_name' => 'forestas',
                'user_id' => $forestasUser->id,
            ]));
        }

        // Il ruolo dopo l'app, e per quell'app (oc:9209): «Editor» vale sui contenuti di
        // un'app, quindi prima che l'app esista non c'è niente che possa nominare.
        $forestasUser->syncRoles([Role::findByName('Editor', 'web')->name], $appId);
    }
}
