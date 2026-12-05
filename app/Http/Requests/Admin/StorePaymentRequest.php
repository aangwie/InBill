<?php

namespace App\Http\Requests\Admin;

use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi pencatatan pembayaran manual (tunai / transfer).
 */
class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $method = (string) $this->input('method', Payment::METHOD_CASH);

        return [
            'method' => ['required', Rule::in([Payment::METHOD_CASH, Payment::METHOD_TRANSFER])],
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999'],
            // Bukti transfer wajib untuk transfer manual, opsional untuk tunai.
            'proof' => [
                $method === Payment::METHOD_TRANSFER ? 'required' : 'nullable',
                'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096',
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'method.required' => 'Metode pembayaran wajib dipilih.',
            'method.in' => 'Metode pembayaran tidak dikenal.',
            'amount.required' => 'Nominal pembayaran wajib diisi.',
            'amount.numeric' => 'Nominal pembayaran harus berupa angka.',
            'amount.min' => 'Nominal pembayaran harus lebih besar dari nol.',
            'proof.required' => 'Bukti transfer wajib diunggah untuk pembayaran transfer manual.',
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
            'method' => 'metode pembayaran',
            'amount' => 'nominal',
            'proof' => 'bukti transfer',
            'notes' => 'catatan',
        ];
    }
}
