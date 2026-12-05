<?php

namespace App\Http\Requests\Admin;

use App\Models\Customer;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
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

        /** @var Customer|null $customer */
        $customer = $this->route('customer');

        return [
            'internet_number' => [
                'required', 'string', 'max:100',
                Rule::unique('customers', 'internet_number')
                    ->where(fn ($query) => $query->where('tenant_id', $tenantId))
                    ->ignore($customer?->getKey()),
            ],
            'name' => ['required', 'string', 'max:150'],
            'whatsapp' => ['nullable', 'string', 'max:32'],
            'package_name' => ['nullable', 'string', 'max:100'],
            'monthly_fee' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'status' => ['required', Rule::in(array_keys(Customer::STATUSES))],
            'mikrotik_service_type' => ['required', Rule::in(array_keys(Customer::SERVICE_TYPES))],
            'package_id' => [
                'nullable', 'integer',
                Rule::exists('packages', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'router_id' => [
                'nullable', 'integer',
                Rule::exists('routers', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'mikrotik_username' => ['nullable', 'string', 'max:100'],
            'mikrotik_profile' => ['nullable', 'string', 'max:100'],
            'ip_address' => ['nullable', 'ip'],
            'mac_address' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'internet_number.required' => 'Nomor internet wajib diisi.',
            'internet_number.unique' => 'Nomor internet tersebut sudah terdaftar pada mitra Anda.',
            'name.required' => 'Nama pelanggan wajib diisi.',
            'status.required' => 'Status pelanggan wajib dipilih.',
            'mikrotik_service_type.required' => 'Tipe layanan MikroTik wajib dipilih.',
            'router_id.exists' => 'Router yang dipilih bukan milik mitra Anda.',
            'ip_address.ip' => 'Format alamat IP tidak valid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'internet_number' => 'nomor internet',
            'name' => 'nama pelanggan',
            'whatsapp' => 'nomor WhatsApp',
            'package_name' => 'paket',
            'package_id' => 'paket internet',
            'monthly_fee' => 'biaya bulanan',
            'status' => 'status',
            'mikrotik_service_type' => 'tipe layanan',
            'router_id' => 'router',
            'ip_address' => 'alamat IP',
            'mac_address' => 'alamat MAC',
        ];
    }
}
