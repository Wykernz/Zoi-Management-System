<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Dashboard
            ['slug' => 'dashboard.view', 'name' => 'View Dashboard', 'module' => 'dashboard'],

            // Orders
            ['slug' => 'orders.view', 'name' => 'View Orders', 'module' => 'orders'],
            ['slug' => 'orders.create', 'name' => 'Create Orders', 'module' => 'orders'],
            ['slug' => 'orders.update_pending', 'name' => 'Edit Pending Orders', 'module' => 'orders'],
            ['slug' => 'orders.update_confirmed', 'name' => 'Edit Confirmed Orders', 'module' => 'orders'],
            ['slug' => 'orders.confirm', 'name' => 'Confirm Orders', 'module' => 'orders'],
            ['slug' => 'orders.apply_discount', 'name' => 'Apply Order Discounts', 'module' => 'orders'],
            ['slug' => 'orders.cancel_pending', 'name' => 'Cancel Pending Orders', 'module' => 'orders'],
            ['slug' => 'orders.cancel_any', 'name' => 'Cancel Confirmed Orders', 'module' => 'orders'],

            // Products & Categories
            ['slug' => 'products.view', 'name' => 'View Products & Categories', 'module' => 'products'],
            ['slug' => 'products.manage', 'name' => 'Manage Products & Categories', 'module' => 'products'],

            // Customers
            ['slug' => 'customers.view', 'name' => 'View Customers', 'module' => 'customers'],
            ['slug' => 'customers.manage', 'name' => 'Create & Edit Customers', 'module' => 'customers'],
            ['slug' => 'customers.archive', 'name' => 'Archive Customers', 'module' => 'customers'],

            // Payments
            ['slug' => 'payments.view', 'name' => 'View Payments', 'module' => 'payments'],
            ['slug' => 'payments.record', 'name' => 'Record Payments', 'module' => 'payments'],
            ['slug' => 'payments.void_or_refund', 'name' => 'Void Payments & Issue Refunds', 'module' => 'payments'],

            // Kitchen Production
            ['slug' => 'production.view', 'name' => 'View Kitchen Queue', 'module' => 'production'],
            ['slug' => 'production.assign', 'name' => 'Assign Production Tasks', 'module' => 'production'],
            ['slug' => 'production.update', 'name' => 'Update Production Progress', 'module' => 'production'],

            // Fulfillment & Quality Checking
            ['slug' => 'fulfillment.view', 'name' => 'View Fulfillment Queue', 'module' => 'fulfillment'],
            ['slug' => 'fulfillment.verify', 'name' => 'Record Fulfillment Verifications', 'module' => 'fulfillment'],
            ['slug' => 'fulfillment.approve_exception', 'name' => 'Approve Fulfillment Exceptions', 'module' => 'fulfillment'],

            // Delivery & Pickup
            ['slug' => 'deliveries.view', 'name' => 'View Deliveries & Pickups', 'module' => 'deliveries'],
            ['slug' => 'deliveries.assign', 'name' => 'Assign Riders & Schedules', 'module' => 'deliveries'],
            ['slug' => 'deliveries.confirm_pickup', 'name' => 'Confirm Walk-in Pickups', 'module' => 'deliveries'],
            ['slug' => 'deliveries.update_status', 'name' => 'Update Assigned Delivery Status', 'module' => 'deliveries'],

            // Reports, Staff & Settings
            ['slug' => 'reports.view', 'name' => 'View & Export Reports', 'module' => 'reports'],
            ['slug' => 'staff.manage', 'name' => 'Manage Staff & Roles', 'module' => 'staff'],
            ['slug' => 'settings.manage', 'name' => 'Manage System Settings & Audit Logs', 'module' => 'settings'],
        ];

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
