<?php

namespace App\Users;

use App\Authorization\ActorPermission;
use App\Authorization\RoleName;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Daftar user yang boleh dilihat seorang aktor di tenant-nya.
 * Guru belum melihat siswa: relasi kursus belum ada, jadi
 * user.student.view_course tidak menambah baris.
 */
class UserDirectory
{
    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function constrain(Builder $query, User $actor): Builder
    {
        if ($actor->tenant_id === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where($query->qualifyColumn('tenant_id'), $actor->tenant_id);

        $query->where(function (Builder $inner) use ($actor): void {
            $matched = false;

            if (ActorPermission::check($actor, 'user.admin_tenant.view')) {
                $matched = true;
                $inner->orWhere(fn (Builder $roleQuery) => $roleQuery->role(RoleName::AdminTenant->value));
            }

            if (ActorPermission::check($actor, 'user.staff.view')) {
                $matched = true;
                $inner->orWhere(fn (Builder $roleQuery) => $roleQuery->role([
                    RoleName::Kurikulum->value,
                    RoleName::Guru->value,
                    RoleName::Mentor->value,
                ]));
            }

            if (ActorPermission::check($actor, 'user.student.view')) {
                $matched = true;
                $inner->orWhere(fn (Builder $roleQuery) => $roleQuery->role(RoleName::Siswa->value));
            } elseif (ActorPermission::check($actor, 'user.student.view_mentee')) {
                $matched = true;
                $inner->orWhere(function (Builder $roleQuery) use ($actor): void {
                    $roleQuery->role(RoleName::Siswa->value)
                        ->whereHas('mentors', fn (Builder $mentors) => $mentors->whereKey($actor->id));
                });
            } elseif (ActorPermission::check($actor, 'user.student.view_own')) {
                $matched = true;
                $inner->orWhere(fn (Builder $roleQuery) => $roleQuery->whereKey($actor->id));
            }

            if (! $matched) {
                $inner->whereRaw('1 = 0');
            }
        });

        return $query;
    }
}
