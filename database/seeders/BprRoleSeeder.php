<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role khusus petugas BPR untuk melihat & memproses pengajuan Dana Tunai
 * di panel admin. Idempoten: aman dijalankan ulang di local maupun server.
 *
 *   php artisan db:seed --class=BprRoleSeeder
 */
class BprRoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => 'can_manage_menu_bpr',
            'guard_name' => 'web',
        ]);

        $bprRole = Role::firstOrCreate([
            'name' => 'bpr_admin',
            'guard_name' => 'web',
        ]);
        $bprRole->givePermissionTo(['access cms', $permission->name]);

        // Super admin juga bisa melihat menu Dana Tunai.
        $adminRole = Role::where('name', 'admin')->where('guard_name', 'web')->first();
        if ($adminRole && ! $adminRole->hasPermissionTo($permission->name)) {
            $adminRole->givePermissionTo($permission->name);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
