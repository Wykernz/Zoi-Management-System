<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StaffSeeder extends Seeder
{
    public function run(): void
    {
        $staffMembers = [
            [
                'name' => 'Zoi Owner (Admin)',
                'email' => 'admin@zoi.test',
                'phone' => '09171000001',
                'role' => 'admin',
            ],
            [
                'name' => 'Clarisse Cruz',
                'email' => 'orders@zoi.test',
                'phone' => '09171000002',
                'role' => 'order_staff',
            ],
            [
                'name' => 'Chef Marco Bautista',
                'email' => 'kitchen@zoi.test',
                'phone' => '09171000003',
                'role' => 'kitchen_staff',
            ],
            [
                'name' => 'Hannah Villanueva',
                'email' => 'fulfillment@zoi.test',
                'phone' => '09171000004',
                'role' => 'fulfillment_staff',
            ],
            [
                'name' => 'Paolo Ramos',
                'email' => 'delivery@zoi.test',
                'phone' => '09171000005',
                'role' => 'delivery_staff',
            ],
        ];

        foreach ($staffMembers as $member) {
            $user = User::updateOrCreate(
                ['email' => $member['email']],
                [
                    'name' => $member['name'],
                    'phone' => $member['phone'],
                    'password' => Hash::make('password'),
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]
            );

            $role = Role::where('slug', $member['role'])->first();
            if ($role) {
                $user->roles()->sync([$role->id]);
            }
        }
    }
}
