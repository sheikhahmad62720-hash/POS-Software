<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'phone',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function permissionOverrides()
    {
        return $this->belongsToMany(Permission::class, 'user_permissions')
            ->withPivot('effect')
            ->withTimestamps();
    }

    public function sales()
    {
        return $this->hasMany(Sale::class, 'cashier_id');
    }

    public function shifts()
    {
        return $this->hasMany(CashierShift::class);
    }

    public function activeShift()
    {
        return $this->hasOne(CashierShift::class)->where('status', 'open')->latestOfMany();
    }

    public function isSuperAdmin(): bool
    {
        return $this->role?->slug === Role::SUPER_ADMIN;
    }

    /**
     * Cached effective permission slugs for the current request lifecycle.
     *
     * @var Collection<int, string>|null
     */
    protected ?Collection $effectivePermissions = null;

    public function effectivePermissions(): Collection
    {
        if ($this->effectivePermissions !== null) {
            return $this->effectivePermissions;
        }

        if ($this->isSuperAdmin()) {
            return $this->effectivePermissions = Permission::query()->pluck('slug');
        }

        $rolePermissions = $this->role
            ? $this->role->permissions()->pluck('slug')
            : collect();

        $overrides = $this->permissionOverrides()->get();
        $allowed = $overrides->where('pivot.effect', 'allow')->pluck('slug');
        $denied = $overrides->where('pivot.effect', 'deny')->pluck('slug');

        return $this->effectivePermissions = $rolePermissions
            ->merge($allowed)
            ->unique()
            ->diff($denied)
            ->values();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->effectivePermissions()->contains($permission);
    }

    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    public function forgetPermissionCache(): void
    {
        $this->effectivePermissions = null;
        $this->unsetRelation('role');
    }
}
