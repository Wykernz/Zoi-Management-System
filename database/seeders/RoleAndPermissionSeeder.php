<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = Permissions::all();

        $permissionMap = [];
        foreach ($permissions as $data) {
            $permission = Permission::updateOrCreate(
                ['slug' => $data['slug']],
                ['name' => $data['name'], 'module' => $data['module']]
            );
            $permissionMap[$data['slug']] = $permission->id;
        }

        $rolesWithPermissions = [
            'admin' => [
                'name' => 'Administrator / Owner',
                'description' => 'Full system access across all operations, financials, staff, and settings.',
                'permissions' => array_keys($permissionMap),
            ],
            'order_staff' => [
                'name' => 'Order Staff',
                'description' => 'Manages customers, creates and confirms orders, and records payments.',
                'permissions' => [
                    'dashboard.view',
                    'orders.view',
                    'orders.create',
                    'orders.update_pending',
                    'orders.confirm',
                    'orders.apply_discount',
                    'orders.cancel_pending',
                    'products.view',
                    'customers.view',
                    'customers.manage',
                    'payments.view',
                    'payments.record',
                    'production.view',
                    'fulfillment.view',
                    'deliveries.view',
                    'deliveries.assign',
                    'deliveries.confirm_pickup',
                ],
            ],
            'kitchen_staff' => [
                'name' => 'Kitchen Staff',
                'description' => 'Views production queue and updates baking/cooking batch quantities.',
                'permissions' => [
                    'dashboard.view',
                    'products.view',
                    'production.view',
                    'production.update',
                    'fulfillment.view',
                ],
            ],
            'fulfillment_staff' => [
                'name' => 'Fulfillment Staff',
                'description' => 'Performs independent quality checks, quantity verification, and packing.',
                'permissions' => [
                    'dashboard.view',
                    'products.view',
                    'production.view',
                    'fulfillment.view',
                    'fulfillment.verify',
                    'deliveries.view',
                ],
            ],
            'delivery_staff' => [
                'name' => 'Delivery Staff',
                'description' => 'Views assigned deliveries/pickups and confirms customer handoff.',
                'permissions' => [
                    'dashboard.view',
                    'deliveries.view',
                    'deliveries.update_status',
                    'deliveries.confirm_pickup',
                ],
            ],
        ];

        foreach ($rolesWithPermissions as $slug => $roleData) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $roleData['name'],
                    'description' => $roleData['description'],
                ]
            );

            $permissionIds = array_map(
                fn (string $permSlug) => $permissionMap[$permSlug],
                $roleData['permissions']
            );

            $role->permissions()->sync($permissionIds);
        }
    }
}
