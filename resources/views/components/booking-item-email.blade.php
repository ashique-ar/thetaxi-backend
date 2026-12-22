@props(['item', 'index', 'currency' => 'LKR', 'source_currency' => null, 'show_pricing' => true])

@php
    $isTheme04 = ($emailTheme ?? (function_exists('get_active_theme') ? get_active_theme() : 'default')) === 'theme-04';
    $t4Accent = $brandColor ?? '#d71920';
    $currencyService = app(\App\Services\CurrencyService::class);
    $displayCurrencyCode = strtoupper(trim((string) $currency));
    $sourceCurrencyCode = $source_currency ? strtoupper(trim((string) $source_currency)) : null;
    if (
        !$currencyService->isValidCurrency($displayCurrencyCode)
        || ($sourceCurrencyCode && !$currencyService->isValidCurrency($sourceCurrencyCode))
    ) {
        throw new \InvalidArgumentException('Booking items require configured currency codes.');
    }
    $displayCurrencyLabel = $displayCurrencyCode;

    $pickupLoc = is_string($item->pickup_location ?? null)
        ? json_decode($item->pickup_location, true)
        : $item->pickup_location ?? [];

    $dropoffLoc = is_string($item->dropoff_location ?? null)
        ? json_decode($item->dropoff_location, true)
        : $item->dropoff_location ?? [];

    $fromDate = $item->from_date ? \Carbon\Carbon::parse($item->from_date)->format('M d, Y') : 'N/A';
    $toDate = $item->to_date ? \Carbon\Carbon::parse($item->to_date)->format('M d, Y') : 'N/A';
    $fromTime = $item->from_time ?? '00:00';
    $toTime = $item->to_time ?? '00:00';
    $pickupDateTime = 'N/A';
    if ($item->from_date) {
        $pickupBase = \Carbon\Carbon::parse($item->from_date);
        if (!empty($fromTime) && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', (string) $fromTime)) {
            [$pickupHour, $pickupMinute, $pickupSecond] = array_pad(explode(':', (string) $fromTime), 3, '00');
            $pickupBase->setTime((int) $pickupHour, (int) $pickupMinute, (int) $pickupSecond);
        }
        $pickupDateTime = $pickupBase->format('M d, Y h:i A');
    }

    $formatDateTime = function ($date, $time = null) {
        if (empty($date)) {
            return 'N/A';
        }

        $dateTime = \Carbon\Carbon::parse($date);
        if (!empty($time) && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', (string) $time)) {
            [$hour, $minute, $second] = array_pad(explode(':', (string) $time), 3, '00');
            $dateTime->setTime((int) $hour, (int) $minute, (int) $second);
        }

        return $dateTime->format('M d, Y h:i A');
    };

    $returnDateTime = $formatDateTime($item->to_date, $toTime);

    $vehicleGroupName = $item->vehicleGroup?->name ?? 'N/A';
    $serviceTypeName = $item->serviceType?->name ?? 'N/A';
    $servicePricingMode = $item->serviceType?->pricing_mode;
    $isHotelTransferInquiry = (bool) data_get($item->metadata, 'hotel_transfer.inquiry_only', false);
    $durationDays = (int) ($item->duration_days ?? 0);
    $pickupAddress = formatLocationName($pickupLoc, 'N/A');
    $dropoffAddress = formatLocationName($dropoffLoc, 'N/A');

    $vehicleThumbnail = $item->vehicleGroup?->thumbnail ?? null;
    $thumb = null;
    if (isset($vehicleThumbnail)) {
        $thumbRaw = $vehicleThumbnail;
        if (is_array($thumbRaw)) {
            $thumb = $thumbRaw['path'] ?? ($thumbRaw[0] ?? null);
        } else {
            $thumb = $thumbRaw;
        }
    }
    $defaultImage = $thumb ? app(\App\Services\EmailImageVariantService::class)->url($thumb, 'vehicle') : null;

    $itemAddons = $item->addons ?? [];
    $addonsList = [];

    if (is_array($itemAddons)) {
        foreach ($itemAddons as $addon) {
            $addonName = $addon['name'] ?? ($addon['label'] ?? ($addon['addon_name'] ?? 'Unknown Add-on'));
            $addonQty = max(1, (int) ($addon['quantity'] ?? ($addon['qty'] ?? 1)));
            $addonRate =
                (float) ($addon['rate'] ?? ($addon['unit_price'] ?? ($addon['price'] ?? ($addon['amount'] ?? 0))));
            $addonTotal =
                (float) ($addon['total_price'] ??
                    ($addon['total'] ?? ($addon['calculated_amount'] ?? ($addon['amount'] ?? $addonRate * $addonQty))));

            if ($addonName && ($addonTotal > 0 || $addonRate > 0)) {
                $addonsList[] = [
                    'name' => $addonName,
                    'qty' => $addonQty,
                    'rate' => $addonRate,
                    'total' => $addonTotal,
                ];
            }
        }
    }

    $extraKilometers = 0;
    $extraKmRate = 0;
    $extraKmTotal = 0;

    $customizations = $item->customizations ?? [];
    $metadata = $item->metadata ?? [];
    $isTourItem = is_array($metadata) && !empty($metadata['tour_itinerary_id']);
    $tourDays = $isTourItem && is_array($metadata['tour_days_snapshot'] ?? null)
        ? $metadata['tour_days_snapshot']
        : [];
    $tourDurationDays = max(1, $durationDays ?: count($tourDays));
    $tourDurationNights = max(0, $tourDurationDays - 1);
    $tourDurationLabel = $tourDurationDays.' '.\Illuminate\Support\Str::plural('Day', $tourDurationDays).' / '.$tourDurationNights.' '.\Illuminate\Support\Str::plural('Night', $tourDurationNights);
    $tourRouteSnapshot = $isTourItem && is_array($metadata['tour_route_snapshot'] ?? null)
        ? $metadata['tour_route_snapshot']
        : [];
    $purchasedClassName = $isTourItem
        ? (data_get($metadata, 'pricing_snapshot.tour_pricing_lock.purchased_class.name')
            ?? $item->vehicleClass?->name
            ?? 'Vehicle class to be assigned')
        : $vehicleGroupName;

    if (is_array($customizations)) {
        foreach ($customizations as $customization) {
            if (
                isset($customization['type']) &&
                in_array($customization['type'], ['extra_km', 'extra_kilometers', 'additional_km'])
            ) {
                $extraKilometers =
                    $customization['quantity'] ?? ($customization['km'] ?? ($customization['value'] ?? 0));
                $extraKmRate = $customization['rate_per_km'] ?? ($customization['rate'] ?? ($customization['price_per_km'] ?? 0));
                $extraKmTotal = $customization['total_cost'] ?? ($customization['total'] ?? $extraKilometers * $extraKmRate);
                break;
            }
        }
    }

    if ($extraKilometers == 0 && is_array($metadata)) {
        $extraKilometers =
            $metadata['extra_km'] ?? ($metadata['extra_kilometers'] ?? ($metadata['additional_km'] ?? 0));
        $extraKmRate = $metadata['extra_km_rate'] ?? ($metadata['km_rate'] ?? 0);
        $extraKmTotal = $metadata['extra_km_total'] ?? $extraKilometers * $extraKmRate;
    }

    $distanceDetails = [];

    if (isset($metadata['distance_details'])) {
        $distanceDetails = $metadata['distance_details'];
    } elseif (isset($item->distance_details)) {
        $distanceDetails = is_string($item->distance_details)
            ? json_decode($item->distance_details, true)
            : $item->distance_details;
    }

    if (empty($distanceDetails) && isset($item->booking->workflow_data)) {
        $workflowData = is_string($item->booking->workflow_data)
            ? json_decode($item->booking->workflow_data, true)
            : $item->booking->workflow_data;

        $cartItems = $workflowData['cart_items'] ?? [];
        foreach ($cartItems as $cartItem) {
            if (isset($cartItem['vehicle_group_id']) && $cartItem['vehicle_group_id'] == $item->vehicle_group_id) {
                $distanceDetails = $cartItem['distance_details'] ?? [];
                break;
            }
        }
    }

    $totalPrice = $item->total_price ?? ($item->amount ?? 0);

    $serviceCode = null;
    if (is_object($item)) {
        $serviceCode = $item->serviceType?->code ?? ($item->service_type ?? null);
    } elseif (is_array($item)) {
        $serviceCode = $item['service_type'] ?? null;
    }
    if (empty($serviceCode)) {
        $serviceCode = strtolower(str_replace(' ', '_', $serviceTypeName ?? ''));
    }

    $transferType = $item->metadata['transfer_type'] ?? ($item['transfer_type'] ?? null);
    if ($transferType === 'from-airport') {
        $serviceTypeName .= ' (From Airport)';
    } elseif ($transferType === 'to-airport') {
        $serviceTypeName .= ' (To Airport)';
    }

    $journeyDurationSeconds =
        $distanceDetails['journey_duration_seconds'] ??
        ($distanceDetails['total_duration_seconds'] ??
            ($item->journey_duration_seconds ??
                ($item['journey_duration_seconds'] ??
                    ($item->total_duration_seconds ?? ($item['total_duration_seconds'] ?? null)))));

    $journeyDurationReadable = null;
    if ($journeyDurationSeconds && is_numeric($journeyDurationSeconds)) {
        $hours = floor($journeyDurationSeconds / 3600);
        $minutes = floor(($journeyDurationSeconds % 3600) / 60);
        $hoursStr = $hours > 0 ? "{$hours} " . Str::plural('Hour', $hours) : '';
        $minutesStr = $minutes > 0 ? "{$minutes} " . Str::plural('Minute', $minutes) : '';
        $journeyDurationReadable = trim($hoursStr . ($minutes > 0 ? " {$minutesStr}" : ''));
    }

    $displayDistance =
        $distanceDetails['actual_journey_distance'] ?? ($distanceDetails['journey_distance'] ?? ($distanceDetails['total_distance'] ?? null));

    $returnPickup = $item->metadata['return_pickup_location'] ?? ($item['return_pickup_location'] ?? null);
    $returnDropoff = $item->metadata['return_dropoff_location'] ?? ($item['return_dropoff_location'] ?? null);
    $returnTripDate = $item->metadata['return_trip_date'] ?? ($item['return_trip_date'] ?? null);
    $returnTripTime = $item->metadata['return_trip_time'] ?? ($item['return_trip_time'] ?? null);
    $isReturnTrip = $item->metadata['is_return_trip'] ?? ($item['is_return_trip'] ?? false);

    $oneWayPrice = $item->one_way_price ?? ($item->metadata['one_way_price'] ?? null);
    $returnPrice = $item->return_price ?? ($item->metadata['return_price'] ?? null);
    $returnDiscountPct =
        $item->return_discount_percentage ?? ($item->metadata['return_discount_percentage'] ?? 0);

    $cartItem = null;
    $cartIndex = $item->metadata['item_index'] ?? null;
    $cartKey = $item->metadata['cart_key'] ?? null;
    $workflow = is_string($item->booking->workflow_data ?? null)
        ? json_decode($item->booking->workflow_data, true)
        : $item->booking->workflow_data ?? [];
    $workflow = is_array($workflow) ? $workflow : [];
    if (!empty($cartKey) && isset($workflow['cart_items'][$cartKey])) {
        $cartItem = $workflow['cart_items'][$cartKey];
    } elseif (!is_null($cartIndex) && isset($workflow['cart_items'][$cartIndex])) {
        $cartItem = $workflow['cart_items'][$cartIndex];
    } else {
        $bestScore = -1;
        $itemFromDate = $item->from_date ? \Carbon\Carbon::parse($item->from_date)->format('Y-m-d') : null;
        $itemToDate = $item->to_date ? \Carbon\Carbon::parse($item->to_date)->format('Y-m-d') : null;
        foreach ($workflow['cart_items'] ?? [] as $ci) {
            if (isset($ci['vehicle_group_id']) && $ci['vehicle_group_id'] == $item->vehicle_group_id) {
                $score = 0;
                $ciTotal = (float) ($ci['total_price'] ?? ($ci['total'] ?? ($ci['amount'] ?? 0)));
                if ($ciTotal > 0 && abs($ciTotal - (float) $totalPrice) < 0.01) {
                    $score += 10;
                }
                if (!empty($ci['pickup_date']) && $itemFromDate && $ci['pickup_date'] === $itemFromDate) {
                    $score += 2;
                }
                if (!empty($ci['return_date']) && $itemToDate && $ci['return_date'] === $itemToDate) {
                    $score += 2;
                }
                if (!empty($ci['service_type']) && !empty($serviceCode) && $ci['service_type'] === $serviceCode) {
                    $score += 1;
                }
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $cartItem = $ci;
                }
            }
        }
    }

    if ($cartItem) {
        $isReturnTrip =
            filter_var($isReturnTrip, FILTER_VALIDATE_BOOLEAN) ||
            filter_var($cartItem['is_return_trip'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $oneWayPrice = $oneWayPrice ?? ($cartItem['one_way_price'] ?? null);
        $returnPrice = $returnPrice ?? ($cartItem['return_price'] ?? null);
        $returnDiscountPct = $returnDiscountPct ?: ($cartItem['return_discount_percentage'] ?? 0);
        $returnPickup = $returnPickup ?? ($cartItem['return_pickup_location'] ?? null);
        $returnDropoff = $returnDropoff ?? ($cartItem['return_dropoff_location'] ?? null);
        $returnTripDate = $returnTripDate ?? ($cartItem['return_trip_date'] ?? null);
        $returnTripTime = $returnTripTime ?? ($cartItem['return_trip_time'] ?? null);
    }

    $isReturnTrip = filter_var($isReturnTrip, FILTER_VALIDATE_BOOLEAN);
    if ($isReturnTrip) {
        $returnDateTime = $formatDateTime($returnTripDate ?: $item->to_date, $returnTripTime ?: $toTime);
    }

    $allowedTotalKm = $distanceDetails['allowed_total_km'] ?? null;
    $freeKmPerDay = $distanceDetails['free_km_per_day'] ?? null;
    $freeKmPerPackage = $distanceDetails['free_km_per_package'] ?? null;
    $kmAllowanceDays = max(1, (int) ($distanceDetails['effective_days'] ?? ($durationDays ?: 1)));
    $effectiveAllowedTotalKm = $allowedTotalKm
        ?: ($freeKmPerDay ? (float) $freeKmPerDay * $kmAllowanceDays : null);
    $extraKmPrice = $distanceDetails['extra_km_price'] ?? null;
    $minimumKm = $distanceDetails['minimum_km'] ?? null;
    $minimumKmApplied = $distanceDetails['minimum_km_applied'] ?? false;
    $actualJourneyDistance =
        $distanceDetails['actual_journey_distance'] ?? ($minimumKmApplied ? null : ($distanceDetails['journey_distance'] ?? null));
    $pickupDistance = $distanceDetails['pickup_distance'] ?? null;
    $deliveryDistance = $distanceDetails['delivery_distance'] ?? null;
    $totalDistance = $distanceDetails['total_distance'] ?? null;

    $outboundKm =
        $distanceDetails['outbound_distance_km'] ?? ($item->outbound_distance_km ?? ($item['outbound_distance_km'] ?? null));
    $returnKm =
        $distanceDetails['return_distance_km'] ?? ($item->return_distance_km ?? ($item['return_distance_km'] ?? null));
    $hasReturnKmData = $isReturnTrip && $outboundKm && $returnKm;
    $isDayPackage = isServiceDurationBased($serviceCode, $servicePricingMode);

    $includedTotalKmForExtra = null;
    if ($freeKmPerDay) {
        $includedTotalKmForExtra = (float) ($effectiveAllowedTotalKm ?: $freeKmPerDay);
    } elseif ($freeKmPerPackage) {
        $includedTotalKmForExtra = (float) $freeKmPerPackage;
    } elseif ($allowedTotalKm) {
        $includedTotalKmForExtra = (float) $allowedTotalKm;
    }

    if (empty($extraKilometers)) {
        $extraKilometers = $distanceDetails['extra_km'] ?? 0;
    }
    if (empty($extraKmTotal) && $extraKilometers > 0 && $extraKmPrice) {
        $extraKmTotal = $extraKilometers * $extraKmPrice;
    }
    if (empty($extraKmRate) && $extraKmPrice) {
        $extraKmRate = $extraKmPrice;
    }

    $addonsTotal = array_sum(array_map(
        fn($addon) => (float) ($addon['total'] ?? 0),
        $addonsList
    ));
    $baseItemTotal = (float) $totalPrice;
    $itemGrandTotal = $baseItemTotal + (float) $addonsTotal + (float) $extraKmTotal;

    $baseTotalKm = null;
    if ($hasReturnKmData) {
        $baseTotalKm = (float) $outboundKm + (float) $returnKm;
    } elseif ($totalDistance) {
        $baseTotalKm = (float) $totalDistance;
    } elseif ($displayDistance) {
        $baseTotalKm = (float) $displayDistance;
    } elseif ($actualJourneyDistance) {
        $baseTotalKm = (float) $actualJourneyDistance;
    }

    $displayBaseTotalKm = $includedTotalKmForExtra ?? $baseTotalKm;
    $totalKmWithExtra = $extraKilometers > 0 && $displayBaseTotalKm !== null
        ? $displayBaseTotalKm + (float) $extraKilometers
        : null;

    $showReturnLocations = !$isDayPackage && $isReturnTrip;

    if ($showReturnLocations && empty($returnPickup)) {
        $returnPickup = $dropoffLoc;
    }
    if ($showReturnLocations && empty($returnDropoff)) {
        $returnDropoff = $pickupLoc;
    }

    $returnPickupAddress = formatLocationName($returnPickup, 'Same as Dropoff');
    $returnDropoffAddress = formatLocationName($returnDropoff, 'Same as Pickup');

    $packageKmLabel = null;
    if ($isDayPackage) {
        $packageKmValue = $freeKmPerPackage ?? $allowedTotalKm ?? $freeKmPerDay;
        if (!empty($packageKmValue)) {
            $packageKmLabel = number_format((float) $packageKmValue, 0) . ' km package';
        }
    }

    $tripTypeLabel = $isReturnTrip ? 'With return' : 'Drop-off only';

    $routeSummaryLines = [];
    if (!$isDayPackage && $hasReturnKmData) {
        $routeSummaryLines[] =
            'Estimated Distance: ' .
            number_format((float) $outboundKm, 1) .
            ' km drop-off + ' .
            number_format((float) $returnKm, 1) .
            ' km return = ' .
            number_format((float) $outboundKm + (float) $returnKm, 1) .
            ' km';
    } elseif (!$isDayPackage && $displayDistance) {
        $routeSummaryLines[] = 'Estimated Distance: ' . number_format((float) $displayDistance, 1) . ' km';
    }

    if (!$isDayPackage && $journeyDurationReadable) {
        $routeSummaryLines[] = 'Duration: ' . $journeyDurationReadable;
    } elseif (!$isDayPackage && !empty($journeyDurationSeconds) && is_numeric($journeyDurationSeconds)) {
        $routeSummaryLines[] = 'Duration: ' . floor($journeyDurationSeconds / 60) . ' Minutes';
    }

    $convertDisplayAmount = fn($amount) => $sourceCurrencyCode && $sourceCurrencyCode !== $displayCurrencyCode
        ? $currencyService->convert((float) $amount, $sourceCurrencyCode, $displayCurrencyCode)
        : (float) $amount;
    $extraKmPriceCurrency = $sourceCurrencyCode ?: $displayCurrencyCode;
    if ((float) ($extraKmPrice ?? 0) <= 0 && !empty($item->vehicle_group_id)) {
        try {
            $fallbackExtraKmRate = app(\App\Services\CartService::class)->getExtraKmRateForVehicleGroup(
                (string) $item->vehicle_group_id,
                !empty($item->service_type_id) ? (string) $item->service_type_id : null
            );
            $extraKmPrice = $fallbackExtraKmRate['rate'] ?? $extraKmPrice;
            if ((float) ($fallbackExtraKmRate['rate'] ?? 0) > 0) {
                $extraKmPriceCurrency = strtoupper(trim((string) ($fallbackExtraKmRate['currency'] ?? 'LKR')));
            }
        } catch (\Throwable) {
            // Keep null when database/rate lookup is unavailable in isolated views
        }
    }
    $displayExtraKmPrice = (float) ($extraKmPrice ?? 0) > 0
        ? $currencyService->convert((float) $extraKmPrice, $extraKmPriceCurrency, $displayCurrencyCode)
        : 0;
    $displayExtraKmTotal = $convertDisplayAmount($extraKmTotal);
    $displayBaseItemTotal = $convertDisplayAmount($baseItemTotal);
    $displayItemGrandTotal = $convertDisplayAmount($itemGrandTotal);
    $displayAddons = array_map(function ($addon) use ($convertDisplayAmount) {
        $addon['rate'] = $convertDisplayAmount($addon['rate'] ?? 0);
        $addon['total'] = $convertDisplayAmount($addon['total'] ?? 0);
        return $addon;
    }, $addonsList);
@endphp

@if ($isTheme04)
    @php
        if ($defaultImage) {
            $imageUrl = preg_match('/^https?:\/\//', $defaultImage)
                ? $defaultImage
                : (s3_asset($defaultImage) ?? app('url')->asset(ltrim($defaultImage, '/')));
        } else {
            $imageUrl = null;
        }
    @endphp
    <div class="booking-item-email t4-booking-item-card"
        style="background-color: #ffffff; border: 1px solid #e3e4e7; border-radius: 4px; padding: 14px; margin-bottom: 14px;">
        <!-- Header -->
        <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="width: 100%; border-collapse: collapse; margin-bottom: 12px;">
            <tr>
                <td style="vertical-align: middle;">
                    <div style="font-size: 15px; font-weight: 700; color: #17191d; margin-bottom: 4px;">
                        {{ $isTourItem ? 'Tour' : 'Vehicle' }} {{ $index + 1 }}: {{ $purchasedClassName }}
                    </div>
                    <span style="display: inline-block; background-color: #f7f7f8; color: #17191d; border: 1px solid #e3e4e7; border-left: 3px solid {{ $t4Accent }}; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">
                        {{ $serviceTypeName }}
                    </span>
                    @if (!$isDayPackage)
                        <span style="display: inline-block; margin-left: 6px; background-color: #ffffff; color: #656970; border: 1px solid #e3e4e7; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 600;">
                            {{ $tripTypeLabel }}
                        </span>
                    @endif
                </td>
                @if ($isTourItem)
                    <td align="right" style="width: 56px; padding-left: 12px; vertical-align: middle; text-align: right;">
                        <div style="width: 56px; height: 42px; text-align: center; line-height: 42px; border-radius: 4px; border: 1px solid #e3e4e7; background: #f7f7f8; color: {{ $t4Accent }}; font-size: 11px; font-weight: 700; text-transform: uppercase; margin-left: auto;">TOUR</div>
                    </td>
                @elseif ($imageUrl)
                    <td align="right" style="width: 96px; padding-left: 12px; vertical-align: middle; text-align: right;">
                        <img src="{{ $imageUrl }}" alt="{{ $vehicleGroupName }}" style="width: 96px; height: 64px; object-fit: cover; border-radius: 4px; border: 1px solid #e3e4e7; display: block; margin-left: auto;">
                    </td>
                @endif
            </tr>
        </table>

        <!-- 2-Column Pickup -> Dropoff Route Grid -->
        <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="width: 100%; border-collapse: separate; border-spacing: 0; margin-bottom: 10px;">
            <tr>
                <td width="50%" style="width: 50%; vertical-align: top; background-color: #fff5f5; border: 1px solid #e3e4e7; border-left: 3px solid {{ $t4Accent }}; border-radius: 4px; padding: 10px 12px;">
                    <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #656970; margin-bottom: 4px;">Pickup</div>
                    <div style="font-size: 13px; font-weight: 700; color: {{ $t4Accent }}; margin-bottom: 4px;">{{ $pickupDateTime }}</div>
                    <div style="font-size: 12.5px; color: #17191d; line-height: 1.4;">
                        {!! str_replace('(Airport)', '<strong style="color: ' . $t4Accent . ';">(Airport)</strong>', htmlspecialchars($pickupAddress)) !!}
                    </div>
                </td>
                <td width="8" style="width: 8px;">&nbsp;</td>
                <td width="50%" style="width: 50%; vertical-align: top; background-color: #f7f7f8; border: 1px solid #e3e4e7; border-radius: 4px; padding: 10px 12px;">
                    <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #656970; margin-bottom: 4px;">
                        {{ $item->is_self_driven ? 'Return' : 'Dropoff' }}
                    </div>
                    @if ($isReturnTrip)
                        <div style="font-size: 13px; font-weight: 700; color: #17191d; margin-bottom: 4px;">{{ $returnDateTime }}</div>
                    @elseif ($item->to_date && $item->from_date && $item->to_date->toDateString() !== $item->from_date->toDateString())
                        <div style="font-size: 13px; font-weight: 700; color: #17191d; margin-bottom: 4px;">{{ $formatDateTime($item->to_date, $toTime) }}</div>
                    @endif
                    @if (!$isDayPackage)
                        <div style="font-size: 12.5px; color: #17191d; line-height: 1.4;">
                            {!! str_replace('(Airport)', '<strong style="color: ' . $t4Accent . ';">(Airport)</strong>', htmlspecialchars($dropoffAddress)) !!}
                        </div>
                        @if (!empty($routeSummaryLines))
                            <div style="margin-top: 4px; color: #656970; font-size: 11.5px; line-height: 1.4;">
                                @foreach ($routeSummaryLines as $line)
                                    <div>{{ $line }}</div>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </td>
            </tr>
        </table>

        @if ($showReturnLocations)
            <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="width: 100%; border-collapse: separate; border-spacing: 0; margin-bottom: 10px;">
                <tr>
                    <td width="50%" style="width: 50%; vertical-align: top; background-color: #f7f7f8; border: 1px solid #e3e4e7; border-radius: 4px; padding: 8px 12px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #656970; margin-bottom: 2px;">Return Pickup</div>
                        <div style="font-size: 12.5px; color: #17191d;">{!! str_replace('(Airport)', '<strong style="color: ' . $t4Accent . ';">(Airport)</strong>', htmlspecialchars($returnPickupAddress)) !!}</div>
                    </td>
                    <td width="8" style="width: 8px;">&nbsp;</td>
                    <td width="50%" style="width: 50%; vertical-align: top; background-color: #f7f7f8; border: 1px solid #e3e4e7; border-radius: 4px; padding: 8px 12px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #656970; margin-bottom: 2px;">Return Dropoff</div>
                        <div style="font-size: 12.5px; color: #17191d;">{!! str_replace('(Airport)', '<strong style="color: ' . $t4Accent . ';">(Airport)</strong>', htmlspecialchars($returnDropoffAddress)) !!}</div>
                    </td>
                </tr>
            </table>
        @endif

        <!-- Specs, Distance, Add-ons & Pricing Ledger -->
        <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="width: 100%; border-collapse: collapse; border: 1px solid #e3e4e7; border-radius: 4px;">
            @if ($show_pricing && !$isDayPackage && $minimumKmApplied && $minimumKm)
                <tr>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970; width: 38%;">Minimum KM Charge</td>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 12.5px; color: #17191d;">
                        <strong>{{ number_format($minimumKm, 0) }} km</strong>
                        @if (is_numeric($actualJourneyDistance))
                            <small style="color: #656970;">(Actual: {{ number_format($actualJourneyDistance, 1) }} km)</small>
                        @endif
                    </td>
                </tr>
            @endif
            @if ($freeKmPerDay)
                <tr>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970; width: 38%;">{{ $isDayPackage ? 'Total Included KM' : 'Free KM per Day' }}</td>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 12.5px; color: #17191d;">
                        <strong>{{ number_format($isDayPackage ? ($effectiveAllowedTotalKm ?: ($freeKmPerDay * $kmAllowanceDays)) : $freeKmPerDay, 0) }} km</strong>
                        @if ($isDayPackage)<small style="color: #656970;">({{ $kmAllowanceDays }} {{ Str::plural('day', $kmAllowanceDays) }})</small>@endif
                    </td>
                </tr>
                @if (!$isDayPackage && $effectiveAllowedTotalKm)
                    <tr>
                        <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970;">Total Allowed KM</td>
                        <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 12.5px; color: #17191d;"><strong>{{ number_format($effectiveAllowedTotalKm, 0) }} km</strong> <small style="color: #656970;">({{ $kmAllowanceDays }} days)</small></td>
                    </tr>
                @endif
            @elseif($freeKmPerPackage)
                <tr>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970; width: 38%;">{{ $isDayPackage ? 'Total Included KM' : 'Included KM' }}</td>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 12.5px; color: #17191d;"><strong>{{ number_format($freeKmPerPackage, 0) }} km</strong> @unless ($isDayPackage)<small style="color: #656970;">(per package)</small>@endunless</td>
                </tr>
            @elseif($allowedTotalKm)
                <tr>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970; width: 38%;">{{ $isDayPackage ? 'Total Included KM' : 'Included KM' }}</td>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 12.5px; color: #17191d;"><strong>{{ number_format($allowedTotalKm, 0) }} km</strong></td>
                </tr>
            @elseif($packageKmLabel)
                <tr>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970; width: 38%;">Selected Package</td>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 12.5px; color: #17191d;"><strong>{{ $packageKmLabel }}</strong></td>
                </tr>
            @endif

            @if ($show_pricing && $extraKilometers > 0)
                <tr>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970;">Extra Kilometers</td>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 12.5px; color: #17191d;">
                        {{ number_format($extraKilometers) }} km
                        @if ($extraKmPrice > 0) @ {{ $displayCurrencyLabel }} {{ number_format(max(0, $displayExtraKmPrice), $currencyService->fractionDigits($displayCurrencyCode)) }}/km @endif
                        @if ($extraKmTotal > 0)<span style="float: right; color: {{ $t4Accent }}; font-weight: 600;">{{ $displayCurrencyLabel }} {{ number_format(floor(max(0, $displayExtraKmTotal)), 0) }}</span>@endif
                    </td>
                </tr>
            @endif

            @if ($show_pricing && $extraKilometers > 0 && $displayBaseTotalKm !== null)
                <tr>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970;">Total KM</td>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 12.5px; color: #17191d;">
                        <strong>{{ number_format($displayBaseTotalKm, 1) }} km</strong>
                        @if ($extraKilometers > 0 && $totalKmWithExtra !== null)<small style="color: #656970;"> + {{ number_format((float) $extraKilometers, 0) }} km extra = {{ number_format($totalKmWithExtra, 1) }} km</small>@endif
                    </td>
                </tr>
            @endif

            @if ($extraKmPrice)
                <tr>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970;">Extra KM Rate</td>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 12.5px; color: #17191d;"><strong>{{ $displayCurrencyLabel }} {{ number_format(max(0, $displayExtraKmPrice), $currencyService->fractionDigits($displayCurrencyCode)) }}</strong> per km</td>
                </tr>
            @endif

            @if ($show_pricing && !empty($addonsList))
                <tr>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970; vertical-align: top;">Selected Add-ons</td>
                    <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 12.5px; color: #17191d;">
                        @foreach ($displayAddons as $addon)
                            <div style="margin-bottom: 3px;">
                                <strong>{{ $addon['name'] }}</strong>
                                <small style="color: #656970;">(Qty: {{ $addon['qty'] }}@if ($addon['rate'] > 0) x {{ $displayCurrencyLabel }} {{ number_format(floor(max(0, $addon['rate'])), 0) }}@elseif ($addon['total'] > 0 && $addon['qty'] > 0) - Avg: {{ $displayCurrencyLabel }} {{ number_format(floor(max(0, $addon['total'] / $addon['qty'])), 0) }}@endif)</small>
                                <span style="float: right; color: {{ $t4Accent }}; font-weight: 600;">{{ $displayCurrencyLabel }} {{ number_format(floor(max(0, $addon['total'])), 0) }}</span>
                            </div>
                        @endforeach
                    </td>
                </tr>
            @endif

            @if ($isTourItem)
                <tr>
                    <td colspan="2" style="padding: 8px 10px; background: #f7f7f8; border-left: 3px solid {{ $t4Accent }}; border-bottom: 1px solid #e3e4e7; color: #17191d; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.7px;">{{ $item->booking?->status === 'quotation_requested' ? 'Requested Tour Itinerary' : 'Accepted Tour Itinerary' }} · {{ $tourDurationLabel }}</td>
                </tr>
                @if (is_numeric($tourRouteSnapshot['distance_km'] ?? null) || is_numeric($tourRouteSnapshot['drive_seconds'] ?? null))
                    <tr><td colspan="2" style="padding: 7px 10px; color: #17191d; font-size: 12px; border-bottom: 1px solid #eef0f2;">
                        @if (is_numeric($tourRouteSnapshot['distance_km'] ?? null))<strong>Total distance:</strong> {{ number_format((float) $tourRouteSnapshot['distance_km'], 1) }} km @endif
                        @if (is_numeric($tourRouteSnapshot['distance_km'] ?? null) && is_numeric($tourRouteSnapshot['drive_seconds'] ?? null)) · @endif
                        @if (is_numeric($tourRouteSnapshot['drive_seconds'] ?? null))<strong>Estimated driving:</strong> {{ floor((int) $tourRouteSnapshot['drive_seconds'] / 3600) }}h {{ floor(((int) $tourRouteSnapshot['drive_seconds'] % 3600) / 60) }}m @endif
                    </td></tr>
                @endif
                @foreach ($tourDays as $tourDay)
                    @php
                        $tourRoute = \App\Support\Tours\TourRouteFormatter::summary((array) $tourDay);
                    @endphp
                    <tr>
                        <td colspan="2" style="padding: 8px 10px; border-bottom: 1px solid #eef0f2; color: #17191d; font-size: 12.5px;">
                            <strong>Day {{ $tourDay['day_number'] ?? $loop->iteration }}</strong>
                            @if (!empty($tourDay['service_date'])) · {{ \Carbon\Carbon::parse($tourDay['service_date'])->format('M d, Y') }} @endif
                            @if (!empty($tourDay['start_time'])) · starts {{ $tourDay['start_time'] }} @endif
                            <div style="margin-top: 3px;"><strong>From {{ $tourRoute['from'] }} → To {{ $tourRoute['to'] }}</strong>
                                @if (!empty($tourRoute['via']))<br><span style="color: #656970;">Via @foreach ($tourRoute['via'] as $vIdx => $tourSegment)@if ($vIdx > 0) → @endif{{ $tourSegment['name'] }}@if (!empty($tourSegment['stop']['estimated_arrival'])) (~{{ $tourSegment['stop']['estimated_arrival'] }})@endif @if (!empty($tourSegment['stop']['visit_duration_minutes']))({{ $tourSegment['stop']['visit_duration_minutes'] }} min)@endif @endforeach</span>@endif
                            </div>
                            @if (is_numeric($tourDay['distance_km'] ?? null) || is_numeric($tourDay['drive_seconds'] ?? null))<small style="display:block;margin-top:3px;color:#656970;">@if (is_numeric($tourDay['distance_km'] ?? null)){{ number_format((float) $tourDay['distance_km'], 1) }} km @endif @if (is_numeric($tourDay['distance_km'] ?? null) && is_numeric($tourDay['drive_seconds'] ?? null))· @endif @if (is_numeric($tourDay['drive_seconds'] ?? null))Estimated driving {{ floor((int) $tourDay['drive_seconds'] / 3600) }}h {{ floor(((int) $tourDay['drive_seconds'] % 3600) / 60) }}m @endif</small>@endif
                        </td>
                    </tr>
                @endforeach
                <tr>
                    <td colspan="2" style="padding: 7px 10px; color: #656970; font-size: 12px; border-bottom: 1px solid #eef0f2;">
                        {{ $metadata['activity_entry_note'] ?? 'Activity visits are included in your route only. Tickets, entry fees and activity reservations are not included. Please arrange these separately. Activity booking will be introduced in a future release.' }}
                    </td>
                </tr>
            @endif

            @if ($show_pricing)
                @if (abs((float) $displayBaseItemTotal - (float) $displayItemGrandTotal) > 0.01)
                    <tr>
                        <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #656970;">Base Fare</td>
                        <td style="padding: 7px 10px; border-bottom: 1px solid #eef0f2; font-size: 13px; font-weight: 600; color: #17191d; text-align: right;">
                            {{ $displayCurrencyLabel }} {{ number_format(max(0, $displayBaseItemTotal), 2) }}
                            @if ($isReturnTrip && !empty($returnDiscountPct) && $returnDiscountPct > 0)
                                <small style="color: {{ $t4Accent }}; margin-left: 6px;">({{ $returnDiscountPct }}% return discount)</small>
                            @endif
                        </td>
                    </tr>
                @endif
                <tr style="background-color: #f7f7f8; border-top: 2px solid {{ $t4Accent }};">
                    <td style="padding: 9px 10px; font-size: 12.5px; font-weight: 700; color: #17191d;">Booking Item Total</td>
                    <td style="padding: 9px 10px; font-size: 15px; font-weight: 700; color: {{ $t4Accent }}; text-align: right;">
                        {{ $displayCurrencyLabel }} {{ number_format(max(0, $displayItemGrandTotal), 2) }}
                        @if ($addonsTotal > 0 || $extraKmTotal > 0)
                            <small style="display: block; color: #656970; font-size: 11px; font-weight: 400; margin-top: 2px;">Includes add-ons and extra kilometers</small>
                        @endif
                    </td>
                </tr>
            @endif
        </table>
    </div>
@else
<div class="{{ $isTheme04 ? 'booking-item-email t4-booking-item-card' : 'booking-item-email' }}"
    style="{{ $isTheme04 ? "background-color: #ffffff; border: 1px solid #e3e4e7; border-radius: 4px; padding: 16px; margin-bottom: 18px;" : 'background-color: #fff; border: 1px solid #dfe3e8; border-top: 4px solid #BF2629; border-radius: 10px; padding: 16px; margin-bottom: 18px;' }}">
    <div style="display: flex; align-items: flex-start; gap: 12px;">
        @php
            if ($defaultImage) {
                if (preg_match('/^https?:\/\//', $defaultImage)) {
                    $imageUrl = $defaultImage;
                } else {
                    $imageUrl = s3_asset($defaultImage) ?? app('url')->asset(ltrim($defaultImage, '/'));
                }
            } else {
                $imageUrl = null;
            }
        @endphp

        @if ($isTourItem)
            <div style="width: 108px; height: 72px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; border-radius: 6px; border: 1px solid #c7d2fe; background: #eef2ff; color: #3730a3; font-size: 28px;"
                aria-hidden="true">🗺️</div>
        @elseif ($imageUrl)
            <div style="flex-shrink: 0;">
                <img src="{{ $imageUrl }}" alt="{{ $vehicleGroupName }}"
                    style="width: 108px; height: 72px; object-fit: cover; border-radius: 6px; border: 1px solid #ddd;">
            </div>
        @endif
        <div style="flex: 1; min-width: 0;">
            <h3 style="margin-top: 0; margin-bottom: 8px; color: #17191d; font-size: {{ $isTheme04 ? '16px; font-weight: 700; letter-spacing: -0.2px;' : '18px;' }}">
                {{ $isTourItem ? 'Tour' : 'Vehicle' }} {{ $index + 1 }}: {{ $purchasedClassName }}
            </h3>
            <span
                style="{{ $isTheme04 ? "display: inline-block; margin: 0 0 8px 0; background-color: #f7f7f8; color: #17191d; padding: 4px 10px; border-radius: 4px; border: 1px solid #e3e4e7; border-left: 3px solid {$t4Accent}; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.7px;" : 'display: table; margin: 0 0 8px 0; background-color: #fff3cd; color: #856404; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; border: 1px solid #ffc107;' }}">
                <span style="font-style: {{ $isTheme04 ? 'normal' : 'italic' }}; margin-right: 4px;">Service:</span> {{ $serviceTypeName }}
            </span>
        </div>
    </div>

    <table class="info-table"
        style="width: 100%; border-collapse: collapse; margin-top: 12px; border-top: 1px solid #e5e7eb;">
        <tr>
            <td colspan="2"
                style="{{ $isTheme04 ? "padding: 8px 10px; background: #f7f7f8; color: #17191d; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; border-bottom: 1px solid #e3e4e7; border-left: 3px solid {$t4Accent};" : 'padding: 9px 10px; background: #f3f4f6; color: #374151; font-weight: 700; border-bottom: 1px solid #e5e7eb;' }}">
                Journey details</td>
        </tr>
        <tr style="{{ $isTheme04 ? 'background-color: #fff5f5;' : 'background-color: #fff9e6;' }}">
            <td
                style="{{ $isTheme04 ? 'padding: 8px 10px; border-bottom: 1px solid #fecaca; font-weight: 700; color: #17191d; width: 30%;' : 'padding: 8px 10px; border-bottom: 1px solid #ffeeba; font-weight: 700; color: #856404; width: 30%;' }}">
                Start Date & Time
            </td>
            <td
                style="{{ $isTheme04 ? 'padding: 8px 10px; border-bottom: 1px solid #fecaca; color: #17191d; font-weight: 700; font-size: 14px;' : 'padding: 8px 10px; border-bottom: 1px solid #ffeeba; color: #856404; font-weight: 700; font-size: 14px;' }}">
                <span
                    style="{{ $isTheme04 ? "display: inline-block; background-color: #ffffff; color: #17191d; padding: 3px 10px; border-radius: 4px; border: 1px solid {$t4Accent}; font-size: 13px; font-weight: 700;" : 'display: inline-block; background-color: #ffe8a1; color: #664d03; padding: 3px 10px; border-radius: 6px; border: 1px solid #f6d365; font-size: 13px;' }}">
                    @unless($isTheme04)📅 @endunless{{ $pickupDateTime }}
                </span>
            </td>
        </tr>
        <tr>
            <td style="padding: 6px 0; border-bottom: 1px solid #eef0f2; font-weight: 600; color: #333; width: 30%;">
                Pickup Location
            </td>
            <td style="padding: 6px 0; border-bottom: 1px solid #eef0f2; color: #555;">
                {!! str_replace(
    '(Airport)',
    '<strong style="color: #BF2629;">(Airport)</strong>',
    htmlspecialchars($pickupAddress),
) !!}
            </td>
        </tr>
        @if (!$isReturnTrip && $item->to_date && $item->from_date && $item->to_date->toDateString() !== $item->from_date->toDateString())
            <tr style="background-color: #eff6ff;">
                <td
                    style="padding: 8px 10px; border-bottom: 1px solid #bfdbfe; font-weight: 700; color: #1e3a8a; width: 30%;">
                    {{ $item->is_self_driven ? 'Return Date & Time' : 'End Date & Time' }}
                </td>
                <td style="padding: 8px 10px; border-bottom: 1px solid #bfdbfe; color: #1e3a8a; font-weight: 700;">
                    <span
                        style="display: inline-block; background-color: #dbeafe; color: #1e3a8a; padding: 3px 10px; border-radius: 6px; border: 1px solid #93c5fd; font-size: 13px;">
                        📅 {{ $formatDateTime($item->to_date, $toTime) }}
                    </span>
                </td>
            </tr>
        @endif
        @if (!$isDayPackage)
            <tr>
                <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; font-weight: 600; color: #333; width: 30%;">
                    Trip Type
                </td>
                <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; color: #555;">
                    {{ $tripTypeLabel }}
                </td>
            </tr>
        @endif
        @if (!$isDayPackage)
                <tr>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; font-weight: 600; color: #333; width: 30%;">
                        Dropoff Location
                    </td>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; color: #555;">
                        {!! str_replace(
                '(Airport)',
                '<strong style="color: #BF2629;">(Airport)</strong>',
                htmlspecialchars($dropoffAddress),
            ) !!}

                        @if (!empty($routeSummaryLines))
                            <div style="margin-top: 6px; color: #777; font-size: 12px; line-height: 1.5;">
                                @foreach ($routeSummaryLines as $line)
                                    <div>{{ $line }}</div>
                                @endforeach
                            </div>
                        @endif
                    </td>
                </tr>
        @endif
        @if ($isReturnTrip)
            <tr style="background-color: #eff6ff;">
                <td
                    style="padding: 8px 10px; border-bottom: 1px solid #bfdbfe; font-weight: 700; color: #1e3a8a; width: 30%;">
                    Return Date & Time
                </td>
                <td style="padding: 8px 10px; border-bottom: 1px solid #bfdbfe; color: #1e3a8a; font-weight: 700;">
                    <span
                        style="display: inline-block; background-color: #dbeafe; color: #1e3a8a; padding: 3px 10px; border-radius: 6px; border: 1px solid #93c5fd; font-size: 13px;">
                        📅 {{ $returnDateTime }}
                    </span>
                </td>
            </tr>
        @endif
        @if ($showReturnLocations)
                <tr>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; font-weight: 600; color: #333; width: 30%;">
                        Return Pickup
                    </td>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; color: #555;">
                        {!! str_replace(
                '(Airport)',
                '<strong style="color: #BF2629;">(Airport)</strong>',
                htmlspecialchars($returnPickupAddress),
            ) !!}
                    </td>
                </tr>
                <tr>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; font-weight: 600; color: #333; width: 30%;">
                        Return Dropoff
                    </td>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; color: #555;">
                        {!! str_replace(
                '(Airport)',
                '<strong style="color: #BF2629;">(Airport)</strong>',
                htmlspecialchars($returnDropoffAddress),
            ) !!}
                    </td>
                </tr>
        @endif

        @if ($show_pricing)
            @if (!$isDayPackage && $minimumKmApplied && $minimumKm)
                <tr>
                    <td
                        style="padding: 4px 0; border-bottom: 1px solid #eef0f2; font-weight: 600; color: #92400e; background: #fef3c7;">
                        Minimum KM Charge
                    </td>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; color: #92400e; background: #fef3c7;">
                        <strong>{{ number_format($minimumKm, 0) }} km</strong>
                        @if (is_numeric($actualJourneyDistance))
                            <small style="color: #92400e;">(Actual distance: {{ number_format($actualJourneyDistance, 1) }}
                                km)</small>
                        @endif
                    </td>
                </tr>
            @endif

            {{-- Distance breakdown intentionally hidden from presentation.
            @if ($pickupDistance || $deliveryDistance)
            <tr>
                <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; font-weight: 600; color: #333;">Pickup /
                    Delivery KM</td>
                <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; color: #555;">
                    @if ($pickupDistance)
                    <div>Pickup distance: <strong>{{ number_format($pickupDistance, 1) }} km</strong></div>
                    @endif
                    @if ($deliveryDistance)
                    <div>Delivery distance: <strong>{{ number_format($deliveryDistance, 1) }} km</strong></div>
                    @endif
                    @if ($totalDistance)
                    <div>Total billable distance: <strong>{{ number_format($totalDistance, 1) }} km</strong></div>
                    @endif
                </td>
            </tr>
            @endif
            --}}

            @if ($freeKmPerDay || $freeKmPerPackage || $allowedTotalKm || $packageKmLabel)
                <tr>
                    <td colspan="2"
                        style="padding: 9px 10px; background: #f3f4f6; color: #374151; font-weight: 700; border-bottom: 1px solid #e5e7eb;">
                        Included distance</td>
                </tr>
            @endif
            @if ($freeKmPerDay)
                @if (!$isDayPackage)
                    <tr>
                        <td>Free KM per Day</td>
                        <td><strong>{{ number_format($freeKmPerDay, 0) }} km</strong></td>
                    </tr>
                    @if ($effectiveAllowedTotalKm)
                        <tr>
                            <td>Total Allowed KM</td>
                            <td><strong>{{ number_format($effectiveAllowedTotalKm, 0) }} km</strong> <small>({{ $kmAllowanceDays }}
                                    days)</small></td>
                        </tr>
                    @endif
                @else
                    <tr>
                        <td>Total Included KM</td>
                        <td><strong>{{ number_format($effectiveAllowedTotalKm ?: ($freeKmPerDay * $kmAllowanceDays), 0) }}
                                km</strong> <small>({{ $kmAllowanceDays }} {{ Str::plural('day', $kmAllowanceDays) }})</small></td>
                    </tr>
                @endif
            @elseif($freeKmPerPackage)
                <tr>
                    <td>{{ $isDayPackage ? 'Total Included KM' : 'Included KM' }}</td>
                    <td>
                        <strong>{{ number_format($freeKmPerPackage, 0) }} km</strong>
                        <small>{{ $isDayPackage ? '' : '(per package)' }}</small>
                    </td>
                </tr>
            @elseif($allowedTotalKm)
                <tr>
                    <td>{{ $isDayPackage ? 'Total Included KM' : 'Included KM' }}</td>
                    <td>
                        <strong>{{ number_format($allowedTotalKm, 0) }} km</strong>
                    </td>
                </tr>
            @elseif($packageKmLabel)
                <tr>
                    <td>Selected Package</td>
                    <td><strong>{{ $packageKmLabel }}</strong>
                        {{-- <small>(return to same pickup location)</small> --}}
                    </td>
                </tr>
            @endif

            @if ($extraKilometers > 0 || $extraKmPrice || !empty($addonsList))
                <tr>
                    <td colspan="2"
                        style="padding: 9px 10px; background: #f3f4f6; color: #374151; font-weight: 700; border-bottom: 1px solid #e5e7eb;">
                        Additional charges</td>
                </tr>
            @endif
            @if ($extraKilometers > 0)
                <tr>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; font-weight: 600; color: #333;">
                        Extra Kilometers
                    </td>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; color: #555;">
                        {{ number_format($extraKilometers) }} km
                        @if ($extraKmPrice > 0)
                            @ {{ $displayCurrencyLabel }}
                            {{ number_format(max(0, $displayExtraKmPrice), $currencyService->fractionDigits($displayCurrencyCode)) }}/km
                        @endif
                        @if ($extraKmTotal > 0)
                            <span style="float: right; color: #BF2629;">{{ $displayCurrencyLabel }}
                                {{ number_format(floor(max(0, $displayExtraKmTotal)), 0) }}</span>
                        @endif
                    </td>
                </tr>
            @endif

            @if ($extraKilometers > 0 && $displayBaseTotalKm !== null)
                <tr>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; font-weight: 600; color: #333;">
                        Total KM
                    </td>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; color: #555;">
                        <strong>{{ number_format($displayBaseTotalKm, 1) }} km</strong>
                        @if ($extraKilometers > 0 && $totalKmWithExtra !== null)
                            <small style="color: #777;"> + {{ number_format((float) $extraKilometers, 0) }} km extra =
                                {{ number_format($totalKmWithExtra, 1) }} km</small>
                        @endif
                    </td>
                </tr>
            @endif

            @if ($extraKmPrice)
                <tr>
                    <td>Extra KM Rate</td>
                    <td><strong>{{ $displayCurrencyLabel }}
                            {{ number_format(max(0, $displayExtraKmPrice), $currencyService->fractionDigits($displayCurrencyCode)) }}</strong>
                        per km</td>
                </tr>
            @endif

            @if (!empty($addonsList))
                <tr>
                    <td
                        style="padding: 4px 0; border-bottom: 1px solid #eef0f2; font-weight: 600; color: #333; vertical-align: top;">
                        Selected Add-ons
                    </td>
                    <td style="padding: 4px 0; border-bottom: 1px solid #eef0f2; color: #555;">
                        @foreach ($displayAddons as $addon)
                            <div style="margin-bottom: 3px; display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <strong>{{ $addon['name'] }}</strong>
                                    <small style="color: #777; margin-left: 4px;">
                                        (Qty: {{ $addon['qty'] }}@if ($addon['rate'] > 0)
                                            x {{ $displayCurrencyLabel }} {{ number_format(floor(max(0, $addon['rate'])), 0) }}
                                        @elseif ($addon['total'] > 0 && $addon['qty'] > 0)
                                            - Avg: {{ $displayCurrencyLabel }}
                                            {{ number_format(floor(max(0, $addon['total'] / $addon['qty'])), 0) }}
                                        @endif)
                                    </small>
                                </div>
                                <span style="color: #BF2629; font-weight: 600;">{{ $displayCurrencyLabel }}
                                    {{ number_format(floor(max(0, $addon['total'])), 0) }}</span>
                            </div>
                        @endforeach
                    </td>
                </tr>
            @endif

        @endif

        @if (!$show_pricing)
            @if ($freeKmPerDay || $freeKmPerPackage || $allowedTotalKm || $packageKmLabel)
                <tr><td colspan="2" style="padding:9px 10px;background:#f3f4f6;color:#374151;font-weight:700;">Included distance</td></tr>
            @endif
            @if ($freeKmPerDay)
                <tr><td>{{ $isDayPackage ? 'Total Included KM' : 'Free KM per Day' }}</td><td><strong>{{ number_format($isDayPackage ? ($effectiveAllowedTotalKm ?: ($freeKmPerDay * $kmAllowanceDays)) : $freeKmPerDay, 0) }} km</strong>@if ($isDayPackage) <small>({{ $kmAllowanceDays }} {{ Str::plural('day', $kmAllowanceDays) }})</small>@endif</td></tr>
                @if (!$isDayPackage && $effectiveAllowedTotalKm)<tr><td>Total Allowed KM</td><td><strong>{{ number_format($effectiveAllowedTotalKm, 0) }} km</strong> <small>({{ $kmAllowanceDays }} days)</small></td></tr>@endif
            @elseif ($freeKmPerPackage)
                <tr><td>{{ $isDayPackage ? 'Total Included KM' : 'Included KM' }}</td><td><strong>{{ number_format($freeKmPerPackage, 0) }} km</strong>@unless ($isDayPackage) <small>(per package)</small>@endunless</td></tr>
            @elseif ($allowedTotalKm)
                <tr><td>{{ $isDayPackage ? 'Total Included KM' : 'Included KM' }}</td><td><strong>{{ number_format($allowedTotalKm, 0) }} km</strong></td></tr>
            @elseif ($packageKmLabel)
                <tr><td>Selected Package</td><td><strong>{{ $packageKmLabel }}</strong></td></tr>
            @endif
            @if ($extraKmPrice)
                <tr><td>Extra KM Rate</td><td><strong>{{ $displayCurrencyLabel }} {{ number_format(max(0, $displayExtraKmPrice), $currencyService->fractionDigits($displayCurrencyCode)) }}</strong> per km</td></tr>
            @endif
        @endif

        @if ($isTourItem)
        <tr>
            <td colspan="2"
                style="padding: 9px 10px; background: #eef2ff; color: #312e81; font-weight: 700; border-bottom: 1px solid #c7d2fe;">
                {{ $item->booking?->status === 'quotation_requested' ? 'Requested Tour itinerary' : 'Accepted Tour itinerary' }} · {{ $tourDurationLabel }}</td>
        </tr>
        @if (is_numeric($tourRouteSnapshot['distance_km'] ?? null) || is_numeric($tourRouteSnapshot['drive_seconds'] ?? null))
        <tr><td colspan="2" style="padding: 7px 10px; color: #374151; border-bottom: 1px solid #e5e7eb;">
            @if (is_numeric($tourRouteSnapshot['distance_km'] ?? null))<strong>Total distance:</strong> {{ number_format((float) $tourRouteSnapshot['distance_km'], 1) }} km @endif
            @if (is_numeric($tourRouteSnapshot['distance_km'] ?? null) && is_numeric($tourRouteSnapshot['drive_seconds'] ?? null)) · @endif
            @if (is_numeric($tourRouteSnapshot['drive_seconds'] ?? null))<strong>Estimated driving:</strong> {{ floor((int) $tourRouteSnapshot['drive_seconds'] / 3600) }}h {{ floor(((int) $tourRouteSnapshot['drive_seconds'] % 3600) / 60) }}m @endif
        </td></tr>
        @endif
        @foreach ($tourDays as $tourDay)
        @php
            $tourRoute = \App\Support\Tours\TourRouteFormatter::summary((array) $tourDay);
        @endphp
        <tr>
            <td colspan="2" style="padding: 8px 10px; border-bottom: 1px solid #e5e7eb; color: #374151;">
                <strong>Day {{ $tourDay['day_number'] ?? $loop->iteration }}</strong>
                @if (!empty($tourDay['service_date']))
                    · {{ \Carbon\Carbon::parse($tourDay['service_date'])->format('M d, Y') }}
                @endif
                @if (!empty($tourDay['start_time']))
                    · starts {{ $tourDay['start_time'] }}
                @endif
                <div style="margin-top: 4px;">
                    <strong>From {{ $tourRoute['from'] }} → To {{ $tourRoute['to'] }}</strong>
                    @if (!empty($tourRoute['via']))<br>Via
                        @foreach ($tourRoute['via'] as $index => $tourSegment)@if ($index > 0) →
                            @endif{{ $tourSegment['name'] }}@if (!empty($tourSegment['stop']['estimated_arrival']))
                            (~{{ $tourSegment['stop']['estimated_arrival'] }}) @endif
                            @if (!empty($tourSegment['stop']['visit_duration_minutes']))
                        ({{ $tourSegment['stop']['visit_duration_minutes'] }} min) @endif @endforeach
                    @endif
                </div>
                @if (is_numeric($tourDay['distance_km'] ?? null) || is_numeric($tourDay['drive_seconds'] ?? null))
                    <small style="display:block;margin-top:3px;">@if (is_numeric($tourDay['distance_km'] ?? null)){{ number_format((float) $tourDay['distance_km'], 1) }} km @endif @if (is_numeric($tourDay['distance_km'] ?? null) && is_numeric($tourDay['drive_seconds'] ?? null))· @endif @if (is_numeric($tourDay['drive_seconds'] ?? null))Estimated driving {{ floor((int) $tourDay['drive_seconds'] / 3600) }}h {{ floor(((int) $tourDay['drive_seconds'] % 3600) / 60) }}m @endif</small>
                @endif
            </td>
        </tr>
        @endforeach
        <tr>
            <td colspan="2" style="padding: 8px 10px; color: #4b5563; font-size: 12px;">
                {{ $metadata['activity_entry_note'] ?? 'Activity visits are included in your route only. Tickets, entry fees and activity reservations are not included. Please arrange these separately. Activity booking will be introduced in a future release.' }}
            </td>
        </tr>
        @endif

        @if ($show_pricing)
            <tr>
                <td colspan="2"
                    style="{{ $isTheme04 ? "padding: 8px 10px; background: #f7f7f8; color: #17191d; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; border-bottom: 1px solid #e3e4e7; border-left: 3px solid {$t4Accent};" : 'padding: 9px 10px; background: #f3f4f6; color: #374151; font-weight: 700; border-bottom: 1px solid #e5e7eb;' }}">
                    {{ $isHotelTransferInquiry ? 'Inquiry pending' : 'Price summary' }}</td>
            </tr>
            @if ($isHotelTransferInquiry)
                <tr><td colspan="2" style="padding:10px;color:#7c4a03;font-size:12px;line-height:1.5">This transfer is inquiry-only. Our team will confirm its price separately.</td></tr>
            @else
            @if (abs((float) $displayBaseItemTotal - (float) $displayItemGrandTotal) > 0.01)
            <tr>
                <td style="padding: 4px 0; font-weight: 600; color: #333; width: 30%;">
                    Base fare
                </td>
                <td style="padding: 4px 0; color: #555; font-weight: 600;">
                    {{ $displayCurrencyLabel }} {{ number_format(max(0, $displayBaseItemTotal), 2) }}
                    @if ($isReturnTrip && !empty($returnDiscountPct) && $returnDiscountPct > 0)
                        <small class="text-success" style="margin-left: 8px;">({{ $returnDiscountPct }}% return discount
                            applied)</small>
                    @endif
                </td>
            </tr>
            @endif
            <tr style="{{ $isTheme04 ? 'background:#f7f7f8;' : 'background:#fef2f2;' }}">
                <td style="{{ $isTheme04 ? "padding: 10px 12px; font-weight: 700; color: #17191d; width: 30%; border-top: 2px solid {$t4Accent};" : 'padding: 10px; font-weight: 700; color: #7f1d1d; width: 30%; border-top: 2px solid #fecaca;' }}">
                    Booking item total
                </td>
                <td
                    style="{{ $isTheme04 ? "padding: 10px 12px; color: {$t4Accent}; font-weight: 800; font-size: 18px; border-top: 2px solid {$t4Accent};" : 'padding: 10px; color: #7f1d1d; font-weight: 800; font-size: 18px; border-top: 2px solid #fecaca;' }}">
                    {{ $displayCurrencyLabel }} {{ number_format(max(0, $displayItemGrandTotal), 2) }}
                    @if ($addonsTotal > 0 || $extraKmTotal > 0)
                        <small style="{{ $isTheme04 ? 'display:block; color:#656970; font-size:12px; font-weight:400; margin-top:2px;' : 'display:block; color:#7f1d1d; font-size:12px; font-weight:400; margin-top:2px;' }}">Includes
                            add-ons and extra kilometers</small>
                    @endif
                </td>
            </tr>
            @endif
        @endif
    </table>

</div>
@endif
