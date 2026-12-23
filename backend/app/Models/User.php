<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'company_id',
        'doctor_id',
        'name',
        'email',
        'password',
        'role',
        'staff_permissions',
        'phone',
        'status',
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
            'staff_permissions' => 'array',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isCompanyAdmin(): bool
    {
        return $this->role === 'company_admin';
    }

    public function isDoctor(): bool
    {
        return $this->role === 'doctor';
    }

    public function canBookReservedSlots(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        $perms = is_array($this->staff_permissions) ? $this->staff_permissions : [];
        if (empty($perms) && $this->isCompanyAdmin()) {
            return true;
        }
        return !empty($perms['appointments']['book_reserved_slots']);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
