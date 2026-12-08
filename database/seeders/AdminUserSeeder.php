<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Seed test administrator accounts.
     */
    public function run(): void
    {
        $adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            ['description' => 'System administrator']
        );

        $admins = [
            [
                'name' => 'System Administrator',
                'email' => 'admin@rupp.edu.kh',
                'password' => 'Admin@123',
                'phone' => '+855 23 883 640',
            ],
            [
                'name' => 'Test Admin',
                'email' => 'test.admin@rupp.edu.kh',
                'password' => 'Admin@123',
                'phone' => '+855 12 000 001',
            ],
        ];

        foreach ($admins as $admin) {
            User::updateOrCreate(
                ['email' => $admin['email']],
                [
                    'name' => $admin['name'],
                    'password' => Hash::make($admin['password']),
                    'role_id' => $adminRole->id,
                    'faculty_id' => null,
                    'phone' => $admin['phone'],
                    'email_verified_at' => now(),
                ]
            );
        }
    }
}
