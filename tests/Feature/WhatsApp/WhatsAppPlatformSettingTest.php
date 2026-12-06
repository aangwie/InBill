<?php

namespace Tests\Feature\WhatsApp;

use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsAppPlatformSetting;
use App\Models\WhatsAppSession;
use App\Services\WhatsApp\SessionState;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeWhatsAppGateway;
use Tests\Support\InteractsWithWhatsApp;
use Tests\TestCase;

/**
 * Pengaturan gateway WhatsApp tingkat platform (hanya Super Admin).
 */
class WhatsAppPlatformSettingTest extends TestCase
{
    use InteractsWithWhatsApp, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_superadmin_can_open_the_platform_whatsapp_settings(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->get(route('admin.settings.whatsapp.index'))
            ->assertOk()
            ->assertSee('Kredensial Gateway');
    }

    public function test_superadmin_can_store_the_gateway_credentials(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->put(route('admin.settings.whatsapp.update'), [
                'base_url' => 'https://wa.contoh.com/',
                'api_key' => 'rahasia-123',
                'default_country_code' => '62',
                'timeout' => 20,
                'is_active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $setting = WhatsAppPlatformSetting::singleton();

        $this->assertSame('https://wa.contoh.com/', $setting->base_url);
        $this->assertSame('https://wa.contoh.com', $setting->normalizedBaseUrl());
        $this->assertSame(20, $setting->timeout);
        $this->assertTrue($setting->is_active);
        $this->assertTrue($setting->isReady());
        $this->assertSame($superadmin->getKey(), $setting->updated_by);

        // API key disimpan terenkripsi, bukan sebagai teks biasa.
        $this->assertSame('rahasia-123', $setting->api_key);
        $this->assertNotSame('rahasia-123', DB::table('whatsapp_platform_settings')->value('api_key'));
    }

    public function test_api_key_is_kept_when_the_field_is_left_blank(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)->put(route('admin.settings.whatsapp.update'), [
            'base_url' => 'https://wa.contoh.com',
            'api_key' => 'kunci-awal',
            'default_country_code' => '62',
            'timeout' => 15,
            'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $this->actingAs($superadmin)->put(route('admin.settings.whatsapp.update'), [
            'base_url' => 'https://wa-baru.contoh.com',
            'api_key' => '',
            'default_country_code' => '62',
            'timeout' => 30,
            'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $setting = WhatsAppPlatformSetting::singleton();

        $this->assertSame('kunci-awal', $setting->api_key);
        $this->assertSame('https://wa-baru.contoh.com', $setting->base_url);
        $this->assertSame(30, $setting->timeout);
    }

    public function test_activating_the_gateway_without_a_base_url_shows_a_warning(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->put(route('admin.settings.whatsapp.update'), [
                'base_url' => '',
                'default_country_code' => '62',
                'timeout' => 15,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('base_url');

        $this->assertFalse(WhatsAppPlatformSetting::singleton()->isReady());
    }

    public function test_admin_tenant_cannot_change_the_platform_gateway(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.whatsapp.update'), [
                'base_url' => 'https://wa.contoh.com',
                'default_country_code' => '62',
                'timeout' => 15,
                'is_active' => '1',
            ])
            ->assertForbidden();
    }

    public function test_platform_page_lists_sessions_of_every_tenant(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        WhatsAppSession::factory()->forTenant($tenantA)->connected()->create();
        WhatsAppSession::factory()->forTenant($tenantB)->create();

        $response = $this->actingAs($superadmin)
            ->get(route('admin.settings.whatsapp.index'))
            ->assertOk();

        $this->assertSame(2, $response->viewData('sessions')->count());
        $this->assertSame(1, $response->viewData('connectedCount'));
    }

    public function test_base_url_and_active_state_come_from_the_config_default(): void
    {
        config(['services.whatsapp.base_url' => 'https://gateway.billnesia.com']);

        $setting = WhatsAppPlatformSetting::singleton();

        $this->assertSame('https://gateway.billnesia.com', $setting->base_url);
        $this->assertTrue($setting->is_active, 'Gateway langsung aktif agar admin mitra tinggal scan QR.');
        $this->assertTrue($setting->isReady());
    }

    public function test_gateway_is_not_ready_when_no_url_is_available(): void
    {
        config(['services.whatsapp.base_url' => null]);

        $setting = WhatsAppPlatformSetting::singleton();

        $this->assertFalse($setting->isConfigured());
        $this->assertFalse($setting->isReady());
        $this->assertNull($setting->normalizedBaseUrl());
    }

    public function test_superadmin_can_test_the_gateway_connection(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill([
            'base_url' => 'https://gateway.billnesia.com',
            'is_active' => true,
        ])->save();

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());
        $gateway->health = [
            'status' => 'ok',
            'engine' => 'Baileys',
            'activeSessions' => 3,
            'dns' => 'Connected',
        ];

        $this->actingAs($superadmin)
            ->post(route('admin.settings.whatsapp.test'))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $setting = WhatsAppPlatformSetting::singleton();

        $this->assertSame('ok', $setting->last_test_status);
        $this->assertNotNull($setting->last_tested_at);
        $this->assertStringContainsString('Baileys', (string) $setting->last_test_message);
        $this->assertStringContainsString('3 sesi aktif', (string) $setting->last_test_message);
    }

    public function test_failed_connection_test_is_recorded_on_the_setting(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill([
            'base_url' => 'https://gateway.billnesia.com',
        ])->save();

        $gateway = $this->fakeWhatsApp();
        $gateway->failWith = 'timeout';

        $this->actingAs($superadmin)
            ->post(route('admin.settings.whatsapp.test'))
            ->assertSessionHasErrors('whatsapp');

        $setting = WhatsAppPlatformSetting::singleton();

        $this->assertSame('failed', $setting->last_test_status);
        $this->assertNotNull($setting->last_tested_at);
    }

    public function test_connection_test_requires_a_base_url(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill(['base_url' => null])->save();
        $this->fakeWhatsApp();

        $this->actingAs($superadmin)
            ->post(route('admin.settings.whatsapp.test'))
            ->assertSessionHasErrors('base_url');
    }

    public function test_admin_tenant_cannot_test_the_platform_gateway(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->post(route('admin.settings.whatsapp.test'))
            ->assertForbidden();
    }

    public function test_superadmin_can_request_a_test_device_qr(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill([
            'base_url' => 'https://gateway.billnesia.com',
            'is_active' => true,
        ])->save();

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::waitingQr('data:image/png;base64,DDDD'));

        $this->actingAs($superadmin)
            ->post(route('admin.settings.whatsapp.test-device'), ['device_id' => 'inbill-test'])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('whatsapp_test_device', 'inbill-test');

        $this->assertSame(['inbill-test'], $gateway->started);
    }

    public function test_test_device_id_is_sanitized_and_defaulted(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill([
            'base_url' => 'https://gateway.billnesia.com',
            'is_active' => true,
        ])->save();

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::waitingQr());

        $this->actingAs($superadmin)
            ->post(route('admin.settings.whatsapp.test-device'), ['device_id' => 'uji coba/../x!'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('whatsapp_test_device', 'ujicobax');

        $this->actingAs($superadmin)
            ->post(route('admin.settings.whatsapp.test-device'), ['device_id' => '!!!'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('whatsapp_test_device', 'inbill-test');

        $this->assertSame(['ujicobax', 'inbill-test'], $gateway->started);
    }

    public function test_requesting_a_new_test_qr_forces_a_gateway_reset(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill([
            'base_url' => 'https://gateway.billnesia.com',
            'is_active' => true,
        ])->save();

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::waitingQr());

        $this->actingAs($superadmin)
            ->withSession(['whatsapp_test_device' => 'inbill-test'])
            ->post(route('admin.settings.whatsapp.test-device'), [
                'device_id' => 'inbill-test',
                'force' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(['inbill-test'], $gateway->forced);
    }

    public function test_test_device_status_returns_the_qr_image(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill([
            'base_url' => 'https://gateway.billnesia.com',
            'is_active' => true,
        ])->save();

        $this->fakeWhatsApp(FakeWhatsAppGateway::waitingQr('data:image/png;base64,EEEE'));

        $this->actingAs($superadmin)
            ->withSession(['whatsapp_test_device' => 'inbill-test'])
            ->getJson(route('admin.settings.whatsapp.test-device.status'))
            ->assertOk()
            ->assertJson([
                'status' => 'waiting_qr',
                'qr' => 'data:image/png;base64,EEEE',
                'device_id' => 'inbill-test',
                'error' => false,
            ]);
    }

    /**
     * Selama QR belum tersedia, panel uji menampilkan status mentah gateway
     * beserta log inisialisasinya sebagai bahan diagnosis.
     */
    public function test_test_device_status_includes_gateway_diagnostics_while_waiting(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill([
            'base_url' => 'https://gateway.billnesia.com',
            'is_active' => true,
        ])->save();

        $gateway = $this->fakeWhatsApp(new FakeWhatsAppGateway(
            new SessionState(
                SessionState::WAITING_QR,
                raw: ['status' => 'initializing', 'message' => 'Generating QR code, please wait...'],
            )
        ));
        $gateway->logs = ['Starting new session initialization...'];

        $this->actingAs($superadmin)
            ->withSession(['whatsapp_test_device' => 'inbill-test'])
            ->getJson(route('admin.settings.whatsapp.test-device.status'))
            ->assertOk()
            ->assertJson([
                'status' => 'waiting_qr',
                'qr' => null,
                'raw_status' => 'initializing',
                'gateway_message' => 'Generating QR code, please wait...',
                'gateway_logs' => ['Starting new session initialization...'],
            ]);
    }

    public function test_test_device_status_without_a_device_returns_idle(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->getJson(route('admin.settings.whatsapp.test-device.status'))
            ->assertOk()
            ->assertJson(['status' => 'idle', 'qr' => null]);
    }

    public function test_test_device_status_reports_gateway_errors(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill([
            'base_url' => 'https://gateway.billnesia.com',
            'is_active' => true,
        ])->save();

        $gateway = $this->fakeWhatsApp();
        $gateway->failWith = 'timeout';

        $this->actingAs($superadmin)
            ->withSession(['whatsapp_test_device' => 'inbill-test'])
            ->getJson(route('admin.settings.whatsapp.test-device.status'))
            ->assertOk()
            ->assertJson(['status' => 'error', 'qr' => null, 'error' => true]);
    }

    public function test_superadmin_can_disconnect_the_test_device(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill([
            'base_url' => 'https://gateway.billnesia.com',
            'is_active' => true,
        ])->save();

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($superadmin)
            ->withSession(['whatsapp_test_device' => 'inbill-test'])
            ->post(route('admin.settings.whatsapp.test-device.disconnect'))
            ->assertRedirect()
            ->assertSessionMissing('whatsapp_test_device');

        $this->assertSame(['inbill-test'], $gateway->loggedOut);
    }

    public function test_test_device_panel_is_rendered_after_requesting_a_qr(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        WhatsAppPlatformSetting::singleton()->forceFill([
            'base_url' => 'https://gateway.billnesia.com',
            'is_active' => true,
        ])->save();

        $response = $this->actingAs($superadmin)
            ->withSession(['whatsapp_test_device' => 'inbill-test'])
            ->get(route('admin.settings.whatsapp.index'))
            ->assertOk();

        $this->assertSame('inbill-test', $response->viewData('testDevice'));
        $response->assertSee('Tes Scan QR')
            ->assertSee('data-whatsapp-always-poll', false)
            ->assertSee('data-whatsapp-qr-img', false);
    }
}
