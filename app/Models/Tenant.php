<?php

namespace App\Models;

use App\Authorization\RoleName;
use App\Enums\TenantStatus;
use Database\Factories\TenantFactory;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Tenant extends Model implements HasAvatar, HasName
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'logo_path',
        'primary_color',
        'secondary_color',
        'status',
        'plan_id',
        'is_freepass',
        'subscription_ends_at',
        'grace_ends_at',
        'online_class_addon',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'is_freepass' => 'boolean',
            'subscription_ends_at' => 'date',
            'grace_ends_at' => 'date',
            'online_class_addon' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->logoUrl();
    }

    public function logoUrl(): ?string
    {
        if (blank($this->logo_path)) {
            return null;
        }

        return Storage::disk((string) config('lms.uploads.logo_disk'))->url($this->logo_path);
    }

    public function brandColor(string $which): string
    {
        $color = $which === 'secondary' ? $this->secondary_color : $this->primary_color;

        if (is_string($color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1) {
            return $color;
        }

        return $which === 'secondary' ? '#0EA5E9' : '#1D4ED8';
    }

    public function primaryAdmin(): ?User
    {
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($this->id);

        try {
            return User::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $this->id)
                ->role(RoleName::AdminTenant->value)
                ->orderBy('id')
                ->first();
        } finally {
            setPermissionsTeamId($previousTeam);
            auth()->user()?->unsetRelation('roles');
            auth()->user()?->unsetRelation('permissions');
        }
    }

    protected static function booted(): void
    {
        static::saving(function (Tenant $tenant): void {
            $plan = Plan::query()->find($tenant->plan_id);

            if ($plan?->is_freepass) {
                $tenant->is_freepass = true;
            }

            if ($tenant->is_freepass) {
                $tenant->subscription_ends_at = null;
                $tenant->grace_ends_at = null;
            }
        });

        static::deleting(function (Tenant $tenant): void {
            $previousTeam = getPermissionsTeamId();
            setPermissionsTeamId($tenant->id);

            try {
                User::query()
                    ->withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenant->id)
                    ->orderBy('id')
                    ->each(function (User $user): void {
                        $user->syncRoles([]);
                        $user->delete();
                    });
            } finally {
                setPermissionsTeamId($previousTeam);
                auth()->user()?->unsetRelation('roles');
                auth()->user()?->unsetRelation('permissions');
            }

            if (filled($tenant->logo_path)) {
                Storage::disk((string) config('lms.uploads.logo_disk'))->delete($tenant->logo_path);
            }
        });
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
