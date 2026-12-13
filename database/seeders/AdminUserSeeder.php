<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $email = (string) config('services.admin.default_email', 'admin@dzuelsfoundation.org');
        $password = config('services.admin.default_password');

        if (empty($password)) {
            if (app()->isProduction()) {
                throw new \RuntimeException('ADMIN_DEFAULT_PASSWORD must be configured before running AdminUserSeeder in production.');
            }

            $password = 'password';
        }

        User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Dzuels Administrator',
                'password' => Hash::make((string) $password),
                'role' => 'super_admin',
                'is_active' => true,
            ]
        );
    }
}
