<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi form publik "Cek Status Pembayaran".
 *
 * Halaman ini terbuka untuk umum (tanpa login), sehingga hanya menerima tiga
 * masukan yang memang diketahui pelanggan: nomor internet, bulan, dan tahun.
 */
class PublicStatusLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'internet_number' => ['required', 'string', 'max:20'],
            'period_month' => ['required', 'integer', 'between:1,12'],
            'period_year' => ['required', 'integer', 'between:2000,2100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'internet_number.required' => 'Nomor internet wajib diisi.',
            'period_month.required' => 'Bulan pembayaran wajib dipilih.',
            'period_month.between' => 'Bulan pembayaran tidak valid.',
            'period_year.required' => 'Tahun pembayaran wajib dipilih.',
            'period_year.between' => 'Tahun pembayaran tidak valid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'internet_number' => 'nomor internet',
            'period_month' => 'bulan',
            'period_year' => 'tahun',
        ];
    }

    /**
     * Bulan yang tersedia untuk pilihan pada form.
     *
     * @return array<int, string>
     */
    public static function months(): array
    {
        return Invoice::MONTHS;
    }
}
