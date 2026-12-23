<?php

namespace App\Support;

class Permissions
{
    /**
     * Single source of truth for all system permissions across Zoi Management System.
     *
     * @return list<array{slug: string, name: string, module: string}>
     */
    public static function all(): array
    {
        return [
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
    }

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_column(self::all(), 'slug');
    }
}
