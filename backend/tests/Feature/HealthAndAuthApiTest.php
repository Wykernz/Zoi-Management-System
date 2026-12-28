<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HealthAndAuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'ok');
    }

    public function test_user_can_login_fetch_profile_and_logout_with_sanctum(): void
    {
        $user = User::create([
            'name' => 'Zoi Owner',
            'email' => 'zoiebernate@gmail.com',
            'password' => Hash::make('Zorii1301'),
            'is_active' => true,
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => 'zoiebernate@gmail.com',
            'password' => 'Zorii1301',
            'device_name' => 'iphone-pwa',
        ]);

        $login->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']]);

        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'zoiebernate@gmail.com');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized();
        $this->getJson('/api/sync/pull')->assertUnauthorized();
        $this->postJson('/api/sync/push', ['mutations' => []])->assertUnauthorized();
    }
}
