<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'theme',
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
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => mb_strtolower(trim($value)),
        );
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeRole(Builder $query, Role $role): Builder
    {
        return $query->where('role', $role->value);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isAssigner(): bool
    {
        return $this->role === Role::Assigner;
    }

    public function isReceptionist(): bool
    {
        return $this->role === Role::Receptionist;
    }

    public function isStaff(): bool
    {
        return $this->role === Role::Staff;
    }

    public function canCreateTasks(): bool
    {
        return $this->isAdmin() || $this->isAssigner() || $this->isReceptionist();
    }

    public function canAssignTasks(): bool
    {
        return $this->isAdmin() || $this->isAssigner();
    }
}
