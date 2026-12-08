<?php

namespace App\Services\Hr;

use Illuminate\Support\Facades\DB;

class HrDirectorResolver
{
    public static function resolve(?string $excludeStaffId = null): ?string
    {
        return DB::table('staff')
            ->join('users', 'users.id', '=', 'staff.user_id')
            ->leftJoin('model_has_roles', function ($join): void {
                $join->on('model_has_roles.model_id', '=', 'users.id')
                    ->where('model_has_roles.model_type', '=', \App\Models\User::class);
            })
            ->leftJoin('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereNull('staff.deleted_at')
            ->whereNull('staff.employment_ended_at')
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->when($excludeStaffId, fn ($q) => $q->where('staff.id', '!=', $excludeStaffId))
            ->where(function ($q): void {
                $q->whereRaw('LOWER(roles.name) LIKE ?', ['%director%'])
                    ->orWhereRaw('LOWER(COALESCE(staff.job_title, \'\')) LIKE ?', ['%director%']);
            })
            ->orderBy('staff.created_at')
            ->value('staff.id');
    }
}
