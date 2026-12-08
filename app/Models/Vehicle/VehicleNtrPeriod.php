<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class VehicleNtrPeriod extends BaseModel
{
    protected $table = 'vehicle_ntr_periods';

    protected $fillable = [
        'vehicle_id',
        'vehicle_owner_id',
        'started_at',
        'ended_at',
        'reason',
        'notes',
        'previous_availability_status',
        'started_by_user_id',
        'ended_by_user_id',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function vehicleOwner(): BelongsTo
    {
        return $this->belongsTo(VehicleOwner::class, 'vehicle_owner_id');
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_user_id');
    }

    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by_user_id');
    }

    /**
     * Compute daily-prorated owner commitment for a vehicle over [start, end],
     * deducting days covered by NTR periods.
     */
    public static function calculateProratedCommitment(
        Vehicle $vehicle,
        CarbonInterface $start,
        CarbonInterface $end,
        ?Collection $periods = null
    ): array {
        $usesOwnerFixed = in_array(
            $vehicle->payment_model,
            ['fixed_monthly', 'commission_plus_fixed'],
            true
        );
        $baseCommitment = $usesOwnerFixed
            ? round((float) ($vehicle->monthly_payment_commitment ?? 0), 2)
            : 0.0;

        $periodStart = $start->copy()->startOfDay();
        $periodEnd = $end->copy()->endOfDay();
        $totalDays = max(1, (int) $periodStart->diffInDays($periodEnd->copy()->startOfDay()) + 1);

        $ntrList = $periods ?? $vehicle->ntrPeriods()
            ->where('started_at', '<=', $periodEnd)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $periodStart))
            ->get();

        $ntrDayKeys = [];
        $now = now();
        $isNtrActive = false;

        foreach ($ntrList as $period) {
            if ($period->ended_at === null) {
                $isNtrActive = true;
            }
            $overlapStart = $period->started_at->copy()->max($periodStart)->startOfDay();
            $effectiveEnd = ($period->ended_at ?? $now)->copy()->min($periodEnd)->startOfDay();
            if ($effectiveEnd->lt($overlapStart)) {
                continue;
            }
            for ($cursor = $overlapStart->copy(); $cursor->lte($effectiveEnd); $cursor->addDay()) {
                $ntrDayKeys[$cursor->toDateString()] = true;
            }
        }

        $ntrDays = min($totalDays, count($ntrDayKeys));
        $payableDays = max(0, $totalDays - $ntrDays);
        $payableCommitment = $baseCommitment > 0
            ? round($baseCommitment * ($payableDays / $totalDays), 2)
            : 0.0;
        $ntrDeduction = round(max(0.0, $baseCommitment - $payableCommitment), 2);

        return [
            'base_commitment' => $baseCommitment,
            'payable_commitment' => $payableCommitment,
            'ntr_deduction' => $ntrDeduction,
            'total_days' => $totalDays,
            'ntr_days' => $ntrDays,
            'payable_days' => $payableDays,
            'is_ntr_active' => $isNtrActive,
        ];
    }
}
