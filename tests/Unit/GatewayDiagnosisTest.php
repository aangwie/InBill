<?php

namespace Tests\Unit;

use App\Services\WhatsApp\GatewayDiagnosis;
use PHPUnit\Framework\TestCase;

/**
 * Klasifikasi log gateway WhatsApp menjadi diagnosis yang bisa ditindaklanjuti.
 */
class GatewayDiagnosisTest extends TestCase
{
    public function test_waiting_when_there_is_no_failure_signal(): void
    {
        $diagnosis = GatewayDiagnosis::fromLogs([
            '[1:41:03 PM] Starting new session initialization...',
            '[1:41:03 PM] Using fetched Baileys version: 2.3000.1023223821',
            '[1:41:03 PM] Connection state: connecting, QR available: false',
        ]);

        $this->assertSame(GatewayDiagnosis::CODE_WAITING, $diagnosis->code);
        $this->assertFalse($diagnosis->blocked);
    }

    public function test_status_405_is_reported_as_whatsapp_rejection(): void
    {
        $diagnosis = GatewayDiagnosis::fromLogs([
            '[1:41:09 PM] Connection state: close, QR available: false',
            '[1:41:09 PM] Connection closed. Status: 405, Reconnecting: false',
            '[1:41:09 PM] Clearing session directory due to status 405...',
        ]);

        $this->assertSame(GatewayDiagnosis::CODE_WA_REJECTED, $diagnosis->code);
        $this->assertTrue($diagnosis->blocked);
        $this->assertStringContainsString('405', $diagnosis->message);
        $this->assertStringContainsString('405', (string) $diagnosis->detail);
    }

    public function test_status_401_is_reported_as_logged_out(): void
    {
        $diagnosis = GatewayDiagnosis::fromLogs([
            '[1:41:09 PM] Connection closed. Status: 401, Reconnecting: false',
        ]);

        $this->assertSame(GatewayDiagnosis::CODE_LOGGED_OUT, $diagnosis->code);
        $this->assertTrue($diagnosis->blocked);
    }

    public function test_status_440_is_reported_as_replaced(): void
    {
        $diagnosis = GatewayDiagnosis::fromLogs([
            '[1:41:09 PM] Connection closed. Status: 440, Reconnecting: false',
        ]);

        $this->assertSame(GatewayDiagnosis::CODE_REPLACED, $diagnosis->code);
        $this->assertTrue($diagnosis->blocked);
    }

    public function test_init_error_message_is_surfaced(): void
    {
        $diagnosis = GatewayDiagnosis::fromLogs([
            '[1:41:09 PM] Init Error: EACCES: permission denied, mkdir .baileys_auth',
        ]);

        $this->assertSame(GatewayDiagnosis::CODE_INIT_ERROR, $diagnosis->code);
        $this->assertTrue($diagnosis->blocked);
        $this->assertStringContainsString('permission denied', $diagnosis->message);
    }

    public function test_empty_logs_are_treated_as_still_waiting(): void
    {
        $diagnosis = GatewayDiagnosis::fromLogs([]);

        $this->assertSame(GatewayDiagnosis::CODE_WAITING, $diagnosis->code);
        $this->assertFalse($diagnosis->blocked);
    }
}
