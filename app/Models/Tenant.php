<?php

namespace App\Models;

use App\Authorization\RoleName;
use App\Enums\TenantStatus;
use App\Materials\StorageQuota;
use App\Support\BrandPalette;
use App\Support\TenantContext;
use App\Tenancy\CourseCover;
use App\Tenancy\TenantLogo;
use App\Tenancy\TenantMismatchException;
use App\Tenancy\TenantQuery;
use Database\Factories\TenantFactory;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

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

        return BrandPalette::resolve($color, $which);
    }

    public function primaryAdmin(): ?User
    {
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($this->id);

        try {
            return TenantQuery::forTenant(User::class, $this->id)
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

            if (! $tenant->isDirty('logo_path') || ! is_string($tenant->logo_path) || $tenant->logo_path === '') {
                return;
            }

            $message = app(StorageQuota::class)->logoRejection($tenant, $tenant->logo_path);

            if ($message !== null) {
                throw ValidationException::withMessages([
                    'logo_path' => $message,
                ]);
            }
        });

        static::updating(function (Tenant $tenant): void {
            $contextId = TenantContext::id();

            if ($contextId !== null && (int) $tenant->getKey() !== $contextId) {
                throw new TenantMismatchException('Data itu milik bimbel lain.');
            }

            if ($contextId !== null && $tenant->isDirty('logo_path')) {
                $tenant->logo_path = TenantLogo::ownedPath($tenant, $tenant->logo_path);
            }
        });

        static::saved(function (Tenant $tenant): void {
            if (! $tenant->wasRecentlyCreated && ! $tenant->wasChanged('logo_path')) {
                return;
            }

            $path = $tenant->logo_path;

            if (! is_string($path) || $path === '') {
                return;
            }

            if (TenantLogo::isOwned($tenant, $path)) {
                return;
            }

            $moved = TenantLogo::relocate($tenant, $path);

            $tenant->forceFill([
                'logo_path' => $moved,
            ])->saveQuietly();
        });

        static::deleting(function (Tenant $tenant): void {
            $previousTeam = getPermissionsTeamId();
            setPermissionsTeamId($tenant->id);

            try {
                TenantQuery::forTenant(User::class, $tenant->id)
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

            if (TenantLogo::isOwned($tenant, $tenant->logo_path)) {
                Storage::disk(TenantLogo::disk())->delete((string) $tenant->logo_path);
            }

            Storage::disk(CourseCover::disk())->deleteDirectory(CourseCover::directory($tenant));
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

    /**
     * @return HasMany<Course, $this>
     */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
