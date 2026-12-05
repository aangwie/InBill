<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'payment_number' => $this->payment_number,
            'method' => $this->method,
            'method_label' => $this->methodLabel(),
            'channel' => $this->channel,
            'channel_label' => $this->channelLabel(),
            'provider' => $this->provider,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'is_paid' => $this->isPaid(),
            'is_pending' => $this->isPending(),
            'has_proof' => $this->proof_path !== null,
            'instruction' => $this->instruction(),
            'va_number' => $this->va_number,
            'qr_string' => $this->qr_string,
            'payment_url' => $this->payment_url,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'collected_at' => $this->collected_at?->toIso8601String(),
            'collector' => $this->whenLoaded('collector', fn (): ?array => $this->collector === null ? null : [
                'id' => $this->collector->getKey(),
                'name' => $this->collector->name,
                'role' => $this->collector->role,
            ]),
            'invoice' => $this->whenLoaded('invoice', fn (): ?array => $this->invoice === null ? null : [
                'id' => $this->invoice->getKey(),
                'invoice_number' => $this->invoice->invoice_number,
                'period_label' => $this->invoice->periodLabel(),
                'total_amount' => (float) $this->invoice->total_amount,
                'paid_amount' => (float) $this->invoice->paid_amount,
                'status' => $this->invoice->status,
                'status_label' => $this->invoice->statusLabel(),
            ]),
            'customer' => $this->whenLoaded('customer', fn (): ?array => $this->customer === null ? null : [
                'id' => $this->customer->getKey(),
                'internet_number' => $this->customer->internet_number,
                'name' => $this->customer->name,
                'whatsapp' => $this->customer->whatsapp,
            ]),
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
