<?php

namespace App\Http\Requests\Admin;

use App\Models\Package;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi pembuatan / perubahan paket internet (daftar harga) mitra.
 */
class PackageRequest extends FormRequest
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

        /** @var Package|null $package */
        $package = $this->route('package');

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('packages', 'name')
                    ->where(fn ($query) => $query->where('tenant_id', $tenantId))
                    ->ignore($package?->getKey()),
            ],
            'code' => ['nullable', 'string', 'max:32'],
            'mikrotik_profile' => ['nullable', 'string', 'max:100'],
            'speed' => ['nullable', 'string', 'max:50'],
            'monthly_fee' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama paket wajib diisi.',
            'name.unique' => 'Nama paket sudah dipakai mitra Anda.',
            'monthly_fee.required' => 'Harga paket wajib diisi.',
            'monthly_fee.numeric' => 'Harga paket harus berupa angka.',
            'monthly_fee.min' => 'Harga paket tidak boleh negatif.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama paket',
            'code' => 'kode paket',
            'mikrotik_profile' => 'profil MikroTik',
            'speed' => 'kecepatan',
            'monthly_fee' => 'harga paket',
            'description' => 'deskripsi',
            'is_active' => 'status aktif',
        ];
    }
}
