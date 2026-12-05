<?php

namespace App\Http\Requests\Admin;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pengaturan tanggal jatuh tempo mitra.
 */
class BillingSettingsRequest extends FormRequest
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
            'billing_due_day' => ['required', 'integer', 'between:1,28'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'billing_due_day.required' => 'Tanggal jatuh tempo wajib diisi.',
            'billing_due_day.between' => 'Tanggal jatuh tempo harus antara 1 sampai 28 agar aman pada bulan Februari.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'billing_due_day' => 'tanggal jatuh tempo',
        ];
    }
}
