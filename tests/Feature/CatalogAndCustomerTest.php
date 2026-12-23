<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogAndCustomerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_manage_categories_and_non_admin_cannot(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();

        $this->actingAs($orderStaff)->get(route('categories.index'))->assertOk();
        $this->actingAs($orderStaff)->get(route('categories.create'))->assertForbidden();
        $this->actingAs($orderStaff)->post(route('categories.store'), ['name' => 'Pastries'])->assertForbidden();

        $this->actingAs($admin)
            ->post(route('categories.store'), [
                'name' => 'Artisan Breads',
                'description' => 'Fresh sourdough and brioche.',
                'sort_order' => 10,
                'is_active' => 1,
            ])
            ->assertRedirect(route('categories.index'));

        $category = Category::where('slug', 'artisan-breads')->firstOrFail();
        $this->assertTrue($category->is_active);

        $this->actingAs($admin)->patch(route('categories.toggle-active', $category))->assertSessionHas('success');
        $this->assertFalse($category->fresh()->is_active);
    }

    public function test_admin_can_create_update_upload_image_and_archive_product_with_variants(): void
    {
        Storage::fake('public');
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $category = Category::where('slug', 'cakes')->firstOrFail();

        $this->actingAs($orderStaff)->get(route('products.create'))->assertForbidden();

        $this->actingAs($admin)
            ->post(route('products.store'), [
                'category_id' => $category->id,
                'name' => 'Classic Basque Burnt Cheesecake',
                'description' => 'Creamy caramelized cheesecake.',
                'image' => UploadedFile::fake()->image('cheesecake.jpg'),
                'is_available' => 1,
                'variants' => [
                    ['name' => '6-inch Round', 'sku' => 'bbc-6', 'price' => 950.00, 'is_available' => 1],
                    ['name' => '8-inch Round', 'sku' => 'bbc-8', 'price' => 1550.00, 'is_available' => 1],
                ],
            ])
            ->assertRedirect();

        $product = Product::with('variants')->where('slug', 'classic-basque-burnt-cheesecake')->firstOrFail();
        $this->assertCount(2, $product->variants);
        $this->assertNotNull($product->image_path);
        Storage::disk('public')->assertExists($product->image_path);

        // Update product: modify first variant price, remove second variant (soft-deleted), add third variant
        $firstVariant = $product->variants->first();
        $secondVariant = $product->variants->last();

        $this->actingAs($admin)
            ->put(route('products.update', $product), [
                'category_id' => $category->id,
                'name' => 'Classic Basque Burnt Cheesecake',
                'description' => 'Updated recipe.',
                'is_available' => 1,
                'variants' => [
                    ['id' => $firstVariant->id, 'name' => '6-inch Round', 'sku' => 'BBC-6', 'price' => 990.00, 'is_available' => 1],
                    ['name' => 'Slice', 'sku' => 'BBC-SLICE', 'price' => 210.00, 'is_available' => 1],
                ],
            ])
            ->assertRedirect(route('products.show', $product));

        $this->assertSame('990.00', $firstVariant->fresh()->price);
        $this->assertSoftDeleted('product_variants', ['id' => $secondVariant->id]);

        // Archive product
        $this->actingAs($admin)->patch(route('products.toggle-archive', $product))->assertSessionHas('success');
        $product->refresh();
        $this->assertTrue($product->is_archived);
        $this->assertFalse($product->is_available);
    }

    public function test_customer_crud_history_and_archive_permissions(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $kitchenStaff = User::where('email', 'kitchen@zoi.test')->firstOrFail();

        $this->actingAs($kitchenStaff)->get(route('customers.index'))->assertForbidden();

        // Order staff can create & view customers
        $this->actingAs($orderStaff)
            ->post(route('customers.store'), [
                'name' => 'Elena Gomez',
                'phone' => '09175551234',
                'email' => 'elena@example.com',
                'address' => 'Ortigas Center, Pasig',
                'notes' => 'Prefers morning pickup.',
            ])
            ->assertRedirect();

        $customer = Customer::where('name', 'Elena Gomez')->firstOrFail();

        $this->actingAs($orderStaff)
            ->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Elena Gomez')
            ->assertSee('Prefers morning pickup.');

        // Order staff cannot archive customer; Admin can
        $this->actingAs($orderStaff)->delete(route('customers.destroy', $customer))->assertForbidden();

        $this->actingAs($admin)
            ->delete(route('customers.destroy', $customer))
            ->assertRedirect(route('customers.index'));

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
    }

    public function test_admin_can_delete_product_and_empty_category_safely_while_non_admin_is_forbidden(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();

        $cake = Product::with('variants')->where('slug', 'signature-chocolate-moist-cake')->firstOrFail();
        $cakeCategory = $cake->category;
        $variantIds = $cake->variants->pluck('id')->all();

        // Non-admin staff forbidden from deleting products or categories
        $this->actingAs($orderStaff)->delete(route('products.destroy', $cake))->assertForbidden();
        $this->actingAs($orderStaff)->delete(route('categories.destroy', $cakeCategory))->assertForbidden();

        // Cannot delete a category that still contains products
        $this->actingAs($admin)
            ->delete(route('categories.destroy', $cakeCategory))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted('categories', ['id' => $cakeCategory->id]);

        // Deleting a product soft-deletes the product and its variants while keeping past orders intact
        $this->actingAs($admin)
            ->delete(route('products.destroy', $cake))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('products', ['id' => $cake->id]);
        foreach ($variantIds as $variantId) {
            $this->assertSoftDeleted('product_variants', ['id' => $variantId]);
        }

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'product.deleted',
            'subject_id' => $cake->id,
        ]);

        // Deleted product no longer appears in the catalog listing (after clearing the redirect flash message)
        $this->actingAs($admin)
            ->get(route('products.index', ['search' => 'Signature Chocolate Moist Cake']))
            ->assertOk()
            ->assertSee('No products matched your filters.');

        // Historical order referencing the deleted product still resolves cleanly
        $pastOrder = Order::with('items.product', 'items.variant')
            ->where('order_reference', 'ZOI-20261223-0002')
            ->firstOrFail();
        $this->assertNotNull($pastOrder->items->first()->product);
        $this->assertNotNull($pastOrder->items->first()->variant);

        // Deleting an empty category succeeds
        $emptyCategory = Category::create([
            'name' => 'Seasonal Specials',
            'slug' => 'seasonal-specials',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->delete(route('categories.destroy', $emptyCategory))
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('categories', ['id' => $emptyCategory->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'category.deleted',
            'subject_id' => $emptyCategory->id,
        ]);
    }
}
