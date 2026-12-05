<?php

namespace App\Http\Requests\Admin;

use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi pengaturan payment gateway platform.
 *
 * Hanya Super Admin yang boleh mengakses (dijaga middleware `superadmin`).
 */
class GatewaySettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', Rule::in([Payment::PROVIDER_MIDTRANS, Payment::PROVIDER_XENDIT])],

            // Kredensial boleh dikosongkan saat update (nilai lama dipertahankan).
            'server_key' => ['nullable', 'string', 'max:255'],
            'client_key' => ['nullable', 'string', 'max:255'],
            'secret_key' => ['nullable', 'string', 'max:255'],
            'callback_token' => ['nullable', 'string', 'max:255'],

            'is_production' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'provider.required' => 'Provider wajib dipilih.',
            'provider.in' => 'Provider tidak didukung.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'server_key' => 'Server Key',
            'client_key' => 'Client Key',
            'secret_key' => 'Secret Key',
            'callback_token' => 'Callback Token',
            'is_production' => 'mode produksi',
            'is_active' => 'status aktif',
        ];
    }
}
