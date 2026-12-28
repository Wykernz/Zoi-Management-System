<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SettingSeeder::class);

        $owner = User::firstOrCreate(
            ['email' => 'zoiebernate@gmail.com'],
            [
                'name' => 'Zoi Owner',
                'password' => Hash::make('Zorii1301'),
                'is_active' => true,
            ]
        );

        Customer::firstOrCreate(
            ['phone' => '09171234567'],
            [
                'name' => 'Maria Santos',
                'email' => 'maria@example.com',
                'address' => 'Makati City',
                'notes' => 'Prefers morning pickup.',
            ]
        );

        $cake = Product::firstOrCreate(
            ['slug' => 'signature-chocolate-moist-cake'],
            [
                'name' => 'Signature Chocolate Moist Cake',
                'description' => 'Rich dark chocolate sponge with fudge ganache.',
                'is_available' => true,
                'is_archived' => false,
            ]
        );

        if ($cake->variants()->count() === 0) {
            $cake->variants()->createMany([
                ['name' => '6-inch Round', 'price' => 850.00, 'is_available' => true, 'sort_order' => 1],
                ['name' => '8-inch Round', 'price' => 1350.00, 'is_available' => true, 'sort_order' => 2],
            ]);
        }

        $lasagna = Product::firstOrCreate(
            ['slug' => 'baked-beef-lasagna'],
            [
                'name' => 'Baked Beef Lasagna',
                'description' => 'Slow-simmered beef ragu layered with creamy bechamel.',
                'is_available' => true,
                'is_archived' => false,
            ]
        );

        if ($lasagna->variants()->count() === 0) {
            $lasagna->variants()->createMany([
                ['name' => 'Medium Tray', 'price' => 980.00, 'is_available' => true, 'sort_order' => 1],
                ['name' => 'Large Tray', 'price' => 1850.00, 'is_available' => true, 'sort_order' => 2],
            ]);
        }

        InventoryItem::firstOrCreate(
            ['name' => 'All-Purpose Flour'],
            ['unit' => 'kg', 'current_stock' => 15.000, 'reorder_level' => 5.000, 'unit_cost' => 65.00]
        );

        InventoryItem::firstOrCreate(
            ['name' => 'Unsalted Butter'],
            ['unit' => 'blocks', 'current_stock' => 4.000, 'reorder_level' => 6.000, 'unit_cost' => 145.00]
        );

        Expense::firstOrCreate(
            ['description' => 'Baking Supplies Restock'],
            [
                'category' => 'ingredients',
                'amount' => 1250.00,
                'expense_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'created_by' => $owner->id,
            ]
        );
    }
}
