<?php

namespace App\Models;

use App\Authorization\ActorPermission;
use App\Courses\CourseVisibility;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\CourseCover;
use App\Tenancy\TenantQuery;
use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'title',
        'slug',
        'description',
        'cover_path',
        'status',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CourseStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Course $course): void {
            $tenantId = (int) $course->tenant_id;
            $tenant = TenantQuery::findAny(Tenant::class, $tenantId);

            if (! $tenant instanceof Tenant) {
                throw ValidationException::withMessages([
                    'tenant_id' => 'Kursus harus milik satu bimbel.',
                ]);
            }

            if ($course->isDirty('cover_path') || ! $course->exists) {
                $course->cover_path = CourseCover::ownedPath($tenant, $course->cover_path);
            }

            if (blank($course->slug)) {
                $course->slug = self::uniqueSlug($tenantId, (string) $course->title, $course->exists ? (int) $course->id : null);
            }
        });

        static::deleting(function (Course $course): void {
            $course->enrollments()->orderBy('id')->get()->each->delete();
            $course->modules()->orderBy('id')->get()->each->delete();
            $course->teacherAssignments()->orderBy('id')->get()->each->delete();

            $tenant = TenantQuery::findAny(Tenant::class, (int) $course->tenant_id);

            if ($tenant instanceof Tenant) {
                CourseCover::deleteIfOwned($tenant, $course->cover_path);
            }
        });
    }

    public static function uniqueSlug(int $tenantId, string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title);
        $base = $base === '' ? 'kursus' : Str::limit($base, 200, '');
        $slug = $base;
        $suffix = 2;

        while (TenantQuery::forTenant(self::class, $tenantId)
            ->where('slug', $slug)
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    /**
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        if ($actor->tenant_id === null) {
            return $query->whereRaw('0 = 1');
        }

        $query->where($query->getModel()->qualifyColumn('tenant_id'), (int) $actor->tenant_id);

        if (ActorPermission::check($actor, 'course.view')) {
            return $query;
        }

        if (ActorPermission::check($actor, 'course.view_assigned')) {
            return $query->whereHas('teachers', fn (Builder $teachers) => $teachers->where('users.id', $actor->id));
        }

        if (ActorPermission::check($actor, 'course.view_enrolled')) {
            return $query
                ->where('status', CourseStatus::Published->value)
                ->whereHas('enrollments', function (Builder $enrollments) use ($actor): void {
                    $enrollments
                        ->where('status', EnrollmentStatus::Active->value)
                        ->where('student_id', $actor->id);
                });
        }

        if (ActorPermission::check($actor, 'course.view_mentee')) {
            $menteeIds = TenantQuery::forTenant(MentorAssignment::class, (int) $actor->tenant_id)
                ->where('mentor_id', $actor->id)
                ->pluck('student_id');

            if ($menteeIds->isEmpty()) {
                return $query->whereRaw('0 = 1');
            }

            return $query->whereHas('enrollments', function (Builder $enrollments) use ($menteeIds): void {
                $enrollments
                    ->where('status', EnrollmentStatus::Active->value)
                    ->whereIn('student_id', $menteeIds);
            });
        }

        return $query->whereRaw('0 = 1');
    }

    public function visibleToStudent(bool $enrolled): bool
    {
        return CourseVisibility::studentCanView($this, $enrolled);
    }

    public function coverUrl(): ?string
    {
        if (blank($this->cover_path)) {
            return null;
        }

        return Storage::disk(CourseCover::disk())->url($this->cover_path);
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Guru yang ditugaskan. Baris pivot dari bimbel lain tidak ikut terbaca.
     *
     * @return BelongsToMany<User, $this>
     */
    public function teachers(): BelongsToMany
    {
        $pivot = (new CourseTeacher)->getTable();
        $courses = $this->getTable();

        return $this->belongsToMany(User::class, $pivot)
            ->withPivot('tenant_id')
            ->withTimestamps()
            ->whereColumn($pivot.'.tenant_id', 'users.tenant_id')
            ->whereRaw(
                $pivot.'.tenant_id = (select '.$courses.'.tenant_id from '.$courses.' where '.$courses.'.id = '.$pivot.'.course_id)'
            );
    }

    /**
     * @return HasMany<CourseTeacher, $this>
     */
    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(CourseTeacher::class);
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class)->orderBy('enrolled_at')->orderBy('id');
    }

    /**
     * @return HasMany<Module, $this>
     */
    public function modules(): HasMany
    {
        return $this->hasMany(Module::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasManyThrough<Material, Module, $this>
     */
    public function materials(): HasManyThrough
    {
        return $this->hasManyThrough(Material::class, Module::class);
    }
}
