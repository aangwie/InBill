<?php

namespace Tests\Unit;

use App\Models\WhatsAppPlatformSetting;
use PHPUnit\Framework\TestCase;

/**
 * Normalisasi nomor WhatsApp ke format internasional tanpa tanda "+".
 */
class WhatsAppPhoneTest extends TestCase
{
    protected function setting(string $countryCode = '62'): WhatsAppPlatformSetting
    {
        return new WhatsAppPlatformSetting(['default_country_code' => $countryCode]);
    }

    public function test_local_numbers_are_converted_using_the_country_code(): void
    {
        $this->assertSame('6281234567890', $this->setting()->normalizePhone('081234567890'));
        $this->assertSame('6281234567890', $this->setting()->normalizePhone('0812-3456-7890'));
        $this->assertSame('628123456789', $this->setting()->normalizePhone('8123456789'));
        $this->assertSame('6281234567890', $this->setting()->normalizePhone('+62 812 3456 7890'));
    }

    public function test_numbers_already_in_international_format_are_untouched(): void
    {
        $this->assertSame('6281234567890', $this->setting()->normalizePhone('6281234567890'));
    }

    public function test_custom_country_code_is_respected(): void
    {
        $this->assertSame('60123456789', $this->setting('60')->normalizePhone('0123456789'));
    }

    public function test_blank_numbers_return_null(): void
    {
        $this->assertNull($this->setting()->normalizePhone(null));
        $this->assertNull($this->setting()->normalizePhone(''));
        $this->assertNull($this->setting()->normalizePhone('abc'));
    }
}
