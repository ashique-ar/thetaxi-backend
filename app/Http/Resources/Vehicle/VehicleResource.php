<?php
// app/Http/Resources/Vehicle/VehicleResource.php

namespace App\Http\Resources\Vehicle;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'is_active' => (bool) $this->is_active,
            'status' => $this->status,
            'availability_status' => $this->availability_status,
            'wialon_unit_id' => $this->wialon_unit_id,
            'wialon_mileage' => $this->wialon_mileage !== null ? (float) $this->wialon_mileage : null,
            'wialon_mileage_sync_pending' => (bool) $this->wialon_mileage_sync_pending,
            'wialon_last_message_at' => $this->wialon_last_message_at,
            'wialon_last_synced_at' => $this->wialon_last_synced_at,
            'title' => $this->title ?? null,
            'registration_no' => $this->registration_no ?? $this->license_plate ?? null,
            'chasis_no' => $this->chasis_no ?? null,
            'engine_no' => $this->engine_no ?? null,
            'license_plate' => $this->license_plate ?? $this->registration_no ?? null,
            'slug' => $this->slug ?? null,
            'model_year' => $this->model_year ?? null,
            'year' => $this->year ?? null,
            'color' => $this->color ?? null,
            'bags' => $this->bags ?? null,
            'seats' => $this->seats ?? null,
            'owner_id' => $this->owner_id ?? null,
            'ownership_type' => $this->ownership_type ?? 'company_owned',
            'usage_type' => $this->usage_type ?? 'standard_fleet',
            'payment_model' => $this->payment_model ?? 'none',
            'owner_payment_method_id' => $this->owner_payment_method_id,
            'selected_owner_payment_method' => $this->when(
                $request->user()?->can('payment-methods.view') === true,
                fn () => new \App\Http\Resources\PaymentMethodResource($this->whenLoaded('ownerPaymentMethod'))
            ),
            'assignment_policy' => $this->assignment_policy ?? 'any_driver',
            'agreement_start_date' => $this->agreement_start_date,
            'agreement_end_date' => $this->agreement_end_date,
            'agreement_status' => $this->agreement_status ?? 'pending',
            'acquisition_date' => $this->acquisition_date,
            'acquisition_cost' => $this->acquisition_cost !== null ? (float) $this->acquisition_cost : null,
            'acquisition_currency' => $this->acquisition_currency ?? 'LKR',
            'initial_mileage' => $this->initial_mileage,
            'current_mileage' => $this->current_mileage,
            'handover_mileage' => $this->handover_mileage,
            'handover_at' => $this->handover_at,
            'handover_location' => $this->handover_location,
            'handover_notes' => $this->handover_notes,
            'monthly_payment_commitment' => $this->monthly_payment_commitment !== null ? (float) $this->monthly_payment_commitment : null,
            'monthly_mileage_limit' => $this->monthly_mileage_limit !== null ? (float) $this->monthly_mileage_limit : null,
            'excess_mileage_rate' => $this->excess_mileage_rate !== null ? (float) $this->excess_mileage_rate : null,
            'ac'=> $this->ac ?? null,            
            'owner' => new VehicleOwnerResource($this->whenLoaded('owner')),
            'vehicle_group_id' => $this->vehicle_group_id ?? null,
            'default_driver_id' => $this->default_driver_id ?? null,
            'default_driver' => $this->whenLoaded('defaultDriver', function () {
                $driver = $this->defaultDriver;
                $name = $driver?->user ? trim($driver->user->first_name . ' ' . $driver->user->last_name) : null;

                return $driver ? ['name' => $name !== '' ? $name : null, 'code' => $driver->code] : null;
            }),
            'active_commission' => $this->whenLoaded('activeCommission'),
            'group' => new VehicleGroupResource($this->whenLoaded('group')),
            'contract_type' => new VehicleContractTypeResource($this->whenLoaded('contractType')),
            'thumbnail' => proxy_s3_urls($this->thumbnail ?? null),
            'actual_vehicle_images' => proxy_s3_urls($this->actual_vehicle_images ?? []),
            'insurances' => VehicleInsuranceResource::collection($this->whenLoaded('insurances')),
            'revenue_licenses' => VehicleRevenueLicenseResource::collection($this->whenLoaded('revenueLicenses')),
            'ownership_history' => $this->whenLoaded('ownershipHistory'),
            'current_lease' => $this->when(
                $request->user()?->can('vehicle-leases.view') === true,
                $this->whenLoaded('currentLease')
            ),
            'active_insurance' => new VehicleInsuranceResource($this->whenLoaded('activeInsurance')),
            'active_revenue_license' => new VehicleRevenueLicenseResource($this->whenLoaded('activeRevenueLicense')),
            'tagline' => $this->tagline ?? null,
            'is_self_driven_compatible' => $this->is_self_driven_compatible ?? null,
            'description' => $this->description ?? null,
        ];
    }
}
