<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'invoice_number' => $this->invoice_number,
            'period' => [
                'month' => $this->period_month,
                'year' => $this->period_year,
                'key' => $this->periodKey(),
                'label' => $this->periodLabel(),
            ],
            'base_amount' => (float) $this->base_amount,
            'arrears_amount' => (float) $this->arrears_amount,
            'total_amount' => (float) $this->total_amount,
            'paid_amount' => (float) $this->paid_amount,
            'outstanding_amount' => $this->outstandingAmount(),
            'status' => $this->effectiveStatus(),
            'status_label' => $this->statusLabel(),
            'is_paid' => $this->isPaid(),
            'days_late' => $this->daysLate(),
            'due_date' => $this->due_date?->toDateString(),
            'issued_at' => $this->issued_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'customer' => $this->whenLoaded('customer', fn (): ?array => $this->customer === null ? null : [
                'id' => $this->customer->getKey(),
                'internet_number' => $this->customer->internet_number,
                'name' => $this->customer->name,
                'whatsapp' => $this->customer->whatsapp,
                'status' => $this->customer->status,
            ]),
            'tenant' => $this->whenLoaded('tenant', fn (): ?array => $this->tenant === null ? null : [
                'id' => $this->tenant->getKey(),
                'name' => $this->tenant->name,
                'code' => $this->tenant->code,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
