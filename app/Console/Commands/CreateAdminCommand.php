<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateAdminCommand extends Command
{
    protected $signature = 'shop365:create-admin
                            {--name= : Full name}
                            {--email= : Login email}
                            {--password= : Password (omit to be prompted securely)}';

    protected $description = 'Create a Super Admin account for Shop 365';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Full name', 'Shop 365 Administrator');
        $email = $this->option('email') ?: $this->ask('Email address');
        $password = $this->option('password');

        if (! $password) {
            $password = $this->secret('Password (min 8 characters)');
            $confirmation = $this->secret('Confirm password');

            if ($password !== $confirmation) {
                $this->error('Passwords do not match.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if (User::withTrashed()->where('email', $email)->exists()) {
            $this->error("A user with email {$email} already exists.");

            return self::FAILURE;
        }

        $role = Role::query()->where('slug', Role::SUPER_ADMIN)->first();

        if (! $role) {
            $this->error('Super Admin role not found. Run: php artisan db:seed');

            return self::FAILURE;
        }

        User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role_id' => $role->id,
            'is_active' => true,
        ]);

        $this->info("Super Admin {$email} created successfully.");

        return self::SUCCESS;
    }
}
