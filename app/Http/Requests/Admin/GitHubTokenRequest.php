<?php

namespace App\Http\Requests\Admin;

use App\Models\GitHubSetting;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi kredensial GitHub pada menu Pemeliharaan (khusus Super Admin).
 */
class GitHubTokenRequest extends FormRequest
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
            /*
             * Token hanya ditimpa bila diisi, agar Super Admin dapat mengubah
             * repositori/branch tanpa mengetik ulang token.
             */
            'token' => [
                'nullable', 'string', 'max:255',
                'regex:/^'.GitHubSetting::TOKEN_PREFIX.'[A-Za-z0-9_]{20,}$/',
            ],
            'repository' => [
                'required', 'string', 'max:150',
                'regex:/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/',
            ],
            'branch' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\/-]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'token.regex' => 'Token harus berformat github_pat_xxxxxxxxxxxxxxxxxxxxxx (minimal 20 karakter setelah awalan).',
            'repository.required' => 'Repositori wajib diisi.',
            'repository.regex' => 'Repositori harus berformat owner/repo, contoh: aangwie/InBill.',
            'branch.required' => 'Branch wajib diisi.',
            'branch.regex' => 'Nama branch tidak valid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'token' => 'token GitHub',
            'repository' => 'repositori',
            'branch' => 'branch',
        ];
    }
}
