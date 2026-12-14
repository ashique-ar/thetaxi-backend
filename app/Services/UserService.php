<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserContext;
use App\Notifications\PasswordResetNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class UserService
{
    /**
     * Get all users with filters and pagination
     *
     * @param array $filters
     * @return LengthAwarePaginator
     */
    public function getAllUsers(array $filters = []): LengthAwarePaginator
    {
        $query = User::with([
            'role',
            'agent' => fn ($query) => $query->withInactive(),
            'permissions',
            'roles',
            'contexts' => fn ($query) => $query->withInactive()->with([
                'corporateEmployee' => fn ($employeeQuery) => $employeeQuery->withInactive()->with([
                    'corporate' => fn ($corporateQuery) => $corporateQuery->withInactive(),
                ]),
            ]),
            'corporateEmployees' => fn ($query) => $query->withInactive()->with([
                'corporate' => fn ($corporateQuery) => $corporateQuery->withInactive(),
            ]),
        ]);

        // Apply filters
        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $digits = preg_replace('/\D+/', '', $search);
                $q->whereLikeInsensitive('first_name', $search)
                  ->orWhereLikeInsensitive('last_name', $search)
                  ->orWhereLikeInsensitive('email', $search)
                  ->orWhereLikeInsensitive('phone', $search)
                  ->orWhereLikeInsensitive('timezone', $search)
                  ->orWhereLikeInsensitive('language', $search)
                  ->orWhereHas('roles', function ($roleQuery) use ($search) {
                      $roleQuery->where('guard_name', config('permissions.canonical_guard', 'api'))
                          ->whereLikeInsensitive('name', $search);
                  })
                  ->orWhereHas('contexts', function ($contextQuery) use ($search) {
                      $contextQuery->whereLikeInsensitive('context_type', $search);
                  });
                if (strlen($digits) >= 4) {
                    $phoneSearch = strlen($digits) >= 9 ? substr($digits, -9) : $digits;
                    $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, '+', ''), ' ', ''), '-', ''), '(', ''), ')', '') LIKE ?", ['%' . $phoneSearch . '%']);
                }
            });
        }

        if (!empty($filters['role'])) {
            $query->whereHas('roles', function ($q) use ($filters) {
                $q->where('name', $filters['role'])
                    ->where('guard_name', config('permissions.canonical_guard', 'api'));
            });
        }

        if (!empty($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'active');
        }

        if (!empty($filters['context'])) {
            $context = $filters['context'];

            if ($context === 'internal') {
                $this->applyInternalContextFilter($query);
            } else {
                $query->whereHas('contexts', function ($q) use ($context) {
                    $q->where('context_type', $context)
                        ->where('is_active', true);
                });
            }
        }

        if (!empty($filters['agent_id'])) {
            $query->where('agent_id', $filters['agent_id']);
        }

        if (!empty($filters['verified'])) {
            if ($filters['verified'] === 'email') {
                $query->whereNotNull('email_verified_at');
            } elseif ($filters['verified'] === 'phone') {
                $query->whereNotNull('phone_verified_at');
            } elseif ($filters['verified'] === 'email_unverified') {
                $query->whereNull('email_verified_at');
            } elseif ($filters['verified'] === 'phone_unverified') {
                $query->whereNull('phone_verified_at');
            }
        }

        if (!empty($filters['created_from'])) {
            $query->whereDate('created_at', '>=', $filters['created_from']);
        }
        if (!empty($filters['created_to'])) {
            $query->whereDate('created_at', '<=', $filters['created_to']);
        }

        // Apply sorting
        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortOrder = $filters['sort_order'] ?? 'desc';
        $query->orderBy($sortBy, $sortOrder);

        // Paginate results
        $perPage = $filters['per_page'] ?? 15;
        return $query->paginate($perPage);
    }

    /**
     * Get dynamic filter options for user management.
     */
    public function getFilterOptions(): array
    {
        $roles = Role::query()
            ->where('guard_name', config('permissions.canonical_guard', 'api'))
            ->whereRaw('LOWER(name) NOT LIKE ?', ['corporate%'])
            ->whereRaw('LOWER(name) NOT IN (?, ?)', ['transport_coordinator', 'approval_manager'])
            ->where(fn ($roles) => $roles->whereNull('context_types')
                ->orWhereJsonDoesntContain('context_types', 'corporate'))
            ->select('id', 'name', 'guard_name')
            ->orderBy('name')
            ->get()
            ->unique(fn ($role) => $role->name . '::' . $role->guard_name)
            ->values()
            ->map(function (Role $role) {
                return [
                    'id' => (string) $role->id,
                    'name' => $role->name,
                    'guard_name' => $role->guard_name,
                ];
            })
            ->all();

        $contextTypes = UserContext::query()
            ->where('is_active', true)
            ->distinct()
            ->orderBy('context_type')
            ->pluck('context_type')
            ->filter()
            ->values();

        if ($this->applyInternalContextFilter(User::query())->exists()) {
            $contextTypes->prepend('internal');
        }

        $contextLabels = [
            'internal' => 'Internal',
            'customer' => 'Customer',
            'driver' => 'Driver',
            'staff' => 'Staff',
            'agent' => 'Agent',
            'vehicle_owner' => 'Vehicle Owner',
            'corporate' => 'Corporate',
        ];

        $contexts = $contextTypes
            ->unique()
            ->values()
            ->map(function (string $contextType) use ($contextLabels) {
                return [
                    'value' => $contextType,
                    'label' => $contextLabels[$contextType] ?? ucfirst(str_replace('_', ' ', $contextType)),
                ];
            })
            ->all();

        return [
            'roles' => $roles,
            'contexts' => $contexts,
        ];
    }

    private function applyInternalContextFilter(Builder $query): Builder
    {
        $activeStaffContext = function (Builder $contexts): void {
            $contexts->where('context_type', 'staff')
                ->where('is_active', true)
                ->whereIn('context_id', function ($staff): void {
                    $staff->select('id')->from('staff')
                        ->whereNull('deleted_at')
                        ->where(fn ($employment) => $employment
                            ->whereNull('employment_ended_at')
                            ->orWhere('employment_ended_at', '>', now()));
                });
        };

        return $query->where(function (Builder $users) use ($activeStaffContext): void {
            $users->whereHas('roles', function (Builder $roles): void {
                $roles->whereIn('name', ['admin', 'super-admin'])
                    ->where('guard_name', config('permissions.canonical_guard', 'api'));
            })->orWhere(function (Builder $subAdmins) use ($activeStaffContext): void {
                $subAdmins->whereHas('roles', function (Builder $roles): void {
                    $roles->where('name', 'sub-admin')
                        ->where('guard_name', config('permissions.canonical_guard', 'api'));
                })->whereHas('contexts', $activeStaffContext);
            })->orWhereHas('contexts', function (Builder $contexts) use ($activeStaffContext): void {
                $activeStaffContext($contexts);
                $contexts
                    ->whereHas('roles', function (Builder $roles): void {
                        $roles->whereIn('name', ['admin', 'sub-admin', 'super-admin'])
                            ->where('guard_name', config('permissions.canonical_guard', 'api'));
                    });
            });
        });
    }

    /**
     * Create a new user
     *
     * @param array $userData
     * @return User
     * @throws \Exception
     */
    public function createUser(array $userData): User
    {
        DB::beginTransaction();
        try {
            // Hash password if provided
            if (isset($userData['password'])) {
                $userData['password'] = Hash::make($userData['password']);
            }

            // Set default values
            $userData['is_active'] = $userData['is_active'] ?? true;
            $userData['password_changed_at'] = now();

            $user = User::create($userData);

            // Assign default role if not provided
            if (!isset($userData['role_id']) && !isset($userData['roles'])) {
                $defaultRole = Role::with('permissions')->where('name', 'customer')
                    ->where('guard_name', config('permissions.canonical_guard', 'api'))->first();
                if ($defaultRole) {
                    $user->assignRole($defaultRole);
                    $this->grantDirectRoleGrants($user, collect([$defaultRole]));
                }
            }

            if (isset($userData['role_id'])) {
                $role = Role::with('permissions')->where('guard_name', config('permissions.canonical_guard', 'api'))
                    ->find($userData['role_id']);
                if ($role) {
                    if (CorporateRoleStarterService::isCorporateRoleName($role->name)) {
                        throw ValidationException::withMessages(['role_id' => 'Corporate roles must be assigned within the employee corporate context.']);
                    }
                    $user->assignRole($role);
                    $this->grantDirectRoleGrants($user, collect([$role]));
                }
            }

            // Assign roles if provided
            if (isset($userData['roles'])) {
                $roles = $this->rolesByNames($userData['roles']);

                $user->assignRole($roles);
                $this->grantDirectRoleGrants($user, $roles);
            }

            // Assign permissions if provided
            if (isset($userData['permissions'])) {
                app(PermissionAssignmentService::class)->grantDirectUserPermissions($user, $userData['permissions']);
            }

            DB::commit();
            return $user->load(['role', 'agent', 'permissions', 'roles']);
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Update user
     *
     * @param User $user
     * @param array $userData
     * @return User
     * @throws \Exception
     */
    public function updateUser(User $user, array $userData): User
    {
        DB::beginTransaction();
        try {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            // Hash password if provided
            if (isset($userData['password'])) {
                $userData['password'] = Hash::make($userData['password']);
                $userData['password_changed_at'] = now();
                $userData['login_attempts'] = 0;
                $userData['locked_until'] = null;
            }

            $user->update($userData);

            // Update roles if provided
            if (isset($userData['roles'])) {
                $roles = $this->rolesByNames($userData['roles']);

                $user->syncRoles($roles);
                $this->syncDirectRoleGrants($user, $roles);
            }

            if (isset($userData['role_id'])) {
                $role = Role::with('permissions')->where('guard_name', config('permissions.canonical_guard', 'api'))
                    ->find($userData['role_id']);
                if ($role) {
                    if (CorporateRoleStarterService::isCorporateRoleName($role->name)) {
                        throw ValidationException::withMessages(['role_id' => 'Corporate roles must be assigned within the employee corporate context.']);
                    }
                    $user->assignRole($role);
                    $this->grantDirectRoleGrants($user, collect([$role]));
                }
            }

            // Update permissions if provided
            if (isset($userData['permissions'])) {
                app(PermissionAssignmentService::class)->syncDirectUserPermissions($user, $userData['permissions']);
            }

            DB::commit();
            return $user->load(['role', 'agent', 'permissions', 'roles']);
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function grantDirectRoleGrants(User $user, \Illuminate\Support\Collection $roles): void
    {
        $ids = $roles->pluck('id')->all();
        $existing = DB::table('user_direct_role_grants')->where('user_id', $user->id)
            ->whereIn('role_id', $ids)->pluck('role_id')->all();
        $added = array_values(array_diff($ids, $existing));
        foreach ($roles->whereIn('id', $added) as $role) {
            DB::table('user_direct_role_grants')->updateOrInsert(
                ['user_id' => $user->id, 'role_id' => $role->id],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }
        $this->logDirectRoleGrantChange($user, $added, []);
    }

    private function rolesByNames(array $names): \Illuminate\Support\Collection
    {
        $names = collect($names)->map(fn ($name) => trim((string) $name))->filter()->unique()->values();
        $roles = Role::query()
            ->where('guard_name', config('permissions.canonical_guard', 'api'))
            ->whereIn('name', $names)
            ->with('permissions')
            ->get()
            ->reject(fn (Role $role) => CorporateRoleStarterService::isCorporateRoleName($role->name))
            ->values();
        $missing = $names->diff($roles->pluck('name'));

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'roles' => 'One or more selected API roles are invalid.',
            ]);
        }

        return $roles;
    }

    public function syncDirectRoleGrants(User $user, \Illuminate\Support\Collection $roles): void
    {
        $roleIds = $roles->pluck('id')->all();
        $removed = DB::table('user_direct_role_grants')->where('user_id', $user->id)
            ->when($roleIds, fn ($query) => $query->whereNotIn('role_id', $roleIds))
            ->pluck('role_id')->all();
        DB::table('user_direct_role_grants')->where('user_id', $user->id)
            ->when($roleIds, fn ($query) => $query->whereNotIn('role_id', $roleIds))->delete();
        $this->grantDirectRoleGrants($user, $roles);
        $this->logDirectRoleGrantChange($user, [], $removed);
    }

    public function revokeDirectRoleGrants(User $user, array $roleIds): void
    {
        $removed = DB::table('user_direct_role_grants')->where('user_id', $user->id)
            ->whereIn('role_id', $roleIds)->pluck('role_id')->all();
        DB::table('user_direct_role_grants')->where('user_id', $user->id)->whereIn('role_id', $roleIds)->delete();
        $this->logDirectRoleGrantChange($user, [], $removed);
    }

    private function logDirectRoleGrantChange(User $user, array $added, array $removed): void
    {
        if ($added || $removed) {
            activity('user-access')->causedBy(request()->user())->performedOn($user)
                ->withProperties(['added_role_ids' => $added, 'removed_role_ids' => $removed])
                ->log('direct_role_grants_changed');
        }
    }

    /**
     * Delete user
     *
     * @param User $user
     * @return bool
     * @throws \Exception
     */
    public function deleteUser(User $user): bool
    {
        DB::beginTransaction();
        try {
            // Revoke all tokens
            $user->revokeAllTokens();

            // Soft delete user
            $user->delete();

            DB::commit();
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Activate user
     *
     * @param User $user
     * @return User
     */
    public function activateUser(User $user): User
    {
        $user->update(['is_active' => true]);
        return $user;
    }

    /**
     * Deactivate user
     *
     * @param User $user
     * @return User
     */
    public function deactivateUser(User $user): User
    {
        // Revoke all tokens when deactivating
        $user->revokeAllTokens();
        $user->update(['is_active' => false]);
        return $user;
    }

    /**
     * Reset user password
     *
     * @param User $user
     * @param string $newPassword
     * @param bool $notifyUser
     * @return User
     */
    public function resetUserPassword(User $user, string $newPassword, bool $notifyUser = false): User
    {
        $user->update([
            'password' => Hash::make($newPassword),
            'password_changed_at' => now(),
            'remember_token' => Str::random(60),
            'login_attempts' => 0,
            'locked_until' => null,
        ]);

        // Revoke all tokens to force re-login
        $user->revokeAllTokens();

        // Notify user if requested
        if ($notifyUser) {
            $user->notify(new PasswordResetNotification($newPassword));
        }

        return $user;
    }

    /**
     * Get user statistics
     *
     * @param User $user
     * @return array
     */
    public function getUserStatistics(User $user): array
    {
        return [
            'total_bookings' => $user->bookings()->count(),
            'active_sessions' => $user->tokens()->where('revoked', false)->count(),
            'last_login' => $user->last_login_at,
            'account_created' => $user->created_at,
            'email_verified' => $user->hasVerifiedEmail(),
            'phone_verified' => $user->hasVerifiedPhone(),
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
        ];
    }

    /**
     * Bulk activate users
     *
     * @param array $userIds
     * @return int
     */
    public function bulkActivateUsers(array $userIds): int
    {
        return User::whereIn('id', $userIds)->update(['is_active' => true]);
    }

    /**
     * Bulk deactivate users
     *
     * @param array $userIds
     * @return int
     */
    public function bulkDeactivateUsers(array $userIds): int
    {
        // Revoke all tokens for deactivated users
        $users = User::whereIn('id', $userIds)->get();
        foreach ($users as $user) {
            $user->revokeAllTokens();
        }

        return User::whereIn('id', $userIds)->update(['is_active' => false]);
    }

    /**
     * Export users to CSV
     *
     * @param array $filters
     * @return string
     */
    public function exportUsers(array $filters = []): string
    {
        $users = $this->getAllUsers($filters);
        
        $csv = "ID,First Name,Last Name,Email,Phone,Role,Status,Created At\n";
        
        foreach ($users as $user) {
            $csv .= implode(',', [
                $user->id,
                $user->first_name,
                $user->last_name,
                $user->email,
                $user->phone,
                $user->role->name ?? '',
                $user->is_active ? 'Active' : 'Inactive',
                $user->created_at->format('Y-m-d H:i:s')
            ]) . "\n";
        }
        
        return $csv;
    }

    /**
     * Get user activity log
     *
     * @param User $user
     * @param int $limit
     * @return \Illuminate\Support\Collection
     */
    public function getUserActivityLog(User $user, int $limit = 50): \Illuminate\Support\Collection
    {
        return $user->activitiesAsSubject()
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * Check if user can be deleted
     *
     * @param User $user
     * @return bool
     */
    public function canDeleteUser(User $user): bool
    {
        // Check if user has any bookings
        return $user->bookings()->count() === 0;
    }

    /**
     * Get user dashboard data
     *
     * @param User $user
     * @return array
     */
    public function getUserDashboardData(User $user): array
    {
        return [
            'profile' => [
                'id' => $user->id,
                'name' => $user->full_name,
                'email' => $user->email,
                'avatar' => $user->avatar_url,
                'role' => $user->role->name ?? null,
            ],
            'statistics' => $this->getUserStatistics($user),
            'recent_activities' => $this->getUserActivityLog($user, 10),
            'permissions' => $user->getPermissionsArray(),
            'roles' => $user->getRolesArray(),
        ];
    }

}
