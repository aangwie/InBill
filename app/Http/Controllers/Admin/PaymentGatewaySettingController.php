<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GatewaySettingRequest;
use App\Models\Payment;
use App\Models\PaymentGatewaySetting;
use App\Services\Payments\GatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Pengaturan payment gateway milik PLATFORM.
 *
 * Hanya Super Admin (middleware `superadmin`) yang dapat membuka dan mengubah
 * halaman ini, karena seluruh dana QRIS/VA masuk ke rekening platform.
 */
class PaymentGatewaySettingController extends Controller
{
    public function index(GatewayManager $gateways): View
    {
        $settings = collect(PaymentGatewaySetting::providers())
            ->map(function (string $label, string $provider) use ($gateways): array {
                $setting = $gateways->setting($provider);

                return [
                    'provider' => $provider,
                    'label' => $label,
                    'setting' => $setting,
                    'configured' => $setting?->isConfigured() ?? false,
                    'is_active' => $setting?->is_active ?? false,
                    'webhook_url' => url('/api/webhooks/'.$provider),
                    'masked' => [
                        'server_key' => $setting?->masked('server_key'),
                        'client_key' => $setting?->masked('client_key'),
                        'secret_key' => $setting?->masked('secret_key'),
                        'callback_token' => $setting?->masked('callback_token'),
                    ],
                ];
            })
            ->values();

        return view('admin.settings.payment-gateway', [
            'gateways' => $settings,
            'activeProvider' => $gateways->activeProvider(),
            'gatewayReady' => $gateways->isConfigured(),
            'gatewayFunds' => [
                'collected' => (float) Payment::query()
                    ->withoutTenantScope()
                    ->method(Payment::METHOD_GATEWAY)
                    ->paid()
                    ->sum('amount'),
                'pending' => (float) Payment::query()
                    ->withoutTenantScope()
                    ->method(Payment::METHOD_GATEWAY)
                    ->pending()
                    ->sum('amount'),
            ],
        ]);
    }

    /**
     * Simpan kredensial satu provider.
     */
    public function update(
        GatewaySettingRequest $request,
        string $provider,
        GatewayManager $gateways,
    ): RedirectResponse {
        $provider = strtolower($provider);

        if (! in_array($provider, $gateways->supported(), true)) {
            abort(404, 'Provider tidak dikenal.');
        }

        $setting = PaymentGatewaySetting::query()->firstOrCreate(
            ['provider' => $provider],
            ['display_name' => PaymentGatewaySetting::providers()[$provider] ?? $provider]
        );

        $data = $request->validated();

        // Kolom kredensial hanya ditimpa bila diisi, agar nilai lama tidak
        // terhapus ketika Super Admin hanya mengubah status/mode.
        $credentials = ['server_key', 'client_key', 'secret_key', 'callback_token'];

        foreach ($credentials as $column) {
            $value = trim((string) ($data[$column] ?? ''));

            if ($value !== '') {
                $setting->setAttribute($column, $value);
            }
        }

        $setting->forceFill([
            'is_production' => $request->boolean('is_production'),
            'updated_by' => $request->user()?->getKey(),
        ]);

        $activate = $request->boolean('is_active');

        // Hanya satu provider yang boleh aktif pada satu waktu.
        if ($activate) {
            PaymentGatewaySetting::query()
                ->where('provider', '!=', $provider)
                ->update(['is_active' => false, 'updated_at' => now()]);
        }

        $setting->is_active = $activate;
        $setting->save();

        $gateways->flushSettings();

        $message = $activate
            ? 'Pengaturan '.$setting->display_name.' disimpan dan dijadikan gateway aktif platform.'
            : 'Pengaturan '.$setting->display_name.' disimpan (nonaktif).';

        if ($activate && ! $setting->isConfigured()) {
            return back()->with('status', $message)
                ->withErrors([
                    'credentials' => 'Kredensial belum lengkap, sehingga pembayaran gateway belum dapat dipakai.',
                ]);
        }

        return back()->with('status', $message);
    }
}
