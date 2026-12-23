<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_admin_staff_cannot_access_reports_or_exports(): void
    {
        foreach (['orders@zoi.test', 'kitchen@zoi.test', 'fulfillment@zoi.test', 'delivery@zoi.test'] as $email) {
            $user = User::where('email', $email)->firstOrFail();

            $this->actingAs($user)->get(route('reports.index'))->assertForbidden();
            $this->actingAs($user)->get(route('reports.print'))->assertForbidden();
            $this->actingAs($user)->get(route('reports.export', ['type' => 'sales']))->assertForbidden();
        }
    }

    public function test_admin_can_view_reports_across_all_periods_and_print_view(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();

        foreach (['daily', 'weekly', 'monthly', 'annual'] as $period) {
            $this->actingAs($admin)
                ->get(route('reports.index', ['period' => $period]))
                ->assertOk()
                ->assertSee('7,150.00');
        }

        $this->actingAs($admin)
            ->get(route('reports.index', [
                'period' => 'custom',
                'date_from' => now()->subDays(7)->toDateString(),
                'date_to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('2,900.00');

        $this->actingAs($admin)
            ->get(route('reports.print', ['period' => 'monthly']))
            ->assertOk()
            ->assertSee('Business Summary Report');
    }

    public function test_admin_can_export_all_csv_report_types_and_invalid_type_returns_404(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();

        $expectedHeaders = [
            'sales' => 'Order Reference',
            'unpaid' => 'Remaining Balance (PHP)',
            'products' => 'Gross Revenue (PHP)',
            'production' => 'Units Completed',
            'fulfillment' => 'Units Verified',
            'deliveries' => 'Assigned Deliveries',
        ];

        foreach ($expectedHeaders as $type => $header) {
            $response = $this->actingAs($admin)->get(route('reports.export', ['type' => $type, 'period' => 'monthly']));
            $response->assertOk();
            $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
            $this->assertStringContainsString($header, $response->streamedContent());
        }

        $this->actingAs($admin)
            ->get(route('reports.export', ['type' => 'invalid-report']))
            ->assertNotFound();
    }

    public function test_enhanced_dashboard_shows_sales_chart_and_transactions_only_to_authorized_roles(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $kitchen = User::where('email', 'kitchen@zoi.test')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sales Today')
            ->assertSee('Sales Trend (Last 14 Days)')
            ->assertSee('Recent Transactions')
            ->assertSee('Popular Products');

        $this->actingAs($kitchen)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Sales Today')
            ->assertDontSee('Sales Trend (Last 14 Days)')
            ->assertDontSee('Recent Transactions')
            ->assertDontSee('Popular Products');
    }
}
