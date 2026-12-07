<?php

namespace Database\Seeders;

use App\Models\Faculty;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StaffUserSeeder extends Seeder
{
    /**
     * Seed test staff accounts (scoped by faculty) and a test admin account.
     */
    public function run(): void
    {
        $staffRole = Role::where('name', 'staff')->first();
        $adminRole = Role::where('name', 'admin')->first();

        if (! $staffRole) {
            return;
        }

        $faculties = Faculty::pluck('id', 'slug');

        $staffUsers = [
            [
                'name' => 'Sreypov Keo (Science Officer)',
                'email' => 'staff.science@rupp.edu.kh',
                'password' => 'Staff@123',
                'faculty_slug' => 'science',
            ],
            [
                'name' => 'Sokha Meas (Engineering Officer)',
                'email' => 'staff.engineering@rupp.edu.kh',
                'password' => 'Staff@123',
                'faculty_slug' => 'engineering',
            ],
            [
                'name' => 'Dara Pich (IT Officer)',
                'email' => 'staff.it@rupp.edu.kh',
                'password' => 'Staff@123',
                'faculty_slug' => 'it',
            ],
        ];

        foreach ($staffUsers as $staff) {
            User::updateOrCreate(
                ['email' => $staff['email']],
                [
                    'name' => $staff['name'],
                    'password' => Hash::make($staff['password']),
                    'role_id' => $staffRole->id,
                    'faculty_id' => $faculties[$staff['faculty_slug']] ?? null,
                ]
            );
        }

        if ($adminRole) {
            User::updateOrCreate(
                ['email' => 'admin@rupp.edu.kh'],
                [
                    'name' => 'System Administrator',
                    'password' => Hash::make('Admin@123'),
                    'role_id' => $adminRole->id,
                    'faculty_id' => null,
                ]
            );
        }
    }
}
