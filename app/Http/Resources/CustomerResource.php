<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'internet_number' => $this->internet_number,
            'name' => $this->name,
            'whatsapp' => $this->whatsapp,
            'package_name' => $this->package_name,
            'monthly_fee' => (float) $this->monthly_fee,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'mikrotik_service_type' => $this->mikrotik_service_type,
            'mikrotik_service_label' => $this->serviceTypeLabel(),
            'mikrotik_username' => $this->mikrotik_username,
            'mikrotik_profile' => $this->mikrotik_profile,
            'mikrotik_id' => $this->mikrotik_id,
            'ip_address' => $this->ip_address,
            'mac_address' => $this->mac_address,
            'address' => $this->address,
            'notes' => $this->notes,
            'installed_at' => $this->installed_at?->toIso8601String(),
            'imported_at' => $this->imported_at?->toIso8601String(),
            'router' => $this->whenLoaded('router', fn (): ?array => $this->router === null ? null : [
                'id' => $this->router->getKey(),
                'name' => $this->router->name,
                'endpoint' => $this->router->endpointLabel(),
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
