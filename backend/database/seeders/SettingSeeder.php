<?php

namespace Database\Seeders;

use App\Services\SettingService;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = app(SettingService::class);

        $defaults = [
            ['business', 'business.name', 'Patisserie de Zoi', 'string'],
            ['business', 'business.phone', '', 'string'],
            ['business', 'business.address', '', 'string'],
            ['business', 'business.currency_symbol', '₱', 'string'],
            ['orders', 'orders.reference_prefix', 'ZOI', 'string'],
            ['orders', 'orders.default_delivery_fee', '150.00', 'decimal'],
            ['delivery', 'delivery.require_full_payment', false, 'boolean'],
        ];

        foreach ($defaults as [$group, $key, $value, $type]) {
            $settings->set($key, $value, $group, $type);
        }
    }
}
