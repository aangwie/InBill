<?php

namespace App\Http\Requests\Admin;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pengajuan klaim (settlement) oleh Admin mitra.
 */
class SettlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(TenantContext::class)->hasTenant();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'period_month' => ['required', 'integer', 'between:1,12'],
            'period_year' => ['required', 'integer', 'between:2000,2100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period_month.required' => 'Bulan klaim wajib dipilih.',
            'period_month.between' => 'Bulan klaim harus antara 1 sampai 12.',
            'period_year.required' => 'Tahun klaim wajib diisi.',
            'period_year.between' => 'Tahun klaim tidak valid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'period_month' => 'bulan klaim',
            'period_year' => 'tahun klaim',
            'notes' => 'catatan',
        ];
    }
}
