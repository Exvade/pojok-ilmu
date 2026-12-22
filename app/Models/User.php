<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    protected $guarded = [];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_superadmin' => 'boolean',
            'can_manage_competency' => 'boolean',
            'can_manage_curriculum' => 'boolean',
            'can_assess_ojt' => 'boolean',
            'role' => 'integer',
        ];
    }

    /**
     * Relasi ke data Master Manpower
     */
    public function manpower(): BelongsTo
    {
        return $this->belongsTo(MManpower::class, 'user_id', 'mp_id');
    }

    public function plants(): HasMany
    {
        return $this->hasMany(UserPlant::class);
    }

    /** @return array<int, int> */
    public function plantIds(): array
    {
        return $this->plants()->orderBy('plant')->pluck('plant')->map(fn (mixed $plant): int => (int) $plant)->all();
    }

    /**
     * Accessor untuk nama user (fallback ke MManpower jika tidak ada)
     */
    public function getNameAttribute(): string
    {
        return $this->attributes['name'] ?? $this->manpower?->nama ?? $this->user_id;
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_superadmin;
    }

    public function isManagement(): bool
    {
        return $this->is_superadmin || $this->can_manage_competency || $this->can_manage_curriculum || $this->can_assess_ojt;
    }

    /** Pengelola yang data karyawannya nonaktif atau sudah dihapus. Akun tanpa data karyawan tidak terpengaruh. */
    public function isDeactivatedManagement(): bool
    {
        if (! $this->isAdmin() && ! $this->isManagement()) {
            return false;
        }

        $manpower = $this->manpower()->withTrashed()->first();

        return $manpower !== null && ($manpower->trashed() || ! $manpower->status);
    }

    public function isOperator(): bool
    {
        return $this->role === 0;
    }

    public function canManageCompetency(): bool
    {
        return $this->is_superadmin || $this->can_manage_competency;
    }

    public function canManageCurriculum(): bool
    {
        return $this->is_superadmin || $this->can_manage_curriculum;
    }

    public function canManageTraining(): bool
    {
        return $this->canManageCurriculum() || $this->canManageCompetency();
    }

    public function canAssessOjt(): bool
    {
        return $this->is_superadmin || $this->can_assess_ojt;
    }

    public function hasManagementPermission(string $permission): bool
    {
        return match ($permission) {
            'superadmin' => (bool) $this->is_superadmin,
            'competency' => $this->canManageCompetency(),
            'curriculum' => $this->canManageCurriculum(),
            'training' => $this->canManageTraining(),
            'ojt' => $this->canAssessOjt(),
            default => false,
        };
    }
}
