<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Pengaturan base URL gateway WhatsApp (PLATFORM, hanya Super Admin).
 */
class WhatsAppPlatformRequest extends FormRequest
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
            'base_url' => ['nullable', 'string', 'max:255', 'url'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'webhook_token' => ['nullable', 'string', 'max:255'],
            'default_country_code' => ['required', 'string', 'max:8', 'regex:/^[0-9]+$/'],
            'timeout' => ['required', 'integer', 'between:3,120'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'base_url.url' => 'Base URL harus berupa alamat lengkap, contoh: https://wa.contoh.com',
            'default_country_code.regex' => 'Kode negara hanya boleh angka, contoh: 62',
            'timeout.between' => 'Timeout harus antara 3 sampai 120 detik.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'base_url' => 'base URL',
            'api_key' => 'API key',
            'webhook_token' => 'token webhook',
            'default_country_code' => 'kode negara',
            'timeout' => 'timeout',
            'is_active' => 'status aktif',
        ];
    }
}
