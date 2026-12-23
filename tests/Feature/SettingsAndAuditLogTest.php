<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SettingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsAndAuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_admin_staff_cannot_access_settings_or_audit_logs(): void
    {
        foreach (['orders@zoi.test', 'kitchen@zoi.test', 'fulfillment@zoi.test', 'delivery@zoi.test'] as $email) {
            $user = User::where('email', $email)->firstOrFail();

            $this->actingAs($user)->get(route('settings.edit'))->assertForbidden();
            $this->actingAs($user)->put(route('settings.update'), [])->assertForbidden();
            $this->actingAs($user)->get(route('settings.audit-logs'))->assertForbidden();
        }
    }

    public function test_admin_can_update_settings_and_view_audit_logs(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();

        $this->actingAs($admin)
            ->put(route('settings.update'), [
                'business_name' => 'Zoi Bakery & Pasta Kitchen',
                'business_phone' => '0917-999-8888',
                'business_address' => 'BGC, Taguig City',
                'currency_symbol' => '₱',
                'order_reference_prefix' => 'zoi',
                'default_delivery_fee' => 180.00,
                'order_staff_max_discount_percent' => 15,
                'production_auto_queue_trigger' => 'on_down_payment',
                'delivery_require_full_payment' => 1,
            ])
            ->assertSessionHas('success');

        $settings = app(SettingService::class);
        $this->assertSame('Zoi Bakery & Pasta Kitchen', $settings->get('business.name'));
        $this->assertSame(180.0, $settings->get('orders.default_delivery_fee'));
        $this->assertSame(15, $settings->get('orders.order_staff_max_discount_percent'));
        $this->assertSame('on_down_payment', $settings->get('production.auto_queue_trigger'));
        $this->assertTrue($settings->get('delivery.require_full_payment'));

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'settings.updated',
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('settings.audit-logs', ['search' => 'settings.updated']))
            ->assertOk()
            ->assertSee('Updated system business rules');
    }
}
