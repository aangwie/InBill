<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_login_page_can_be_rendered(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Masuk ke dashboard');
    }

    public function test_active_user_can_login(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->admin()->forTenant($tenant)->create(['email' => 'admin@example.test']);

        $response = $this->post(route('login.store'), [
            'email' => 'admin@example.test',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_user_cannot_login_with_wrong_password(): void
    {
        User::factory()->create(['email' => 'petugas@example.test']);

        $this->post(route('login.store'), [
            'email' => 'petugas@example.test',
            'password' => 'kata-sandi-salah',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->inactive()->create(['email' => 'nonaktif@example.test']);

        $this->post(route('login.store'), [
            'email' => 'nonaktif@example.test',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_of_inactive_tenant_cannot_login(): void
    {
        $tenant = Tenant::factory()->inactive()->create();
        User::factory()->admin()->forTenant($tenant)->create(['email' => 'admin@nonaktif.test']);

        $this->post(route('login.store'), [
            'email' => 'admin@nonaktif.test',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_api_login_returns_sanctum_token(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->admin()->forTenant($tenant)->create(['email' => 'api@example.test']);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'api@example.test',
            'password' => 'password',
            'device_name' => 'flutter-test',
        ]);

        $response->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.email', 'api@example.test')
            ->assertJsonPath('user.role', User::ROLE_ADMIN)
            ->assertJsonPath('user.tenant.id', $tenant->getKey())
            ->assertJsonPath('user.roles.0', User::ROLE_ADMIN);

        $this->assertNotEmpty($response->json('token'));
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'flutter-test']);
    }

    public function test_api_login_rejects_inactive_tenant(): void
    {
        $tenant = Tenant::factory()->inactive()->create();
        User::factory()->admin()->forTenant($tenant)->create(['email' => 'api@nonaktif.test']);

        $this->postJson('/api/auth/login', [
            'email' => 'api@nonaktif.test',
            'password' => 'password',
        ])->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_api_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_api_me_returns_authenticated_user(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->admin()->forTenant($tenant)->create();
        $token = $user->createToken('flutter-test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.tenant.id', $tenant->getKey());
    }

    public function test_api_logout_revokes_the_current_token(): void
    {
        $user = User::factory()->create();
        $newToken = $user->createToken('flutter-test');

        $this->withHeader('Authorization', 'Bearer '.$newToken->plainTextToken)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $newToken->accessToken->getKey(),
        ]);
    }
}
