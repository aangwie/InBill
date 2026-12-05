<?php

namespace App\Http\Requests\Admin;

use App\Models\Router;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RouterRequest extends FormRequest
{
    /**
     * Router hanya boleh dikelola di dalam konteks mitra.
     */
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

        /** @var Router|null $router */
        $router = $this->route('router');

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('routers', 'name')
                    ->where(fn ($query) => $query->where('tenant_id', $tenantId))
                    ->ignore($router?->getKey()),
            ],
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9][A-Za-z0-9.\-]*$/'],
            'api_port' => ['required', 'integer', 'between:1,65535'],
            'username' => ['required', 'string', 'max:100'],
            'password' => [$router === null ? 'required' : 'nullable', 'string', 'max:255'],
            'use_ssl' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama router wajib diisi.',
            'name.unique' => 'Nama router sudah dipakai mitra Anda.',
            'host.required' => 'IP atau DDNS router wajib diisi.',
            'host.regex' => 'Gunakan hanya huruf, angka, titik, dan tanda minus (contoh: 10.10.10.1 atau router.mitra.net).',
            'api_port.required' => 'Port API wajib diisi.',
            'api_port.between' => 'Port API harus antara 1 sampai 65535.',
            'username.required' => 'Username API wajib diisi.',
            'password.required' => 'Password API wajib diisi saat menambah router.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama router',
            'host' => 'IP / DDNS',
            'api_port' => 'port API',
            'username' => 'username API',
            'password' => 'password API',
            'use_ssl' => 'SSL',
            'is_active' => 'status aktif',
        ];
    }
}
