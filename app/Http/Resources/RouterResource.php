<?php

namespace App\Http\Resources;

use App\Models\Router;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Router
 */
class RouterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'name' => $this->name,
            'host' => $this->host,
            'api_port' => $this->effectivePort(),
            'use_ssl' => (bool) $this->use_ssl,
            'is_active' => $this->is_active === true,
            'endpoint' => $this->endpointLabel(),
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
            'last_sync_status' => $this->last_sync_status,
            'last_sync_message' => $this->last_sync_message,
            'customers_count' => $this->whenCounted('customers'),
            'tenant' => $this->whenLoaded('tenant', fn (): ?array => $this->tenant === null ? null : [
                'id' => $this->tenant->getKey(),
                'name' => $this->tenant->name,
                'code' => $this->tenant->code,
            ]),
        ];
    }
}
