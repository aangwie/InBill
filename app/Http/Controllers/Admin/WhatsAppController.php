<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RequiresTenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\WhatsAppSettingRequest;
use App\Models\WhatsAppSession;
use App\Services\WhatsApp\WhatsAppException;
use App\Services\WhatsApp\WhatsAppGatewayManager;
use App\Services\WhatsApp\WhatsAppNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sesi WhatsApp milik mitra (dipakai admin mitra tersebut).
 *
 * Setiap mitra memakai sesi sendiri di gateway, sehingga nomor WhatsApp dan
 * status koneksinya berbeda-beda antar admin.
 */
class WhatsAppController extends Controller
{
    use RequiresTenantContext;

    public function index(Request $request, WhatsAppNotifier $notifier, WhatsAppGatewayManager $gateways): View
    {
        $tenant = $this->requireTenantContext();

        $session = $notifier->sessionFor($tenant)->load('tenant');

        return view('admin.whatsapp.index', [
            'tenant' => $tenant,
            'session' => $session,
            'gatewayReady' => $gateways->isReady(),
            'baseUrl' => $gateways->setting()->normalizedBaseUrl(),
            'placeholder' => [
                '{nama}', '{nomor}', '{periode}', '{nominal}', '{mitra}', '{jatuh_tempo}', '{status}',
            ],
        ]);
    }

    /**
     * Mulai sesi / tampilkan QR baru.
     *
     * `force=1` dipakai tombol "Muat Ulang QR": sesi di gateway dihapus lebih
     * dulu sehingga QR benar-benar baru (bukan payload lama yang sudah rotasi).
     */
    public function connect(Request $request, WhatsAppNotifier $notifier, WhatsAppGatewayManager $gateways): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        if (! $gateways->isReady()) {
            return back()->withErrors(['whatsapp' => WhatsAppException::notConfigured()->userMessage()]);
        }

        $session = $notifier->sessionFor($tenant);

        try {
            $session = $notifier->connect($session, $request->boolean('force'));
        } catch (WhatsAppException $e) {
            $session->forceFill([
                'status' => $session::STATUS_ERROR,
                'last_checked_at' => now(),
                'last_error' => $e->userMessage(),
            ])->save();

            return back()->withErrors(['whatsapp' => $e->userMessage()]);
        }

        if ($session->status === $session::STATUS_ERROR && filled($session->last_error)) {
            // Gateway macet (mis. WhatsApp menolak koneksi 405) — jangan
            // menyuruh admin scan QR yang tidak akan pernah muncul.
            return back()->withErrors(['whatsapp' => $session->last_error]);
        }

        return back()->with('status', $session->isConnected()
            ? 'WhatsApp sudah terhubung.'
            : 'Scan QR berikut menggunakan WhatsApp di ponsel Anda.');
    }

    /**
     * Polling status sesi (dipanggil halaman QR setiap beberapa detik).
     */
    public function status(WhatsAppNotifier $notifier): JsonResponse
    {
        $tenant = $this->requireTenantContext();
        $session = $notifier->sessionFor($tenant);

        try {
            $session = $notifier->refresh($session);
        } catch (WhatsAppException $e) {
            return response()->json([
                'status' => $session->status,
                'status_label' => $e->userMessage(),
                'status_class' => 'badge-danger',
                'qr' => null,
                'error' => true,
            ]);
        }

        return response()->json([
            'status' => $session->status,
            'status_label' => $session->effectiveStatusLabel(),
            'status_class' => $session->statusClass(),
            'qr' => $session->activeQr(),
            'qr_expires_in' => $session->qr_expires_at !== null
                ? max(0, (int) now()->diffInSeconds($session->qr_expires_at, false))
                : null,
            'phone_number' => $session->phone_number,
            'connected_at' => $session->connected_at?->translatedFormat('d M Y H:i'),
            // Gangguan gateway (mis. WhatsApp menolak koneksi 405) dikirim agar
            // halaman berhenti menampilkan "menunggu scan" tanpa akhir.
            'blocked_message' => $session->status === WhatsAppSession::STATUS_ERROR
                ? $session->last_error
                : null,
            'error' => false,
        ]);
    }

    public function disconnect(WhatsAppNotifier $notifier): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        $notifier->disconnect($notifier->sessionFor($tenant));

        return back()->with('status', 'Sesi WhatsApp diputuskan.');
    }

    /**
     * Simpan template pesan & preferensi notifikasi.
     */
    public function updateSettings(WhatsAppSettingRequest $request, WhatsAppNotifier $notifier): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        $session = $notifier->sessionFor($tenant);

        $session->forceFill([
            'notify_on_paid' => $request->boolean('notify_on_paid'),
            'notify_on_unpaid' => $request->boolean('notify_on_unpaid'),
            'paid_template' => $request->filled('paid_template')
                ? (string) $request->input('paid_template')
                : $session->paid_template,
            'unpaid_template' => $request->filled('unpaid_template')
                ? (string) $request->input('unpaid_template')
                : $session->unpaid_template,
        ])->save();

        return back()->with('status', 'Pengaturan notifikasi WhatsApp disimpan.');
    }

    /**
     * Kirim pesan uji untuk memastikan sesi benar-benar bisa mengirim.
     */
    public function sendTest(Request $request, WhatsAppNotifier $notifier): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
        ], [
            'phone.required' => 'Nomor tujuan wajib diisi.',
        ], [
            'phone' => 'nomor tujuan',
        ]);

        $session = $notifier->sessionFor($tenant)->load('tenant');

        try {
            $notifier->sendTest($session, (string) $data['phone']);
        } catch (WhatsAppException $e) {
            return back()->withErrors(['phone' => $e->userMessage()]);
        }

        return back()->with('status', 'Pesan uji dikirim ke '.$data['phone'].'.');
    }
}
