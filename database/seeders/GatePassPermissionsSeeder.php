<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class GatePassPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $guard = config('permissions.canonical_guard', 'api');
        $permissions = [
            'gate-passes.view', 'gate-passes.create', 'gate-passes.approve', 'gate-passes.release', 'gate-passes.exception',
            'gate-passes.return', 'gate-passes.resolve', 'gate-passes.cancel',
        ];
        foreach ($permissions as $name) {
            Permission::findOrCreate($name, $guard);
        }

        $roles = [
            'staff-operations' => ['gate-passes.view', 'gate-passes.create', 'gate-passes.cancel'],
            'dispatcher' => ['gate-passes.view', 'gate-passes.create'],
            'manager' => $permissions,
            'security-officer' => ['gate-passes.view', 'gate-passes.release', 'gate-passes.return', 'gate-passes.exception'],
        ];
        foreach ($roles as $name => $grants) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => $guard]);
            $role->givePermissionTo($grants);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
