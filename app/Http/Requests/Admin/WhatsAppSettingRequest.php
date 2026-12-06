<?php

namespace App\Http\Requests\Admin;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pengaturan sesi WhatsApp milik mitra (template & notifikasi otomatis).
 */
class WhatsAppSettingRequest extends FormRequest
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
            'notify_on_paid' => ['nullable', 'boolean'],
            'notify_on_unpaid' => ['nullable', 'boolean'],
            'paid_template' => ['nullable', 'string', 'max:1000'],
            'unpaid_template' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'notify_on_paid' => 'notifikasi saat lunas',
            'notify_on_unpaid' => 'notifikasi belum bayar',
            'paid_template' => 'template pesan lunas',
            'unpaid_template' => 'template pesan belum bayar',
        ];
    }
}
