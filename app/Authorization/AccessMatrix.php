<?php

namespace App\Authorization;

/**
 * Izin mengikuti matriks PRD bagian 3.
 *
 * Sel C/R/U/D tanpa keterangan menjadi izin tingkat tenant.
 * Keterangan dalam kurung (own, kursus ditugaskan, binaan, published)
 * menjadi akhiran izin, supaya role tidak saling mewarisi scope.
 * Super admin tidak mendapat bypass Gate: privasi isi tenant tetap tertutup.
 * Pembatasan baris untuk sel "R" polos menyusul bersama policy resource.
 */
class AccessMatrix
{
    /**
     * @return array<string, list<string>>
     */
    public static function permissionsByRole(): array
    {
        return [
            RoleName::SuperAdmin->value => [
                'tenant.view', 'tenant.create', 'tenant.update', 'tenant.delete',
                'plan.view', 'plan.create', 'plan.update', 'plan.delete',
                'billing.view', 'billing.create', 'billing.update', 'billing.delete',
                'user.admin_tenant.view', 'user.admin_tenant.create', 'user.admin_tenant.update', 'user.admin_tenant.delete',
                'progress.view_aggregate',
                'dashboard.platform',
            ],
            RoleName::AdminTenant->value => [
                'tenant.view', 'tenant.branding.update',
                'plan.view',
                'billing.view', 'billing.pay',
                'user.admin_tenant.view',
                'user.staff.view', 'user.staff.create', 'user.staff.update', 'user.staff.delete',
                'user.student.view', 'user.student.create', 'user.student.update', 'user.student.delete',
                'course.view', 'course.create', 'course.update', 'course.delete',
                'module.view', 'module.create', 'module.update', 'module.delete',
                'material.view', 'material.create', 'material.update', 'material.delete',
                'quiz.view', 'quiz.create', 'quiz.update', 'quiz.delete',
                'enrollment.view', 'enrollment.create', 'enrollment.update', 'enrollment.delete',
                'mentor_assignment.view', 'mentor_assignment.create', 'mentor_assignment.update', 'mentor_assignment.delete',
                'progress.view_all',
                'quiz_attempt.view_all',
                'dashboard.tenant',
            ],
            RoleName::Kurikulum->value => [
                'user.staff.view',
                'user.student.view',
                'course.view', 'course.create', 'course.update', 'course.delete',
                'module.view', 'module.create', 'module.update', 'module.delete',
                'material.view',
                'quiz.view',
                'enrollment.view',
                'progress.view_all',
                'quiz_attempt.view_all',
                'dashboard.tenant',
            ],
            RoleName::Guru->value => [
                'user.staff.view',
                'user.student.view_course',
                'course.view_assigned',
                'module.view',
                'material.view_assigned', 'material.create_assigned', 'material.update_assigned', 'material.delete_assigned',
                'quiz.view_assigned', 'quiz.create_assigned', 'quiz.update_assigned', 'quiz.delete_assigned',
                'enrollment.view',
                'progress.view_course',
                'quiz_attempt.view_course',
                'dashboard.course',
            ],
            RoleName::Mentor->value => [
                'user.student.view_mentee',
                'course.view_mentee',
                'module.view',
                'material.view',
                'quiz.view',
                'enrollment.view_mentee',
                'mentor_assignment.view_own',
                'progress.view_mentee',
                'quiz_attempt.view_mentee',
                'dashboard.mentee',
            ],
            RoleName::Siswa->value => [
                'user.student.view_own', 'user.student.update_own',
                'course.view_enrolled',
                'module.view',
                'material.view_enrolled',
                'quiz.attempt_own',
                'enrollment.view_own',
                'progress.view_own',
                'quiz_attempt.view_own',
                'dashboard.own',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function for(RoleName $role): array
    {
        return self::permissionsByRole()[$role->value];
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        $names = [];

        foreach (self::permissionsByRole() as $permissions) {
            foreach ($permissions as $permission) {
                $names[$permission] = $permission;
            }
        }

        $names = array_values($names);
        sort($names);

        return $names;
    }
}
