<?php

namespace App\Http\Controllers\Api\Customer\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Corporate\CorporateEmployee;
use App\Services\UserContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(private readonly UserContextService $userContextService)
    {
    }

    /**
     * List personal customer profile and all active corporate/employee profiles for the authenticated mobile user.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('api') ?: $request->user();
        $summary = $this->userContextService->buildDatabaseContextSummary($user);

        $corporateProfiles = CorporateEmployee::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->with(['corporate', 'department', 'division'])
            ->get()
            ->map(fn (CorporateEmployee $emp) => [
                'profile_type' => 'corporate_employee',
                'corporate_employee_id' => $emp->id,
                'corporate_id' => $emp->corporate_id,
                'corporate_name' => $emp->corporate?->name,
                'employee_code' => $emp->employee_code,
                'job_title' => $emp->job_title,
                'department' => $emp->department ? [
                    'id' => $emp->department->id,
                    'name' => $emp->department->name,
                ] : null,
                'division' => $emp->division ? [
                    'id' => $emp->division->id,
                    'name' => $emp->division->name,
                ] : null,
                'role' => $emp->role,
                'can_book' => (bool) ($emp->can_book ?? true),
                'requires_approval' => (bool) ($emp->requires_approval ?? false),
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->full_name ?? trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')),
                    'email' => $user->email,
                    'phone' => $user->phone,
                ],
                'active_context' => $summary['active_context'] ?? null,
                'available_contexts' => $summary['available_contexts'] ?? [],
                'corporate_profiles' => $corporateProfiles,
            ],
        ]);
    }

    /**
     * Switch the authenticated mobile user's active profile (personal customer or corporate employee).
     */
    public function switchProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'context_type' => ['required', 'string', 'in:customer,corporate'],
            'context_id' => ['nullable', 'uuid'],
            'corporate_id' => ['nullable', 'uuid'],
        ]);

        $user = $request->user('api') ?: $request->user();
        $targetId = $validated['context_id'] ?? $validated['corporate_id'] ?? null;

        if ($validated['context_type'] === 'corporate') {
            $employee = CorporateEmployee::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->when($targetId, fn ($q) => $q->where(function ($inner) use ($targetId): void {
                    $inner->where('id', $targetId)->orWhere('corporate_id', $targetId);
                }))
                ->first();

            if (! $employee) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Active corporate employee profile not found for this user.',
                ], 404);
            }

            $context = $this->userContextService->switchContext($user, 'corporate', $employee->id);
        } else {
            $context = $user->switchToCustomerContext();
        }

        $summary = $this->userContextService->buildDatabaseContextSummary($user->fresh());

        return response()->json([
            'status' => 'success',
            'message' => 'Profile switched.',
            'data' => [
                'active_context' => $summary['active_context'] ?? $context,
                'available_contexts' => $summary['available_contexts'] ?? [],
            ],
        ]);
    }
}
