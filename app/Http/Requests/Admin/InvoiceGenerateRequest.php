<?php

namespace App\Http\Requests\Admin;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pembuatan tagihan manual (generate per periode).
 */
class InvoiceGenerateRequest extends FormRequest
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
            'include_inactive' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period_month.required' => 'Bulan periode wajib dipilih.',
            'period_month.between' => 'Bulan periode harus antara 1 sampai 12.',
            'period_year.required' => 'Tahun periode wajib diisi.',
            'period_year.between' => 'Tahun periode tidak valid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'period_month' => 'bulan periode',
            'period_year' => 'tahun periode',
            'include_inactive' => 'pelanggan nonaktif',
        ];
    }
}
