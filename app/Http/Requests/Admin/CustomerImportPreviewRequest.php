<?php

namespace App\Http\Requests\Admin;

use App\Models\Customer;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi langkah 1 wizard impor: pilih router + 3 checkbox sumber data.
 */
class CustomerImportPreviewRequest extends FormRequest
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
        $tenantId = app(TenantContext::class)->id();

        return [
            'router_id' => [
                'required', 'integer',
                Rule::exists('routers', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'sources' => ['required', 'array', 'min:1'],
            'sources.*' => [Rule::in(array_keys(Customer::SERVICE_TYPES))],
            'dhcp_static_only' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'router_id.required' => 'Pilih router sumber data terlebih dahulu.',
            'router_id.exists' => 'Router yang dipilih bukan milik mitra Anda.',
            'sources.required' => 'Centang minimal satu sumber data (PPP, Hotspot, atau DHCP).',
            'sources.min' => 'Centang minimal satu sumber data (PPP, Hotspot, atau DHCP).',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'router_id' => 'router',
            'sources' => 'sumber data',
            'dhcp_static_only' => 'filter DHCP static',
        ];
    }
}
