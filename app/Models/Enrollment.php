<?php

namespace App\Models;

use App\Authorization\RoleName;
use App\Enums\EnrollmentStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'course_id',
        'student_id',
        'enrolled_at',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enrolled_at' => 'datetime',
            'status' => EnrollmentStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Enrollment $enrollment): void {
            if ($enrollment->enrolled_at === null) {
                $enrollment->enrolled_at = now();
            }

            if ($enrollment->status === null) {
                $enrollment->status = EnrollmentStatus::Active;
            }

            $tenantId = (int) $enrollment->tenant_id;
            $course = TenantQuery::findAny(Course::class, (int) $enrollment->course_id);
            $student = TenantQuery::findAny(User::class, (int) $enrollment->student_id);

            if (! $course instanceof Course || (int) $course->tenant_id !== $tenantId) {
                throw ValidationException::withMessages([
                    'course_id' => 'Kursus harus milik bimbel yang sama.',
                ]);
            }

            if (! $student instanceof User || (int) $student->tenant_id !== $tenantId || $student->roleName() !== RoleName::Siswa) {
                throw ValidationException::withMessages([
                    'student_id' => 'Siswa harus akun siswa di bimbel yang sama.',
                ]);
            }

            $exists = TenantQuery::forTenant(self::class, $tenantId)
                ->where('course_id', $course->id)
                ->where('student_id', $student->id)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'student_id' => 'Siswa ini sudah terdaftar di kursus ini.',
                ]);
            }
        });
    }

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
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function isActive(): bool
    {
        return $this->status === EnrollmentStatus::Active;
    }
}
