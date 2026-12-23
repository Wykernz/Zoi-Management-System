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

    public function test_can_update_settings_and_view_audit_logs(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();

        $this->actingAs($admin)
            ->put(route('settings.update'), [
                'business_name' => 'Zoi Pastry & Pasta',
                'business_phone' => '0917-999-8888',
                'business_address' => 'BGC, Taguig City',
                'currency_symbol' => '₱',
                'order_reference_prefix' => 'zoi',
                'default_delivery_fee' => 180.00,
                'delivery_require_full_payment' => 1,
            ])
            ->assertSessionHas('success');

        $settings = app(SettingService::class);
        $this->assertSame('Zoi Pastry & Pasta', $settings->get('business.name'));
        $this->assertSame(180.0, $settings->get('orders.default_delivery_fee'));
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
