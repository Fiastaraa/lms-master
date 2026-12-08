<?php

namespace App\Models;

use App\Authorization\RoleName;
use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\CourseTeacherFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class CourseTeacher extends Model
{
    /** @use HasFactory<CourseTeacherFactory> */
    use BelongsToTenant, HasFactory;

    protected $table = 'course_teacher';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'course_id',
        'user_id',
    ];

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected static function booted(): void
    {
        static::saving(function (CourseTeacher $assignment): void {
            $tenantId = (int) $assignment->tenant_id;

            if ($assignment->tenant_id === null) {
                throw ValidationException::withMessages([
                    'tenant_id' => 'Penugasan guru harus milik satu bimbel.',
                ]);
            }

            $course = TenantQuery::findAny(Course::class, (int) $assignment->course_id);
            $teacher = TenantQuery::findAny(User::class, (int) $assignment->user_id);

            if (! $course instanceof Course || (int) $course->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'course_id' => 'Kursus harus milik bimbel yang sama.',
                ]);
            }

            if (! $teacher instanceof User || (int) $teacher->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'user_id' => 'Guru harus akun di bimbel yang sama.',
                ]);
            }

            if ($teacher->roleName() !== RoleName::Guru) {
                throw ValidationException::withMessages([
                    'user_id' => 'Hanya akun guru yang bisa ditugaskan ke kursus.',
                ]);
            }
        });
    }
}
