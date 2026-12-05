<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_PETUGAS = 'petugas';

    /**
     * Daftar peran yang dikenali aplikasi (urut dari hak akses terbesar).
     */
    public const ROLES = [
        self::ROLE_SUPERADMIN,
        self::ROLE_ADMIN,
        self::ROLE_PETUGAS,
    ];

    /**
     * Label peran untuk Web Admin maupun Mobile App.
     */
    public const ROLE_LABELS = [
        self::ROLE_SUPERADMIN => 'Super Admin',
        self::ROLE_ADMIN => 'Admin Mitra',
        self::ROLE_PETUGAS => 'Petugas',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'password',
        'role',
        'phone',
        'avatar_path',
        'is_active',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Jaga agar kolom `role` dan role Spatie tidak pernah berbeda.
        static::created(function (self $user): void {
            $user->syncPrimaryRole();
        });

        static::updated(function (self $user): void {
            if ($user->wasChanged('role')) {
                $user->syncPrimaryRole();
            }
        });
    }

    /**
     * Sinkronkan kolom `role` ke role Spatie (guard "web").
     */
    public function syncPrimaryRole(): void
    {
        $role = $this->role;

        if (! in_array($role, self::ROLES, true)) {
            return;
        }

        $guard = $this->getDefaultGuardName();

        $roleExists = Role::query()
            ->where('name', $role)
            ->where('guard_name', $guard)
            ->exists();

        if (! $roleExists) {
            return;
        }

        if ($this->getRoleNames()->all() === [$role]) {
            return;
        }

        $this->syncRoles([$role]);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN || $this->hasRole(self::ROLE_SUPERADMIN);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN || $this->hasRole(self::ROLE_ADMIN);
    }

    public function isPetugas(): bool
    {
        return $this->role === self::ROLE_PETUGAS || $this->hasRole(self::ROLE_PETUGAS);
    }

    public function isActive(): bool
    {
        return $this->is_active === true;
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? Str::headline((string) $this->role);
    }

    public function initials(): string
    {
        return Str::upper(Str::substr($this->name, 0, 2));
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, $this->getTenantColumnName());
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeWithRole(Builder $query, string $role): Builder
    {
        return $query->where('role', $role);
    }
}
