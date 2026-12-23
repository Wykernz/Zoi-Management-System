<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\ProductionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DeploymentToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_seeder_seeds_only_roles_permissions_and_settings(): void
    {
        $this->seed(ProductionSeeder::class);

        $this->assertDatabaseCount('roles', 5);
        $this->assertDatabaseCount('permissions', 30);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('settings', ['key' => 'business.currency_symbol', 'value' => '₱']);
    }

    public function test_create_admin_command_provisions_active_admin_and_rejects_duplicates(): void
    {
        $this->seed(ProductionSeeder::class);

        $this->artisan('zoi:create-admin', [
            '--name' => 'Zoi Real Owner',
            '--email' => 'owner@zoibakery.ph',
            '--phone' => '09171234567',
            '--password' => 'StrongOwnerPass123!',
        ])->assertSuccessful();

        $owner = User::with('roles')->where('email', 'owner@zoibakery.ph')->firstOrFail();
        $this->assertTrue($owner->is_active);
        $this->assertTrue($owner->isAdmin());
        $this->assertTrue(Hash::check('StrongOwnerPass123!', $owner->password));
        $this->assertTrue(Role::where('slug', 'admin')->exists());

        // Duplicate email must fail safely
        $this->artisan('zoi:create-admin', [
            '--name' => 'Duplicate Owner',
            '--email' => 'owner@zoibakery.ph',
            '--password' => 'AnotherPass123!',
        ])->assertFailed();
    }

    public function test_backup_command_handles_non_mysql_connection_gracefully(): void
    {
        // PHPUnit uses SQLite :memory:, so backup command must warn and exit cleanly without crashing
        $this->artisan('zoi:backup-db')->assertFailed();
    }

    public function test_daily_backup_schedule_is_registered(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events());

        $hasBackup = $events->contains(
            fn ($event) => str_contains((string) $event->command, 'zoi:backup-db')
        );

        $this->assertTrue($hasBackup, 'Expected zoi:backup-db to be scheduled daily.');
    }
}
