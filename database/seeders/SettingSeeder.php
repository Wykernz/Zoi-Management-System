<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['group' => 'business', 'key' => 'business.name', 'value' => 'Zoi Pastry & Pasta', 'type' => 'string'],
            ['group' => 'business', 'key' => 'business.currency_code', 'value' => 'PHP', 'type' => 'string'],
            ['group' => 'business', 'key' => 'business.currency_symbol', 'value' => '₱', 'type' => 'string'],
            ['group' => 'business', 'key' => 'business.timezone', 'value' => 'Asia/Manila', 'type' => 'string'],
            ['group' => 'business', 'key' => 'business.phone', 'value' => '0917-555-0190', 'type' => 'string'],
            ['group' => 'business', 'key' => 'business.address', 'value' => 'Makati City, Metro Manila, Philippines', 'type' => 'string'],

            ['group' => 'orders', 'key' => 'orders.reference_prefix', 'value' => 'ZOI', 'type' => 'string'],
            ['group' => 'orders', 'key' => 'orders.default_delivery_fee', 'value' => '150.00', 'type' => 'decimal'],
            ['group' => 'orders', 'key' => 'orders.order_staff_max_discount_percent', 'value' => '10', 'type' => 'integer'],

            ['group' => 'production', 'key' => 'production.auto_queue_trigger', 'value' => 'on_confirmation', 'type' => 'string'],

            ['group' => 'delivery', 'key' => 'delivery.require_full_payment', 'value' => 'false', 'type' => 'boolean'],
        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                [
                    'group' => $setting['group'],
                    'value' => $setting['value'],
                    'type' => $setting['type'],
                ]
            );
        }
    }
}
