<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('seed.platform_admin_email');
        $password = config('seed.platform_admin_password');

        if (! is_string($email) || ! is_string($password) || $email === '' || $password === '') {
            return;
        }

        User::query()->updateOrCreate(
            ['email' => mb_strtolower($email)],
            [
                'name' => 'Platform Admin',
                'password' => Hash::make($password),
                'status' => 'active',
                'is_platform_admin' => true,
                'email_verified_at' => now(),
            ],
        );
    }
}
