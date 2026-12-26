<?php

namespace App\Modules\Users\Models;

use App\Modules\Users\Concerns\HasRoles;
use App\Shared\Support\DisplayColor;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'display_color',
        'avatar_path',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_enabled_at' => 'datetime',
        ];
    }

    /**
     * Renk verilmeden oluşturulan kullanıcıya (personel dahil) kullanılmayan
     * ilk palet rengi atanır; takvimlerde her personel farklı renkte görünür.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if ($user->display_color === null || $user->display_color === '') {
                $used = static::query()
                    ->whereNotNull('display_color')
                    ->pluck('display_color')
                    ->all();

                $user->display_color = DisplayColor::nextAvailable($used);
            }
        });
    }

    public function isActive(): bool
    {
        return $this->is_active;
    }

    /**
     * Deterministik renk: kullanıcı id'sine göre paletten seçilir.
     */
    public function assignDisplayColor(): static
    {
        $this->display_color = DisplayColor::forId($this->id);

        return $this;
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'user_branch_access');
    }
}
