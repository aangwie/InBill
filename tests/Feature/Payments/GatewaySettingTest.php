<?php

namespace Tests\Feature\Payments;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentGatewaySetting;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

/**
 * Kredensial gateway hanya boleh dikelola Super Admin (platform).
 */
class GatewaySettingTest extends TestCase
{
    use InteractsWithPayments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_superadmin_can_open_the_settings_page(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->get(route('admin.settings.gateway.index'))
            ->assertOk()
            ->assertSee('Midtrans')
            ->assertSee('Xendit')
            ->assertSee('/api/webhooks/midtrans')
            ->assertSee('Belum dikonfigurasi');
    }

    public function test_admin_mitra_cannot_open_gateway_settings(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->get(route('admin.settings.gateway.index'))
            ->assertForbidden();
    }

    public function test_petugas_cannot_update_gateway_settings(): void
    {
        $tenant = Tenant::factory()->create();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($petugas)
            ->put(route('admin.settings.gateway.update', 'midtrans'), [
                'provider' => 'midtrans',
                'server_key' => 'SB-Mid-server-hack',
            ])
            ->assertForbidden();

        $this->assertSame(0, PaymentGatewaySetting::query()->count());
    }

    public function test_superadmin_saves_encrypted_credentials(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->put(route('admin.settings.gateway.update', 'midtrans'), [
                'provider' => 'midtrans',
                'server_key' => 'SB-Mid-server-RAHASIA',
                'client_key' => 'SB-Mid-client-RAHASIA',
                'is_production' => '0',
                'is_active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $setting = PaymentGatewaySetting::query()->where('provider', 'midtrans')->firstOrFail();

        $this->assertSame('SB-Mid-server-RAHASIA', $setting->server_key);
        $this->assertTrue($setting->is_active);
        $this->assertTrue($setting->isConfigured());
        $this->assertSame($superadmin->getKey(), $setting->updated_by);

        // Nilai mentah di database tidak boleh berupa teks biasa.
        $raw = (string) DB::table('payment_gateway_settings')->where('provider', 'midtrans')->value('server_key');
        $this->assertStringNotContainsString('RAHASIA', $raw);
        $this->assertArrayNotHasKey('server_key', $setting->toArray());
    }

    public function test_settings_page_masks_credentials(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        PaymentGatewaySetting::query()->create([
            'provider' => 'xendit',
            'display_name' => 'Xendit',
            'secret_key' => 'xnd_development_RAHASIA',
            'callback_token' => 'token-rahasia',
            'is_active' => true,
        ]);

        $response = $this->actingAs($superadmin)->get(route('admin.settings.gateway.index'))->assertOk();

        $response->assertDontSee('xnd_development_RAHASIA');
        $response->assertDontSee('token-rahasia');
        $response->assertSee('••••');
    }

    public function test_only_one_gateway_can_be_active(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)->put(route('admin.settings.gateway.update', 'midtrans'), [
            'provider' => 'midtrans',
            'server_key' => 'SB-Mid-server-A',
            'is_active' => '1',
        ]);

        $this->actingAs($superadmin)->put(route('admin.settings.gateway.update', 'xendit'), [
            'provider' => 'xendit',
            'secret_key' => 'xnd-A',
            'callback_token' => 'cb-A',
            'is_active' => '1',
        ]);

        $this->assertFalse(
            (bool) PaymentGatewaySetting::query()->where('provider', 'midtrans')->value('is_active')
        );
        $this->assertTrue(
            (bool) PaymentGatewaySetting::query()->where('provider', 'xendit')->value('is_active')
        );
    }

    public function test_blank_credentials_keep_the_previous_values(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        PaymentGatewaySetting::query()->create([
            'provider' => 'midtrans',
            'display_name' => 'Midtrans',
            'server_key' => 'SB-Mid-server-LAMA',
            'is_active' => true,
        ]);

        $this->actingAs($superadmin)->put(route('admin.settings.gateway.update', 'midtrans'), [
            'provider' => 'midtrans',
            'server_key' => '',
            'is_production' => '1',
            'is_active' => '1',
        ]);

        $setting = PaymentGatewaySetting::query()->where('provider', 'midtrans')->firstOrFail();

        $this->assertSame('SB-Mid-server-LAMA', $setting->server_key);
        $this->assertTrue($setting->is_production);
    }

    public function test_gateway_charge_is_blocked_when_superadmin_has_not_configured_it(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $customer = Customer::factory()->forTenant($tenant)->create();
        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.invoices.charge', $invoice), ['channel' => 'qris'])
            ->assertSessionHasErrors('payment');

        $this->assertSame(0, Payment::query()->withoutTenantScope()->count());
    }

    public function test_gateway_charge_works_after_superadmin_configures_it(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $customer = Customer::factory()->forTenant($tenant)->create();
        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        PaymentGatewaySetting::query()->create([
            'provider' => 'midtrans',
            'display_name' => 'Midtrans',
            'server_key' => 'SB-Mid-server-AKTIF',
            'is_active' => true,
        ]);

        $this->fakeGateway();

        $this->actingAs($admin)
            ->post(route('admin.invoices.charge', $invoice), ['channel' => 'va_bca'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Payment::query()->withoutTenantScope()->pending()->count());
    }
}
