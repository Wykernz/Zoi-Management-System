<?php

namespace Database\Seeders;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentCheckStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\ProductionStatus;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\FulfillmentCheck;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductionTask;
use App\Models\ProductionUpdate;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SampleBusinessDataSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed Categories, Products, and Variants (Prices in Philippine Pesos)
        $catalog = [
            'Cakes' => [
                'description' => 'Handcrafted celebration cakes and signature whole cakes.',
                'products' => [
                    [
                        'name' => 'Signature Chocolate Moist Cake',
                        'description' => 'Rich dark cocoa sponge layered with silky chocolate ganache.',
                        'variants' => [
                            ['name' => '6-inch Round', 'sku' => 'CAKE-CHOC-6', 'price' => 850.00],
                            ['name' => '8-inch Round', 'sku' => 'CAKE-CHOC-8', 'price' => 1350.00],
                        ],
                    ],
                    [
                        'name' => 'Ube Macapuno Chiffon Cake',
                        'description' => 'Soft purple yam chiffon finished with creamy macapuno frosting.',
                        'variants' => [
                            ['name' => '8-inch Round', 'sku' => 'CAKE-UBE-8', 'price' => 1280.00],
                        ],
                    ],
                ],
            ],
            'Cupcakes' => [
                'description' => 'Freshly baked artisanal cupcakes with signature buttercream swirls.',
                'products' => [
                    [
                        'name' => 'Red Velvet Cream Cheese Cupcakes',
                        'description' => 'Velvety cocoa cupcakes topped with tangy whipped cream cheese.',
                        'variants' => [
                            ['name' => 'Single Piece', 'sku' => 'CUP-RV-1', 'price' => 75.00],
                            ['name' => 'Box of 6', 'sku' => 'CUP-RV-6', 'price' => 420.00],
                            ['name' => 'Box of 12', 'sku' => 'CUP-RV-12', 'price' => 780.00],
                        ],
                    ],
                ],
            ],
            'Cookies' => [
                'description' => 'Thick, chewy gourmet cookies baked to golden perfection.',
                'products' => [
                    [
                        'name' => 'Belgian Dark Chocolate Chip Cookies',
                        'description' => 'Brown-butter cookies studded with dark Belgian chocolate chunks.',
                        'variants' => [
                            ['name' => 'Box of 6', 'sku' => 'COOK-BELG-6', 'price' => 360.00],
                            ['name' => 'Box of 12', 'sku' => 'COOK-BELG-12', 'price' => 680.00],
                        ],
                    ],
                ],
            ],
            'Lasagna' => [
                'description' => 'Layered pasta sheets baked with slow-simmered sauces and melted cheese.',
                'products' => [
                    [
                        'name' => 'Creamy Beef Baked Lasagna',
                        'description' => 'Slow-cooked beef ragu, rich bechamel, and golden mozzarella crust.',
                        'variants' => [
                            ['name' => 'Solo Pan', 'sku' => 'LAS-BEEF-SOLO', 'price' => 260.00],
                            ['name' => 'Medium Tray (5-6 pax)', 'sku' => 'LAS-BEEF-MED', 'price' => 980.00],
                            ['name' => 'Party Tray (10-12 pax)', 'sku' => 'LAS-BEEF-PTY', 'price' => 1850.00],
                        ],
                    ],
                ],
            ],
            'Pasta Trays' => [
                'description' => 'Savory pasta trays prepared fresh for family meals and events.',
                'products' => [
                    [
                        'name' => 'Truffle Mushroom Carbonara',
                        'description' => 'Al dente fettuccine tossed in roasted mushroom cream and truffle oil.',
                        'variants' => [
                            ['name' => 'Medium Tray (5-6 pax)', 'sku' => 'PASTA-TRUF-MED', 'price' => 920.00],
                            ['name' => 'Party Tray (10-12 pax)', 'sku' => 'PASTA-TRUF-PTY', 'price' => 1750.00],
                        ],
                    ],
                ],
            ],
            'Spaghetti' => [
                'description' => 'Crowd-favorite classic spaghetti trays.',
                'products' => [
                    [
                        'name' => 'Signature Sweet-Savory Spaghetti',
                        'description' => 'Classic meaty tomato sauce topped with generous grated cheddar.',
                        'variants' => [
                            ['name' => 'Medium Tray (5-6 pax)', 'sku' => 'SPAG-CLAS-MED', 'price' => 750.00],
                            ['name' => 'Party Tray (10-12 pax)', 'sku' => 'SPAG-CLAS-PTY', 'price' => 1400.00],
                        ],
                    ],
                ],
            ],
        ];

        $sortOrder = 1;
        foreach ($catalog as $categoryName => $categoryInfo) {
            $category = Category::updateOrCreate(
                ['slug' => Str::slug($categoryName)],
                [
                    'name' => $categoryName,
                    'description' => $categoryInfo['description'],
                    'sort_order' => $sortOrder++,
                    'is_active' => true,
                ]
            );

            foreach ($categoryInfo['products'] as $productData) {
                $product = Product::updateOrCreate(
                    ['slug' => Str::slug($productData['name'])],
                    [
                        'category_id' => $category->id,
                        'name' => $productData['name'],
                        'description' => $productData['description'],
                        'is_available' => true,
                        'is_archived' => false,
                    ]
                );

                $variantSort = 1;
                foreach ($productData['variants'] as $variantData) {
                    ProductVariant::updateOrCreate(
                        ['sku' => $variantData['sku']],
                        [
                            'product_id' => $product->id,
                            'name' => $variantData['name'],
                            'price' => $variantData['price'],
                            'is_available' => true,
                            'sort_order' => $variantSort++,
                        ]
                    );
                }
            }
        }

        // 2. Seed Sample Customers
        $maria = Customer::updateOrCreate(
            ['phone' => '09181234567'],
            [
                'name' => 'Maria Santos',
                'email' => 'maria.santos@example.com',
                'address' => '142 Leviste St., Salcedo Village, Makati City',
                'notes' => 'Prefers afternoon delivery around 2:00 PM. No nuts please.',
            ]
        );

        $carlo = Customer::updateOrCreate(
            ['phone' => '09179876543'],
            [
                'name' => 'Carlo Mendoza',
                'email' => 'carlo.mendoza@example.com',
                'address' => '28 Katipunan Ave., Quezon City',
                'notes' => 'Regular office catering client.',
            ]
        );

        Customer::updateOrCreate(
            ['phone' => '09205558899'],
            [
                'name' => 'Patricia Reyes',
                'email' => null,
                'address' => 'BGC High Street South, Taguig City',
                'notes' => 'Usually orders pickup for weekend family dinners.',
            ]
        );

        // 3. Seed Realistic Operational Orders (Skip if already seeded)
        $orderStaff = User::where('email', 'orders@zoi.test')->first();
        $kitchenStaff = User::where('email', 'kitchen@zoi.test')->first();
        $fulfillmentStaff = User::where('email', 'fulfillment@zoi.test')->first();
        $deliveryStaff = User::where('email', 'delivery@zoi.test')->first();

        if (! $orderStaff || ! $kitchenStaff || ! $fulfillmentStaff || ! $deliveryStaff) {
            return;
        }

        $cupcakeSingle = ProductVariant::where('sku', 'CUP-RV-1')->with('product')->first();
        $lasagnaMedium = ProductVariant::where('sku', 'LAS-BEEF-MED')->with('product')->first();
        $chocCake8 = ProductVariant::where('sku', 'CAKE-CHOC-8')->with('product')->first();

        if (! $cupcakeSingle || ! $lasagnaMedium || ! $chocCake8) {
            return;
        }

        // Sample Order 1: Demonstrates partial payment, partial production (6/10 cupcakes, 3/5 lasagna), and partial fulfillment (3/5 lasagna verified)
        if (! Order::where('order_reference', 'ZOI-20261223-0001')->exists()) {
            $subtotal = (75.00 * 10) + (980.00 * 5); // 750 + 4900 = 5650.00
            $deliveryFee = 150.00;
            $total = $subtotal + $deliveryFee; // 5800.00

            $order1 = Order::create([
                'order_reference' => 'ZOI-20261223-0001',
                'customer_id' => $maria->id,
                'created_by' => $orderStaff->id,
                'fulfillment_type' => FulfillmentType::Delivery,
                'requested_date' => now()->toDateString(),
                'requested_time' => '14:00:00',
                'status' => OrderStatus::InProgress,
                'payment_status' => PaymentStatus::PartiallyPaid,
                'fulfillment_status' => FulfillmentStatus::PartiallyFulfilled,
                'subtotal_amount' => $subtotal,
                'discount_amount' => 0.00,
                'delivery_fee' => $deliveryFee,
                'total_amount' => $total,
                'amount_paid' => 2900.00,
                'special_instructions' => 'Please pack lasagna trays with foil lids tightly sealed.',
                'confirmed_by' => $orderStaff->id,
                'confirmed_at' => now()->subHours(4),
            ]);

            $itemCupcakes = OrderItem::create([
                'order_id' => $order1->id,
                'product_id' => $cupcakeSingle->product_id,
                'product_variant_id' => $cupcakeSingle->id,
                'product_name_snapshot' => $cupcakeSingle->product->name,
                'variant_name_snapshot' => $cupcakeSingle->name,
                'unit_price' => $cupcakeSingle->price,
                'quantity' => 10,
                'line_total' => 750.00,
                'special_instructions' => 'Light cream cheese frosting.',
            ]);

            $itemLasagna = OrderItem::create([
                'order_id' => $order1->id,
                'product_id' => $lasagnaMedium->product_id,
                'product_variant_id' => $lasagnaMedium->id,
                'product_name_snapshot' => $lasagnaMedium->product->name,
                'variant_name_snapshot' => $lasagnaMedium->name,
                'unit_price' => $lasagnaMedium->price,
                'quantity' => 5,
                'line_total' => 4900.00,
                'special_instructions' => 'Extra mozzarella on top.',
            ]);

            Payment::create([
                'order_id' => $order1->id,
                'payment_type' => PaymentType::DownPayment,
                'amount' => 2900.00,
                'payment_method' => PaymentMethod::GCash,
                'reference_number' => 'GCASH-882910442',
                'idempotency_key' => 'seed-payment-zoi-0001-dp',
                'paid_at' => now()->subHours(4),
                'status' => PaymentRecordStatus::Posted,
                'notes' => '50% down payment received via GCash.',
                'recorded_by' => $orderStaff->id,
            ]);

            // Kitchen Task 1: 6 of 10 cupcakes completed (4 remaining)
            $taskCupcakes = ProductionTask::create([
                'order_id' => $order1->id,
                'order_item_id' => $itemCupcakes->id,
                'assigned_to' => $kitchenStaff->id,
                'status' => ProductionStatus::CookingBaking,
                'quantity_required' => 10,
                'quantity_started' => 10,
                'quantity_completed' => 6,
                'quantity_rejected' => 0,
                'due_date' => now()->toDateString(),
                'started_at' => now()->subHours(2),
                'remarks' => 'First tray of 6 cooled and frosted; remaining 4 in oven.',
            ]);

            ProductionUpdate::create([
                'production_task_id' => $taskCupcakes->id,
                'user_id' => $kitchenStaff->id,
                'previous_status' => ProductionStatus::Queued,
                'new_status' => ProductionStatus::CookingBaking,
                'quantity_started_delta' => 10,
                'quantity_completed_delta' => 6,
                'quantity_rejected_delta' => 0,
                'remarks' => 'Completed first batch of 6 cupcakes.',
            ]);

            // Kitchen Task 2: 3 of 5 lasagna trays completed (2 remaining)
            $taskLasagna = ProductionTask::create([
                'order_id' => $order1->id,
                'order_item_id' => $itemLasagna->id,
                'assigned_to' => $kitchenStaff->id,
                'status' => ProductionStatus::CookingBaking,
                'quantity_required' => 5,
                'quantity_started' => 5,
                'quantity_completed' => 3,
                'quantity_rejected' => 0,
                'due_date' => now()->toDateString(),
                'started_at' => now()->subHours(2),
                'remarks' => '3 trays out of oven; 2 baking.',
            ]);

            ProductionUpdate::create([
                'production_task_id' => $taskLasagna->id,
                'user_id' => $kitchenStaff->id,
                'previous_status' => ProductionStatus::Queued,
                'new_status' => ProductionStatus::CookingBaking,
                'quantity_started_delta' => 5,
                'quantity_completed_delta' => 3,
                'quantity_rejected_delta' => 0,
                'remarks' => 'First 3 lasagna trays baked and rested.',
            ]);

            // Fulfillment Check: 3 of 5 lasagna trays verified (2 remaining)
            FulfillmentCheck::create([
                'order_id' => $order1->id,
                'order_item_id' => $itemLasagna->id,
                'checked_by' => $fulfillmentStaff->id,
                'quantity_verified' => 3,
                'quantity_missing' => 0,
                'quantity_damaged' => 0,
                'quantity_rejected' => 0,
                'check_status' => FulfillmentCheckStatus::Partial,
                'is_exception' => false,
                'remarks' => '3 medium lasagna trays verified, labeled, and insulated.',
                'checked_at' => now()->subMinutes(30),
            ]);

            Delivery::create([
                'order_id' => $order1->id,
                'method' => FulfillmentType::Delivery,
                'recipient_name' => $maria->name,
                'recipient_phone' => $maria->phone,
                'delivery_address' => $maria->address,
                'scheduled_date' => now()->toDateString(),
                'scheduled_time' => '14:00:00',
                'assigned_to' => $deliveryStaff->id,
                'status' => DeliveryStatus::AwaitingFulfillment,
                'attempt_count' => 0,
                'remarks' => 'Awaiting full order verification before dispatch.',
            ]);

            ActivityLog::create([
                'user_id' => $orderStaff->id,
                'action' => 'order.confirmed',
                'subject_type' => Order::class,
                'subject_id' => $order1->id,
                'description' => 'Confirmed order ZOI-20261223-0001 and queued 2 kitchen tasks.',
                'old_values' => ['status' => OrderStatus::Pending->value],
                'new_values' => ['status' => OrderStatus::Confirmed->value],
            ]);
        }

        // Sample Order 2: Completed end-to-end (Paid, Baked, Verified, Delivered)
        if (! Order::where('order_reference', 'ZOI-20261223-0002')->exists()) {
            $order2 = Order::create([
                'order_reference' => 'ZOI-20261223-0002',
                'customer_id' => $carlo->id,
                'created_by' => $orderStaff->id,
                'fulfillment_type' => FulfillmentType::Pickup,
                'requested_date' => now()->subDay()->toDateString(),
                'requested_time' => '11:00:00',
                'status' => OrderStatus::Completed,
                'payment_status' => PaymentStatus::FullyPaid,
                'fulfillment_status' => FulfillmentStatus::Fulfilled,
                'subtotal_amount' => 1350.00,
                'discount_amount' => 0.00,
                'delivery_fee' => 0.00,
                'total_amount' => 1350.00,
                'amount_paid' => 1350.00,
                'special_instructions' => 'Dedication card: Happy Birthday Boss!',
                'confirmed_by' => $orderStaff->id,
                'confirmed_at' => now()->subDays(2),
                'completed_at' => now()->subDay(),
            ]);

            $itemCake = OrderItem::create([
                'order_id' => $order2->id,
                'product_id' => $chocCake8->product_id,
                'product_variant_id' => $chocCake8->id,
                'product_name_snapshot' => $chocCake8->product->name,
                'variant_name_snapshot' => $chocCake8->name,
                'unit_price' => $chocCake8->price,
                'quantity' => 1,
                'line_total' => 1350.00,
            ]);

            Payment::create([
                'order_id' => $order2->id,
                'payment_type' => PaymentType::Payment,
                'amount' => 1350.00,
                'payment_method' => PaymentMethod::Cash,
                'reference_number' => null,
                'idempotency_key' => 'seed-payment-zoi-0002-full',
                'paid_at' => now()->subDay(),
                'status' => PaymentRecordStatus::Posted,
                'notes' => 'Paid in full in cash upon pickup.',
                'recorded_by' => $orderStaff->id,
            ]);

            ProductionTask::create([
                'order_id' => $order2->id,
                'order_item_id' => $itemCake->id,
                'assigned_to' => $kitchenStaff->id,
                'status' => ProductionStatus::Completed,
                'quantity_required' => 1,
                'quantity_started' => 1,
                'quantity_completed' => 1,
                'quantity_rejected' => 0,
                'due_date' => now()->subDay()->toDateString(),
                'started_at' => now()->subDay()->subHours(4),
                'completed_at' => now()->subDay()->subHours(2),
                'remarks' => 'Cake finished and chilled.',
            ]);

            FulfillmentCheck::create([
                'order_id' => $order2->id,
                'order_item_id' => $itemCake->id,
                'checked_by' => $fulfillmentStaff->id,
                'quantity_verified' => 1,
                'quantity_missing' => 0,
                'quantity_damaged' => 0,
                'quantity_rejected' => 0,
                'check_status' => FulfillmentCheckStatus::Verified,
                'is_exception' => false,
                'remarks' => 'Boxed with cake knife, candles, and dedication card.',
                'checked_at' => now()->subDay()->subHour(),
            ]);

            Delivery::create([
                'order_id' => $order2->id,
                'method' => FulfillmentType::Pickup,
                'recipient_name' => $carlo->name,
                'recipient_phone' => $carlo->phone,
                'delivery_address' => null,
                'scheduled_date' => now()->subDay()->toDateString(),
                'scheduled_time' => '11:00:00',
                'assigned_to' => null,
                'status' => DeliveryStatus::PickedUp,
                'attempt_count' => 1,
                'confirmed_by' => $orderStaff->id,
                'confirmed_at' => now()->subDay(),
                'remarks' => 'Picked up by customer at counter.',
            ]);
        }
    }
}
