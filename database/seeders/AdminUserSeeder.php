<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $email = trim((string) config('auth.bootstrap_admin.email'));
        $password = (string) config('auth.bootstrap_admin.password');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 16) {
            $this->command?->warn('Bootstrap admin skipped. Set BOOTSTRAP_ADMIN_EMAIL and a BOOTSTRAP_ADMIN_PASSWORD of at least 16 characters.');
            return;
        }

        $this->call(AllPermissionsSeeder::class);

        // Portal authentication and permissions use the API guard.
        $apiAdminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);

        $admin = User::firstOrCreate(
            ['email' => $email],
            [
                'first_name' => 'Admin',
                'last_name' => 'User',
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'is_active' => true,
                'password_changed_at' => now(),
            ]
        );

        if ($apiAdminRole) {
            $admin->assignRole($apiAdminRole);
        }
        app(\App\Services\UserService::class)->grantDirectRoleGrants(
            $admin,
            collect([$apiAdminRole])->filter()
        );
        $this->command?->info("Bootstrap admin is ready for {$email}.");
    }
}
