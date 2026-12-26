<?php

namespace App\Modules\Users\Concerns;

use App\Modules\Users\Models\Permission;
use App\Modules\Users\Models\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

trait HasRoles
{
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles');
    }

    public function hasRole(string $slug): bool
    {
        return $this->roles()->where('slug', $slug)->exists();
    }

    public function hasAnyRole(array $slugs): bool
    {
        return $this->roles()->whereIn('slug', $slugs)->exists();
    }

    /**
     * Kullanıcının rollerine bağlı tüm izin adları (bellekte tek sorgu).
     */
    public function permissionNames(): Collection
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles
                ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
                ->unique()
                ->values();
        }

        return Permission::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $this->roles()->select('roles.id')))
            ->pluck('name');
    }

    public function hasPermission(string $permission): bool
    {
        return $this->permissionNames()->contains($permission);
    }

    public function hasAnyPermission(array $permissions): bool
    {
        return $this->permissionNames()->intersect($permissions)->isNotEmpty();
    }
}
