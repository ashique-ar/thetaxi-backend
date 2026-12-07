<?php

namespace App\Services;

use App\Models\Booking\Booking;
use App\Models\Website\PendingPaymentLink;
use App\Models\TermsAndCondition;
use App\Services\UrlShortenerService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

/**
 * PendingPaymentManager
 * 
 * Manages pending payment links and recovery data independently of cart
 * Generates persistent payment links with full booking context for email communication
 * Allows customers to resume payment from emails without relying on cart state
 */
class PendingPaymentManager
{
    /**
     * Create a persistent pending payment link
     * Stores full booking context in database for secure retrieval
     * 
     * @param Booking $booking
     * @param int $expiryHours Default: 7 days (168 hours)
     * @return PendingPaymentLink
     */
    public static function createPaymentLink(Booking $booking, int $expiryHours = 168, ?string $createdBy = null, string $creationSource = 'system', ?float $amountDueOverride = null, string $paymentPurpose = 'booking_payment'): PendingPaymentLink
    {
        // Generate unique secure token
        $token = Str::random(64);

        // Prepare booking context data (with enhanced logging)
        try {
            $bookingContext = self::prepareBookingContext($booking);
        } catch (\Exception $e) {
            Log::error('PendingPaymentManager: Failed preparing booking context', [
                'booking_id' => $booking->id ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }

        // Calculate amount due - handle various booking states
        $amountDue = $amountDueOverride ?? self::calculateAmountDue($booking);

        if ($amountDue <= 0) {
            Log::warning('PendingPaymentManager: Amount due is zero or negative when creating payment link', [
                'booking_id' => $booking->id ?? null,
                'total_estimated' => $booking->total_estimated ?? null,
                'amount_to_pay' => $booking->amount_to_pay ?? null,
                'quotation_amount' => $booking->quotation_amount ?? null,
                'calculated_amount_due' => $amountDue,
            ]);
        }

        // Reuse active pending payment link if one exists to avoid invalidating previously sent tokens
        $existing = PendingPaymentLink::where('booking_id', $booking->id)
            ->where('type', 'payment_reminder')
            ->where('payment_purpose', $paymentPurpose)
            ->whereNull('invalidated_at')
            ->where('expires_at', '>', Carbon::now())
            ->first();

        if ($existing) {

            // Keep the first version attached to this URL as the original quotation.

            return $existing;
        }

        // No active link found: create a new persistent payment link record
        $paymentLink = PendingPaymentLink::create([
            'booking_id' => $booking->id,
            'token' => $token,
            'type' => 'payment_reminder',
            'created_user_id' => $createdBy,
            'creation_source' => $creationSource,
            'payment_purpose' => $paymentPurpose,
            'booking_context' => $bookingContext,
            'amount_due' => $amountDue,
            'expires_at' => Carbon::now()->addHours($expiryHours),
            'accessed_at' => null,
            'access_count' => 0,
        ]);


        return $paymentLink;
    }

    public static function createPaymentRetryLink(Booking $booking, int $expiryHours = 168): PendingPaymentLink
    {
        return DB::transaction(function () use ($booking, $expiryHours): PendingPaymentLink {
            $lockedBooking = Booking::query()->with('bookingItems')->lockForUpdate()->findOrFail($booking->id);
            if ($lockedBooking->payment_status === 'paid') {
                throw new \RuntimeException('This booking has already been paid.');
            }

            $now = Carbon::now();
            self::updateLinks(
                PendingPaymentLink::query()->where('booking_id', $lockedBooking->id)
                    ->where('type', 'payment_reminder')->whereNull('invalidated_at'),
                ['invalidated_at' => $now, 'expires_at' => $now->copy()->subMinute()],
            );

            $workflowData = is_array($lockedBooking->workflow_data) ? $lockedBooking->workflow_data : [];
            $lastAttemptAmount = data_get($workflowData, 'gateway_payment.booking_amount');
            $amountDue = is_numeric($lastAttemptAmount) && (float) $lastAttemptAmount > 0
                ? (float) $lastAttemptAmount
                : (float) ($lockedBooking->amount_to_pay ?? 0);
            if ($amountDue <= 0) {
                $amountDue = max(0, (float) $lockedBooking->total_estimated - (float) ($lockedBooking->amount_paid ?? 0));
            }
            $amountDue = round(min($amountDue, max(0, (float) $lockedBooking->total_estimated - (float) ($lockedBooking->amount_paid ?? 0))), 2);

            return PendingPaymentLink::query()->create([
                'booking_id' => $lockedBooking->id,
                'token' => Str::random(64),
                'type' => 'payment_reminder',
                'booking_context' => self::prepareBookingContext($lockedBooking),
                'amount_due' => $amountDue,
                'expires_at' => $now->copy()->addHours($expiryHours),
                'accessed_at' => null,
                'access_count' => 0,
            ]);
        }, 3);
    }

    public static function createQuotationLink(Booking $booking, int $expiryHours = 168): PendingPaymentLink
    {
        return DB::transaction(function () use ($booking, $expiryHours): PendingPaymentLink {
            $lockedBooking = Booking::query()->with('bookingItems')->lockForUpdate()->findOrFail($booking->id);
            $now = Carbon::now();

            self::updateLinks(
                PendingPaymentLink::query()->where('booking_id', $lockedBooking->id)->where('type', 'payment_reminder')
                    ->whereNull('invalidated_at')->where('expires_at', '>', $now),
                ['invalidated_at' => $now],
            );
            self::updateLinks(
                PendingPaymentLink::query()->where('booking_id', $lockedBooking->id)->where('type', 'quotation_conversion')
                    ->whereNull('accepted_at')->whereNull('invalidated_at'),
                ['invalidated_at' => $now],
            );

            $snapshot = \App\Helpers\BookingLinkHelper::quotationSnapshot($lockedBooking);
            $displaySnapshot = \App\Helpers\BookingLinkHelper::quotationDisplaySnapshot($lockedBooking);
            $terms = self::quotationTermsSnapshot($lockedBooking);
            $options = data_get($lockedBooking->workflow_data, 'quotation_options', []);
            $revision = (int) PendingPaymentLink::query()->where('booking_id', $lockedBooking->id)
                ->where('type', 'quotation_conversion')->max('revision_number') + 1;

            return PendingPaymentLink::create([
                'booking_id' => $lockedBooking->id,
                'token' => Str::random(64),
                'type' => 'quotation_conversion',
                'booking_context' => ['quotation' => [
                    'snapshot_hash' => hash('sha256', \App\Support\Foundation\CanonicalJson::encode($snapshot)),
                    'snapshot' => $snapshot,
                    'display_snapshot' => $displaySnapshot,
                    'terms' => $terms,
                    'terms_hash' => hash('sha256', \App\Support\Foundation\CanonicalJson::encode($terms)),
                    'options' => is_array($options) ? array_values($options) : [],
                    'issued_at' => $now->copy()->utc()->toIso8601String(),
                ]],
                'amount_due' => self::calculateAmountDue($lockedBooking),
                'expires_at' => $now->copy()->addHours($expiryHours),
                'revision_number' => $revision,
                'accessed_at' => null,
                'access_count' => 0,
            ]);
        });
    }

    public static function quotationTermsSnapshot(Booking $booking): array
    {
        $booking->loadMissing('bookingItems.serviceType');
        $serviceIds = $booking->bookingItems->pluck('service_type_id')->filter()->unique()->values();
        $serviceCodes = $booking->bookingItems->pluck('serviceType.code')->filter()->unique()->values();

        return TermsAndCondition::active()
            ->where(fn ($query) => $query->whereNull('payment_type')->orWhere('payment_type', 'quotation'))
            ->where(function ($query) use ($serviceIds, $serviceCodes) {
                $query->whereIn('service_type_id', $serviceIds)
                    ->orWhere(fn ($legacy) => $legacy->whereNull('service_type_id')
                        ->where(fn ($code) => $code->whereNull('service_type')
                            ->orWhereIn('service_type', $serviceCodes->merge(['', 'general']))));
            })
            ->orderBy('display_order')
            ->get()
            ->map(fn (TermsAndCondition $term): array => [
                'id' => (string) $term->id,
                'title' => (string) $term->title,
                'version' => (string) ($term->version ?? ''),
                'content' => (string) $term->content,
                'service_type_id' => $term->service_type_id ? (string) $term->service_type_id : null,
                'service_type' => $term->service_type,
            ])->all();
    }

    public static function quotationTermText(string $content): string
    {
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!class_exists(\DOMDocument::class) || !str_contains($content, '<')) {
            $content = preg_replace('~<br\b[^>]*>|</(?:p|div|li|h[1-6]|tr)\s*>~i', "\n", $content);
            return trim(strip_tags($content));
        }

        $previousErrorMode = libxml_use_internal_errors(true);
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<?xml encoding="UTF-8"><div>' . $content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);

        $output = '';
        $root = $document->getElementsByTagName('div')->item(0);
        if ($root) {
            foreach ($root->childNodes as $node) {
                $output .= self::quotationTermNodeText($node);
            }
        }

        $lines = preg_split('/\R/u', $output) ?: [];
        $normalizedLines = [];
        $blankLineAdded = false;
        foreach ($lines as $line) {
            $indent = strspn($line, " \t");
            $text = preg_replace('/[ \t]+/u', ' ', trim(substr($line, $indent)));
            if ($text === '') {
                if ($normalizedLines && !$blankLineAdded) {
                    $normalizedLines[] = '';
                    $blankLineAdded = true;
                }
                continue;
            }
            $normalizedLines[] = str_repeat(' ', min($indent, 12)) . $text;
            $blankLineAdded = false;
        }

        return trim(implode("\n", $normalizedLines));
    }

    private static function quotationTermNodeText(\DOMNode $node, int $listDepth = 0): string
    {
        if ($node instanceof \DOMText) {
            return $node->nodeValue ?? '';
        }

        if (!$node instanceof \DOMElement) {
            $text = '';
            foreach ($node->childNodes ?? [] as $child) {
                $text .= self::quotationTermNodeText($child, $listDepth);
            }
            return $text;
        }

        $tag = strtolower($node->tagName);
        if (in_array($tag, ['script', 'style'], true)) {
            return '';
        }
        if (in_array($tag, ['ul', 'ol'], true)) {
            $items = [];
            foreach ($node->childNodes as $child) {
                if ($child instanceof \DOMElement && strtolower($child->tagName) === 'li') {
                    $items[] = $child;
                }
            }
            $number = $node->hasAttribute('reversed') ? count($items) : (int) ($node->getAttribute('start') ?: 1);
            $step = $node->hasAttribute('reversed') ? -1 : 1;
            $text = '';
            foreach ($items as $item) {
                $label = '';
                $nested = '';
                foreach ($item->childNodes as $child) {
                    if ($child instanceof \DOMElement && in_array(strtolower($child->tagName), ['ul', 'ol'], true)) {
                        $nested .= self::quotationTermNodeText($child, $listDepth + 1);
                    } else {
                        $label .= self::quotationTermNodeText($child, $listDepth + 1);
                    }
                }
                $marker = $tag === 'ol' ? self::quotationOrderedListMarker($number, $node->getAttribute('type')) : '•';
                $text .= str_repeat('  ', $listDepth) . $marker . ' ' . trim(preg_replace('/\s+/u', ' ', $label)) . "\n" . $nested;
                $number += $step;
            }
            return $text;
        }

        if ($tag === 'br') {
            return "\n";
        }

        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::quotationTermNodeText($child, $listDepth);
        }

        return in_array($tag, ['p', 'div', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'tr'], true)
            ? trim($text) . "\n"
            : $text;
    }

    private static function quotationOrderedListMarker(int $number, string $type): string
    {
        return match ($type) {
            'a' => self::quotationAlphaMarker($number, false) . '.',
            'A' => self::quotationAlphaMarker($number, true) . '.',
            'i' => self::quotationRomanMarker($number) . '.',
            'I' => strtoupper(self::quotationRomanMarker($number)) . '.',
            default => $number . '.',
        };
    }

    private static function quotationAlphaMarker(int $number, bool $uppercase): string
    {
        $marker = '';
        while ($number > 0) {
            $number--;
            $marker = chr(($uppercase ? 65 : 97) + ($number % 26)) . $marker;
            $number = intdiv($number, 26);
        }
        return $marker;
    }

    private static function quotationRomanMarker(int $number): string
    {
        $marker = '';
        foreach ([1000 => 'm', 900 => 'cm', 500 => 'd', 400 => 'cd', 100 => 'c', 90 => 'xc', 50 => 'l', 40 => 'xl', 10 => 'x', 9 => 'ix', 5 => 'v', 4 => 'iv', 1 => 'i'] as $value => $numeral) {
            while ($number >= $value) {
                $marker .= $numeral;
                $number -= $value;
            }
        }
        return $marker;
    }

    /**
     * Calculate amount due for various booking types
     * 
     * @param Booking $booking
     * @return float
     */
    private static function calculateAmountDue(Booking $booking): float
    {
        // For quotations, try multiple fields to get the amount
        $totalAmount = $booking->total_estimated
            ?? $booking->amount_to_pay
            ?? $booking->quotation_amount
            ?? $booking->base_amount
            ?? 0;

        $amountPaid = $booking->amount_paid ?? 0;

        return max(0, $totalAmount - $amountPaid);
    }

    /**
     * Generate full payment link URL for email
     * 
     * @param Booking $booking
     * @param int $expiryHours
     * @return string
     */
    public static function generatePaymentLinkUrl(Booking $booking, int $expiryHours = 168, ?string $createdBy = null, string $creationSource = 'system', ?float $amountDue = null, string $paymentPurpose = 'booking_payment'): string
    {
        try {

            $paymentLink = self::createPaymentLink($booking, $expiryHours, $createdBy, $creationSource, $amountDue, $paymentPurpose);

            $originalUrl = route('checkout.payment-resume', [
                'token' => $paymentLink->token
            ]);

            // Create shortened URL for email-friendly links
            $shortenedUrl = UrlShortenerService::shorten(
                $originalUrl,
                $expiryHours,
                'booking',
                $booking->id,
                'email', // source
                'payment_reminder', // campaign
                'transactional', // medium
                [ // metadata
                    'booking_number' => $booking->booking_number ?? null,
                    'booking_status' => $booking->status ?? null,
                    'amount_due' => $paymentLink->amount_due,
                    'customer_id' => $booking->customer_id ?? null,
                ]
            );

            $shortUrl = UrlShortenerService::getShortUrl($shortenedUrl);


            return $shortUrl;
        } catch (\Exception $e) {
            Log::error('PendingPaymentManager: Payment link generation failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Fallback to direct checkout
            return route('checkout');
        }
    }

    /**
     * Retrieve and validate pending payment link
     * Marks link as accessed and updates access count
     * 
     * @param string $token
     * @return array|null
     */
    public static function retrievePaymentLink(string $token): ?array
    {
        try {
            $paymentLink = PendingPaymentLink::where('token', $token)
                ->whereNull('invalidated_at')
                ->where('expires_at', '>', Carbon::now())
                ->first();

            if (!$paymentLink) {
                Log::warning('PendingPaymentManager: retrievePaymentLink did not find a matching record', [
                    'token' => $token,
                ]);

                return null;
            }

            // Update access tracking
            $paymentLink->update([
                'accessed_at' => Carbon::now(),
                'access_count' => $paymentLink->access_count + 1,
            ]);

            // Return booking context and payment details
            $bookingContext = $paymentLink->decodedBookingContext();
            $booking = $paymentLink->booking()->first();
            if (!$booking) {
                return null;
            }
            $checkoutContact = (array) data_get($booking->workflow_data, 'checkout_contact', []);
            foreach (['email', 'phone'] as $field) {
                if (filled($checkoutContact[$field] ?? null)) {
                    data_set($bookingContext, "customer.{$field}", $checkoutContact[$field]);
                }
            }

            return [
                'booking' => $booking,
                'context' => $bookingContext,
                'amount_due' => $paymentLink->revision_amount_due ?? $paymentLink->amount_due,
                'original_amount_due' => $paymentLink->amount_due,
                'revision_item_ids' => $paymentLink->revision_item_ids,
                'revision_total' => $paymentLink->revision_total,
                'token' => $token,
                'expires_at' => $paymentLink->expires_at,
                'payment_purpose' => $paymentLink->payment_purpose ?: 'booking_payment',
            ];
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Prepare complete booking context for payment recovery
     * Includes all necessary data to recreate checkout session
     * 
     * @param Booking $booking
     * @return array
     */
    private static function prepareBookingContext(Booking $booking): array
    {
        try {
            // Load related data - use bookingItems instead of items (quotation bookings use bookingItems)
            $booking->load([
                'customer',
                'vehicleGroup',
                'serviceType',
                'bookingItems.vehicleGroup',
                'bookingItems.vehicleClass',
                'bookingItems.serviceType',
                'addons'
            ]);
        } catch (\Exception $e) {
            Log::error('PendingPaymentManager: prepareBookingContext failed to load relationships', [
                'booking_id' => $booking->id ?? null,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        // Safely compute items and addons counts (handle legacy/cart-based structures)
        $itemsCount = 0;
        if (method_exists($booking, 'bookingItems')) {
            $itemsCount = $booking->bookingItems?->count() ?? 0;
        } elseif (!empty($booking->items) && is_array($booking->items)) {
            $itemsCount = count($booking->items);
        }

        $addonsCount = 0;
        if (method_exists($booking, 'addons')) {
            $addonsCount = $booking->addons?->count() ?? 0;
        }

        $addonCharges = (float) ($booking->addons
            ?->reject(fn ($addon) => (bool) ($addon->is_milage ?? false))
            ->sum('amount') ?? 0);
        $extraKmCharges = (float) ($booking->addons
            ?->filter(fn ($addon) => (bool) ($addon->is_milage ?? false))
            ->sum('amount') ?? 0);
        if ($extraKmCharges <= 0 && $booking->bookingItems) {
            foreach ($booking->bookingItems as $item) {
                $metadata = is_array($item->metadata ?? null) ? $item->metadata : [];
                $extraKmCharges += (float) ($metadata['extra_km_total'] ?? 0);

                if (empty($metadata['extra_km_total'])) {
                    $customizations = is_array($item->customizations ?? null) ? $item->customizations : [];
                    foreach ($customizations as $customization) {
                        if (($customization['type'] ?? null) === 'extra_km') {
                            $extraKmCharges += (float) ($customization['total_cost'] ?? ($customization['total'] ?? 0));
                        }
                    }
                }
            }
        }

        $checkoutContact = (array) data_get($booking->workflow_data, 'checkout_contact', []);

        return [
            'booking_id' => $booking->id,
            'booking_number' => $booking->booking_number,
            'customer' => [
                'id' => $booking->customer?->id,
                'name' => $booking->customer?->user?->full_name,
                'email' => $checkoutContact['email'] ?? $booking->customer?->user?->email,
                'phone' => $checkoutContact['phone'] ?? $booking->customer?->user?->phone,
                'address' => $booking->customer?->defaultAddressRecord()?->address,
                'city' => $booking->customer?->defaultAddressRecord()?->city,
                'country' => $booking->customer?->defaultAddressRecord()?->country?->name ?? $booking->customer?->defaultAddressRecord()?->country_name,
                'country_code' => $booking->customer?->defaultAddressRecord()?->country?->code,
                'postal_code' => $booking->customer?->defaultAddressRecord()?->postal_code,
            ],
            'vehicle_group' => [
                'id' => $booking->vehicle_group_id,
                'name' => $booking->vehicleGroup?->name,
            ],
            'service_type' => [
                'id' => $booking->service_type_id,
                'code' => $booking->serviceType?->code,
                'name' => $booking->serviceType?->name,
            ],
            'dates' => [
                'from_date' => $booking->from_date?->toDateString(),
                'to_date' => $booking->to_date?->toDateString(),
                'from_time' => $booking->from_time,
                'to_time' => $booking->to_time,
            ],
            'locations' => [
                'pickup' => is_array($booking->pickup_location) ? $booking->pickup_location : json_decode($booking->pickup_location ?? '{}', true),
                'dropoff' => is_array($booking->dropoff_location) ? $booking->dropoff_location : json_decode($booking->dropoff_location ?? '{}', true),
            ],
            'pricing' => [
                'base_amount' => $booking->base_amount ?? 0,
                'service_fee' => $booking->service_fee ?? 0,
                'tax_amount' => $booking->tax_amount ?? 0,
                'vat_amount' => $booking->vat_amount ?? 0,
                'addon_charges' => $addonCharges,
                'extra_km_charges' => $extraKmCharges,
                'discount_amount' => $booking->discount_amount ?? 0,
                'total_estimated' => $booking->total_estimated ?? $booking->amount_to_pay ?? $booking->quotation_amount ?? $booking->base_amount ?? 0,
                'amount_paid' => $booking->amount_paid ?? 0,
                'currency' => $booking->currency ?? 'LKR',
            ],
            'pricing_snapshot' => is_array($booking->pricing_snapshot) ? $booking->pricing_snapshot : [],
            'items_count' => $itemsCount,
            'booking_items' => $booking->bookingItems->map(function ($item) use ($booking) {
                // Get vehicle group images
                $vehicleGroupImages = [];
                $vehicleGroup = $item->vehicleGroup;
                if ($vehicleGroup && $vehicleGroup->images) {
                    $vehicleGroupImages = is_array($vehicleGroup->images) ? $vehicleGroup->images : [];
                }

                // Process addons data with improved structure
                $addonsData = [];
                if ($item->addons && is_array($item->addons)) {
                    foreach ($item->addons as $addon) {
                        $addonName = $addon['name'] ?? ($addon['label'] ?? ($addon['addon_name'] ?? 'Unknown Add-on'));
                        $addonQty = max(1, (int) ($addon['quantity'] ?? ($addon['qty'] ?? 1)));
                        $addonRate = (float) ($addon['rate'] ?? ($addon['unit_price'] ?? ($addon['price'] ?? ($addon['amount'] ?? 0))));
                        $addonTotal = (float) ($addon['total_price'] ?? ($addon['total'] ?? ($addon['calculated_amount'] ?? ($addon['amount'] ?? ($addonRate * $addonQty)))));

                        if ($addonName && ($addonTotal > 0 || $addonRate > 0)) {
                            $addonsData[] = [
                                'name' => $addonName,
                                'quantity' => $addonQty,
                                'qty' => $addonQty, // Keep both for compatibility
                                'rate' => $addonRate,
                                'unit_price' => $addonRate, // Keep both for compatibility
                                'total_price' => $addonTotal,
                                'total' => $addonTotal, // Keep both for compatibility
                            ];
                        }
                    }
                }

                // Check for extra kilometers in customizations or metadata
                $extraKilometers = 0;
                $extraKmRate = 0;
                $extraKmTotal = 0;

                $customizations = $item->customizations ?? [];
                $metadata = $item->metadata ?? [];

                // Look for extra kilometers in various places
                if (is_array($customizations)) {
                    foreach ($customizations as $customization) {
                        if (isset($customization['type']) && in_array($customization['type'], ['extra_km', 'extra_kilometers', 'additional_km'])) {
                            $extraKilometers = $customization['quantity'] ?? $customization['km'] ?? $customization['value'] ?? 0;
                            $extraKmRate = $customization['rate_per_km'] ?? $customization['rate'] ?? $customization['price_per_km'] ?? 0;
                            $extraKmTotal = $customization['total_cost'] ?? $customization['total'] ?? ($extraKilometers * $extraKmRate);
                            break;
                        }
                    }
                }

                if ($extraKilometers == 0 && is_array($metadata)) {
                    $extraKilometers = $metadata['extra_km'] ?? $metadata['extra_kilometers'] ?? $metadata['additional_km'] ?? 0;
                    $extraKmRate = $metadata['extra_km_rate'] ?? $metadata['km_rate'] ?? 0;
                    $extraKmTotal = $metadata['extra_km_total'] ?? ($extraKilometers * $extraKmRate);
                }

                $distanceDetails = is_array($metadata['distance_details'] ?? null) ? $metadata['distance_details'] : [];
                $outboundKm = $distanceDetails['outbound_distance_km'] ?? null;
                $returnKm = $distanceDetails['return_distance_km'] ?? null;
                $durationDays = max(1, (int) ($item->duration_days ?? 1));
                $freeKmPerDay = $distanceDetails['free_km_per_day'] ?? null;
                $freeKmPerPackage = $distanceDetails['free_km_per_package'] ?? null;
                $allowedTotalKm = $distanceDetails['allowed_total_km'] ?? null;
                $includedTotalKmForExtra = null;
                if ($freeKmPerDay && $durationDays > 1) {
                    $includedTotalKmForExtra = (float) ($allowedTotalKm ?: ($freeKmPerDay * $durationDays));
                } elseif ($freeKmPerPackage) {
                    $includedTotalKmForExtra = (float) $freeKmPerPackage;
                } elseif ($allowedTotalKm) {
                    $includedTotalKmForExtra = (float) $allowedTotalKm;
                }

                $baseTotalKm = null;
                if ($outboundKm && $returnKm) {
                    $baseTotalKm = (float) $outboundKm + (float) $returnKm;
                } elseif (isset($distanceDetails['total_distance'])) {
                    $baseTotalKm = (float) $distanceDetails['total_distance'];
                } elseif (isset($distanceDetails['actual_journey_distance'])) {
                    $baseTotalKm = (float) $distanceDetails['actual_journey_distance'];
                } elseif (isset($distanceDetails['journey_distance'])) {
                    $baseTotalKm = (float) $distanceDetails['journey_distance'];
                }
                $displayBaseTotalKm = $includedTotalKmForExtra ?? $baseTotalKm;

                $bookingCurrency = strtoupper(trim((string) ($booking->currency ?: 'LKR'))) ?: 'LKR';
                $extraKmRateLabel = \App\Helpers\BookingLinkHelper::quotationExtraKmRateLabel(
                    $distanceDetails,
                    $bookingCurrency,
                    $item->vehicle_group_id ? (string) $item->vehicle_group_id : null,
                    $item->service_type_id ? (string) $item->service_type_id : null
                );

                return [
                'id' => (string) $item->id,
                    'is_tour' => !empty($metadata['tour_itinerary_id']),
                    'vehicle_class_name' => data_get($metadata, 'pricing_snapshot.tour_pricing_lock.purchased_class.name')
                        ?: $item->vehicleClass?->name,
                    'tour_days' => $metadata['tour_days_snapshot'] ?? [],
                    'activity_entry_note' => $metadata['activity_entry_note'] ?? null,
                    'vehicle_group' => $item->vehicle_group_name ?? ($item->vehicleGroup?->name ?? 'N/A'),
                    'service_type' => $item->service_type_name ?? ($item->serviceType?->name ?? 'N/A'),
                    'from_date' => $item->from_date?->toDateString(),
                    'to_date' => $item->to_date?->toDateString(),
                    'from_time' => $item->from_time,
                    'to_time' => $item->to_time,
                    'duration_days' => $item->duration_days,
                    'pickup_location' => is_array($item->pickup_location) ? $item->pickup_location : json_decode($item->pickup_location ?? '{}', true),
                    'dropoff_location' => is_array($item->dropoff_location) ? $item->dropoff_location : json_decode($item->dropoff_location ?? '{}', true),
                    'unit_price' => $item->unit_price,
                    'total_price' => $item->total_price,
                    'pricing_breakdown' => is_array($item->pricing_breakdown) ? $item->pricing_breakdown : [],
                    'vehicle_group_images' => $vehicleGroupImages,
                    'addons' => $addonsData,
                    'extra_kilometers' => $extraKilometers,
                    'extra_km_rate' => $extraKmRate,
                    'extra_km_rate_label' => $extraKmRateLabel,
                    'extra_km_total' => $extraKmTotal,
                    'base_total_km' => $baseTotalKm,
                    'display_base_total_km' => $displayBaseTotalKm,
                    'total_km_with_extra' => $extraKilometers > 0 && $displayBaseTotalKm !== null
                        ? $displayBaseTotalKm + (float) $extraKilometers
                        : null,
                ];
            })->toArray(),
            'addons_count' => $addonsCount,
            'payment_method' => $booking->payment_method,
            'payment_status' => $booking->payment_status,
            'booking_status' => $booking->status,
        ];
    }

    /**
     * Invalidate payment link after successful payment
     * 
     * @param string $token
     * @return void
     */
    public static function invalidatePaymentLink(string $token): void
    {
        self::updateLinks(PendingPaymentLink::where('token', $token), [
            'expires_at' => Carbon::now()->subMinute(),
            'invalidated_at' => Carbon::now(),
        ]);
    }

    /** Invalidate every outstanding resume URL after its booking is paid. */
    public static function invalidateLinksForBooking(string $bookingId, ?string $paymentPurpose = null): void
    {
        self::updateLinks(PendingPaymentLink::where('booking_id', $bookingId)->when($paymentPurpose, fn ($query) => $query->where('payment_purpose', $paymentPurpose))->whereNull('invalidated_at'), [
            'expires_at' => Carbon::now()->subMinute(),
            'invalidated_at' => Carbon::now(),
        ]);
    }

    /**
     * Get all active pending payment links for a booking
     * 
     * @param string $bookingId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public static function getActiveLinksForBooking(string $bookingId)
    {
        return PendingPaymentLink::where('booking_id', $bookingId)
            ->where('expires_at', '>', Carbon::now())
            ->get();
    }

    /**
     * Cleanup expired payment links (run via scheduled task)
     * 
     * @return int Number of deleted records
     */
    public static function cleanupExpiredLinks(): int
    {
        $deleted = 0;
        PendingPaymentLink::where('expires_at', '<', Carbon::now())
            ->whereNull('invalidated_at')->chunkById(100, function ($links) use (&$deleted): void {
                foreach ($links as $link) {
                    if ($link->delete()) $deleted++;
                }
            });

        return $deleted;
    }

    private static function updateLinks($query, array $changes): void
    {
        $query->chunkById(100, function ($links) use ($changes): void {
            foreach ($links as $link) $link->update($changes);
        });
    }
}
