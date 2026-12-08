<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('shop365.admin.email');
        $password = config('shop365.admin.password');

        if (empty($email) || empty($password)) {
            $this->command?->warn('Skipping super admin creation: set SHOP365_ADMIN_EMAIL and SHOP365_ADMIN_PASSWORD or run php artisan shop365:create-admin.');

            return;
        }

        $role = Role::query()->where('slug', Role::SUPER_ADMIN)->first();

        User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => config('shop365.admin.name', 'Shop 365 Administrator'),
                'password' => Hash::make($password),
                'role_id' => $role?->id,
                'is_active' => true,
            ]
        );
    }
}
