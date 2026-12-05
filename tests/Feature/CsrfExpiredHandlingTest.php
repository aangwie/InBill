<?php

namespace Tests\Feature;

use App\Http\Responses\CsrfTokenMismatchResponse;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Penanganan error 419 "Page Expired" di semua halaman.
 *
 * Laravel melewati pemeriksaan CSRF saat environment `testing`, sehingga setiap
 * test di sini mengubah env menjadi `local` agar middleware CSRF benar-benar
 * dijalankan dan exception 419 betul-betul terjadi.
 */
class CsrfExpiredHandlingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * Aktifkan pemeriksaan CSRF (matikan bypass khusus test).
     */
    protected function enforceCsrf(): void
    {
        $this->app['env'] = 'local';
    }

    public function test_missing_token_redirects_back_with_friendly_message(): void
    {
        $this->enforceCsrf();

        $this->from('/login')
            ->post('/login', ['email' => 'admin@inbill.test', 'password' => 'password'])
            ->assertRedirect('/login')
            ->assertSessionHas(CsrfTokenMismatchResponse::FLASH_KEY);

        $this->assertGuest();
    }

    public function test_old_input_is_kept_but_password_is_not_flashed(): void
    {
        $this->enforceCsrf();

        $this->from('/login')
            ->post('/login', [
                'email' => 'admin@inbill.test',
                'password' => 'rahasia-sekali',
            ])
            ->assertSessionHasInput('email', 'admin@inbill.test');

        $oldInput = session()->getOldInput();

        $this->assertArrayNotHasKey('password', $oldInput);
        $this->assertArrayNotHasKey('_token', $oldInput);
    }

    public function test_json_request_gets_419_with_refresh_flag(): void
    {
        $this->enforceCsrf();

        $this->postJson('/login', ['email' => 'admin@inbill.test', 'password' => 'password'])
            ->assertStatus(419)
            ->assertJsonPath('code', CsrfTokenMismatchResponse::CODE)
            ->assertJsonPath('refresh', true)
            ->assertJsonPath('message', CsrfTokenMismatchResponse::MESSAGE);
    }

    public function test_authenticated_user_is_returned_to_the_previous_page(): void
    {
        $this->enforceCsrf();

        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->from(route('admin.invoices.index'))
            ->post(route('admin.invoices.generate'), ['period_month' => 7, 'period_year' => 2026])
            ->assertRedirect(route('admin.invoices.index'))
            ->assertSessionHas(CsrfTokenMismatchResponse::FLASH_KEY);
    }

    public function test_guest_without_referer_is_sent_to_login(): void
    {
        $this->enforceCsrf();

        $this->post('/login', ['email' => 'x@example.test', 'password' => 'y'])
            ->assertRedirect(route('login'))
            ->assertSessionHas(CsrfTokenMismatchResponse::FLASH_KEY);
    }

    public function test_authenticated_user_without_referer_is_sent_to_dashboard(): void
    {
        $this->enforceCsrf();

        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->post(route('admin.invoices.generate'), ['period_month' => 7, 'period_year' => 2026])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_external_referer_is_ignored_to_prevent_open_redirect(): void
    {
        $this->enforceCsrf();

        $this->withHeader('referer', 'https://evil.example.com/steal')
            ->post('/login', ['email' => 'x@example.test', 'password' => 'y'])
            ->assertRedirect(route('login'));
    }

    public function test_csrf_token_endpoint_returns_a_usable_token(): void
    {
        $response = $this->getJson('/csrf-token')->assertOk()->assertJsonStructure(['token']);

        $token = (string) $response->json('token');

        $this->assertNotEmpty($token);
        $this->assertSame(session()->token(), $token);
    }

    public function test_request_with_fresh_token_from_endpoint_succeeds(): void
    {
        $this->enforceCsrf();

        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create([
            'email' => 'admin@inbill.test',
            'password' => 'password',
        ]);

        $token = (string) $this->getJson('/csrf-token')->json('token');

        $this->post('/login', [
            '_token' => $token,
            'email' => 'admin@inbill.test',
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_manual_abort_419_uses_the_same_handler(): void
    {
        $this->enforceCsrf();

        Route::middleware('web')->get('/__abort419', fn () => abort(419));

        $this->get('/__abort419')
            ->assertRedirect(route('login'))
            ->assertSessionHas(CsrfTokenMismatchResponse::FLASH_KEY);
    }

    public function test_error_page_is_self_contained_and_mentions_the_session(): void
    {
        $html = view('errors.419')->render();

        $this->assertStringContainsString('Sesi Anda telah berakhir', $html);
        $this->assertStringContainsString('419', $html);
        $this->assertStringContainsString('Muat Ulang Halaman', $html);
        // Halaman darurat tidak boleh bergantung pada aset hasil build.
        $this->assertStringNotContainsString('@vite', $html);
    }
}
