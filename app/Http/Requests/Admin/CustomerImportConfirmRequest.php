<?php

namespace App\Http\Requests\Admin;

use App\Support\TenantContext;
use Illuminate\Validation\Rule;

/**
 * Validasi langkah 2 wizard impor: baris yang dicentang pada pratinjau.
 */
class CustomerImportConfirmRequest extends CustomerImportPreviewRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['string', 'max:150'],
            'package_id' => [
                'nullable', 'integer',
                Rule::exists('packages', 'id')
                    ->where(fn ($query) => $query->where('tenant_id', app(TenantContext::class)->id())),
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'selected.required' => 'Centang minimal satu pelanggan pada pratinjau.',
            'selected.min' => 'Centang minimal satu pelanggan pada pratinjau.',
        ]);
    }

    /**
     * Kunci baris terpilih, sudah dibersihkan dari nilai kosong.
     *
     * @return list<string>
     */
    public function selectedKeys(): array
    {
        return array_values(array_unique(array_filter(
            array_map('strval', (array) $this->input('selected', [])),
            fn (string $key): bool => $key !== ''
        )));
    }

    /**
     * @return list<string>
     */
    public function sources(): array
    {
        return array_values(array_unique(array_map('strval', (array) $this->input('sources', []))));
    }
}
