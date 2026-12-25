<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token', 'staff_note'];

    protected $casts = ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_staff' => 'boolean', 'marketing_consent' => 'boolean'];

    /** Stored in lower case everywhere, so sign-in never depends on how someone typed it. */
    public function setEmailAttribute(string $v): void { $this->attributes['email'] = strtolower(trim($v)); }

    private ?array $permissionCache = null;

    public function roles() { return $this->belongsToMany(Role::class); }
    public function business() { return $this->hasOne(BusinessProfile::class); }
    public function orders() { return $this->hasMany(Order::class); }
    public function addresses() { return $this->hasMany(CustomerAddress::class); }

    public function permissionSlugs(): array
    {
        if (! $this->is_staff || $this->status !== 'active') {
            return [];
        }

        return $this->permissionCache ??= Permission::whereIn('id', fn ($q) => $q->select('permission_id')->from('permission_role')
            ->join('role_user', 'role_user.role_id', '=', 'permission_role.role_id')->where('role_user.user_id', $this->id))->pluck('slug')->all();
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissionSlugs(), true);
    }

    public function isWholesale(): bool
    {
        return $this->status === 'active' && $this->business?->status === 'approved';
    }
}
