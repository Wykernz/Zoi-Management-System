<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guests_are_redirected_to_login_from_protected_routes(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('orders.index'))->assertRedirect(route('login'));
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_active_staff_can_login_and_logout(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();

        $response = $this->post(route('login.store'), [
            'email' => 'admin@zoi.test',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($admin);

        $admin->refresh();
        $this->assertNotNull($admin->last_login_at);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'auth.login',
        ]);

        $this->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_invalid_password_is_rejected_and_rate_limited_after_five_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), [
                'email' => 'orders@zoi.test',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        // 6th attempt must trigger rate-limit error even with valid password
        $response = $this->post(route('login.store'), [
            'email' => 'orders@zoi.test',
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_staff_cannot_login_and_active_session_is_terminated(): void
    {
        $kitchen = User::where('email', 'kitchen@zoi.test')->firstOrFail();
        $kitchen->update(['is_active' => false]);

        $this->post(route('login.store'), [
            'email' => 'kitchen@zoi.test',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        // Simulate a staff member deactivated mid-session
        $this->actingAs($kitchen)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_staff_can_change_their_own_password(): void
    {
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();

        // Wrong current password rejected
        $this->actingAs($orderStaff)
            ->put(route('profile.password.update'), [
                'current_password' => 'wrong-current',
                'password' => 'NewSecurePass123!',
                'password_confirmation' => 'NewSecurePass123!',
            ])
            ->assertSessionHasErrors('current_password');

        // Valid password update succeeds
        $this->actingAs($orderStaff)
            ->put(route('profile.password.update'), [
                'current_password' => 'password',
                'password' => 'NewSecurePass123!',
                'password_confirmation' => 'NewSecurePass123!',
            ])
            ->assertSessionHas('success');

        $orderStaff->refresh();
        $this->assertTrue(Hash::check('NewSecurePass123!', $orderStaff->password));
    }
}
