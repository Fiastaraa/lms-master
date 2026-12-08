<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Tenancy\TenantQuery;
use Database\Factories\MentorAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class MentorAssignment extends Model
{
    /** @use HasFactory<MentorAssignmentFactory> */
    use BelongsToTenant, HasFactory;

    protected $table = 'mentor_student';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'mentor_id',
        'student_id',
    ];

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
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    protected static function booted(): void
    {
        static::saving(function (MentorAssignment $assignment): void {
            $tenantId = $assignment->tenant_id;

            if ($tenantId === null) {
                throw ValidationException::withMessages([
                    'tenant_id' => 'Penugasan mentor harus milik satu bimbel.',
                ]);
            }

            $mentor = TenantQuery::findAny(User::class, (int) $assignment->mentor_id);
            $student = TenantQuery::findAny(User::class, (int) $assignment->student_id);

            if (! $mentor instanceof User || (int) $mentor->tenant_id !== (int) $tenantId) {
                throw ValidationException::withMessages([
                    'mentor_id' => 'Mentor harus akun di bimbel yang sama.',
                ]);
            }

            if (! $student instanceof User || (int) $student->tenant_id !== (int) $tenantId) {
                throw ValidationException::withMessages([
                    'student_id' => 'Siswa harus akun di bimbel yang sama.',
                ]);
            }

            if ((int) $mentor->getKey() === (int) $student->getKey()) {
                throw ValidationException::withMessages([
                    'student_id' => 'Siswa tidak bisa menjadi mentor dirinya sendiri.',
                ]);
            }
        });
    }
}
