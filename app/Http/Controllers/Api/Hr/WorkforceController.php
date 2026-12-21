<?php

namespace App\Http\Controllers\Api\Hr;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use App\Services\Hr\Leave\LeaveWorkflowService;
use App\Services\Hr\Workforce\WorkforceWorkflowService;
use App\Services\StaffAccessService;
use App\Services\Hr\Ess\HrDomainRequestProjectionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WorkforceController extends Controller
{
    public function leaveTypeOptions(Request $r): JsonResponse
    {
        $d = $r->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'search' => ['nullable', 'string', 'max:120'],
            'selected_id' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $q = DB::table('hr_leave_types')
            ->when($d['status'] ?? null, fn($types, $status) => $types->where('status', $status));
        if (isset($d['selected_id']))
            $q->where('id', $d['selected_id']);
        elseif (!empty($d['search'])) {
            $term = '%' . strtolower(addcslashes(trim($d['search']), '%_\\')) . '%';
            $q->where(fn($types) => $types->whereRaw('LOWER(code) LIKE ?', [$term])->orWhereRaw('LOWER(name) LIKE ?', [$term]));
        }
        $q->select(['id', 'code', 'name', 'category', 'unit', 'paid', 'status'])->orderBy('name')->orderBy('code')->orderBy('id');
        $map = fn($type) => [
            'value' => (string) $type->id,
            'label' => $type->name . ' - ' . $type->code,
            'metadata' => ['category' => $type->category, 'unit' => $type->unit, 'paid' => (string) $type->paid],
            'status' => $type->status,
        ];
        if (isset($d['selected_id']))
            return response()->json(['status' => 'success', 'data' => $q->limit(1)->get()->map($map)->values()]);
        $rows = $q->paginate($d['per_page'] ?? 25);
        $rows->getCollection()->transform($map);
        return response()->json(['status' => 'success', 'data' => $rows]);
    }

    public function leavePolicyOptions(Request $r, StaffAccessService $access): JsonResponse
    {
        $d = $r->validate([
            'staff_id' => ['nullable', 'uuid'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:120'],
            'selected_id' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        if (empty($d['staff_id']) || empty($d['start_date']) || empty($d['end_date']) || $d['end_date'] < $d['start_date']) {
            return response()->json(['status' => 'success', 'data' => []]);
        }
        $staff = Staff::query()->whereKey($d['staff_id'])->whereNull('employment_ended_at')->firstOrFail();
        $access->authorize($r->user(), $staff, 'view');

        $q = DB::table('hr_leave_policies as policy')
            ->join('hr_leave_policy_assignments as assignment', function ($join) use ($d) {
                $join->on('assignment.policy_id', '=', 'policy.id')
                    ->where('assignment.staff_id', $d['staff_id'])
                    ->whereNotNull('assignment.approved_at')->whereDate('assignment.effective_from', '<=', $d['start_date'])
                    ->where(fn($dates) => $dates->whereNull('assignment.effective_until')->orWhereDate('assignment.effective_until', '>', $d['end_date']));
            })
            ->join('hr_leave_types as type', 'type.id', '=', 'policy.leave_type_id')
            ->where('policy.status', 'approved')
            ->whereDate('policy.effective_from', '<=', $d['start_date'])
            ->where(fn($dates) => $dates->whereNull('policy.effective_until')->orWhereDate('policy.effective_until', '>', $d['end_date']));
        if (isset($d['selected_id']))
            $q->where('policy.id', $d['selected_id']);
        elseif (!empty($d['search'])) {
            $term = '%' . mb_strtolower(trim($d['search'])) . '%';
            $q->where(fn($match) => $match->whereRaw('LOWER(policy.code) LIKE ?', [$term])
                ->orWhereRaw('LOWER(type.name) LIKE ?', [$term])->orWhereRaw('LOWER(type.code) LIKE ?', [$term]));
        }
        $q->select(['policy.id', 'policy.code', 'policy.version', 'type.code as type_code', 'type.name as type_name', 'type.unit'])
            ->distinct()->orderBy('type.name')->orderBy('policy.code')->orderByDesc('policy.version')->orderBy('policy.id');
        $map = fn($policy) => [
            'value' => (string) $policy->id,
            'label' => $policy->type_name . ' · ' . $policy->code . ' v' . $policy->version,
            'metadata' => ['leave_type_code' => $policy->type_code, 'unit' => $policy->unit],
            'status' => 'active',
        ];
        if (isset($d['selected_id']))
            return response()->json(['status' => 'success', 'data' => $q->limit(1)->get()->map($map)->values()]);
        $rows = $q->paginate($d['per_page'] ?? 25);
        $rows->getCollection()->transform($map);
        return response()->json(['status' => 'success', 'data' => $rows]);
    }

    public function leaveAssignmentPolicyOptions(Request $r): JsonResponse
    {
        $d = $r->validate([
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after:effective_from'],
            'search' => ['nullable', 'string', 'max:120'],
            'selected_id' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        if (empty($d['effective_from']))
            return response()->json(['status' => 'success', 'data' => []]);
        $q = DB::table('hr_leave_policies as policy')->join('hr_leave_types as type', 'type.id', '=', 'policy.leave_type_id')
            ->where('policy.status', 'approved')->whereDate('policy.effective_from', '<=', $d['effective_from'])
            ->when(
                isset($d['effective_until']),
                fn($policies) => $policies->where(fn($dates) => $dates->whereNull('policy.effective_until')->orWhereDate('policy.effective_until', '>=', $d['effective_until'])),
                fn($policies) => $policies->whereNull('policy.effective_until')
            );
        if (isset($d['selected_id']))
            $q->where('policy.id', $d['selected_id']);
        elseif (!empty($d['search'])) {
            $term = '%' . strtolower(addcslashes(trim($d['search']), '%_\\')) . '%';
            $q->where(fn($match) => $match->whereRaw('LOWER(policy.code) LIKE ?', [$term])->orWhereRaw('LOWER(type.name) LIKE ?', [$term])->orWhereRaw('LOWER(type.code) LIKE ?', [$term]));
        }
        $q->select(['policy.id', 'policy.code', 'policy.version', 'type.code as type_code', 'type.name as type_name'])
            ->orderBy('type.name')->orderBy('policy.code')->orderByDesc('policy.version')->orderBy('policy.id');
        $map = fn($policy) => ['value' => (string) $policy->id, 'label' => $policy->type_name . ' · ' . $policy->code . ' v' . $policy->version, 'metadata' => ['leave_type_code' => $policy->type_code], 'status' => 'approved'];
        if (isset($d['selected_id']))
            return response()->json(['status' => 'success', 'data' => $q->limit(1)->get()->map($map)->values()]);
        $rows = $q->paginate($d['per_page'] ?? 25);
        $rows->getCollection()->transform($map);
        return response()->json(['status' => 'success', 'data' => $rows]);
    }

    public function workRequestPolicyOptions(Request $r, StaffAccessService $access): JsonResponse
    {
        $d = $r->validate([
            'staff_id' => ['nullable', 'uuid'],
            'request_kind' => ['nullable', Rule::in(['overtime', 'field_duty', 'remote_work', 'travel', 'standby', 'callout', 'on_call'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:120'],
            'selected_id' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        if (empty($d['staff_id']) || empty($d['request_kind']) || empty($d['starts_at']) || empty($d['ends_at'])) {
            return response()->json(['status' => 'success', 'data' => []]);
        }
        $starts = CarbonImmutable::parse($d['starts_at']);
        $ends = CarbonImmutable::parse($d['ends_at']);
        if (!$ends->gt($starts))
            return response()->json(['status' => 'success', 'data' => []]);
        $staff = Staff::query()->whereKey($d['staff_id'])->whereNull('employment_ended_at')->firstOrFail();
        $access->authorize($r->user(), $staff, 'view');

        $start = $starts->toDateString();
        $end = $ends->toDateString();
        $q = DB::table('hr_work_request_policies')
            ->where('request_kind', $d['request_kind'])->where('status', 'approved')
            ->whereDate('effective_from', '<=', $start)
            ->where(fn($dates) => $dates->whereNull('effective_until')->orWhereDate('effective_until', '>', $end));
        if (isset($d['selected_id']))
            $q->where('id', $d['selected_id']);
        elseif (!empty($d['search']))
            $q->whereRaw('LOWER(code) LIKE ?', ['%' . strtolower(addcslashes(trim($d['search']), '%_\\')) . '%']);
        $q->select(['id', 'code', 'version', 'request_kind', 'effective_from', 'effective_until'])
            ->orderBy('code')->orderByDesc('version')->orderBy('id');
        $map = fn($policy) => [
            'value' => (string) $policy->id,
            'label' => $policy->code . ' v' . $policy->version . ' - ' . $policy->request_kind,
            'metadata' => ['request_kind' => $policy->request_kind, 'effective_from' => $policy->effective_from, 'effective_until' => $policy->effective_until],
            'status' => 'active',
        ];
        if (isset($d['selected_id']))
            return response()->json(['status' => 'success', 'data' => $q->limit(1)->get()->map($map)->values()]);
        $rows = $q->paginate($d['per_page'] ?? 25);
        $rows->getCollection()->transform($map);
        return response()->json(['status' => 'success', 'data' => $rows]);
    }

    public function staffOptions(Request $r, StaffAccessService $access): JsonResponse
    {
        $data = $r->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'selected_id' => ['nullable', 'uuid'],
            'include_former' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        abort_unless(empty($data['include_former']) || $r->user()->can('hr.payroll-inputs.view'), 403);
        $query = $access->scope(Staff::query()->with('user:id,first_name,last_name,email')
            ->when(empty($data['include_former']), fn($staff) => $staff->whereNull('employment_ended_at')), $r->user());
        if (!empty($data['selected_id'])) {
            $query->whereKey($data['selected_id']);
        } elseif (!empty($data['search'])) {
            $term = '%' . addcslashes($data['search'], '%_\\') . '%';
            $query->where(fn($staff) => $staff->whereLikeInsensitive('code', trim($d['search']))
                ->orWhereHas('user', fn($user) => $user->whereLikeInsensitive('first_name', trim($d['search']))
                    ->orWhereLikeInsensitive('last_name', trim($d['search']))->orWhereLikeInsensitive('email', trim($d['search']))));
        }
        $rows = $query->orderBy('code')->orderBy('id')->paginate($data['per_page'] ?? 25);
        $rows->getCollection()->transform(function (Staff $staff) {
            $name = trim(($staff->user?->first_name ?? '') . ' ' . ($staff->user?->last_name ?? ''));
            return [
                'value' => (string) $staff->id,
                'label' => ($name !== '' ? $name . ' · ' . $staff->code : $staff->code) . ($staff->employment_ended_at ? ' · Former' : ''),
                'metadata' => ['code' => $staff->code, 'email' => $staff->user?->email],
                'status' => $staff->employment_ended_at ? 'former' : 'active',
            ];
        });
        return response()->json(['status' => 'success', 'data' => $rows]);
    }

    public function leaveRequests(Request $r, StaffAccessService $access): JsonResponse
    {
        $data = $r->validate(['selected_id' => ['nullable', 'uuid']]);
        $staff = $access->scope(Staff::query(), $r->user())->select('id');
        $q = DB::table('hr_leave_requests as request')->join('hr_leave_types as type', 'type.id', '=', 'request.leave_type_id')
            ->whereIn('request.staff_id', $staff)
            ->whereExists(fn($policy) => $policy->selectRaw('1')->from('hr_leave_policies')
                ->whereColumn('hr_leave_policies.id', 'request.policy_id')
                ->whereColumn('hr_leave_policies.leave_type_id', 'request.leave_type_id'))
            ->when($data['selected_id'] ?? null, fn($query, $id) => $query->where('request.id', $id))
            ->select(['request.id', 'type.name as leave_type_name', 'request.start_date', 'request.end_date', 'request.requested_minutes', 'request.status', 'request.requested_by', 'request.actual_return_date', 'request.recalled_at'])
            ->when($r->status, fn($query, $status) => $query->where('request.status', $status))->latest('request.created_at');
        $rows = $q->paginate($this->paginationSize($r, 50));
        $rows->getCollection()->transform(fn($row) => [
            'id' => $row->id,
            'leave_type_name' => $row->leave_type_name,
            'start_date' => $row->start_date,
            'end_date' => $row->end_date,
            'requested_minutes' => $row->requested_minutes,
            'status' => $row->status,
            'is_mine' => $row->requested_by === $r->user()->id,
            'actual_return_date' => $row->actual_return_date,
            'recalled_at' => $row->recalled_at,
        ]);
        return response()->json(['status' => 'success', 'data' => $rows]);
    }
    public function leaveBalances(Request $r, StaffAccessService $access, LeaveWorkflowService $service): JsonResponse
    {
        $staff = $access->scope(Staff::query(), $r->user())->select('id');
        $asOf = $r->date('as_of')?->toDateString() ?? now()->toDateString();
        $rows = DB::table('hr_leave_balance_accounts as account')->join('hr_leave_types as type', 'type.id', '=', 'account.leave_type_id')
            ->whereIn('account.staff_id', $staff)
            ->select(['account.id', 'account.staff_id', 'type.code', 'type.name', 'account.unit'])->get()
            ->map(fn($row) => (array) $row + ['balance_minutes' => $service->balance($row->id, $asOf), 'as_of' => $asOf]);
        return response()->json(['status' => 'success', 'data' => $rows]);
    }
    public function teamCalendar(Request $r, StaffAccessService $access): JsonResponse
    {
        $d = $r->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
        $staff = $access->scope(Staff::query(), $r->user())->select('id');
        $rows = DB::table('hr_leave_requests as request')->join('hr_leave_types as type', 'type.id', '=', 'request.leave_type_id')
            ->whereIn('request.staff_id', $staff)->where('request.status', 'approved')
            ->whereExists(fn($policy) => $policy->selectRaw('1')->from('hr_leave_policies')
                ->whereColumn('hr_leave_policies.id', 'request.policy_id')
                ->whereColumn('hr_leave_policies.leave_type_id', 'request.leave_type_id'))
            ->whereDate('request.start_date', '<=', $d['to'])->whereDate('request.end_date', '>=', $d['from'])
            ->select(['request.id', 'request.staff_id', 'request.start_date', 'request.end_date', 'type.name as absence_type', 'type.medical_confidential'])
            ->get()->map(fn($row) => ['id' => $row->id, 'staff_id' => $row->staff_id, 'start_date' => $row->start_date, 'end_date' => $row->end_date, 'absence_type' => $row->medical_confidential ? 'Unavailable' : $row->absence_type]);
        return response()->json(['status' => 'success', 'data' => $rows]);
    }
    public function submitLeave(Request $r, LeaveWorkflowService $service, StaffAccessService $access, HrDomainRequestProjectionService $projection): JsonResponse
    {
        $d = $r->validate(['staff_id' => ['required', 'uuid'], 'policy_id' => ['required', 'uuid'], 'start_date' => ['required', 'date'], 'end_date' => ['required', 'date', 'after_or_equal:start_date'], 'unit' => ['required', Rule::in(['day', 'half_day', 'hour'])], 'requested_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'], 'is_special_request' => ['nullable', 'boolean'], 'reason' => ['required', 'string', 'max:2000'], 'coverage_snapshot' => ['nullable', 'array'], 'private_evidence' => ['nullable', 'array'], 'approver_staff_id' => ['nullable', 'uuid'], 'idempotency_key' => ['required', 'string', 'max:160']]);
        $staff = Staff::query()->findOrFail($d['staff_id']);
        $access->authorize($r->user(), $staff, 'view');
        abort_if($d['unit'] === 'hour' && !isset($d['requested_minutes']), 422, 'Hourly leave requires requested minutes.');
        $row = $service->submit($d, $r->user()->id);
        $projection->leave($row, $r->user()->id);
        return response()->json(['status' => 'success', 'data' => $row], 201);
    }
    public function decideLeave(Request $r, string $id, LeaveWorkflowService $service, StaffAccessService $access, HrDomainRequestProjectionService $projection): JsonResponse
    {
        $d = $r->validate(['action' => ['required', Rule::in(['approve', 'reject'])], 'reason' => ['required', 'string', 'max:2000']]);
        $actorStaff = $access->currentActorStaff($r->user());
        $row = $service->decide($id, $d['action'], $d['reason'], $r->user()->id, $actorStaff->id, $r->user()->can('hr.leave.approve.override'));
        $projection->leave($row, $r->user()->id);
        return response()->json(['status' => 'success', 'data' => $row]);
    }
    public function cancelLeave(Request $r, string $id, LeaveWorkflowService $service, StaffAccessService $access, HrDomainRequestProjectionService $projection): JsonResponse
    {
        $d = $r->validate(['reason' => ['required', 'string', 'max:2000']]);
        $row = $this->leaveRequestForStaff($r, $id, $access);
        $access->authorize($r->user(), Staff::query()->findOrFail($row->staff_id), 'view');
        abort_unless($row->requested_by === $r->user()->id || $r->user()->can('hr.leave.approve'), 403, 'Only the requester or an authorized leave approver may cancel this request.');
        $row = $service->cancel($id, $d['reason'], $r->user()->id);
        $projection->leave($row, $r->user()->id);
        return response()->json(['status' => 'success', 'data' => $row]);
    }
    public function confirmLeaveReturn(Request $r, string $id, LeaveWorkflowService $service, StaffAccessService $access, HrDomainRequestProjectionService $projection): JsonResponse
    {
        $d = $r->validate(['actual_return_date' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $row = $this->leaveRequestForStaff($r, $id, $access);
        $access->authorize($r->user(), Staff::query()->findOrFail($row->staff_id), 'view');
        abort_unless($row->requested_by === $r->user()->id || $r->user()->can('hr.leave.approve'), 403, 'Only the requester or an authorized leave approver may confirm a return to work.');
        $row = $service->confirmReturn($id, $d['actual_return_date'], $d['notes'] ?? null, $r->user()->id);
        $projection->leave($row, $r->user()->id);
        return response()->json(['status' => 'success', 'data' => $row]);
    }
    public function extendLeave(Request $r, string $id, LeaveWorkflowService $service, StaffAccessService $access, HrDomainRequestProjectionService $projection): JsonResponse
    {
        $d = $r->validate(['end_date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:2000']]);
        $row = $this->leaveRequestForStaff($r, $id, $access);
        $access->authorize($r->user(), Staff::query()->findOrFail($row->staff_id), 'view');
        abort_unless($row->requested_by === $r->user()->id || $r->user()->can('hr.leave.approve'), 403, 'Only the requester or an authorized leave approver may extend this request.');
        $row = $service->extend($id, $d['end_date'], $d['reason'], $r->user()->id);
        $projection->leave($row, $r->user()->id);
        return response()->json(['status' => 'success', 'data' => $row]);
    }
    public function recallLeave(Request $r, string $id, LeaveWorkflowService $service, StaffAccessService $access, HrDomainRequestProjectionService $projection): JsonResponse
    {
        $d = $r->validate(['recall_date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:2000']]);
        $row = $this->leaveRequestForStaff($r, $id, $access);
        $access->authorize($r->user(), Staff::query()->findOrFail($row->staff_id), 'view');
        $row = $service->recall($id, $d['recall_date'], $d['reason'], $r->user()->id);
        $projection->leave($row, $r->user()->id);
        return response()->json(['status' => 'success', 'data' => $row]);
    }
    public function postBalance(Request $r, string $accountId, LeaveWorkflowService $service): JsonResponse
    {
        $d = $r->validate(['entry_type' => ['required', Rule::in(['opening', 'accrual', 'adjustment', 'carry_forward', 'expiry', 'encashment'])], 'minutes' => ['required', 'integer', 'not_in:0'], 'effective_date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:2000'], 'idempotency_key' => ['required', 'string', 'max:160']]);
        $account = DB::table('hr_leave_balance_accounts')->find($accountId);
        abort_unless($account, 404);
        return response()->json(['status' => 'success', 'data' => $service->postBalance($accountId, $d['entry_type'], $d['minutes'], $d['effective_date'], $d['reason'], $r->user()->id, $d['idempotency_key'])], 201);
    }

    /**
     * §5.9 leave configuration: storeLeaveType/storeLeavePolicy/assignLeavePolicy and their
     * approve actions were POST-only with no route anywhere to list types, list policies
     * (so a pending policy could never be found to approve it), or list policy assignments —
     * the exact "create exists, no read-back" gap already closed for Attendance calendars/
     * shifts/policies/rosters. These three read endpoints close it for Leave configuration.
     */
    public function leaveTypes(Request $r): JsonResponse
    {
        $q = DB::table('hr_leave_types')->when($r->status, fn($b, $v) => $b->where('status', $v))->orderBy('name');
        return response()->json(['status' => 'success', 'data' => $q->paginate($this->paginationSize($r, 50))]);
    }
    public function leavePolicies(Request $r): JsonResponse
    {
        $q = DB::table('hr_leave_policies as policy')->join('hr_leave_types as type', 'type.id', '=', 'policy.leave_type_id')
            ->select(['policy.id', 'policy.leave_type_id', 'type.code as leave_type_code', 'type.name as leave_type_name', 'policy.code', 'policy.version', 'policy.rules', 'policy.status', 'policy.effective_from', 'policy.effective_until', 'policy.created_by', 'policy.approved_by', 'policy.approved_at'])
            ->when($r->status, fn($b, $v) => $b->where('policy.status', $v))->latest('policy.created_at');
        $rows = $q->paginate($this->paginationSize($r, 50));
        $rows->getCollection()->transform(fn($row) => (array) $row + ['rules' => json_decode($row->rules, true, 512, JSON_THROW_ON_ERROR)]);
        return response()->json(['status' => 'success', 'data' => $rows]);
    }
    public function leavePolicyAssignments(Request $r, StaffAccessService $access): JsonResponse
    {
        $staffIds = $access->scope(Staff::query(), $r->user())->select('id');
        $q = DB::table('hr_leave_policy_assignments as assignment')->join('hr_leave_policies as policy', 'policy.id', '=', 'assignment.policy_id')
            ->leftJoin('staff', 'staff.id', '=', 'assignment.staff_id')->leftJoin('users', 'users.id', '=', 'staff.user_id')
            ->whereIn('assignment.staff_id', $staffIds)
            ->select(['assignment.id', 'assignment.staff_id', 'assignment.policy_id', 'policy.code as policy_code', 'assignment.effective_from', 'assignment.effective_until', 'assignment.reason', 'assignment.created_by', 'assignment.approved_by', 'assignment.approved_at', 'staff.code as staff_code', 'users.first_name as staff_first_name', 'users.last_name as staff_last_name'])
            ->when($r->staff_id, fn($b, $v) => $b->where('assignment.staff_id', $v))->latest('assignment.created_at');
        return response()->json(['status' => 'success', 'data' => $q->paginate($this->paginationSize($r, 50))]);
    }

    public function storeLeaveType(Request $r): JsonResponse
    {

        $d = $r->validate(['code' => ['required', 'string', 'max:80'], 'name' => ['required', 'string', 'max:255'], 'category' => ['required', Rule::in(['annual', 'sick', 'maternity', 'paternity', 'parental', 'no_pay', 'compassionate', 'study', 'lieu', 'duty', 'custom'])], 'unit' => ['required', Rule::in(['day', 'half_day', 'hour'])], 'paid' => ['required', 'boolean'], 'deduct_from_balance' => ['nullable', 'boolean'], 'requires_director_approval' => ['nullable', 'boolean'], 'medical_confidential' => ['required', 'boolean'], 'effective_from' => ['required', 'date'], 'effective_until' => ['nullable', 'date', 'after:effective_from']]);
        return DB::transaction(function () use ($r, $d) {
            abort_if(DB::table('hr_leave_types')->where('code', $d['code'])->whereDate('effective_from', $d['effective_from'])->exists(), 409, 'A leave type with this code and effective date already exists.');
            $id = (string) Str::uuid();
            DB::table('hr_leave_types')->insert($d + ['id' => $id, 'status' => 'active', 'created_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            return response()->json(['status' => 'success', 'data' => DB::table('hr_leave_types')->find($id)], 201);
        });
    }
    public function storeLeavePolicy(Request $r): JsonResponse
    {

        $d = $r->validate(['leave_type_id' => ['required', 'uuid'], 'code' => ['required', 'string', 'max:80'], 'version' => ['required', 'integer', 'min:1'], 'rules' => ['required', 'array'], 'rules.minutes_per_day' => ['required', 'integer', 'min:1', 'max:1440'], 'rules.minimum_notice_days' => ['nullable', 'integer', 'min:0', 'max:365'], 'rules.negative_balance_limit_minutes' => ['nullable', 'integer', 'min:0'], 'rules.weekend_days' => ['nullable', 'array'], 'rules.sandwich_rule_enabled' => ['nullable', 'boolean'], 'effective_from' => ['required', 'date'], 'effective_until' => ['nullable', 'date', 'after:effective_from']]);
        $d['rules'] = json_encode($d['rules'], JSON_THROW_ON_ERROR);
        return DB::transaction(function () use ($r, $d) {
            abort_if(DB::table('hr_leave_policies')->where('code', $d['code'])->where('version', $d['version'])->exists(), 409, 'A leave policy with this code and version already exists.');
            abort_unless(DB::table('hr_leave_types')->where('id', $d['leave_type_id'])->exists(), 422, 'Select an existing leave type.');
            $id = (string) Str::uuid();
            DB::table('hr_leave_policies')->insert($d + ['id' => $id, 'status' => 'pending_approval', 'created_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            return response()->json(['status' => 'success', 'data' => DB::table('hr_leave_policies')->find($id)], 201);
        });
    }
    public function approveLeavePolicy(Request $r, string $id): JsonResponse
    {
        return $this->approveConfig($r, 'hr_leave_policies', $id);
    }
    public function assignLeavePolicy(Request $r): JsonResponse
    {

        $d = $r->validate(['staff_id' => ['required', 'uuid'], 'policy_id' => ['required', 'uuid'], 'effective_from' => ['required', 'date'], 'effective_until' => ['nullable', 'date', 'after:effective_from'], 'reason' => ['required', 'string', 'max:500']]);
        return DB::transaction(function () use ($r, $d) {
            abort_unless(DB::table('staff')->where('id', $d['staff_id'])->whereNull('employment_ended_at')->exists(), 422, 'Staff must be active.');
            $policy = DB::table('hr_leave_policies')->where('id', $d['policy_id'])->where('status', 'approved')
                ->whereDate('effective_from', '<=', $d['effective_from'])
                ->where(fn($dates) => isset($d['effective_until']) ? $dates->whereNull('effective_until')->orWhereDate('effective_until', '>=', $d['effective_until']) : $dates->whereNull('effective_until'))->first();
            abort_unless($policy, 422, 'An approved policy must cover the full assignment period.');
            $leaveType = $policy->leave_type_id;
            $sameTypePolicies = DB::table('hr_leave_policies')->where('leave_type_id', $leaveType)->select('id');
            $overlap = DB::table('hr_leave_policy_assignments')->where('staff_id', $d['staff_id'])->whereIn('policy_id', $sameTypePolicies)->whereDate('effective_from', '<', $d['effective_until'] ?? '9999-12-31')->where(fn($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>', $d['effective_from']))->exists();
            abort_if($overlap, 409, 'An overlapping policy assignment exists for this leave type.');
            $id = (string) Str::uuid();
            DB::table('hr_leave_policy_assignments')->insert($d + ['id' => $id, 'created_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            return response()->json(['status' => 'success', 'data' => DB::table('hr_leave_policy_assignments')->find($id)], 201);
        });
    }
    public function approveLeaveAssignment(Request $r, string $id): JsonResponse
    {
        return $this->approveConfig($r, 'hr_leave_policy_assignments', $id, function ($row) {
            $covered = DB::table('hr_leave_policies')->where('id', $row->policy_id)->where('status', 'approved')
                ->whereDate('effective_from', '<=', $row->effective_from)
                ->where(fn($dates) => $row->effective_until ? $dates->whereNull('effective_until')->orWhereDate('effective_until', '>=', $row->effective_until) : $dates->whereNull('effective_until'))->exists();
            abort_unless($covered, 409, 'The approved policy must cover the full assignment period.');
        });
    }

    public function workRequests(Request $r, StaffAccessService $access): JsonResponse
    {
        $data = $r->validate(['selected_id' => ['nullable', 'uuid']]);
        $staff = $access->scope(Staff::query(), $r->user())->select('id');
        $q = DB::table('hr_work_requests')->whereIn('staff_id', $staff)
            ->when($data['selected_id'] ?? null, fn($query, $id) => $query->where('id', $id))
            ->whereExists(fn($policy) => $policy->selectRaw('1')->from('hr_work_request_policies')
                ->whereColumn('hr_work_request_policies.id', 'hr_work_requests.policy_id')
                ->whereColumn('hr_work_request_policies.request_kind', 'hr_work_requests.request_kind'))
            ->select(['id', 'request_kind', 'starts_at', 'ends_at', 'requested_minutes', 'settlement_kind', 'status', 'requested_by'])
            ->when($r->request_kind, fn($query, $kind) => $query->where('request_kind', $kind))
            ->when($r->status, fn($query, $status) => $query->where('status', $status))->latest('starts_at');
        $rows = $q->paginate($this->paginationSize($r, 50));
        $rows->getCollection()->transform(fn($row) => [
            'id' => $row->id,
            'request_kind' => $row->request_kind,
            'starts_at' => $row->starts_at,
            'ends_at' => $row->ends_at,
            'requested_minutes' => $row->requested_minutes,
            'settlement_kind' => $row->settlement_kind,
            'status' => $row->status,
            'is_mine' => $row->requested_by === $r->user()->id,
        ]);
        return response()->json(['status' => 'success', 'data' => $rows]);
    }
    public function submitWork(Request $r, WorkforceWorkflowService $service, StaffAccessService $access, HrDomainRequestProjectionService $projection): JsonResponse
    {
        $d = $r->validate(['staff_id' => ['required', 'uuid'], 'policy_id' => ['required', 'uuid'], 'request_kind' => ['required', Rule::in(['overtime', 'field_duty', 'remote_work', 'travel', 'standby', 'callout', 'on_call'])], 'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'], 'rate_category' => ['nullable', 'string', 'max:60'], 'settlement_kind' => ['nullable', Rule::in(['pay', 'time_off', 'informational'])], 'reason' => ['required', 'string', 'max:2000'], 'idempotency_key' => ['required', 'string', 'max:160']]);
        $staff = Staff::query()->findOrFail($d['staff_id']);
        $access->authorize($r->user(), $staff, 'view');
        $row = $service->submitWorkRequest($d, $r->user()->id);
        $projection->work($row, $r->user()->id);
        return response()->json(['status' => 'success', 'data' => $row], 201);
    }
    public function decideWork(Request $r, string $id, WorkforceWorkflowService $service, StaffAccessService $access, HrDomainRequestProjectionService $projection): JsonResponse
    {
        $d = $r->validate(['action' => ['required', Rule::in(['approve', 'reject'])], 'decision_note' => ['required', 'string', 'max:2000']]);
        $request = DB::table('hr_work_requests')->find($id);
        abort_unless($request, 404);
        $staff = Staff::query()->findOrFail($request->staff_id);
        $access->authorize($r->user(), $staff, 'view');
        $row = $service->decideWorkRequest($id, $d['action'], $d['decision_note'], $r->user()->id);
        $projection->work($row, $r->user()->id);
        return response()->json(['status' => 'success', 'data' => $row]);
    }
    /**
     * §5.8/§5.9-adjacent "other domains" administration gap named in the
     * QH3-01 status: `storeWorkPolicy()`/`approveWorkPolicy()` existed with
     * no route to list a policy, so a pending policy could never be found to
     * approve and `submitWork()`'s required `policy_id` had no discovery
     * path — the same create-but-no-read shape already closed for leave
     * types/policies/assignments.
     */
    public function workRequestPolicies(Request $r): JsonResponse
    {
        $q = DB::table('hr_work_request_policies')
            ->select(['id', 'request_kind', 'code', 'version', 'rules', 'status', 'effective_from', 'effective_until', 'created_by', 'approved_by', 'approved_at'])
            ->when($r->request_kind, fn($b, $v) => $b->where('request_kind', $v))->when($r->status, fn($b, $v) => $b->where('status', $v))->latest('created_at');
        $rows = $q->paginate($this->paginationSize($r, 50));
        $rows->getCollection()->transform(fn($row) => (array) $row + ['rules' => json_decode($row->rules, true, 512, JSON_THROW_ON_ERROR)]);
        return response()->json(['status' => 'success', 'data' => $rows]);
    }
    public function storeWorkPolicy(Request $r): JsonResponse
    {

        $d = $r->validate(['request_kind' => ['required', Rule::in(['overtime', 'field_duty', 'remote_work', 'travel', 'standby', 'callout', 'on_call'])], 'code' => ['required', 'string', 'max:80'], 'version' => ['required', 'integer', 'min:1'], 'rules' => ['required', 'array'], 'rules.maximum_request_minutes' => ['nullable', 'integer', 'min:1'], 'rules.default_rate_category' => ['nullable', 'string', 'max:60'], 'rules.default_settlement_kind' => ['nullable', Rule::in(['pay', 'time_off', 'informational'])], 'rules.time_off_leave_type_id' => ['nullable', 'uuid'], 'effective_from' => ['required', 'date'], 'effective_until' => ['nullable', 'date', 'after:effective_from']]);
        if (!empty($d['rules']['time_off_leave_type_id']))
            abort_unless(DB::table('hr_leave_types')->where('id', $d['rules']['time_off_leave_type_id'])->exists(), 422, 'Select an existing time-off leave type.');
        $d['rules'] = json_encode($d['rules'], JSON_THROW_ON_ERROR);
        return DB::transaction(function () use ($r, $d) {
            abort_if(DB::table('hr_work_request_policies')->where('code', $d['code'])->where('version', $d['version'])->exists(), 409, 'A work-request policy with this code and version already exists.');
            $id = (string) Str::uuid();
            DB::table('hr_work_request_policies')->insert($d + ['id' => $id, 'status' => 'pending_approval', 'created_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            return response()->json(['status' => 'success', 'data' => DB::table('hr_work_request_policies')->find($id)], 201);
        });
    }
    public function approveWorkPolicy(Request $r, string $id): JsonResponse
    {
        return $this->approveConfig($r, 'hr_work_request_policies', $id);
    }

    public function timesheets(Request $r, StaffAccessService $access): JsonResponse
    {
        $data = $r->validate(['selected_id' => ['nullable', 'uuid'], 'staff_id' => ['nullable', 'uuid'], 'period_start' => ['nullable', 'date'], 'period_end' => ['nullable', 'date', 'after_or_equal:period_start']]);
        $staff = $access->scope(Staff::query(), $r->user())->select('id');
        $rows = DB::table('hr_timesheets as timesheet')->join('staff', 'staff.id', '=', 'timesheet.staff_id')
            ->leftJoin('users', 'users.id', '=', 'staff.user_id')->whereIn('timesheet.staff_id', $staff)
            ->when($data['selected_id'] ?? null, fn($query, $id) => $query->where('timesheet.id', $id))
            ->when($data['staff_id'] ?? null, fn($query, $id) => $query->where('timesheet.staff_id', $id))
            ->when($data['period_start'] ?? null, fn($query, $date) => $query->whereDate('timesheet.period_start', $date))
            ->when($data['period_end'] ?? null, fn($query, $date) => $query->whereDate('timesheet.period_end', $date))
            ->select(['timesheet.id', 'timesheet.staff_id', 'staff.code as staff_code', 'users.first_name as staff_first_name', 'users.last_name as staff_last_name', 'timesheet.submitted_by', 'timesheet.period_start', 'timesheet.period_end', 'timesheet.status', 'timesheet.version', 'timesheet.submitted_at'])
            ->latest('timesheet.period_start')->paginate($this->paginationSize($r, 50));
        $rows->getCollection()->transform(function ($row) use ($r) {
            $timesheet = [
                'id' => $row->id,
                'staff_id' => $row->staff_id,
                'staff_code' => $row->staff_code,
                'staff_first_name' => $row->staff_first_name,
                'staff_last_name' => $row->staff_last_name,
                'period_start' => $row->period_start,
                'period_end' => $row->period_end,
                'status' => $row->status,
                'version' => $row->version,
                'submitted_at' => $row->submitted_at,
                'can_decide' => $row->submitted_by !== $r->user()->id,
            ];
            if ($r->input('selected_id') === $row->id) {
                $timesheet['entries'] = DB::table('hr_timesheet_entries')->where('timesheet_id', $row->id)
                    ->orderBy('work_date')->orderBy('id')->get(['work_date', 'started_at', 'ended_at', 'minutes', 'entry_mode', 'cost_centre_code', 'project_code', 'booking_id', 'job_reference', 'activity_code', 'billable', 'notes'])
                    ->map(fn ($entry) => (array) $entry)->all();
            }
            return $timesheet;
        });

        return response()->json(['status' => 'success', 'data' => $rows]);
    }
    public function saveTimesheet(Request $r, WorkforceWorkflowService $service, StaffAccessService $access, HrDomainRequestProjectionService $projection): JsonResponse
    {
        $d = $r->validate(['staff_id' => ['required', 'uuid'], 'period_start' => ['required', 'date'], 'period_end' => ['required', 'date', 'after_or_equal:period_start'], 'create_only' => ['nullable', 'boolean'], 'update_id' => ['nullable', 'uuid'], 'expected_version' => ['required_with:update_id', 'integer', 'min:1'], 'entries' => ['required', 'array', 'min:1'], 'entries.*.work_date' => ['required', 'date'], 'entries.*.started_at' => ['nullable', 'date'], 'entries.*.ended_at' => ['nullable', 'date'], 'entries.*.minutes' => ['nullable', 'integer', 'min:1'], 'entries.*.entry_mode' => ['required', Rule::in(['manual', 'timer'])], 'entries.*.cost_centre_code' => ['nullable', 'string', 'max:80'], 'entries.*.project_code' => ['nullable', 'string', 'max:80'], 'entries.*.booking_id' => ['nullable', 'uuid', 'exists:bookings,id'], 'entries.*.job_reference' => ['nullable', 'string', 'max:120'], 'entries.*.activity_code' => ['required', 'string', 'max:80'], 'entries.*.billable' => ['required', 'boolean'], 'entries.*.notes' => ['nullable', 'string', 'max:2000']]);
        $staff = Staff::query()->findOrFail($d['staff_id']);
        $access->authorize($r->user(), $staff, 'view');
        $row = $service->saveTimesheet($d, $r->user()->id);
        $projection->timesheet($row, $r->user()->id);
        return response()->json(['status' => 'success', 'data' => ['id' => $row->id, 'status' => $row->status, 'version' => $row->version]], 201);
    }
    public function transitionTimesheet(Request $r, string $id, WorkforceWorkflowService $service, StaffAccessService $access, HrDomainRequestProjectionService $projection): JsonResponse
    {
        $d = $r->validate(['action' => ['required', Rule::in(['submit', 'approve', 'return', 'lock', 'reopen'])], 'reason' => ['required', 'string', 'max:2000']]);
        $row = DB::table('hr_timesheets')->find($id);
        abort_unless($row, 404);
        $staff = Staff::query()->findOrFail($row->staff_id);
        $access->authorize($r->user(), $staff, 'view');
        if ($d['action'] === 'submit') {
            abort_unless($r->user()->can('hr.timesheets.manage'), 403, 'Submitting timesheets requires manage authority.');
        } else {
            $permission = in_array($d['action'], ['approve', 'return'], true) ? 'hr.timesheets.approve' : 'hr.timesheets.lock';
            abort_unless($r->user()->can($permission), 403, 'This timesheet transition requires separate authority.');
        }
        $row = $service->transitionTimesheet($id, $d['action'], $d['reason'], $r->user()->id);
        $projection->timesheet($row, $r->user()->id);
        return response()->json(['status' => 'success', 'data' => ['id' => $row->id, 'status' => $row->status, 'version' => $row->version]]);
    }
    public function payrollInputs(Request $r, StaffAccessService $access): JsonResponse
    {
        $data = $r->validate(['staff_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(['staged', 'submitted', 'approved', 'rejected', 'late'])], 'date_from' => ['nullable', 'date'], 'date_to' => ['nullable', 'date', 'after_or_equal:date_from'], 'export' => ['nullable', 'boolean']]);
        $staff = $access->scope(Staff::query()->select('staff.id'), $r->user());
        $q = DB::table('hr_payroll_input_facts as fact')
            ->join('staff', 'staff.id', '=', 'fact.staff_id')
            ->leftJoin('users', 'users.id', '=', 'staff.user_id')
            ->whereIn('fact.staff_id', $staff)
            ->when($data['staff_id'] ?? null, fn($query, $staffId) => $query->where('fact.staff_id', $staffId))
            ->when($data['status'] ?? null, fn($query, $status) => $status === 'late' ? $query->where('fact.is_late', true) : $query->where('fact.status', $status))
            ->when($data['date_from'] ?? null, fn($query, $date) => $query->whereDate('fact.effective_date', '>=', $date))
            ->when($data['date_to'] ?? null, fn($query, $date) => $query->whereDate('fact.effective_date', '<=', $date))
            ->latest('fact.effective_date')->select([
                'fact.id', 'fact.staff_id', 'fact.source_type', 'fact.source_id', 'fact.fact_checksum',
                'staff.code as staff_code', 'users.first_name as staff_first_name',
                'users.last_name as staff_last_name', 'fact.fact_kind', 'fact.effective_date', 'fact.quantity_minutes',
                'fact.quantity_units', 'fact.rate_category', 'fact.status', 'fact.is_late', 'fact.outbox_id',
                'fact.submitted_at', 'fact.external_reference', 'fact.rejection_reason', 'fact.reconciled_at',
                'fact.created_at', 'fact.updated_at',
            ])->selectRaw("CASE WHEN fact.source_type = 'leave_extension' THEN (SELECT leave_request_id FROM hr_leave_request_events WHERE id = fact.source_id) ELSE fact.source_id END AS source_reference_id");
        if ($data['export'] ?? false) {
            abort_if((clone $q)->count() > 10000, 422, 'Narrow the export filters to 10,000 payroll inputs or fewer.');
            return response()->json(['status' => 'success', 'data' => $q->limit(10000)->get()]);
        }
        return response()->json(['status' => 'success', 'data' => $q->paginate($this->paginationSize($r, 50))]);
    }

    public function payrollInputReconciliation(Request $r, StaffAccessService $access): JsonResponse
    {
        $data = $r->validate(['staff_id' => ['nullable', 'uuid'], 'date_from' => ['nullable', 'date'], 'date_to' => ['nullable', 'date', 'after_or_equal:date_from']]);
        $staff = $access->scope(Staff::query()->select('staff.id'), $r->user());
        $base = DB::table('hr_payroll_input_facts as fact')
            ->whereIn('fact.staff_id', $staff)
            ->when($data['staff_id'] ?? null, fn($q, $staffId) => $q->where('fact.staff_id', $staffId))
            ->when($data['date_from'] ?? null, fn($q, $date) => $q->whereDate('fact.effective_date', '>=', $date))
            ->when($data['date_to'] ?? null, fn($q, $date) => $q->whereDate('fact.effective_date', '<=', $date));
        $rows = (clone $base)->select(['status', 'is_late', 'quantity_minutes'])->get();
        $summary = [
            'pending_count' => $rows->where('status', 'staged')->count(),
            'submitted_count' => $rows->where('status', 'submitted')->count(),
            'accepted_count' => $rows->where('status', 'approved')->count(),
            'rejected_count' => $rows->where('status', 'rejected')->count(),
            'late_count' => $rows->where('is_late', true)->count(),
            'total_count' => $rows->count(),
            'accepted_minutes' => (int) $rows->where('status', 'approved')->sum('quantity_minutes'),
            'pending_minutes' => (int) $rows->where('status', 'staged')->sum('quantity_minutes'),
            'rejected_minutes' => (int) $rows->where('status', 'rejected')->sum('quantity_minutes'),
        ];
        return response()->json(['status' => 'success', 'data' => $summary]);
    }

    public function submitPayrollInputs(Request $r, StaffAccessService $access): JsonResponse
    {
        $data = $r->validate([
            'fact_ids' => ['required', 'array', 'min:1', 'max:200'],
            'fact_ids.*' => ['required', 'uuid'],
            'idempotency_key' => ['required', 'string', 'max:160'],
        ]);
        $factIds = array_values(array_unique($data['fact_ids']));
        $staffIds = $access->scope(Staff::query()->select('staff.id'), $r->user())->pluck('id')->all();

        $submitted = DB::transaction(function () use ($r, $factIds, $staffIds, $data): array {
            $facts = DB::table('hr_payroll_input_facts')->whereIn('id', $factIds)->lockForUpdate()->get();
            abort_unless($facts->count() === count($factIds), 404, 'One or more payroll input facts were not found.');
            $results = [];
            foreach ($facts as $fact) {
                abort_unless(in_array($fact->staff_id, $staffIds, true), 403, 'Payroll input fact is outside your authorized Staff scope.');
                if ($fact->status === 'submitted' && $fact->outbox_id) {
                    $existingOutbox = DB::table('hr_accounting_outbox')->where('id', $fact->outbox_id)->first();
                    $existingPayload = $existingOutbox ? json_decode($existingOutbox->payload, true) : null;
                    if (($existingPayload['submission_key'] ?? null) === $data['idempotency_key']) {
                        $results[] = $fact->id;
                        continue;
                    }
                }
                abort_unless(in_array($fact->status, ['staged', 'rejected'], true), 409, 'Only staged or rejected payroll inputs can be submitted.');
                $existingOutboxRow = DB::table('hr_accounting_outbox')
                    ->where('event_type', 'payroll_input_fact_submitted')
                    ->where('aggregate_type', 'payroll_input_fact')
                    ->where('aggregate_id', $fact->id)
                    ->lockForUpdate()
                    ->first();
                $outboxId = $existingOutboxRow ? (string) $existingOutboxRow->id : (string) Str::uuid();
                $payload = [
                    'payroll_input_fact_id' => $fact->id,
                    'staff_id' => $fact->staff_id,
                    'fact_kind' => $fact->fact_kind,
                    'effective_date' => $fact->effective_date,
                    'quantity_minutes' => $fact->quantity_minutes,
                    'quantity_units' => $fact->quantity_units,
                    'rate_category' => $fact->rate_category,
                    'fact_checksum' => $fact->fact_checksum,
                    'is_late' => (bool) $fact->is_late,
                    'submission_key' => $data['idempotency_key'],
                ];
                $payloadJson = json_encode($payload, JSON_THROW_ON_ERROR);
                $payloadChecksum = hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                if ($existingOutboxRow) {
                    DB::table('hr_accounting_outbox')->where('id', $outboxId)->update([
                        'target_system' => 'payroll',
                        'payload' => $payloadJson,
                        'payload_checksum' => $payloadChecksum,
                        'status' => 'pending',
                        'available_at' => now(),
                        'last_error' => null,
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('hr_accounting_outbox')->insert([
                        'id' => $outboxId,
                        'event_type' => 'payroll_input_fact_submitted',
                        'aggregate_type' => 'payroll_input_fact',
                        'aggregate_id' => $fact->id,
                        'target_system' => 'payroll',
                        'payload' => $payloadJson,
                        'payload_checksum' => $payloadChecksum,
                        'status' => 'pending',
                        'available_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                DB::table('hr_payroll_input_facts')->where('id', $fact->id)->update([
                    'status' => 'submitted',
                    'outbox_id' => $outboxId,
                    'submitted_by' => $r->user()->id,
                    'submitted_at' => now(),
                    'rejection_reason' => null,
                    'updated_at' => now(),
                ]);
                $results[] = $fact->id;
            }
            return $results;
        });

        return response()->json(['status' => 'success', 'data' => ['submitted_ids' => $submitted, 'count' => count($submitted)]]);
    }

    private function approveConfig(Request $r, string $table, string $id, ?callable $validate = null): JsonResponse
    {
        return DB::transaction(function () use ($r, $table, $id, $validate) {
            $candidate = DB::table($table)->where('id', $id)->first();
            abort_unless($candidate, 404);
            $row = DB::table($table)->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            if ($row->approved_at) {
                abort_unless($row->approved_by === $r->user()->id, 409, 'This configuration was approved by another user.');
                return response()->json(['status' => 'success', 'data' => $row]);
            }
            abort_if($row->created_by === $r->user()->id, 409, 'The configuration creator cannot approve the same record.');
            if (property_exists($row, 'status'))
                abort_unless($row->status === 'pending_approval', 409, 'Only pending configuration may be approved.');
            if ($validate)
                $validate($row);
            $update = ['approved_by' => $r->user()->id, 'approved_at' => now(), 'updated_at' => now()];
            if (property_exists($row, 'status'))
                $update['status'] = 'approved';
            DB::table($table)->where('id', $id)->update($update);
            return response()->json(['status' => 'success', 'data' => DB::table($table)->find($id)]);
        });
    }
    private function leaveRequestForStaff(Request $r, string $id, StaffAccessService $access): object
    {
        $staffIds = $access->scope(Staff::query(), $r->user())->select('id');
        $row = DB::table('hr_leave_requests')->where('id', $id)->whereIn('staff_id', $staffIds)->first();
        abort_unless($row, 404);
        return $row;
    }


}
