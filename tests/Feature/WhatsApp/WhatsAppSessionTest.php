<?php

namespace Tests\Feature\WhatsApp;

use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsAppSession;
use App\Services\WhatsApp\SessionState;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeWhatsAppGateway;
use Tests\Support\InteractsWithWhatsApp;
use Tests\TestCase;

/**
 * Sesi WhatsApp milik mitra: minta QR, polling status, putuskan sesi,
 * simpan template, dan kirim pesan uji.
 */
class WhatsAppSessionTest extends TestCase
{
    use InteractsWithWhatsApp, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @return array{0: Tenant, 1: User}
     */
    protected function tenantWithAdmin(): array
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        return [$tenant, $admin];
    }

    public function test_admin_can_open_the_whatsapp_page(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $response = $this->actingAs($admin)
            ->get(route('admin.whatsapp.index'))
            ->assertOk();

        $session = $response->viewData('session');

        $this->assertSame($tenant->getKey(), $session->tenant_id);
        $this->assertSame('mitra-'.$tenant->getKey(), $session->session_key);
        $this->assertSame(WhatsAppSession::STATUS_DISCONNECTED, $session->status);
        $this->assertFalse($response->viewData('gatewayReady'));
    }

    public function test_petugas_cannot_open_the_whatsapp_page(): void
    {
        [$tenant] = $this->tenantWithAdmin();

        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($petugas)->get(route('admin.whatsapp.index'))->assertForbidden();
    }

    public function test_superadmin_has_no_whatsapp_session(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)->get(route('admin.whatsapp.index'))->assertForbidden();
    }

    public function test_connect_stores_the_qr_from_the_gateway(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::waitingQr('qr-payload-demo'));

        $this->actingAs($admin)
            ->post(route('admin.whatsapp.connect'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $session = WhatsAppSession::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame(WhatsAppSession::STATUS_WAITING_QR, $session->status);
        $this->assertSame('qr-payload-demo', $session->qr_string);
        $this->assertNotNull($session->qr_expires_at);
        $this->assertSame(['mitra-'.$tenant->getKey()], $gateway->started);
    }

    public function test_connect_is_rejected_when_the_platform_gateway_is_not_ready(): void
    {
        [, $admin] = $this->tenantWithAdmin();

        // Tanpa fake: pengaturan platform masih kosong sehingga gateway belum siap.
        $this->actingAs($admin)
            ->from(route('admin.whatsapp.index'))
            ->post(route('admin.whatsapp.connect'))
            ->assertRedirect(route('admin.whatsapp.index'))
            ->assertSessionHasErrors('whatsapp');
    }

    public function test_reload_qr_requests_a_forced_reset_from_the_gateway(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)->waitingQr('qr-lama')->create();

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::waitingQr('data:image/png;base64,BBBB'));

        $this->actingAs($admin)
            ->post(route('admin.whatsapp.connect'), ['force' => '1'])
            ->assertSessionHasNoErrors();

        $session = WhatsAppSession::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame(['mitra-'.$tenant->getKey()], $gateway->forced);
        $this->assertSame('data:image/png;base64,BBBB', $session->qr_string);
        $this->assertTrue($session->qrIsImage());
    }

    public function test_qr_data_url_is_rendered_as_an_image(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)
            ->waitingQr('data:image/png;base64,AAAA')
            ->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.whatsapp.index'))
            ->assertOk();

        $this->assertTrue($response->viewData('session')->qrIsImage());
        $response->assertSee('data:image/png;base64,AAAA', false);
    }

    /**
     * Saat gateway masih menyiapkan sesi (`initializing`) tidak ada QR baru;
     * QR terakhir harus dipertahankan agar gambar tidak hilang/berkedip.
     */
    public function test_qr_is_kept_while_the_gateway_is_still_initializing(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)
            ->waitingQr('data:image/png;base64,FFFF')
            ->create();

        $this->fakeWhatsApp(new FakeWhatsAppGateway(new SessionState(SessionState::WAITING_QR)));

        $response = $this->actingAs($admin)
            ->getJson(route('admin.whatsapp.status'))
            ->assertOk()
            ->assertJson(['qr' => 'data:image/png;base64,FFFF']);

        $this->assertSame(
            'data:image/png;base64,FFFF',
            WhatsAppSession::query()->forTenant($tenant->getKey())->firstOrFail()->qr_string
        );
    }

    /**
     * Regresi: perangkat yang belum pernah terhubung dilaporkan `disconnected`
     * oleh gateway, tetapi QR tetap harus tersimpan dan tampil di halaman.
     */
    public function test_qr_from_a_new_device_is_stored_and_returned(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $this->fakeWhatsApp(FakeWhatsAppGateway::waitingQr('data:image/png;base64,GGGG'));

        $this->actingAs($admin)
            ->getJson(route('admin.whatsapp.status'))
            ->assertOk()
            ->assertJson([
                'status' => WhatsAppSession::STATUS_WAITING_QR,
                'qr' => 'data:image/png;base64,GGGG',
            ]);

        $this->assertSame(
            'data:image/png;base64,GGGG',
            WhatsAppSession::query()->forTenant($tenant->getKey())->firstOrFail()->qr_string
        );
    }

    /**
     * Gateway yang terus menerus ditolak WhatsApp (405) tidak boleh membuat
     * halaman berputar selamanya pada status "Menunggu scan QR".
     */
    public function test_stalled_gateway_is_reported_as_an_error_instead_of_waiting(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $gateway = $this->fakeWhatsApp(new FakeWhatsAppGateway(new SessionState(SessionState::WAITING_QR)));
        $gateway->logs = [
            '[1:41:09 PM] Connection closed. Status: 405, Reconnecting: false',
            '[1:41:09 PM] Clearing session directory due to status 405...',
        ];

        $response = $this->actingAs($admin)
            ->getJson(route('admin.whatsapp.status'))
            ->assertOk()
            ->assertJson(['status' => WhatsAppSession::STATUS_ERROR, 'qr' => null]);

        $this->assertStringContainsString('405', (string) $response->json('blocked_message'));

        $session = WhatsAppSession::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame(WhatsAppSession::STATUS_ERROR, $session->status);
        $this->assertNull($session->qr_string);
        $this->assertStringContainsString('405', (string) $session->last_error);
    }

    public function test_healthy_gateway_stays_in_waiting_state(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $gateway = $this->fakeWhatsApp(new FakeWhatsAppGateway(new SessionState(SessionState::WAITING_QR)));
        $gateway->logs = ['[1:41:03 PM] Connection state: connecting, QR available: false'];

        $this->actingAs($admin)
            ->getJson(route('admin.whatsapp.status'))
            ->assertOk()
            ->assertJson(['status' => WhatsAppSession::STATUS_WAITING_QR]);

        $this->assertSame(
            WhatsAppSession::STATUS_WAITING_QR,
            WhatsAppSession::query()->forTenant($tenant->getKey())->firstOrFail()->status
        );
    }

    public function test_whatsapp_page_shows_the_gateway_problem(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)->create([
            'status' => WhatsAppSession::STATUS_ERROR,
            'last_error' => 'WhatsApp menolak koneksi dari server gateway (kode 405).',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.whatsapp.index'))
            ->assertOk()
            ->assertSee('Gateway WhatsApp sedang bermasalah')
            ->assertSee('kode 405');
    }

    public function test_connect_reports_the_gateway_problem_instead_of_asking_for_a_scan(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $gateway = $this->fakeWhatsApp(new FakeWhatsAppGateway(new SessionState(SessionState::WAITING_QR)));
        $gateway->logs = ['[1:41:09 PM] Connection closed. Status: 405, Reconnecting: false'];

        $this->actingAs($admin)
            ->from(route('admin.whatsapp.index'))
            ->post(route('admin.whatsapp.connect'))
            ->assertRedirect(route('admin.whatsapp.index'))
            ->assertSessionHasErrors('whatsapp');

        $this->assertSame(
            WhatsAppSession::STATUS_ERROR,
            WhatsAppSession::query()->forTenant($tenant->getKey())->firstOrFail()->status
        );
    }

    public function test_status_endpoint_returns_the_active_qr(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)->waitingQr('qr-aktif')->create();
        $this->fakeWhatsApp(FakeWhatsAppGateway::waitingQr('qr-aktif'));

        $this->actingAs($admin)
            ->getJson(route('admin.whatsapp.status'))
            ->assertOk()
            ->assertJson([
                'status' => WhatsAppSession::STATUS_WAITING_QR,
                'qr' => 'qr-aktif',
                'error' => false,
            ]);
    }

    public function test_expired_qr_is_not_shown_on_the_page(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $session = WhatsAppSession::factory()->forTenant($tenant)->waitingQr('qr-kedaluwarsa')->create();
        $session->forceFill(['qr_expires_at' => now()->subMinute()])->save();

        $this->fakeWhatsApp(FakeWhatsAppGateway::waitingQr('qr-kedaluwarsa'));

        $response = $this->actingAs($admin)
            ->get(route('admin.whatsapp.index'))
            ->assertOk();

        $pageSession = $response->viewData('session');

        $this->assertNull($pageSession->activeQr());
        $this->assertSame('QR kedaluwarsa', $pageSession->effectiveStatusLabel());
    }

    public function test_status_endpoint_reports_gateway_errors_without_crashing(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)->create();

        $gateway = $this->fakeWhatsApp();
        $gateway->failWith = 'timeout';

        $this->actingAs($admin)
            ->getJson(route('admin.whatsapp.status'))
            ->assertOk()
            ->assertJson(['error' => true, 'qr' => null]);
    }

    public function test_disconnect_marks_the_session_as_disconnected(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)->connected()->create();

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.whatsapp.disconnect'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $session = WhatsAppSession::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame(WhatsAppSession::STATUS_DISCONNECTED, $session->status);
        $this->assertNull($session->qr_string);
        $this->assertNull($session->connected_at);
        $this->assertSame(['mitra-'.$tenant->getKey()], $gateway->loggedOut);
    }

    public function test_admin_can_update_templates_and_notification_flags(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->put(route('admin.whatsapp.settings'), [
                'notify_on_paid' => '1',
                'notify_on_unpaid' => '1',
                'paid_template' => 'Terima kasih {nama}, tagihan {periode} lunas.',
                'unpaid_template' => 'Halo {nama}, tagihan {periode} belum dibayar.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $session = WhatsAppSession::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertTrue($session->notify_on_paid);
        $this->assertTrue($session->notify_on_unpaid);
        $this->assertSame('Terima kasih {nama}, tagihan {periode} lunas.', $session->paid_template);
        $this->assertSame('Halo {nama}, tagihan {periode} belum dibayar.', $session->unpaid_template);
    }

    public function test_blank_template_falls_back_to_the_previous_value(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->put(route('admin.whatsapp.settings'), [
                'notify_on_paid' => '0',
                'notify_on_unpaid' => '0',
                'paid_template' => '',
                'unpaid_template' => '',
            ])
            ->assertSessionHasNoErrors();

        $session = WhatsAppSession::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertFalse($session->notify_on_paid);
        $this->assertSame(WhatsAppSession::DEFAULT_PAID_TEMPLATE, $session->paid_template);
    }

    public function test_test_message_is_sent_in_international_format(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)->connected()->create();

        $gateway = $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.whatsapp.test'), ['phone' => '0812-3456-7890'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertCount(1, $gateway->messages);
        $this->assertSame('6281234567890', $gateway->lastPhone());
        $this->assertSame('mitra-'.$tenant->getKey(), $gateway->messages[0]['session']);
        $this->assertStringContainsString('Tes koneksi WhatsApp', (string) $gateway->lastMessage());
    }

    public function test_test_message_requires_a_connected_session(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)->create();
        $this->fakeWhatsApp();

        $this->actingAs($admin)
            ->post(route('admin.whatsapp.test'), ['phone' => '081234567890'])
            ->assertSessionHasErrors('phone');

        $this->assertSame([], $this->whatsapp->messages);
    }

    public function test_test_message_rejects_an_invalid_phone_number(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenant)->connected()->create();
        $this->fakeWhatsApp(FakeWhatsAppGateway::connected());

        $this->actingAs($admin)
            ->post(route('admin.whatsapp.test'), ['phone' => 'abc'])
            ->assertSessionHasErrors('phone');

        $this->assertSame([], $this->whatsapp->messages);
    }

    public function test_each_tenant_keeps_its_own_session(): void
    {
        [$tenantA] = $this->tenantWithAdmin();
        [$tenantB, $adminB] = $this->tenantWithAdmin();

        WhatsAppSession::factory()->forTenant($tenantA)->connected('628111111111')->create();

        $response = $this->actingAs($adminB)->get(route('admin.whatsapp.index'))->assertOk();

        $sessionB = $response->viewData('session');

        $this->assertSame($tenantB->getKey(), $sessionB->tenant_id);
        $this->assertSame(WhatsAppSession::STATUS_DISCONNECTED, $sessionB->status);
        $this->assertNull($sessionB->phone_number);
    }

    public function test_session_for_tenant_is_created_once(): void
    {
        [$tenant] = $this->tenantWithAdmin();

        $first = WhatsAppSession::forTenant($tenant->getKey());
        $second = WhatsAppSession::forTenant($tenant->getKey());

        $this->assertTrue($first->is($second));
        $this->assertSame(1, WhatsAppSession::query()->forTenant($tenant->getKey())->count());
    }
}
