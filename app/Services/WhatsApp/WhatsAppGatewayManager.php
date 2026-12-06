<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppPlatformSetting;

/**
 * Pembuat client WhatsApp untuk sebuah sesi.
 *
 * Satu-satunya titik pembuatan gateway; pada pengujian diganti gateway palsu
 * sehingga tidak ada panggilan HTTP keluar.
 */
class WhatsAppGatewayManager
{
    protected ?WhatsAppGateway $override = null;

    protected ?WhatsAppPlatformSetting $settingCache = null;

    public function driver(): WhatsAppGateway
    {
        if ($this->override instanceof WhatsAppGateway) {
            return $this->override;
        }

        return new HttpWhatsAppGateway($this->setting());
    }

    /**
     * Pengaturan platform (base URL & API key milik Super Admin).
     */
    public function setting(): WhatsAppPlatformSetting
    {
        return $this->settingCache ??= WhatsAppPlatformSetting::singleton();
    }

    /**
     * Gateway siap dipakai?
     *
     * Gateway palsu (pengujian) dianggap siap agar alur dapat diuji tanpa
     * mengisi base URL asli.
     */
    public function isReady(): bool
    {
        if ($this->override instanceof WhatsAppGateway) {
            return true;
        }

        return $this->setting()->isReady();
    }

    public function fake(WhatsAppGateway $gateway): self
    {
        $this->override = $gateway;

        return $this;
    }

    public function forget(): void
    {
        $this->override = null;
        $this->settingCache = null;
    }
}
