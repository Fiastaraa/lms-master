<?php

namespace App\Models;

use App\Auth\PermissionTeam;
use App\Authorization\RoleName;
use App\Models\Concerns\BelongsToTenant;
use App\Notifications\ResetPasswordNotification;
use App\Rules\Username;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasFactory, HasRoles, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'username',
        'email',
        'password',
        'is_active',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'email_unique_key',
    ];

    /**
     * Panel /admin hanya untuk super admin aktif. Panel tenant menyusul di #5.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() !== 'admin' || ! $this->is_active || $this->tenant_id !== null) {
            return false;
        }

        setPermissionsTeamId(PermissionTeam::idFor($this));
        $this->unsetRelation('roles');

        return $this->hasRole(RoleName::SuperAdmin->value);
    }

    public function assignTenantRole(RoleName $role): void
    {
        setPermissionsTeamId(PermissionTeam::idFor($this));
        $this->unsetRelation('roles');
        $this->assignRole($role->value);
    }

    public function getEmailForPasswordReset(): string
    {
        return hash('sha256', PermissionTeam::idFor($this).'|'.mb_strtolower((string) $this->email));
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->username === null || Username::isValid($user->username)) {
                return;
            }

            throw ValidationException::withMessages([
                'username' => Username::MESSAGE,
            ]);
        });
    }

    /**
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

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => self::blankToNull($value, lower: true),
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function username(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => self::blankToNull($value, lower: true),
        );
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    private static function blankToNull(?string $value, bool $lower): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return $lower ? mb_strtolower($value) : $value;
    }
}
