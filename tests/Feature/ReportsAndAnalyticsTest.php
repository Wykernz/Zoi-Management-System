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

    public function test_can_view_reports_across_all_periods_and_print_view(): void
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

    public function test_can_export_all_csv_report_types_and_invalid_type_returns_404(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();

        $expectedHeaders = [
            'sales' => 'Order Reference',
            'unpaid' => 'Remaining Balance (PHP)',
            'products' => 'Gross Revenue (PHP)',
            'fulfillment' => 'Avg Checklist Progress (%)',
        ];

        foreach ($expectedHeaders as $type => $header) {
            $response = $this->actingAs($admin)->get(route('reports.export', ['type' => $type, 'period' => 'monthly']));
            $response->assertOk();
            $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
            $this->assertStringContainsString($header, $response->streamedContent());
        }

        foreach (['production', 'deliveries', 'invalid-report'] as $removedType) {
            $this->actingAs($admin)
                ->get(route('reports.export', ['type' => $removedType]))
                ->assertNotFound();
        }
    }

    public function test_redesigned_dashboard_shows_kpis_chart_and_fulfillment_progress(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sales Today')
            ->assertSee('14-Day Sales Trend')
            ->assertSee('Fulfillment Progress')
            ->assertSee('Recent Orders')
            ->assertSee('Recent Payments')
            ->assertDontSee('Kitchen');
    }
}
