<?php

namespace App\Dashboards;

use App\Authorization\RoleName;
use App\Enums\CourseStatus;
use App\Enums\TenantStatus;
use App\Materials\StorageQuota;
use App\Models\Course;
use App\Models\MaterialCompletion;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Quota\StudentQuota;
use App\Tenancy\TenantQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Menyediakan metrik ringkasan dashboard Admin Tenant dan Super Admin dengan cache singkat.
 */
final class AdminMetrics
{
    public const CACHE_TTL_SECONDS = 60;

    /**
     * @return array{
     *     roles: array<string, int>,
     *     users_total: int,
     *     courses_total: int,
     *     courses_published: int,
     *     courses_draft: int,
     *     student_quota_used: int,
     *     student_quota_limit: int,
     *     storage_used_bytes: int,
     *     storage_limit_bytes: int,
     *     active_students_7d: int,
     * }
     */
    public function tenantSummary(Tenant $tenant): array
    {
        return Cache::remember(
            self::tenantCacheKey((int) $tenant->id),
            now()->addSeconds(self::CACHE_TTL_SECONDS),
            function () use ($tenant): array {
                $roleCounts = [
                    RoleName::Siswa->value => 0,
                    RoleName::Guru->value => 0,
                    RoleName::Mentor->value => 0,
                    RoleName::Kurikulum->value => 0,
                    RoleName::AdminTenant->value => 0,
                ];

                $rows = DB::table('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->join('users', 'users.id', '=', 'model_has_roles.model_id')
                    ->where('model_has_roles.tenant_id', $tenant->id)
                    ->where('model_has_roles.model_type', User::class)
                    ->where('users.tenant_id', $tenant->id)
                    ->where('users.is_active', true)
                    ->selectRaw('roles.name as role_name, COUNT(DISTINCT users.id) as total')
                    ->groupBy('roles.name')
                    ->get();

                foreach ($rows as $row) {
                    $name = (string) $row->role_name;
                    if (array_key_exists($name, $roleCounts)) {
                        $roleCounts[$name] = (int) $row->total;
                    }
                }

                $coursesTotal = TenantQuery::forTenant(Course::class, (int) $tenant->id)->count();
                $coursesPublished = TenantQuery::forTenant(Course::class, (int) $tenant->id)
                    ->where('status', CourseStatus::Published->value)
                    ->count();

                $since = now()->subDays(7);

                $completionStudents = TenantQuery::forTenant(MaterialCompletion::class, (int) $tenant->id)
                    ->where('completed_at', '>=', $since)
                    ->pluck('student_id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->all();

                $quizStudents = TenantQuery::forTenant(QuizAttempt::class, (int) $tenant->id)
                    ->where(function (Builder $query) use ($since): void {
                        $query->where('started_at', '>=', $since)
                            ->orWhere('submitted_at', '>=', $since);
                    })
                    ->pluck('student_id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->all();

                $activeCandidateIds = array_values(array_unique(array_merge($completionStudents, $quizStudents)));

                $activeStudents7d = $activeCandidateIds === []
                    ? 0
                    : TenantQuery::forTenant(User::class, (int) $tenant->id)
                        ->where('is_active', true)
                        ->whereIn('id', $activeCandidateIds)
                        ->count();

                $studentQuota = app(StudentQuota::class);
                $storageQuota = app(StorageQuota::class);

                return [
                    'roles' => $roleCounts,
                    'users_total' => array_sum($roleCounts),
                    'courses_total' => $coursesTotal,
                    'courses_published' => $coursesPublished,
                    'courses_draft' => max(0, $coursesTotal - $coursesPublished),
                    'student_quota_used' => $studentQuota->used($tenant),
                    'student_quota_limit' => $studentQuota->limit($tenant),
                    'storage_used_bytes' => $storageQuota->usedBytes($tenant),
                    'storage_limit_bytes' => $storageQuota->limitBytes($tenant),
                    'active_students_7d' => $activeStudents7d,
                ];
            }
        );
    }

    /**
     * @return array{
     *     active_tenants: int,
     *     total_tenants: int,
     *     total_students: int,
     *     attention_tenants_count: int,
     * }
     */
    public function platformSummary(): array
    {
        return Cache::remember(
            self::platformCacheKey(),
            now()->addSeconds(self::CACHE_TTL_SECONDS),
            function (): array {
                $totalTenants = Tenant::query()->count();
                $activeTenants = Tenant::query()
                    ->where('status', TenantStatus::Active->value)
                    ->count();

                $totalStudents = (int) DB::table('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->join('users', 'users.id', '=', 'model_has_roles.model_id')
                    ->where('model_has_roles.model_type', User::class)
                    ->where('roles.name', RoleName::Siswa->value)
                    ->where('users.is_active', true)
                    ->count(DB::raw('DISTINCT users.id'));

                return [
                    'active_tenants' => $activeTenants,
                    'total_tenants' => $totalTenants,
                    'total_students' => $totalStudents,
                    'attention_tenants_count' => $this->attentionTenantsQuery()->count(),
                ];
            }
        );
    }

    /**
     * Tenant non-freepass aktif yang mendekati atau melewati jatuh tempo maupun akhir masa tenggang (<= 7 hari).
     *
     * @return Builder<Tenant>
     */
    public function attentionTenantsQuery(): Builder
    {
        $cutoff = today()->addDays(7)->toDateString();

        return Tenant::query()
            ->where('status', TenantStatus::Active->value)
            ->where('is_freepass', false)
            ->where(function (Builder $query) use ($cutoff): void {
                $query->whereDate('grace_ends_at', '<=', $cutoff)
                    ->orWhereDate('subscription_ends_at', '<=', $cutoff);
            });
    }

    public static function formatStorageUsage(int $usedBytes, int $limitBytes): string
    {
        $usedMb = number_format($usedBytes / 1024 / 1024, 1);
        $limitMb = (int) round($limitBytes / 1024 / 1024);

        return "{$usedMb} / {$limitMb} MB";
    }

    public static function forgetTenantCache(int $tenantId): void
    {
        Cache::forget(self::tenantCacheKey($tenantId));
    }

    public static function forgetPlatformCache(): void
    {
        Cache::forget(self::platformCacheKey());
    }

    private static function tenantCacheKey(int $tenantId): string
    {
        return "dashboard:tenant:{$tenantId}";
    }

    private static function platformCacheKey(): string
    {
        return 'dashboard:platform';
    }
}
