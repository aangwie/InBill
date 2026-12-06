<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\WhatsAppPlatformRequest;
use App\Models\WhatsAppPlatformSetting;
use App\Models\WhatsAppSession;
use App\Services\WhatsApp\GatewayDiagnosis;
use App\Services\WhatsApp\SessionState;
use App\Services\WhatsApp\WhatsAppException;
use App\Services\WhatsApp\WhatsAppGatewayManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pengaturan gateway WhatsApp tingkat PLATFORM (hanya Super Admin).
 *
 * Gateway yang dipakai adalah gateway Baileys multi-perangkat
 * (gateway.billnesia.com): satu `device_id` per mitra, satu base URL untuk
 * seluruh platform. Admin mitra tidak dapat mengubah base URL; mereka hanya
 * melakukan scan QR pada perangkatnya sendiri.
 *
 * Halaman ini juga menyediakan **uji perangkat** (`device_id` bebas, mis.
 * `inbill-test`) agar Super Admin dapat memastikan gateway benar-benar
 * menampilkan QR dan menerima scan sebelum mitra memakainya.
 */
class WhatsAppPlatformController extends Controller
{
    /** Kunci session untuk device uji yang sedang aktif. */
    public const TEST_DEVICE_KEY = 'whatsapp_test_device';

    /** Device uji bawaan. */
    public const TEST_DEVICE_DEFAULT = 'inbill-test';

    public function index(WhatsAppGatewayManager $gateways, Request $request): View
    {
        $setting = $gateways->setting();

        $sessions = WhatsAppSession::query()
            ->withoutTenantScope()
            ->with('tenant')
            ->orderBy('tenant_id')
            ->get();

        return view('admin.settings.whatsapp', [
            'setting' => $setting,
            'sessions' => $sessions,
            'connectedCount' => $sessions->where('status', WhatsAppSession::STATUS_CONNECTED)->count(),
            'defaultBaseUrl' => (string) config('services.whatsapp.base_url'),
            'testDevice' => (string) $request->session()->get(self::TEST_DEVICE_KEY, ''),
            'testDeviceDefault' => self::TEST_DEVICE_DEFAULT,
        ]);
    }

    public function update(
        WhatsAppPlatformRequest $request,
        WhatsAppGatewayManager $gateways,
    ): RedirectResponse {
        $setting = WhatsAppPlatformSetting::singleton();
        $data = $request->validated();

        // Kolom sensitif hanya ditimpa bila diisi agar tidak terhapus saat
        // Super Admin hanya mengubah status atau timeout.
        foreach (['api_key', 'webhook_token'] as $column) {
            $value = trim((string) ($data[$column] ?? ''));

            if ($value !== '') {
                $setting->setAttribute($column, $value);
            }
        }

        $setting->forceFill([
            'base_url' => $data['base_url'] ?? null,
            'default_country_code' => ltrim((string) $data['default_country_code'], '+'),
            'timeout' => (int) $data['timeout'],
            'is_active' => $request->boolean('is_active'),
            'updated_by' => $request->user()?->getKey(),
        ])->save();

        $gateways->forget();

        $message = $request->boolean('is_active')
            ? 'Pengaturan WhatsApp disimpan dan gateway diaktifkan.'
            : 'Pengaturan WhatsApp disimpan (gateway nonaktif).';

        if ($request->boolean('is_active') && ! $setting->isConfigured()) {
            return back()->with('status', $message)->withErrors([
                'base_url' => 'Base URL belum diisi, sehingga sesi WhatsApp mitra belum dapat dipakai.',
            ]);
        }

        return back()->with('status', $message);
    }

    /**
     * Tes koneksi ke gateway (GET /health).
     *
     * Hasilnya disimpan pada `last_tested_at/last_test_status/last_test_message`
     * sehingga status terakhir tetap terlihat saat halaman dibuka kembali.
     */
    public function testConnection(WhatsAppGatewayManager $gateways): RedirectResponse
    {
        $setting = WhatsAppPlatformSetting::singleton();

        if (! $setting->isConfigured()) {
            return back()->withErrors(['base_url' => 'Isi base URL gateway terlebih dahulu.']);
        }

        try {
            $health = $gateways->driver()->health();
        } catch (WhatsAppException $e) {
            $setting->forceFill([
                'last_tested_at' => now(),
                'last_test_status' => 'failed',
                'last_test_message' => $e->userMessage(),
            ])->save();

            return back()->withErrors(['whatsapp' => $e->userMessage()]);
        }

        $summary = sprintf(
            'Engine %s · %d sesi aktif · DNS %s',
            (string) ($health['engine'] ?? '-'),
            (int) ($health['activeSessions'] ?? 0),
            (string) ($health['dns'] ?? '-'),
        );

        $setting->forceFill([
            'last_tested_at' => now(),
            'last_test_status' => 'ok',
            'last_test_message' => $summary,
        ])->save();

        return back()->with('status', 'Gateway merespons dengan baik: '.$summary.'.');
    }

    /**
     * Minta QR untuk perangkat uji (tidak terikat mitra).
     *
     * Dipakai Super Admin untuk membuktikan gateway benar-benar menampilkan QR
     * dan menerima scan sebelum fitur ini dipakai seluruh mitra.
     */
    public function testDevice(Request $request, WhatsAppGatewayManager $gateways): RedirectResponse
    {
        $deviceId = $this->resolveTestDeviceId($request->string('device_id')->toString());

        $request->session()->put(self::TEST_DEVICE_KEY, $deviceId);

        if (! $gateways->isReady()) {
            return back()->withErrors(['whatsapp' => WhatsAppException::notConfigured()->userMessage()]);
        }

        try {
            $state = $gateways->driver()->startSession($deviceId, $request->boolean('force'));
        } catch (WhatsAppException $e) {
            return back()->withErrors(['whatsapp' => $e->userMessage()]);
        }

        return back()->with('status', $state->qr !== null
            ? 'QR perangkat uji "'.$deviceId.'" siap discan.'
            : 'Gateway sedang menyiapkan QR untuk "'.$deviceId.'". Halaman ini akan memperbarui otomatis.');
    }

    /**
     * Polling status perangkat uji (dipanggil panel QR Super Admin).
     */
    public function testDeviceStatus(Request $request, WhatsAppGatewayManager $gateways): JsonResponse
    {
        $deviceId = (string) $request->session()->get(self::TEST_DEVICE_KEY, '');

        if ($deviceId === '') {
            return response()->json([
                'status' => 'idle',
                'status_label' => 'Belum ada perangkat uji',
                'status_class' => 'badge-neutral',
                'qr' => null,
                'error' => false,
            ]);
        }

        try {
            $state = $gateways->driver()->sessionState($deviceId);
        } catch (WhatsAppException $e) {
            return response()->json([
                'status' => SessionState::ERROR,
                'status_label' => $e->userMessage(),
                'status_class' => 'badge-danger',
                'qr' => null,
                'error' => true,
            ]);
        }

        $logs = $state->qr === null ? $this->gatewayLogs($gateways, $deviceId) : [];
        $diagnosis = GatewayDiagnosis::fromLogs($logs, $state->raw['status'] ?? null);

        // Bila gateway terbukti macet, laporkan sebagai gangguan agar panel
        // menampilkan penyebabnya, bukan status "menunggu" yang menggantung.
        $status = $diagnosis->blocked ? SessionState::ERROR : $state->status;

        return response()->json([
            'status' => $status,
            'status_label' => $diagnosis->blocked ? 'Gagal: ditolak WhatsApp' : $this->statusLabel($status),
            'status_class' => $this->statusClass($status),
            'qr' => $state->qr,
            'phone_number' => $state->phone,
            'connected_at' => $state->isConnected() ? now()->translatedFormat('d M Y H:i') : null,
            'device_id' => $deviceId,
            // Diagnostik: status mentah gateway + log inisialisasi. Log hanya
            // diambil selama QR belum tersedia supaya polling tetap ringan.
            'raw_status' => $state->raw['status'] ?? null,
            'gateway_message' => $state->raw['message'] ?? null,
            'gateway_logs' => $logs,
            'diagnosis' => [
                'code' => $diagnosis->code,
                'message' => $diagnosis->message,
                'blocked' => $diagnosis->blocked,
                'detail' => $diagnosis->detail,
            ],
            'error' => false,
        ]);
    }

    /**
     * Ambil beberapa baris log gateway (kegagalan diabaikan).
     *
     * @return list<string>
     */
    protected function gatewayLogs(WhatsAppGatewayManager $gateways, string $deviceId): array
    {
        try {
            return array_slice($gateways->driver()->logs($deviceId), -8);
        } catch (WhatsAppException) {
            return [];
        }
    }

    /**
     * Putuskan perangkat uji lalu bersihkan penanda di session.
     */
    public function disconnectTestDevice(Request $request, WhatsAppGatewayManager $gateways): RedirectResponse
    {
        $deviceId = (string) $request->session()->get(self::TEST_DEVICE_KEY, '');

        if ($deviceId !== '') {
            try {
                $gateways->driver()->logout($deviceId);
            } catch (WhatsAppException) {
                // Perangkat mungkin sudah tidak ada di gateway; tetap bersihkan session.
            }
        }

        $request->session()->forget(self::TEST_DEVICE_KEY);

        return back()->with('status', 'Perangkat uji diputuskan.');
    }

    /**
     * Batasi `device_id` ke karakter aman (dipakai gateway sebagai nama folder).
     */
    protected function resolveTestDeviceId(string $value): string
    {
        $clean = trim((string) preg_replace('/[^A-Za-z0-9_-]/', '', $value), '-_');

        return $clean === '' ? self::TEST_DEVICE_DEFAULT : mb_substr($clean, 0, 40);
    }

    protected function statusLabel(string $status): string
    {
        return WhatsAppSession::STATUSES[$status] ?? 'Tidak diketahui';
    }

    protected function statusClass(string $status): string
    {
        return match ($status) {
            SessionState::CONNECTED => 'badge-success',
            SessionState::WAITING_QR => 'badge-warning',
            SessionState::ERROR => 'badge-danger',
            default => 'badge-neutral',
        };
    }
}
