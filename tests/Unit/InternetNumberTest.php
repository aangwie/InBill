<?php

namespace Tests\Unit;

use App\Support\InternetNumber;
use PHPUnit\Framework\TestCase;

/**
 * Aturan format nomor internet: kode mitra 3 digit + 8 digit angka.
 */
class InternetNumberTest extends TestCase
{
    public function test_format_pads_sequence_to_eight_digits(): void
    {
        $this->assertSame('00100000001', InternetNumber::format('001', 1));
        $this->assertSame('00100000042', InternetNumber::format('001', '42'));
        $this->assertSame('12399999999', InternetNumber::format('123', 99999999));
    }

    public function test_compose_accepts_eight_or_eleven_digits(): void
    {
        $this->assertSame('00100000042', InternetNumber::compose('001', '42'));
        $this->assertSame('00100000042', InternetNumber::compose('001', '00000042'));
        $this->assertSame('00100000042', InternetNumber::compose('001', '00100000042'));

        // Spasi/titik dari salinan tagihan tetap diterima.
        $this->assertSame('00100000042', InternetNumber::compose('001', '001 0000 0042'));
    }

    public function test_compose_rejects_wrong_prefix_or_length(): void
    {
        $this->assertNull(InternetNumber::compose('001', '00200000042'));
        $this->assertNull(InternetNumber::compose('001', '123456789'));
        $this->assertNull(InternetNumber::compose('001', '1234567890'));
        $this->assertNull(InternetNumber::compose('001', '123456789012'));
        $this->assertNull(InternetNumber::compose('001', ''));
        $this->assertNull(InternetNumber::compose('1', '00000042'));
    }

    public function test_is_valid_requires_exactly_eleven_digits(): void
    {
        $this->assertTrue(InternetNumber::isValid('00100000042'));
        $this->assertFalse(InternetNumber::isValid('0010000004'));
        $this->assertFalse(InternetNumber::isValid('001000000421'));
        $this->assertFalse(InternetNumber::isValid('001-00000042'));
        $this->assertFalse(InternetNumber::isValid(null));
    }

    public function test_code_and_digits_can_be_extracted(): void
    {
        $this->assertSame('001', InternetNumber::codeOf('00100000042'));
        $this->assertSame(42, InternetNumber::digitsOf('00100000042'));
        $this->assertNull(InternetNumber::codeOf('budi01'));
        $this->assertNull(InternetNumber::digitsOf('budi01'));
    }

    public function test_pretty_groups_code_and_sequence(): void
    {
        $this->assertSame('001 00000042', InternetNumber::pretty('00100000042'));
        $this->assertSame('budi01', InternetNumber::pretty('budi01'));
    }

    public function test_digits_only_strips_non_numeric_characters(): void
    {
        $this->assertSame('00100000042', InternetNumber::digitsOnly('001 0000-0042'));
        $this->assertSame('', InternetNumber::digitsOnly('abc'));
        $this->assertSame('', InternetNumber::digitsOnly(null));
    }

    public function test_code_validation(): void
    {
        $this->assertTrue(InternetNumber::isValidCode('001'));
        $this->assertFalse(InternetNumber::isValidCode('01'));
        $this->assertFalse(InternetNumber::isValidCode('0001'));
        $this->assertFalse(InternetNumber::isValidCode('MTR-001'));
    }

    /**
     * Nilai isian input selalu tepat 8 digit, sehingga kolom form tidak pernah
     * berisi 11 karakter (nomor lengkap).
     */
    public function test_input_digits_always_returns_eight_digits(): void
    {
        $this->assertSame('00000042', InternetNumber::inputDigits('42'));
        $this->assertSame('00000042', InternetNumber::inputDigits('00000042'));
        $this->assertSame('00000042', InternetNumber::inputDigits('00100000042'));
        $this->assertSame('00000042', InternetNumber::inputDigits('001 0000 0042'));

        $this->assertSame(8, strlen(InternetNumber::inputDigits('00100000042')));
        $this->assertSame(8, strlen(InternetNumber::inputDigits('7')));

        // Kosong → string kosong agar placeholder form tetap tampil.
        $this->assertSame('', InternetNumber::inputDigits(null));
        $this->assertSame('', InternetNumber::inputDigits(''));
        $this->assertSame('', InternetNumber::inputDigits('abc'));
    }
}
