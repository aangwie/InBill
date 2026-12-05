<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'role_label' => $this->roleLabel(),
            'is_active' => $this->isActive(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'tenant' => $this->whenLoaded('tenant', fn (): ?array => $this->tenant === null ? null : [
                'id' => $this->tenant->getKey(),
                'name' => $this->tenant->name,
                'slug' => $this->tenant->slug,
                'code' => $this->tenant->code,
                'type' => $this->tenant->type,
                'type_label' => $this->tenant->typeLabel(),
                'status' => $this->tenant->status(),
                'is_active' => $this->tenant->isActive(),
            ]),
            'roles' => $this->whenLoaded('roles', fn () => $this->getRoleNames()->values()),
            'permissions' => $this->whenLoaded(
                'permissions',
                fn () => $this->getAllPermissions()->pluck('name')->values()
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
