<?php

namespace Tests\Feature\WhatsApp;

use App\Models\WhatsAppPlatformSetting;
use App\Services\WhatsApp\HttpWhatsAppGateway;
use App\Services\WhatsApp\SessionState;
use App\Services\WhatsApp\WhatsAppException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Kontrak HTTP ke gateway Baileys (gateway.billnesia.com).
 *
 * Semua panggilan keluar ditangkap `Http::fake()` sehingga tidak ada koneksi
 * sungguhan selama pengujian.
 */
class HttpWhatsAppGatewayTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function gateway(array $attributes = []): HttpWhatsAppGateway
    {
        $setting = WhatsAppPlatformSetting::singleton();

        $setting->forceFill(array_merge([
            'base_url' => 'https://gateway.test',
            'api_key' => null,
            'timeout' => 20,
        ], $attributes))->save();

        return new HttpWhatsAppGateway($setting);
    }

    public function test_start_session_returns_the_qr_data_url(): void
    {
        Http::fake([
            'gateway.test/qr/*' => Http::response([
                'status' => 'pending',
                'qr' => 'data:image/png;base64,AAAA',
            ]),
        ]);

        $state = $this->gateway()->startSession('mitra-1');

        $this->assertSame(SessionState::WAITING_QR, $state->status);
        $this->assertSame('data:image/png;base64,AAAA', $state->qr);

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === 'https://gateway.test/qr/mitra-1');
    }

    public function test_start_session_with_force_resets_the_device(): void
    {
        Http::fake(['gateway.test/*' => Http::response(['status' => 'initializing'])]);

        $state = $this->gateway()->startSession('mitra-1', true);

        $this->assertSame(SessionState::WAITING_QR, $state->status);
        $this->assertNull($state->qr);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://gateway.test/qr/mitra-1?force=true');
    }

    public function test_connected_session_returns_the_phone_number(): void
    {
        Http::fake([
            'gateway.test/status/*' => Http::response([
                'status' => 'connected',
                'phone_number' => '628123456789',
            ]),
        ]);

        $state = $this->gateway()->sessionState('mitra-1');

        $this->assertSame(SessionState::CONNECTED, $state->status);
        $this->assertSame('628123456789', $state->phone);

        // Sesi terhubung tidak perlu meminta QR.
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/qr/'));
    }

    public function test_pending_session_fetches_the_qr_separately(): void
    {
        Http::fake([
            'gateway.test/status/*' => Http::response(['status' => 'pending']),
            'gateway.test/qr/*' => Http::response([
                'status' => 'pending',
                'qr' => 'data:image/png;base64,BBBB',
            ]),
        ]);

        $state = $this->gateway()->sessionState('mitra-1');

        $this->assertSame(SessionState::WAITING_QR, $state->status);
        $this->assertSame('data:image/png;base64,BBBB', $state->qr);
    }

    public function test_connecting_session_is_treated_as_waiting_for_qr(): void
    {
        Http::fake([
            'gateway.test/status/*' => Http::response(['status' => 'connecting']),
            'gateway.test/qr/*' => Http::response(['status' => 'initializing']),
        ]);

        $state = $this->gateway()->sessionState('mitra-1');

        $this->assertSame(SessionState::WAITING_QR, $state->status);
        $this->assertNull($state->qr);
    }

    public function test_disconnected_session_is_reported_as_disconnected(): void
    {
        Http::fake([
            'gateway.test/status/*' => Http::response(['status' => 'disconnected']),
            'gateway.test/qr/*' => Http::response(['status' => 'disconnected']),
        ]);

        $state = $this->gateway()->sessionState('mitra-1');

        $this->assertSame(SessionState::DISCONNECTED, $state->status);
    }

    /**
     * Regresi: gateway melaporkan `disconnected` untuk perangkat yang belum
     * punya sesi. QR tetap harus diminta lewat `/qr/{device}` — sebelumnya QR
     * tidak pernah diambil sehingga tidak pernah tampil di halaman admin.
     */
    public function test_new_device_still_receives_the_qr_from_the_gateway(): void
    {
        Http::fake([
            'gateway.test/status/*' => Http::response(['status' => 'disconnected']),
            'gateway.test/qr/*' => Http::response([
                'status' => 'pending',
                'qr' => 'data:image/png;base64,CCCC',
            ]),
        ]);

        $state = $this->gateway()->sessionState('mitra-1');

        $this->assertSame(SessionState::WAITING_QR, $state->status);
        $this->assertSame('data:image/png;base64,CCCC', $state->qr);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://gateway.test/qr/mitra-1');
    }

    public function test_send_message_posts_the_billnesia_payload(): void
    {
        Http::fake([
            'gateway.test/send' => Http::response(['success' => true, 'messageId' => 'ABC']),
        ]);

        $this->gateway(['api_key' => 'kunci-uji'])
            ->sendMessage('mitra-1', '6281234567890', 'Halo Budi');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://gateway.test/send'
            && $request['device_id'] === 'mitra-1'
            && $request['nomor_penerima'] === '6281234567890'
            && $request['pesan'] === 'Halo Budi'
            && $request['api_key'] === 'kunci-uji');
    }

    public function test_send_message_without_api_key_omits_the_field(): void
    {
        Http::fake(['gateway.test/send' => Http::response(['success' => true])]);

        $this->gateway()->sendMessage('mitra-1', '6281234567890', 'Halo');

        Http::assertSent(fn (Request $request) => ! array_key_exists('api_key', $request->data()));
    }

    public function test_logout_posts_to_the_disconnect_endpoint(): void
    {
        Http::fake(['gateway.test/disconnect/*' => Http::response(['success' => true])]);

        $this->gateway()->logout('mitra-1');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://gateway.test/disconnect/mitra-1');
    }

    public function test_health_returns_the_gateway_summary(): void
    {
        Http::fake([
            'gateway.test/health' => Http::response([
                'status' => 'ok',
                'engine' => 'Baileys',
                'activeSessions' => 2,
                'dns' => 'Connected',
            ]),
        ]);

        $health = $this->gateway()->health();

        $this->assertSame('Baileys', $health['engine']);
        $this->assertSame(2, $health['activeSessions']);
    }

    public function test_device_logs_are_returned_for_diagnostics(): void
    {
        Http::fake([
            'gateway.test/logs/*' => Http::response([
                'logs' => [
                    'Starting new session initialization...',
                    'QR Generated successfully.',
                ],
            ]),
        ]);

        $logs = $this->gateway()->logs('mitra-1');

        $this->assertSame([
            'Starting new session initialization...',
            'QR Generated successfully.',
        ], $logs);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://gateway.test/logs/mitra-1');
    }

    public function test_device_logs_tolerate_an_unexpected_payload(): void
    {
        Http::fake(['gateway.test/logs/*' => Http::response(['logs' => 'bukan array'])]);

        $this->assertSame([], $this->gateway()->logs('mitra-1'));
    }

    public function test_gateway_error_is_surfaced_without_leaking_details_to_the_user(): void
    {
        Http::fake([
            'gateway.test/send' => Http::response(['error' => 'Device mitra-1 not connected'], 400),
        ]);

        try {
            $this->gateway()->sendMessage('mitra-1', '6281234567890', 'Halo');
            $this->fail('WhatsAppException tidak dilempar.');
        } catch (WhatsAppException $e) {
            $this->assertStringContainsString('Device mitra-1 not connected', $e->getMessage());
            $this->assertStringNotContainsString('Device mitra-1', $e->userMessage());
        }
    }

    public function test_unconfigured_gateway_throws_not_configured(): void
    {
        $setting = WhatsAppPlatformSetting::singleton();
        $setting->forceFill(['base_url' => null])->save();

        $this->expectException(WhatsAppException::class);

        (new HttpWhatsAppGateway($setting))->health();
    }
}
