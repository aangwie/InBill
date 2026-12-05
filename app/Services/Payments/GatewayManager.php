<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\PaymentGatewaySetting;

/**
 * Menentukan driver payment gateway yang dipakai platform.
 *
 * Kredensial diambil dari tabel `payment_gateway_settings` yang HANYA dapat
 * diubah oleh Super Admin. Bila belum diisi, sistem jatuh ke konfigurasi
 * `.env` (berguna saat pengembangan / pengujian).
 *
 * Pengujian dapat memakai `fake()` sehingga tidak ada panggilan HTTP keluar.
 */
class GatewayManager
{
    /**
     * @var array<string, PaymentGateway>
     */
    protected array $overrides = [];

    /**
     * Cache baris pengaturan per provider untuk satu siklus request.
     *
     * @var array<string, PaymentGatewaySetting|null>
     */
    protected array $settingsCache = [];

    /**
     * Driver yang aktif dipakai platform.
     */
    public function driver(?string $name = null): PaymentGateway
    {
        $name = strtolower($name ?? $this->activeProvider() ?? $this->configDefault());

        if (isset($this->overrides[$name])) {
            return $this->overrides[$name];
        }

        return $this->make($name);
    }

    /**
     * Provider yang dipilih Super Admin (baris `is_active`).
     */
    public function activeProvider(): ?string
    {
        $setting = PaymentGatewaySetting::query()->active()->first();

        if ($setting !== null && $setting->isConfigured()) {
            return $setting->provider;
        }

        return null;
    }

    /**
     * Apakah pembayaran gateway siap dipakai?
     *
     * Gateway palsu (pengujian) dianggap siap agar alur charge dapat diuji
     * tanpa mengisi kredensial asli.
     */
    public function isConfigured(?string $provider = null): bool
    {
        if ($provider !== null) {
            return isset($this->overrides[$provider])
                || ($this->setting($provider)?->isConfigured() ?? false);
        }

        if ($this->overrides !== []) {
            return true;
        }

        return $this->activeProvider() !== null;
    }

    /**
     * Baris pengaturan untuk sebuah provider (null bila belum pernah dibuat).
     */
    public function setting(string $provider): ?PaymentGatewaySetting
    {
        $provider = strtolower($provider);

        if (! array_key_exists($provider, $this->settingsCache)) {
            $this->settingsCache[$provider] = PaymentGatewaySetting::query()
                ->where('provider', $provider)
                ->first();
        }

        return $this->settingsCache[$provider];
    }

    /**
     * Bersihkan cache pengaturan (dipakai setelah Super Admin menyimpan form).
     */
    public function flushSettings(): void
    {
        $this->settingsCache = [];
    }

    /**
     * Paksa pemakaian gateway tertentu (dipakai pada pengujian).
     */
    public function fake(PaymentGateway $gateway): self
    {
        $this->overrides[$gateway->name()] = $gateway;

        return $this;
    }

    public function forget(): void
    {
        $this->overrides = [];
        $this->settingsCache = [];
    }

    /**
     * @return list<string>
     */
    public function supported(): array
    {
        return [Payment::PROVIDER_MIDTRANS, Payment::PROVIDER_XENDIT];
    }

    protected function configDefault(): string
    {
        return (string) config('services.payments.default', Payment::PROVIDER_MIDTRANS);
    }

    protected function make(string $name): PaymentGateway
    {
        $setting = $this->setting($name);

        return match ($name) {
            Payment::PROVIDER_MIDTRANS => new MidtransGateway(
                serverKey: $this->credential($setting, 'server_key', 'services.payments.midtrans.server_key'),
                clientKey: $this->credential($setting, 'client_key', 'services.payments.midtrans.client_key'),
                production: $this->flag($setting, 'services.payments.midtrans.production', false),
            ),
            Payment::PROVIDER_XENDIT => new XenditGateway(
                secretKey: $this->credential($setting, 'secret_key', 'services.payments.xendit.secret_key'),
                callbackToken: $this->credential($setting, 'callback_token', 'services.payments.xendit.callback_token'),
                production: $this->flag($setting, 'services.payments.xendit.production', true),
            ),
            default => throw PaymentGatewayException::notConfigured($name),
        };
    }

    /**
     * Ambil kredensial: utamakan pengaturan Super Admin, lalu fallback `.env`.
     */
    protected function credential(?PaymentGatewaySetting $setting, string $column, string $configKey): string
    {
        $value = (string) ($setting?->getAttribute($column) ?? '');

        return $value !== '' ? $value : (string) config($configKey, '');
    }

    protected function flag(?PaymentGatewaySetting $setting, string $configKey, bool $default): bool
    {
        return $setting?->is_production ?? (bool) config($configKey, $default);
    }
}
