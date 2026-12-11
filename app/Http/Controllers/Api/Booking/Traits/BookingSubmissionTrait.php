<?php

namespace App\Http\Controllers\Api\Booking\Traits;

use App\Enums\BookingLifecycleStatus;
use App\Http\Resources\Booking\BookingFlowResource;
use App\Mail\QuotationRequestMail;
use App\Models\Booking\Booking;
use App\Models\Booking\BookingActivity;
use App\Models\Customer;
use App\Models\User;
use App\Services\PendingPaymentManager;
use App\Services\Sms\SmsAutomationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait BookingSubmissionTrait
{
    public function submitBookingForApproval(Request $request): JsonResponse
    {
        $params = $this->bookingFlowService->normalizeDynamicCalculationParams($request->all());
        $params = $this->bookingFlowService->normalizeCorporateEmployeeReferences($params);
        $requirements = $this->bookingFlowService->getDynamicCalculationRequirements($params);
        $usesDropoffTime = (bool) ($requirements['uses_dropoff_time'] ?? true);
        $pickupRequired = (bool) ($requirements['pickup_location_required'] ?? true);
        $dropoffRequired = (bool) ($requirements['dropoff_location_required'] ?? true);

        $rules = [
            ...$this->bookingSavedStopReferenceRules(),
            'customer_id' => 'nullable|string',
            'is_corporate_booking' => 'sometimes|boolean',
            'corporate_account_id' => 'nullable|uuid|exists:corporates,id',
            'employee_id' => $this->bookingEmployeeIdRules(),
            'corporate_employee_id' => 'nullable|uuid',
            'corporate_department_id' => 'nullable|uuid|exists:corporate_departments,id',
            'corporate_division_id' => 'nullable|uuid|exists:corporate_divisions,id',
            'cost_center' => 'nullable|string|max:255',
            'project_code' => 'nullable|string|max:255',
            'corporate_contact' => 'nullable|array',
            'corporate_contact.name' => 'nullable|string|max:255',
            'corporate_contact.email' => 'nullable|email|max:255',
            'corporate_contact.phone' => 'nullable|string|max:50',
            'service_type' => 'required_without:booking_items|string',
            'vehicle_group_id' => 'sometimes|string',
            'vehicle_groups' => 'sometimes|array',
            'vehicle_groups.*.id' => 'required|string',
            'vehicle_groups.*.quantity' => 'required|integer|min:1',
            'vehicles' => 'sometimes|array',
            'vehicles.*.id' => 'required|string',
            'vehicles.*.group_id' => 'required|string',
            'drivers' => 'sometimes|array',
            'drivers.*.id' => 'required|string',
            'vehicle_driver_assignments' => 'sometimes|array',
            'vehicle_driver_assignments.*.vehicle_id' => 'required|string',
            'vehicle_driver_assignments.*.driver_id' => 'nullable|string',
            'from_date' => 'required_without:booking_items|date',
            'from_time' => 'required_without:booking_items|string',
            'pickup_location' => $pickupRequired ? 'required_without:booking_items|array' : 'nullable|array',
            'pickup_location.location_id' => 'nullable|uuid|exists:companies,id',
            'pickup_location.latitude' => $pickupRequired ? 'required_without:booking_items|numeric' : 'required_with:pickup_location|numeric',
            'pickup_location.longitude' => $pickupRequired ? 'required_without:booking_items|numeric' : 'required_with:pickup_location|numeric',
            'booking_items.*.pickup_location.location_id' => 'nullable|uuid|exists:companies,id',
            'booking_items.*.dropoff_location.location_id' => 'nullable|uuid|exists:companies,id',
            'dropoff_location' => $dropoffRequired ? 'required_without:booking_items|array' : 'nullable|array',
            'dropoff_location.location_id' => 'nullable|uuid|exists:companies,id',
            'dropoff_location.latitude' => $dropoffRequired ? 'required_without:booking_items|numeric' : 'required_with:dropoff_location|numeric',
            'dropoff_location.longitude' => $dropoffRequired ? 'required_without:booking_items|numeric' : 'required_with:dropoff_location|numeric',
            'selected_addons' => 'sometimes|array',
            'selected_addons.*.id' => 'required|string',
            'selected_addons.*.quantity' => 'sometimes|integer|min:1',
            'selected_addons.*.custom_price' => 'sometimes',
            'selected_addons.*.group_id' => 'sometimes|string',
            'variable_customizations' => 'sometimes|array',
            'variable_customizations.*.id' => 'sometimes|string',
            'variable_customizations.*.variable_name' => 'required|string',
            'variable_customizations.*.variable_type' => 'sometimes|string|in:slab_rate,common_rate,addon_rate,fixed_value',
            'variable_customizations.*.original_value' => 'sometimes|numeric',
            'variable_customizations.*.custom_value' => 'required|numeric',
            'variable_customizations.*.rate_type' => 'sometimes|string|in:per_day,per_hour,flat_rate,per_package',
            'variable_customizations.*.billing_type' => 'sometimes|string|in:per_day,per_hour,per_package',
            'variable_customizations.*.model_type' => 'sometimes|string',
            'variable_customizations.*.model_id' => 'sometimes|string',
            'variable_customizations.*.context' => 'sometimes|string|in:base_pricing,addon_pricing',
            'variable_customizations.*.reason' => 'sometimes|string',
            'variable_customizations.*.group_id' => 'sometimes|string',
            'has_variable_customizations' => 'sometimes|boolean',
            'session_id' => 'sometimes|string',
            'is_preview_calculation' => 'sometimes|boolean',
            'currency' => 'sometimes|string|size:3|exists:currencies,code',
            'base_currency' => 'sometimes|string|size:3|exists:currencies,code',
            'booking_id' => 'nullable|string',
            'preserve_custom_pricing' => 'sometimes|boolean',
            'preserve_custom_addon_prices' => 'sometimes|boolean',
            'force_recalculation' => 'sometimes|boolean',
            'applied_discounts' => 'sometimes|array',
            'payment_collection_method' => [
                'sometimes',
                'string',
                Rule::in(['cash_to_driver', 'online', 'monthly_invoice', 'bank_transfer', 'card', 'advance_then_balance', 'deposit_then_balance', 'pay_at_end', 'account_credit', 'complimentary', 'other']),
                function ($attribute, $value, $fail) use ($params) {
                    $isCorporate = filter_var($params['is_corporate_booking'] ?? false, FILTER_VALIDATE_BOOL);
                    $responsibility = $params['payment_responsibility'] ?? null;
                    if ($value === 'monthly_invoice' && !$isCorporate && $responsibility !== 'company') {
                        $fail('Monthly invoice payment is only available for corporate or company-billed bookings.');
                    }
                },
            ],
            'payment_responsibility' => ['sometimes', 'string', Rule::in(['customer', 'corporate', 'company'])],
            'send_confirmation_sms' => ['sometimes', 'boolean'],
        ];

        if ($usesDropoffTime) {
            $rules['to_date'] = 'required_without:booking_items|date|after_or_equal:from_date';
            $rules['to_time'] = 'required_without:booking_items|string';
        } else {
            $rules['to_date'] = 'nullable|date|after_or_equal:from_date';
            $rules['to_time'] = 'nullable|string';
            $params['to_date'] = $params['to_date'] ?? ($params['from_date'] ?? null);
            $params['to_time'] = $params['to_time'] ?? ($params['from_time'] ?? null);
        }

        $validator = Validator::make($params, $rules);
        $this->addBookingContactValidationErrors($validator, $params);
        $validator->validate();

        $booking = $this->bookingFlowService->submitBookingForApproval($params);

        return response()->json([
            'status' => 'success',
            'data' => new BookingFlowResource($booking),
            'requires_approval' => $booking->requires_approval,
            'message' => $booking->requires_approval
                ? 'Booking submitted for approval successfully'
                : 'Booking confirmed successfully'
        ], 201);
    }

    public function confirmBooking(Request $request): JsonResponse
    {
        $params = $this->bookingFlowService->normalizeDynamicCalculationParams($request->all());
        $params = $this->bookingFlowService->normalizeCorporateEmployeeReferences($params);
        $requirements = $this->bookingFlowService->getDynamicCalculationRequirements($params);
        $usesDropoffTime = (bool) ($requirements['uses_dropoff_time'] ?? true);
        $pickupRequired = (bool) ($requirements['pickup_location_required'] ?? true);
        $dropoffRequired = (bool) ($requirements['dropoff_location_required'] ?? true);

        $rules = [
            ...$this->bookingSavedStopReferenceRules(),
            'customer_id' => 'nullable|string',
            'is_corporate_booking' => 'sometimes|boolean',
            'corporate_account_id' => 'nullable|uuid|exists:corporates,id',
            'employee_id' => $this->bookingEmployeeIdRules(),
            'corporate_employee_id' => 'nullable|uuid',
            'corporate_department_id' => 'nullable|uuid|exists:corporate_departments,id',
            'corporate_division_id' => 'nullable|uuid|exists:corporate_divisions,id',
            'cost_center' => 'nullable|string|max:255',
            'project_code' => 'nullable|string|max:255',
            'corporate_contact' => 'nullable|array',
            'corporate_contact.name' => 'nullable|string|max:255',
            'corporate_contact.email' => 'nullable|email|max:255',
            'corporate_contact.phone' => 'nullable|string|max:50',
            'service_type' => 'required_without:booking_items|string',
            'vehicle_group_id' => 'sometimes|string',
            'vehicle_groups' => 'sometimes|array',
            'vehicle_groups.*.id' => 'required|string',
            'vehicle_groups.*.quantity' => 'required|integer|min:1',
            'vehicles' => 'sometimes|array',
            'vehicles.*.id' => 'required|string',
            'vehicles.*.group_id' => 'required|string',
            'drivers' => 'sometimes|array',
            'drivers.*.id' => 'required|string',
            'vehicle_driver_assignments' => 'sometimes|array',
            'vehicle_driver_assignments.*.vehicle_id' => 'required|string',
            'vehicle_driver_assignments.*.driver_id' => 'nullable|string',
            'from_date' => 'required_without:booking_items|date',
            'from_time' => 'required_without:booking_items|string',
            'pickup_location' => $pickupRequired ? 'required_without:booking_items|array' : 'nullable|array',
            'pickup_location.location_id' => 'nullable|uuid|exists:companies,id',
            'pickup_location.latitude' => $pickupRequired ? 'required_without:booking_items|numeric' : 'required_with:pickup_location|numeric',
            'pickup_location.longitude' => $pickupRequired ? 'required_without:booking_items|numeric' : 'required_with:pickup_location|numeric',
            'booking_items.*.pickup_location.location_id' => 'nullable|uuid|exists:companies,id',
            'booking_items.*.dropoff_location.location_id' => 'nullable|uuid|exists:companies,id',
            'dropoff_location' => $dropoffRequired ? 'required_without:booking_items|array' : 'nullable|array',
            'dropoff_location.location_id' => 'nullable|uuid|exists:companies,id',
            'dropoff_location.latitude' => $dropoffRequired ? 'required_without:booking_items|numeric' : 'required_with:dropoff_location|numeric',
            'dropoff_location.longitude' => $dropoffRequired ? 'required_without:booking_items|numeric' : 'required_with:dropoff_location|numeric',
            'selected_addons' => 'sometimes|array',
            'selected_addons.*.id' => 'required|string',
            'selected_addons.*.quantity' => 'sometimes|integer|min:1',
            'selected_addons.*.custom_price' => 'sometimes',
            'selected_addons.*.group_id' => 'sometimes|string',
            'variable_customizations' => 'sometimes|array',
            'variable_customizations.*.id' => 'sometimes|string',
            'variable_customizations.*.variable_name' => 'required|string',
            'variable_customizations.*.variable_type' => 'sometimes|string|in:slab_rate,common_rate,addon_rate,fixed_value',
            'variable_customizations.*.original_value' => 'sometimes|numeric',
            'variable_customizations.*.custom_value' => 'required|numeric',
            'variable_customizations.*.rate_type' => 'sometimes|string|in:per_day,per_hour,flat_rate,per_package',
            'variable_customizations.*.billing_type' => 'sometimes|string|in:per_day,per_hour,per_package',
            'variable_customizations.*.model_type' => 'sometimes|string',
            'variable_customizations.*.model_id' => 'sometimes|string',
            'variable_customizations.*.context' => 'sometimes|string|in:base_pricing,addon_pricing',
            'variable_customizations.*.reason' => 'sometimes|string',
            'variable_customizations.*.group_id' => 'sometimes|string',
            'has_variable_customizations' => 'sometimes|boolean',
            'session_id' => 'sometimes|string',
            'is_preview_calculation' => 'sometimes|boolean',
            'currency' => 'sometimes|string|size:3|exists:currencies,code',
            'base_currency' => 'sometimes|string|size:3|exists:currencies,code',
            'booking_id' => 'nullable|string',
            'preserve_custom_pricing' => 'sometimes|boolean',
            'preserve_custom_addon_prices' => 'sometimes|boolean',
            'force_recalculation' => 'sometimes|boolean',
            'applied_discounts' => 'sometimes|array',
            'payment_collection_method' => [
                'sometimes',
                'string',
                Rule::in(['cash_to_driver', 'online', 'monthly_invoice', 'bank_transfer', 'card', 'advance_then_balance', 'deposit_then_balance', 'pay_at_end', 'account_credit', 'complimentary', 'other']),
                function ($attribute, $value, $fail) use ($params) {
                    $isCorporate = filter_var($params['is_corporate_booking'] ?? false, FILTER_VALIDATE_BOOL);
                    $responsibility = $params['payment_responsibility'] ?? null;
                    if ($value === 'monthly_invoice' && !$isCorporate && $responsibility !== 'company') {
                        $fail('Monthly invoice payment is only available for corporate or company-billed bookings.');
                    }
                },
            ],
            'payment_responsibility' => ['sometimes', 'string', Rule::in(['customer', 'corporate', 'company'])],
            'send_confirmation_sms' => ['sometimes', 'boolean'],
            'send_confirmation_emails' => ['sometimes', 'boolean'],
        ];

        if ($usesDropoffTime) {
            $rules['to_date'] = 'required_without:booking_items|date|after_or_equal:from_date';
            $rules['to_time'] = 'required_without:booking_items|string';
        } else {
            $rules['to_date'] = 'nullable|date|after_or_equal:from_date';
            $rules['to_time'] = 'nullable|string';
            $params['to_date'] = $params['to_date'] ?? ($params['from_date'] ?? null);
            $params['to_time'] = $params['to_time'] ?? ($params['from_time'] ?? null);
        }

        $validator = Validator::make($params, $rules);
        $this->addBookingContactValidationErrors($validator, $params);
        $validator->validate();

        // This endpoint is only ever hit by staff confirming a booking directly in the
        // admin portal (the corporate self-service portal and the public website create
        // bookings through their own separate flows). The customer should still get their
        // confirmation email only when the operator explicitly opts in. Staff already know
        // they made the booking, so always skip the internal copy (info@ / mail.customer_cc /
        // mail.bcc_all) that normally rides along.
        $params['notify_internal_team'] = false;

        $booking = $this->bookingFlowService->confirmBooking($params);

        return response()->json([
            'status' => 'success',
            'data' => new BookingFlowResource($booking),
            'requires_approval' => (bool) $booking->requires_approval,
            'message' => $booking->requires_approval
                ? 'Booking submitted for approval successfully'
                : 'Booking confirmed successfully'
        ], 201);
    }

    public function updateBooking(Request $request, string $bookingId): JsonResponse
    {
        try {
            $params = $this->bookingFlowService->normalizeDynamicCalculationParams($request->all());
            $params = $this->bookingFlowService->normalizeCorporateEmployeeReferences($params);
            $bookingForEdit = Booking::findOrFail($bookingId);
            if (!Gate::allows('update', $bookingForEdit)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unauthorized to edit this booking',
                ], 403);
            }
            $structureEditable = in_array(
                (string) $bookingForEdit->status,
                ['draft', 'pending', 'pending_approval', 'approved', 'confirmed'],
                true
            );
            if (array_key_exists('booking_items', $params) && !$structureEditable) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Trip structure is locked after allocation. Use lifecycle actions for operational changes.',
                ], 409);
            }
            $requirements = $this->bookingFlowService->getDynamicCalculationRequirements($params);
            $usesDropoffTime = (bool) ($requirements['uses_dropoff_time'] ?? true);

            $rules = [
                'customer_id' => 'nullable|string',
                'change_reason' => 'nullable|string|max:1000',
                'is_corporate_booking' => 'sometimes|boolean',
                'corporate_account_id' => 'nullable|uuid|exists:corporates,id',
                'employee_id' => $this->bookingEmployeeIdRules(),
                'corporate_employee_id' => 'nullable|uuid',
                'corporate_department_id' => 'nullable|uuid|exists:corporate_departments,id',
                'corporate_division_id' => 'nullable|uuid|exists:corporate_divisions,id',
                'cost_center' => 'nullable|string|max:255',
                'project_code' => 'nullable|string|max:255',
                'corporate_contact' => 'nullable|array',
                'corporate_contact.name' => 'nullable|string|max:255',
                'corporate_contact.email' => 'nullable|email|max:255',
                'corporate_contact.phone' => 'nullable|string|max:50',
                'service_type' => 'sometimes|string',
                'service_type_id' => 'sometimes|string',
                'vehicle_group_id' => 'sometimes|string',
                'vehicle_groups' => 'sometimes|array',
                'vehicle_groups.*.id' => 'required|string',
                'vehicle_groups.*.quantity' => 'required|integer|min:1',
                'vehicles' => 'sometimes|array',
                'vehicles.*.id' => 'required|string',
                'vehicles.*.group_id' => 'required|string',
                'drivers' => 'sometimes|array',
                'drivers.*.id' => 'required|string',
                'vehicle_driver_assignments' => 'sometimes|array',
                'vehicle_driver_assignments.*.vehicle_id' => 'required|string',
                'vehicle_driver_assignments.*.driver_id' => 'nullable|string',
                'booking_items' => 'sometimes|array',
                'booking_items.*.pickup_location.location_id' => 'nullable|uuid|exists:companies,id',
                'booking_items.*.dropoff_location.location_id' => 'nullable|uuid|exists:companies,id',
                'from_date' => 'sometimes|nullable|date',
                'from_time' => 'sometimes|nullable|string',
                'to_date' => 'sometimes|nullable|date|after_or_equal:from_date',
                'to_time' => 'sometimes|nullable|string',
                'pickup_location' => 'sometimes|array',
                'pickup_location.location_id' => 'nullable|uuid|exists:companies,id',
                'pickup_location.latitude' => 'required_with:pickup_location|numeric',
                'pickup_location.longitude' => 'required_with:pickup_location|numeric',
                'dropoff_location' => 'sometimes|array',
                'dropoff_location.location_id' => 'nullable|uuid|exists:companies,id',
                'dropoff_location.latitude' => 'required_with:dropoff_location|numeric',
                'dropoff_location.longitude' => 'required_with:dropoff_location|numeric',
                'additional_pickup_locations' => 'sometimes|array',
                'additional_dropoff_locations' => 'sometimes|array',
                'ordered_additional_stops' => 'sometimes|array',
                ...$this->bookingSavedStopReferenceRules(),
                'selected_addons' => 'sometimes|array',
                'selected_addons.*.id' => 'required|string',
                'selected_addons.*.quantity' => 'sometimes|integer|min:1',
                'selected_addons.*.custom_price' => 'sometimes',
                'selected_addons.*.group_id' => 'sometimes|string',
                'variable_customizations' => 'sometimes|array',
                'variable_customizations.*.id' => 'sometimes|string',
                'variable_customizations.*.variable_name' => 'required|string',
                'variable_customizations.*.variable_type' => 'sometimes|string|in:slab_rate,common_rate,addon_rate,fixed_value',
                'variable_customizations.*.original_value' => 'sometimes|numeric',
                'variable_customizations.*.custom_value' => 'required|numeric',
                'variable_customizations.*.rate_type' => 'sometimes|string|in:per_day,per_hour,flat_rate,per_package',
                'variable_customizations.*.billing_type' => 'sometimes|string|in:per_day,per_hour,per_package',
                'variable_customizations.*.model_type' => 'sometimes|string',
                'variable_customizations.*.model_id' => 'sometimes|string',
                'variable_customizations.*.context' => 'sometimes|string|in:base_pricing,addon_pricing',
                'variable_customizations.*.reason' => 'sometimes|string',
                'variable_customizations.*.group_id' => 'sometimes|string',
                'has_variable_customizations' => 'sometimes|boolean',
                'session_id' => 'sometimes|string',
                'is_preview_calculation' => 'sometimes|boolean',
                'currency' => 'sometimes|string|size:3|exists:currencies,code',
                'base_currency' => 'sometimes|string|size:3|exists:currencies,code',
                'booking_id' => 'nullable|string',
                'preserve_custom_pricing' => 'sometimes|boolean',
                'preserve_custom_addon_prices' => 'sometimes|boolean',
                'force_recalculation' => 'sometimes|boolean',
                'applied_discounts' => 'sometimes|array',
                'payment_collection_method' => [
                    'sometimes',
                    'string',
                    Rule::in(['cash_to_driver', 'online', 'monthly_invoice', 'bank_transfer', 'card', 'advance_then_balance', 'deposit_then_balance', 'pay_at_end', 'account_credit', 'complimentary', 'other']),
                    function ($attribute, $value, $fail) use ($params) {
                        $isCorporate = filter_var($params['is_corporate_booking'] ?? false, FILTER_VALIDATE_BOOL);
                        $responsibility = $params['payment_responsibility'] ?? null;
                        if ($value === 'monthly_invoice' && !$isCorporate && $responsibility !== 'company') {
                            $fail('Monthly invoice payment is only available for corporate or company-billed bookings.');
                        }
                    },
                ],
                'payment_responsibility' => ['sometimes', 'string', Rule::in(['customer', 'corporate', 'company'])],
            ];

            if (!$usesDropoffTime) {
                if (array_key_exists('from_date', $params) && !empty($params['from_date'])) {
                    $params['to_date'] = $params['from_date'];
                } else {
                    unset($params['to_date']);
                }

                if (array_key_exists('from_time', $params) && !empty($params['from_time'])) {
                    $params['to_time'] = $params['from_time'];
                } else {
                    unset($params['to_time']);
                }
            }

            Validator::make($params, $rules)->validate();

            $booking = $this->bookingFlowService->updateBooking($bookingId, $params, []);

            return response()->json([
                'status' => 'success',
                'data' => new BookingFlowResource($booking->load([
                    'customer',
                    'vehicle',
                    'driver',
                    'serviceType',
                    'vehicleGroup'
                ])),
                'requires_re_approval' => $booking->status === 'pending_approval',
                'message' => $booking->status === 'pending_approval'
                    ? 'Booking updated and submitted for re-approval'
                    : 'Booking updated successfully',
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Booking not found',
            ], 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Error updating booking: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update booking',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Ensure every newly submitted booking has both customer contact methods. */
    private function addBookingContactValidationErrors($validator, array $params): void
    {
        $email = null;
        $phone = null;

        if (is_array($params['corporate_contact'] ?? null)) {
            $email = $params['corporate_contact']['email'] ?? null;
            $phone = $params['corporate_contact']['phone'] ?? null;
        }

        if ((! is_string($email) || trim($email) === '') && ! empty($params['customer_id'])) {
            $customer = Customer::query()->with('user')->find($params['customer_id']);
            $email = $customer?->user?->email;
            $phone = $phone ?: $customer?->user?->phone;
        }

        if ((! is_string($email) || trim($email) === '' || ! is_string($phone) || trim($phone) === '')
            && filter_var($params['is_corporate_booking'] ?? false, FILTER_VALIDATE_BOOL)
            && ! empty($params['employee_id'])) {
            $employee = User::query()->find($params['employee_id']);
            $email = $email ?: $employee?->email;
            $phone = $phone ?: $employee?->phone;
        }

        if (! is_string($email) || trim($email) === '') {
            $validator->errors()->add('customer_email', 'A customer email address is required before creating a booking.');
        }

        if (! is_string($phone) || trim($phone) === '') {
            $validator->errors()->add('customer_phone', 'A customer phone number is required before creating a booking.');
        }
    }

    public function getBookingForEdit(string $bookingId): JsonResponse
    {
        try {
            $booking = Booking::with([
                'customer',
                'vehicle',
                'driver',
                'serviceType',
                'vehicleGroup',
                'bookingAddons.addon',
                'approvals',
                'bookingItems',
            ])->findOrFail($bookingId);

            if (!Gate::allows('update', $booking)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unauthorized to edit this booking'
                ], 403);
            }

            $editData = $this->bookingFlowService->getComprehensiveBookingData($bookingId);
            $permissions = [
                'can_edit_basic' => Gate::allows('update', $booking),
                'can_edit_structure' => Gate::allows('update', $booking) && in_array(
                    (string) $booking->status,
                    ['draft', 'pending', 'pending_approval', 'approved', 'confirmed'],
                    true
                ),
                'can_edit_pricing' => Gate::allows('update', $booking),
                'can_edit_approval' => Gate::allows('update', $booking),
                'can_cancel' => Gate::allows('update', $booking) && $booking->canBeCancelled(),
                'cancellation_block_reason' => Gate::allows('update', $booking)
                    ? $booking->cancellationBlockReason()
                    : 'You do not have permission to cancel bookings.',
                'can_override' => Gate::allows('update', $booking),
            ];
            $editData['permissions'] = $permissions;

            return response()->json([
                'status' => 'success',
                'data' => $editData,
                // Retained at the top level for existing API consumers.
                'permissions' => $permissions,
                'message' => 'Booking data retrieved for editing'
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Booking not found'
            ], 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error getting booking for edit: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve booking for editing',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function generateBookingConfirmation(Request $request, string $bookingId): JsonResponse
    {
        $request->validate([
            'format' => 'required|in:pdf,email',
        ]);

        try {
            $confirmation = $this->bookingFlowService->generateBookingConfirmation(
                $bookingId,
                $request->input('format', 'pdf')
            );

            return response()->json([
                'status' => 'success',
                'data' => $confirmation,
                'message' => 'Booking confirmation generated successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating booking confirmation: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to generate booking confirmation',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function saveBookingDraft(Request $request): JsonResponse
    {
        try {
            $params = $this->bookingFlowService->normalizeCorporateEmployeeReferences($request->all());
            $draft = $this->bookingFlowService->saveBookingDraft($params);

            return response()->json([
                'status' => 'success',
                'data' => new BookingFlowResource($draft),
                'message' => 'Booking draft saved successfully'
            ]);
        } catch (\Exception $e) {
            $status = $e instanceof ValidationException
                ? 422
                : ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                    ? $e->getStatusCode()
                    : 500);

            if ($status >= 500) {
                Log::error('Draft saving failed: ' . $e->getMessage());
            } elseif ($status >= 400) {
                Log::notice('Draft save rejected', [
                    'status' => $status,
                    'booking_id' => $request->input('booking_id'),
                    'reason' => $e->getMessage(),
                ]);
            }

            return response()->json([
                'status' => 'error',
                'message' => $status === 422
                    ? collect($e->errors())->flatten()->first()
                    : ($status === 409
                    ? $e->getMessage()
                    : ($status >= 500 ? 'Failed to save booking draft' : $e->getMessage())),
                ...($e instanceof ValidationException
                    ? ['errors' => $e->errors()]
                    : ['error' => $e->getMessage()]),
            ], $status);
        }
    }

    public function createCallBookingInquiry(Request $request): JsonResponse
    {
        $request->validate([
            'source_phone_call_id' => ['required', 'uuid'],
            'customer_id' => ['required', 'uuid'],
            'booking_items' => ['required', 'array', 'min:1', 'max:10'],
            'booking_items.*.service_type_id' => ['required', 'uuid'],
            'booking_items.*.from_date' => ['required', 'date'],
            'booking_items.*.from_time' => ['required', 'date_format:H:i'],
            'booking_items.*.to_date' => ['nullable', 'date', 'after_or_equal:booking_items.*.from_date'],
            'booking_items.*.to_time' => ['nullable', 'date_format:H:i'],
            'booking_items.*.pickup_location' => ['nullable', 'array'],
            'booking_items.*.pickup_location.location_id' => ['nullable', 'uuid', 'exists:companies,id'],
            'booking_items.*.dropoff_location' => ['nullable', 'array'],
            'booking_items.*.dropoff_location.location_id' => ['nullable', 'uuid', 'exists:companies,id'],
            'passenger_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'luggage_count' => ['nullable', 'integer', 'min:0', 'max:100'],
            'special_requirements' => ['nullable', 'string', 'max:5000'],
        ]);

        $params = $this->bookingFlowService->normalizeDynamicCalculationParams($request->all());
        $params = $this->bookingFlowService->normalizeCorporateEmployeeReferences($params);
        $result = $this->bookingFlowService->createCallBookingInquiry(
            $params,
            (string) $params['source_phone_call_id'],
            (string) $request->user()->id,
        );

        return response()->json([
            'status' => 'success',
            'duplicate' => $result['duplicate'],
            'data' => new BookingFlowResource($result['booking']),
            'message' => $result['duplicate'] ? 'This call already has a booking request.' : 'Booking request created and linked to the call.',
        ], $result['duplicate'] ? 200 : 201);
    }

    public function createCustomerBookingInquiry(Request $request): JsonResponse
    {
        $request->validate([
            'customer_id' => ['required', 'uuid'],
            'booking_items' => ['required', 'array', 'min:1', 'max:10'],
            'booking_items.*.service_type_id' => ['required', 'uuid'],
            'booking_items.*.from_date' => ['required', 'date'],
            'booking_items.*.from_time' => ['required', 'date_format:H:i'],
            'booking_items.*.to_date' => ['nullable', 'date', 'after_or_equal:booking_items.*.from_date'],
            'booking_items.*.to_time' => ['nullable', 'date_format:H:i'],
            'booking_items.*.pickup_location' => ['nullable', 'array'],
            'booking_items.*.pickup_location.location_id' => ['nullable', 'uuid', 'exists:companies,id'],
            'booking_items.*.dropoff_location' => ['nullable', 'array'],
            'booking_items.*.dropoff_location.location_id' => ['nullable', 'uuid', 'exists:companies,id'],
            'passenger_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'luggage_count' => ['nullable', 'integer', 'min:0', 'max:100'],
            'special_requirements' => ['nullable', 'string', 'max:5000'],
        ]);

        $params = $this->bookingFlowService->normalizeDynamicCalculationParams($request->all());
        $params = $this->bookingFlowService->normalizeCorporateEmployeeReferences($params);
        $result = $this->bookingFlowService->createCustomerBookingInquiry($params, (string) $request->user()->id);

        return response()->json([
            'status' => 'success',
            'duplicate' => $result['duplicate'],
            'data' => new BookingFlowResource($result['booking']),
            'message' => 'Booking request created for the customer.',
        ], $result['duplicate'] ? 200 : 201);
    }

    public function requestBookingQuotation(Request $request): JsonResponse
    {
        $request->validate([
            'customer_id' => 'required|string|exists:customers,id',
            'booking_items' => 'required|array|min:1',
            'quotation_options' => 'sometimes|array|min:2|max:20',
            'quotation_options.*.id' => 'sometimes|string|max:64',
            'quotation_options.*.vehicle_group_ids' => 'required|array|min:1',
            'quotation_options.*.vehicle_group_ids.*' => 'required|string',
            'send_quotation_sms' => ['sometimes', 'boolean'],
            'send_quotation_email' => ['sometimes', 'boolean'],
        ]);

        try {
            $params = $this->bookingFlowService->normalizeCorporateEmployeeReferences($request->all());
            $booking = $this->bookingFlowService->requestBookingQuotation($params);

            $sendSms = filter_var($params['send_quotation_sms'] ?? false, FILTER_VALIDATE_BOOL);
            $sendEmail = filter_var($params['send_quotation_email'] ?? false, FILTER_VALIDATE_BOOL);
            $booking->notification_sms = $sendSms;
            $booking->save();
            $checkoutLink = null;
            try {
                if ((float) $booking->total_estimated <= 0) {
                    throw new \RuntimeException('The quotation has no valid saved total.');
                }
                $quote = PendingPaymentManager::createQuotationLink($booking);
                $checkoutLink = \App\Helpers\BookingLinkHelper::getQuotationCheckoutLink($quote);
            } catch (\Throwable $e) {
                Log::error('Staff quotation link creation failed', [
                    'booking_id' => $booking->id,
                    'error' => $e->getMessage(),
                ]);
            }
            if ($sendSms && $checkoutLink) {
                app(SmsAutomationService::class)->queueQuotationReady($booking, $checkoutLink);
            }

            $quotationEmailStatus = 'not_requested';
            if ($sendEmail) {
                $quotationEmailStatus = 'missing_email';
                try {
                    $booking->loadMissing('customer.user', 'bookingItems.vehicleGroup', 'bookingItems.serviceType');
                    $email = $booking->customer?->user?->email;
                    if ($email) {
                        if (!$checkoutLink) {
                            throw new \RuntimeException('The quotation acceptance link could not be created.');
                        }
                        app(\App\Services\MailDispatchService::class)->sendToCustomer(
                            $email,
                            new QuotationRequestMail(
                                $booking,
                                staffRequested: true,
                                checkoutLink: $checkoutLink,
                                terms: $quote->booking_context['quotation']['terms'],
                            ),
                            true,
                            filter_var(app(\App\Services\WebsiteSettingsService::class)->get('booking_confirmation_cc_creator', false), FILTER_VALIDATE_BOOL)
                                ? array_filter([\App\Models\User::query()
                                    ->whereKey($booking->created_user_id ?: $booking->created_by_user_id ?: $request->user()?->id)
                                    ->value('email')])
                                : []
                        );
                        $quotationEmailStatus = 'sent';
                        try {
                            BookingActivity::create([
                                    'booking_id' => $booking->id,
                                    'event_key' => 'quotation_email_sent',
                                    'channel' => 'email',
                                    'result_status' => 'sent',
                                    'source' => 'staff',
                                    'title' => 'Quotation email sent',
                                    'detail' => 'Email handed to the configured mail service.',
                                    'idempotency_key' => 'quotation-email-sent-'.\Illuminate\Support\Str::uuid(),
                                    'event_at' => now(),
                                ]);
                        } catch (\Throwable $e) {
                            Log::warning('Quotation email sent but customer activity could not be recorded', [
                                'booking_id' => $booking->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                } catch (\Throwable $e) {
                    $quotationEmailStatus = 'failed';
                    Log::error('Staff quotation email failed', [
                        'booking_id' => $booking->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return response()->json([
                'status' => 'success',
                'data' => new BookingFlowResource($booking),
                'quotation_email_status' => $quotationEmailStatus,
                'message' => match ($quotationEmailStatus) {
                    'failed' => 'The quotation was saved, but the email could not be sent. Please check the email settings and retry.',
                    'missing_email' => 'The quotation was saved, but this customer has no email address. Add one or share the quotation another way.',
                    'sent' => 'Quotation saved and email sent.',
                    default => 'Booking quotation requested successfully',
                },
            ]);
        } catch (\Exception $e) {
            Log::error('Booking quotation request failed: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to request booking quotation',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function loadBookingDraft(string $draftId): JsonResponse
    {
        try {
            $record = Booking::query()->where('status', 'draft')->findOrFail($draftId);
            $scopedAccess = app(\App\Services\BookingOwnership::class)->requiresScope(Auth::user());
            if ($scopedAccess && ! Gate::allows('update', $record)) {
                return response()->json(['success' => false, 'error' => 'Booking not found'], 404);
            }

            $draft = $this->bookingFlowService->loadBookingDraft($draftId);

            return response()->json([
                'success' => true,
                'data' => new BookingFlowResource($draft)
            ]);
        } catch (\Exception $e) {
            Log::error('Loading draft failed: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'error' => 'Failed to load booking draft',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    private function bookingSavedStopReferenceRules(): array
    {
        return [
            'additional_pickup_locations.*.location_id' => 'nullable|uuid|exists:companies,id',
            'additional_dropoff_locations.*.location_id' => 'nullable|uuid|exists:companies,id',
            'ordered_additional_stops.*.location_id' => 'nullable|uuid|exists:companies,id',
            'ordered_additional_stops.*.location.location_id' => 'nullable|uuid|exists:companies,id',
            'booking_items.*.additional_pickup_locations.*.location_id' => 'nullable|uuid|exists:companies,id',
            'booking_items.*.additional_dropoff_locations.*.location_id' => 'nullable|uuid|exists:companies,id',
            'booking_items.*.ordered_additional_stops.*.location_id' => 'nullable|uuid|exists:companies,id',
            'booking_items.*.ordered_additional_stops.*.location.location_id' => 'nullable|uuid|exists:companies,id',
            'metadata.multi_pickup_locations.*.location_id' => 'nullable|uuid|exists:companies,id',
            'metadata.multi_dropoff_locations.*.location_id' => 'nullable|uuid|exists:companies,id',
            'metadata.multi_route_stop_order.*.location_id' => 'nullable|uuid|exists:companies,id',
            'metadata.multi_route_stop_order.*.location.location_id' => 'nullable|uuid|exists:companies,id',
            'booking_items.*.metadata.multi_pickup_locations.*.location_id' => 'nullable|uuid|exists:companies,id',
            'booking_items.*.metadata.multi_dropoff_locations.*.location_id' => 'nullable|uuid|exists:companies,id',
            'booking_items.*.metadata.multi_route_stop_order.*.location_id' => 'nullable|uuid|exists:companies,id',
            'booking_items.*.metadata.multi_route_stop_order.*.location.location_id' => 'nullable|uuid|exists:companies,id',
        ];
    }

    private function bookingEmployeeIdRules(): array
    {
        return [
            'nullable',
            'uuid',
            function ($attribute, $value, $fail) {
                if (!$this->bookingFlowService->isValidBookingEmployeeId($value)) {
                    $fail('The selected employee id is invalid.');
                }
            },
        ];
    }

    public function getBookingsList(Request $request): JsonResponse
    {
        foreach (['quotation_view', 'requires_approval', 'has_overrides', 'mine_only', 'work_only', 'is_self_driven'] as $booleanFilter) {
            $value = $request->input($booleanFilter);
            if (is_string($value) && in_array(strtolower($value), ['true', 'false'], true)) {
                $request->merge([$booleanFilter => filter_var($value, FILTER_VALIDATE_BOOLEAN)]);
            }
        }

        $request->validate([
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
            'search' => 'nullable|string|max:255',
            'status' => 'nullable',
            'status.*' => 'string|in:draft,quotation_requested,pending_approval,approved,confirmed,allocated,in_progress,completed,cancelled',
            'quotation_view' => 'nullable|boolean',
            'item_status' => 'nullable',
            'item_status.*' => 'string|in:pending,confirmed,cancelled,completed',
            'service_type' => 'nullable|string',
            'customer_id' => 'nullable|uuid|exists:customers,id',
            'vehicle_group_id' => 'nullable|uuid|exists:vehicle_groups,id',
            'vehicle_id' => 'nullable|uuid|exists:vehicles,id',
            'driver_id' => 'nullable|uuid|exists:drivers,id',
            'assignment_status' => 'nullable',
            'assignment_status.*' => 'string|in:active,pending_approval,approved,completed,cancelled',
            'assignment_type' => 'nullable',
            'assignment_type.*' => 'string|in:primary,concurrent,override',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'sort_by' => 'nullable|string|in:created_at,booking_date,from_date,pickup_datetime,to_date,total_amount,total_actual,status,booking_status,priority',
            'sort_direction' => 'nullable|string|in:asc,desc',
            'sort_order' => 'nullable|string|in:asc,desc',
            'requires_approval' => 'nullable|boolean',
            'has_overrides' => 'nullable|boolean',
            'priority' => 'nullable|string|in:normal,high,urgent',
            'assigned_to' => 'nullable|uuid|exists:users,id',
            'mine_only' => 'nullable|boolean',
            'work_only' => 'nullable|boolean',
            'created_by' => 'nullable|uuid|exists:users,id',
            'item_type' => 'nullable|string|max:100',
            'is_self_driven' => 'nullable|boolean',
            'booking_source' => 'nullable|string|in:public,corporate,internal',
            'corporate_id' => 'nullable|uuid',
            'dashboard_scope' => 'nullable|string|in:standard',
            'operations_queue' => 'nullable|string|in:needs_approval,needs_assignment,needs_responsible_owner,needs_responsible_owner_past_target,ready_to_dispatch,pickup_today,dropoff_today,active,return_due,qc_pending,repair_pending,ready_to_complete,payment_pending,payment_attention,payment_confirmation_pending',
            'queue' => 'nullable|string|in:needs_approval,needs_assignment,needs_responsible_owner,needs_responsible_owner_past_target,ready_to_dispatch,pickup_today,dropoff_today,active,return_due,qc_pending,repair_pending,ready_to_complete,payment_pending,payment_attention,payment_confirmation_pending',
        ]);

        $queue = $request->input('queue', $request->input('operations_queue'));
        if ($queue === 'needs_responsible_owner_past_target') {
            abort_unless(app(\App\Services\Sales\SalesPolicySettingsService::class)
                ->bookingAssignmentTargetMinutes(), 409,
                'Ask an administrator to set and approve the booking assignment target first.');
        }

        try {
            $filters = $request->all();
            if ($request->boolean('quotation_view')) {
                $filters['status'] = ['quotation_requested'];
                $filters['exclude_quotation_requested'] = false;
            } else {
                $requestedStatuses = $filters['status'] ?? [];
                $requestedStatuses = is_array($requestedStatuses)
                    ? $requestedStatuses
                    : explode(',', (string) $requestedStatuses);
                $filters['status'] = array_values(array_filter(
                    $requestedStatuses,
                    fn ($status) => $status !== 'quotation_requested'
                ));
                $filters['exclude_quotation_requested'] = true;
            }
            if ($request->boolean('work_only')) {
                $filters['assigned_to'] = $request->user()->id;
                $filters['status'] = array_merge(['draft', 'inquiry', 'inquiry_qualified'], BookingLifecycleStatus::activeOperationalValues());
            } elseif ($request->boolean('mine_only')) {
                $filters['assigned_to'] = $request->user()->id;
            }
            $bookings = $this->bookingFlowService->getFilteredBookings($filters);

            return response()->json([
                'status' => 'success',
                'data' => $bookings,
                'message' => 'Bookings retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting bookings list: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve bookings',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function responsibleUserOptions(Request $request): JsonResponse
    {
        $employees = app(\App\Services\BookingResponsibilityService::class)
            ->eligibleEmployeesWithOpenBookingCounts($request->user());

        return response()->json(['status' => 'success', 'data' => $employees]);
    }

    public function assignResponsibleUser(Request $request, string $bookingId): JsonResponse
    {
        $data = $request->validate([
            'responsible_user_id' => ['present', 'nullable', 'uuid'],
            'change_reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $booking = DB::transaction(function () use ($bookingId, $data, $request) {
            $bookingQuery = Booking::query()->whereKey($bookingId);
            $booking = $bookingQuery->lockForUpdate()->firstOrFail();
            $newOwnerId = $data['responsible_user_id'];

            if ($newOwnerId !== null) {
                $eligible = DB::table('staff')->join('users', 'users.id', '=', 'staff.user_id')
                    ->where('users.id', $newOwnerId)
                    ->whereNull('staff.deleted_at')
                    ->where(fn ($employment) => $employment->whereNull('staff.employment_ended_at')->orWhere('staff.employment_ended_at', '>', now()))
                    ->whereNull('users.deleted_at')->where('users.is_active', true)
                    ->lockForUpdate()->exists()
                    && (User::permission(['bookings.view', 'bookings.view-assigned'])
                        ->when($request->user()->can('bookings.assign-reps') && ! $request->user()->can('bookings.assign'), fn ($users) => $users->permission('bookings.view-assigned'))
                        ->whereKey($newOwnerId)->exists());
                abort_unless($eligible, 422, 'Select an active employee who can view bookings.');
            }

            $previousOwnerId = $booking->responsible_user_id;
            if ($previousOwnerId !== $newOwnerId) {
                $booking->forceFill([
                    'responsible_user_id' => $newOwnerId,
                    'updated_user_id' => $request->user()->id,
                ]);
                app(\App\Services\BookingHistoryService::class)->withReasonContext($data['change_reason'] ?? null, fn () => $booking->save());
                if ($newOwnerId) {
                    app(\App\Services\BookingResponsibilityService::class)->notifyResponsibleEmployee($booking);
                }
            }

            return $booking->load('responsibleUser:id,first_name,last_name');
        });

        return response()->json(['status' => 'success', 'data' => [
            'booking_id' => (string) $booking->id,
            'responsible_user' => $booking->responsibleUser ? [
                'id' => (string) $booking->responsibleUser->id,
                'name' => trim($booking->responsibleUser->first_name.' '.$booking->responsibleUser->last_name),
            ] : null,
        ]]);
    }

    public function getReturnInspectionOptions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'record_type' => 'required|string|in:customer,vehicle,driver,service_type',
            'search' => 'nullable|string|max:100',
            'selected_id' => 'nullable|uuid',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50',
            'operations_queue' => 'nullable|string|in:active',
        ]);

        $recordType = $data['record_type'];
        $filters = [
            'per_page' => min(50, (int) ($data['per_page'] ?? 25)),
            'search' => trim((string) ($data['search'] ?? '')),
            'page' => (int) ($data['page'] ?? 1),
            'sort_by' => 'to_date',
            'sort_direction' => 'desc',
            'operations_queue' => $data['operations_queue'] ?? null,
        ];
        if (! empty($data['selected_id'])) {
            $filters[$recordType === 'service_type' ? 'service_type' : $recordType . '_id'] = $data['selected_id'];
            unset($filters['search']);
        }

        $rows = collect($this->bookingFlowService->getFilteredBookings($filters, false)['bookings'] ?? []);
        $options = $rows->map(function (array $row) use ($recordType): ?array {
            $record = $row[$recordType] ?? null;
            if (! is_array($record) || empty($record['id'])) {
                return null;
            }

            $label = match ($recordType) {
                'customer' => $record['name'] ?? null,
                'vehicle' => $record['name'] ?? $record['title'] ?? $record['registration_number'] ?? $record['license_plate'] ?? null,
                'driver' => $record['name'] ?? null,
                'service_type' => $record['name'] ?? null,
            };
            if (! filled($label)) {
                return null;
            }

            return [
                'value' => (string) $record['id'],
                'label' => (string) $label,
                'metadata' => [
                    'booking' => $row['booking_number'] ?? null,
                    'reference' => $record['registration_number'] ?? $record['license_plate'] ?? $record['code'] ?? null,
                ],
                'status' => 'active_booking_reference',
            ];
        })->filter()->unique('value')->values()->all();

        return response()->json(['status' => 'success', 'data' => $options]);
    }

    public function getOperationsNotes(string $bookingId, string $bookingItemId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->bookingFlowService->getOperationsNotes($bookingId, $bookingItemId),
        ]);
    }

    public function updateOperationsNotes(Request $request, string $bookingId, string $bookingItemId): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'change_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $this->bookingFlowService->updateOperationsNotes(
                $bookingId,
                $bookingItemId,
                trim((string) ($validated['notes'] ?? '')) ?: null,
                $request->user(),
                $validated['change_reason'] ?? null
            ),
            'message' => 'Operations notes updated successfully',
        ]);
    }

    public function getBookingDetails(string $bookingId): JsonResponse
    {
        try {
            $record = Booking::findOrFail($bookingId);
            if (! Gate::allows('view', $record)) {
                return response()->json(['status' => 'error', 'message' => 'Booking not found'], 404);
            }

            $booking = $this->bookingFlowService->getBookingDetails($bookingId);

            return response()->json([
                'status' => 'success',
                'data' => $booking,
                'message' => 'Booking details retrieved successfully'
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Booking not found'
            ], 404);
        } catch (\Exception $e) {
            Log::error('Error getting booking details: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve booking details',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function deleteBooking(Request $request, string $bookingId): JsonResponse
    {
        try {
            $data = $request->validate(['reason' => 'nullable|string|max:1000']);
            $record = Booking::findOrFail($bookingId);
            if (! Gate::allows('delete', $record)) {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized to delete this booking'], 403);
            }

            $result = $this->bookingFlowService->deleteBooking($bookingId, Auth::id(), $data['reason'] ?? null);

            return response()->json([
                'status' => 'success',
                'data' => $result,
                'message' => $result['cancelled'] ? 'Booking cancelled successfully' : 'Booking deleted successfully'
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Booking not found'
            ], 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error deleting booking: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to delete booking',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function updateBookingStatus(Request $request, string $bookingId): JsonResponse
    {
        $request->validate([
            'status' => 'required|string|in:draft,pending_approval,approved,confirmed,allocated,in_progress,completed,cancelled',
            'reason' => 'nullable|string|max:1000',
        ]);

        try {
            $record = Booking::findOrFail($bookingId);
            $assignedOnly = app(\App\Services\BookingOwnership::class)->requiresScope(Auth::user());
            $authorized = $request->status === 'cancelled'
                ? Gate::allows('delete', $record)
                : Auth::user()?->can('bookings.update') && Gate::allows('update', $record);
            if ($assignedOnly && ! $authorized) {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized to update this booking'], 403);
            }

            $result = $this->bookingFlowService->updateBookingStatus(
                $bookingId,
                $request->status,
                $request->reason,
                Auth::id()
            );

            return response()->json([
                'status' => 'success',
                'data' => $result,
                'message' => 'Booking status updated successfully',
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'Booking not found'], 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error updating booking status: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update booking status',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function cancelRecurringBooking(Request $request, string $bookingId): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['required', 'string', Rule::in(['single', 'future'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $record = Booking::findOrFail($bookingId);
            if (! Gate::allows('delete', $record)) {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized to cancel this booking'], 403);
            }

            $result = $this->bookingFlowService->cancelRecurringBooking(
                $bookingId,
                $validated['scope'],
                Auth::id(),
                $validated['reason'] ?? null
            );

            return response()->json([
                'status' => 'success',
                'data' => $result,
                'message' => $validated['scope'] === 'future'
                    ? 'Future recurring bookings cancelled successfully'
                    : 'Recurring occurrence cancelled successfully',
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Booking not found'
            ], 404);
        } catch (\Exception $e) {
            Log::error('Error cancelling recurring booking: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to cancel recurring booking',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function bulkOperations(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'operation' => 'required|string|in:delete,approve,reject,assign_vehicle,assign_driver,change_status',
            'booking_ids' => 'required|array|min:1',
            'booking_ids.*' => 'uuid|exists:bookings,id',
            'data' => 'nullable|array',
            'reason' => 'nullable|string|max:500'
        ]);
        try {
            $result = $this->bookingFlowService->bulkOperations(
                $request->operation,
                $request->booking_ids,
                $request->data ?? [],
                Auth::id(),
                $request->reason
            );

            return response()->json([
                'status' => 'success',
                'data' => $result,
                'message' => 'Bulk operation completed successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error performing bulk operation: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to perform bulk operation',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getBookingEditHistory(string $bookingId): JsonResponse
    {
        try {
            $history = $this->bookingFlowService->getBookingEditHistory($bookingId);

            return response()->json([
                'status' => 'success',
                'data' => $history,
                'message' => 'Booking edit history retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting booking edit history: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve booking edit history',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getTripPriceHistory(string $bookingId, string $bookingItemId): JsonResponse
    {
        $booking = Booking::findOrFail($bookingId);
        abort_unless(Gate::allows('update', $booking) && Auth::user()?->can('bookings.price_override'), 403);
        abort_unless($booking->bookingItems()->whereKey($bookingItemId)->exists(), 404);

        $history = BookingActivity::query()
            ->where('booking_id', $bookingId)
            ->where('booking_item_id', $bookingItemId)
            ->where('event_key', 'trip_price_changed')
            ->latest('event_at')
            ->get()
            ->map(fn (BookingActivity $activity) => [
                'booking_item_id' => (string) $activity->booking_item_id,
                'previous_price' => (float) data_get($activity->meta, 'previous_price', 0),
                'calculated_price' => (float) data_get($activity->meta, 'calculated_price', 0),
                'final_price' => (float) data_get($activity->meta, 'final_price', 0),
                'reason' => $activity->detail,
                'changed_by' => data_get($activity->meta, 'changed_by_name'),
                'currency' => data_get($activity->meta, 'currency') ?? $this->currencyService->getBookingBaseCurrency(),
                'changed_at' => $activity->event_at?->toIso8601String(),
            ])->values();

        return response()->json(['status' => 'success', 'data' => $history]);
    }

    public function updateTripPrice(Request $request, string $bookingId, string $bookingItemId): JsonResponse
    {
        $validated = $request->validate([
            'final_price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        return DB::transaction(function () use ($bookingId, $bookingItemId, $validated): JsonResponse {
        $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
        abort_unless(Gate::allows('update', $booking) && Auth::user()?->can('bookings.price_override'), 403);
        $item = $booking->bookingItems()->whereKey($bookingItemId)->lockForUpdate()->firstOrFail();
        $previousPrice = (float) $item->total_price;
        $finalPrice = round((float) $validated['final_price'], 2);
        $calculatedPrice = (float) (BookingActivity::query()
            ->where('booking_item_id', $item->id)
            ->where('event_key', 'trip_price_changed')
            ->latest('event_at')
            ->value('meta->calculated_price') ?? $previousPrice);

        $item->forceFill([
            'unit_price' => $finalPrice,
            'total_price' => $finalPrice,
            'price_override_amount' => abs($finalPrice - $calculatedPrice) >= 0.01 ? $finalPrice : null,
            'price_override_reason' => abs($finalPrice - $calculatedPrice) >= 0.01 ? trim($validated['reason']) : null,
            'price_overridden_by' => abs($finalPrice - $calculatedPrice) >= 0.01 ? Auth::id() : null,
            'price_overridden_at' => abs($finalPrice - $calculatedPrice) >= 0.01 ? now() : null,
        ])->save();

        BookingActivity::create([
            'booking_id' => $booking->id,
            'booking_item_id' => $item->id,
            'event_key' => 'trip_price_changed',
            'channel' => 'system',
            'result_status' => 'completed',
            'source' => 'portal',
            'title' => 'Trip price changed',
            'detail' => trim($validated['reason']),
            'idempotency_key' => 'trip-price-'.\Illuminate\Support\Str::uuid(),
            'meta' => [
                'previous_price' => round($previousPrice, 2),
                'calculated_price' => round($calculatedPrice, 2),
                'final_price' => $finalPrice,
                'changed_by' => Auth::id(),
                'changed_by_name' => trim((string) (Auth::user()?->full_name ?: Auth::user()?->email)),
                'currency' => $item->currency ?: $this->currencyService->getBookingBaseCurrency(),
            ],
            'event_at' => now(),
        ]);

        $total = (float) $booking->bookingItems()->whereNotIn('status', ['cancelled', 'rejected'])->sum('total_price');
        $totals = ['base_amount' => $total, 'total_estimated' => $total];
        if ($booking->total_actual !== null) {
            $totals['total_actual'] = max(0, (float) $booking->total_actual + $finalPrice - $previousPrice);
        }
        $booking->forceFill($totals)->save();

        return response()->json(['status' => 'success', 'data' => [
            'booking_item_id' => (string) $item->id,
            'final_price' => $finalPrice,
            'booking_total' => $total,
        ]]);
        });
    }

    public function cloneBooking(string $bookingId): JsonResponse
    {
        try {
            $clonedBooking = $this->bookingFlowService->cloneBooking($bookingId, Auth::id());

            $this->bookingFlowService->trackAnalytics('booking_cloned', [
                'original_booking_id' => $bookingId,
                'cloned_booking_id' => $clonedBooking->id,
                'cloned_by' => Auth::id(),
                'clone_time' => now()
            ]);

            return response()->json([
                'status' => 'success',
                'data' => new BookingFlowResource($clonedBooking),
                'message' => 'Booking cloned successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error cloning booking: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to clone booking',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getBookingAnalytics(Request $request, string $bookingId): JsonResponse
    {
        $bookingQuery = Booking::query()->whereKey($bookingId);
        $booking = $bookingQuery->firstOrFail();

        try {
            $analytics = $this->bookingFlowService->getBookingAnalytics($booking);

            return response()->json([
                'status' => 'success',
                'data' => $analytics,
                'message' => 'Booking analytics retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting booking analytics: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve booking analytics',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
