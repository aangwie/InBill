<?php

namespace App\Http\Requests\Admin;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi aksi massal "Terapkan Paket" pada daftar pelanggan.
 */
class ApplyPackageRequest extends FormRequest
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
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'package_id' => [
                'required', 'integer',
                Rule::exists('packages', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.required' => 'Centang minimal satu pelanggan terlebih dahulu.',
            'ids.min' => 'Centang minimal satu pelanggan terlebih dahulu.',
            'package_id.required' => 'Pilih paket internet yang akan diterapkan.',
            'package_id.exists' => 'Paket yang dipilih bukan milik mitra Anda.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ids' => 'pelanggan',
            'package_id' => 'paket',
        ];
    }
}
