<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi peninjauan klaim oleh Super Admin.
 */
class SettlementReviewRequest extends FormRequest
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
        $action = (string) $this->input('action');

        return [
            'action' => ['required', Rule::in(['approve', 'reject', 'pay'])],
            'rejection_reason' => ['required_if:action,reject', 'nullable', 'string', 'max:500'],
            'transfer_reference' => ['nullable', 'string', 'max:100'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action.required' => 'Aksi peninjauan wajib dipilih.',
            'action.in' => 'Aksi peninjauan tidak dikenal.',
            'rejection_reason.required_if' => 'Alasan penolakan wajib diisi.',
            'proof.mimes' => 'Bukti transfer harus berupa JPG, PNG, WEBP, atau PDF.',
            'proof.max' => 'Ukuran bukti transfer maksimal 4 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'action' => 'aksi',
            'rejection_reason' => 'alasan penolakan',
            'transfer_reference' => 'referensi transfer',
            'proof' => 'bukti transfer',
        ];
    }
}
