<div class="t4-hub-shell quotation-review-page">
    <div class="container">
        @if (session('error'))
            <div class="alert alert-danger mb-3" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger mb-3" role="alert">Please agree to the offer terms to continue.</div>
        @endif

        {{-- Top Offer Header Hub --}}
        <section class="t4-hub-hero-card">
            <div class="t4-hub-hero-main">
                <span class="t4-pill t4-pill--info">Updated Offer</span>
                <h1 class="t4-hub-title">Review Your Quote</h1>
                <p class="t4-hub-lead">
                    Prepared for <strong>{{ $customerName }}</strong> — check your trip details, choose your preferred vehicle(s), and accept the offer to proceed to payment.
                </p>
            </div>
            <div class="t4-hub-hero-meta">
                <div class="t4-ref-chip">
                    <span class="t4-ref-chip__label">Quote Reference</span>
                    <span class="t4-ref-chip__value">{{ $booking->booking_number ?: $booking->id }}</span>
                </div>
                <div class="t4-validity-pill">
                    <span>Valid until</span>
                    <strong>{{ \Illuminate\Support\Carbon::parse($expiresAt)->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</strong>
                </div>
            </div>
        </section>

        <div class="t4-hub-grid">
            {{-- Left Column: Trips, Vehicle Options & Terms --}}
            <div class="t4-hub-main">
                <section class="t4-hub-card">
                    <div class="t4-hub-card__head">
                        <h2>Trips &amp; Vehicle Choices</h2>
                        <span class="t4-hub-count">{{ count($snapshot['items'] ?? []) }} {{ count($snapshot['items'] ?? []) === 1 ? 'trip' : 'trips' }}</span>
                    </div>
                    <div class="t4-hub-card__body">
                        @forelse (($snapshot['items'] ?? []) as $item)
                            @php $tripIndex = $loop->index; @endphp
                            <article class="quotation-trip-card t4-quote-trip">
                                <div class="t4-quote-trip__head justify-content-between">
                                    <div>
                                        <span class="t4-hub-count mb-1 d-inline-block">Trip {{ $tripIndex + 1 }}</span>
                                        <h3 class="t4-quote-trip__title">{{ ($item['service_name'] ?? '') ?: 'Rental / taxi service' }}</h3>
                                        @if (empty($quotation['options']) && !empty($item['vehicle_group_name']))
                                            <div class="fw-semibold">{{ $item['vehicle_group_name'] }}</div>
                                        @endif
                                        <div class="text-muted small">{{ !empty($item['is_self_driven']) ? 'Self-drive' : 'With driver' }}</div>
                                    </div>
                                    @if (!empty($item['vehicle_image']))
                                        <img src="{{ $item['vehicle_image'] }}" alt="{{ $item['vehicle_group_name'] ?? 'Vehicle' }}" width="112" height="72" class="t4-quote-trip__img">
                                    @endif
                                </div>

                                <div class="t4-route-grid mt-3">
                                    <div class="t4-route-stop t4-route-stop--pickup">
                                        <span class="t4-route-stop__label">Pickup Date &amp; Time</span>
                                        <strong>{{ !empty($item['from_date']) ? \Carbon\Carbon::parse($item['from_date'])->format('M j, Y') : 'Date not set' }} {{ !empty($item['from_time']) ? \Carbon\Carbon::parse($item['from_time'])->format('g:i A') : '' }}</strong>
                                        @if (!empty($item['pickup_label']))
                                            <span>{{ $item['pickup_label'] }}</span>
                                        @endif
                                    </div>
                                    @if (!empty($item['return_date']) || !empty($item['to_date']) || !empty($item['dropoff_label']))
                                        <div class="t4-route-stop">
                                            <span class="t4-route-stop__label">Return Date &amp; Time</span>
                                            @if (!empty($item['return_date']) || !empty($item['to_date']))
                                                <strong>{{ !empty($item['return_date']) ? \Carbon\Carbon::parse($item['return_date'])->format('M j, Y') : \Carbon\Carbon::parse($item['to_date'])->format('M j, Y') }} {{ !empty($item['return_time']) ? \Carbon\Carbon::parse($item['return_time'])->format('g:i A') : (!empty($item['to_time']) ? \Carbon\Carbon::parse($item['to_time'])->format('g:i A') : '') }}</strong>
                                            @endif
                                            @if (!empty($item['dropoff_label']))
                                                <span>{{ $item['dropoff_label'] }}</span>
                                            @endif
                                        </div>
                                    @endif
                                </div>

                                @if (!empty($item['included_km_label']) || !empty($item['extra_km_rate_label']))
                                    <div class="t4-quote-meta-row mt-2">
                                        @if (!empty($item['included_km_label']))
                                            <span><strong>Included distance:</strong> {{ $item['included_km_label'] }}</span>
                                        @endif
                                        @if (!empty($item['extra_km_rate_label']))
                                            <span><strong>Extra KM rate:</strong> {{ $item['extra_km_rate_label'] }}</span>
                                        @endif
                                    </div>
                                @endif

                                @if (empty($quotation['options']))
                                    <div class="t4-quote-single-price mt-3">
                                        <span>Quoted price</span>
                                        <strong>{{ number_format((float) ($item['total_price'] ?? 0), $currencyDigits) }} {{ $currency }}</strong>
                                    </div>
                                @endif

                                @if (!empty($quotationOptions))
                                    <fieldset class="mt-3">
                                        <legend class="t4-fieldset-legend">Choose a vehicle for Trip {{ $tripIndex + 1 }}</legend>
                                        @foreach (($tripOptionGroups[$tripIndex + 1] ?? []) as $choice)
                                            <label class="quotation-vehicle-option t4-vehicle-choice">
                                                <span class="t4-vehicle-choice__main">
                                                    <input type="radio" form="accept-quotation-form"
                                                        name="quotation_trip_vehicle_group[{{ $tripIndex }}]"
                                                        value="{{ $choice['vehicle_group_id'] }}"
                                                        data-trip-index="{{ $tripIndex }}"
                                                        required
                                                        @checked(($defaultGroupIds[$tripIndex] ?? null) === $choice['vehicle_group_id'])>
                                                    <img src="{{ $choice['image'] }}" alt="{{ $choice['vehicle_group_name'] }}" width="80" height="54" class="t4-vehicle-choice__img">
                                                    <span class="quotation-vehicle-option__name">
                                                        <strong class="d-block">{{ $choice['vehicle_group_name'] }}</strong>
                                                        @if (!empty($choice['included_km_label']))
                                                            <small class="d-block text-muted">Included distance: {{ $choice['included_km_label'] }}</small>
                                                        @endif
                                                        @if (!empty($choice['extra_km_rate_label']))
                                                            <small class="d-block text-muted">Extra KM rate: {{ $choice['extra_km_rate_label'] }}</small>
                                                        @endif
                                                    </span>
                                                </span>
                                                <span class="quotation-vehicle-option__price text-end">
                                                    <small class="d-block text-muted">Trip price</small>
                                                    <strong>{{ number_format($choice['price'], $currencyDigits) }} {{ $currency }}</strong>
                                                    @if ($choice['deposit'] > 0)
                                                        <small class="d-block text-muted mt-1">Refundable deposit: {{ number_format($choice['deposit'], $currencyDigits) }} {{ $currency }}</small>
                                                        <small class="d-block fw-semibold">Total incl. deposit: {{ number_format($choice['price'] + $choice['deposit'], $currencyDigits) }} {{ $currency }}</small>
                                                    @endif
                                                </span>
                                            </label>
                                        @endforeach
                                    </fieldset>
                                @endif
                            </article>
                        @empty
                            <p class="text-muted mb-0">Trip details are unavailable for this offer. Please contact us before accepting.</p>
                        @endforelse
                    </div>
                </section>

                <section class="t4-hub-card">
                    <div class="t4-hub-card__head">
                        <h2>Terms for This Offer</h2>
                    </div>
                    <div class="t4-hub-card__body">
                        @forelse ($terms as $term)
                            <article class="quotation-term-card t4-term-box">
                                <div class="d-flex justify-content-between align-items-baseline gap-2 mb-1">
                                    <h4 class="h6 mb-0">{{ $term['title'] }}</h4>
                                    <small class="text-muted">Version {{ ($term['version'] ?? '') ?: 'current at issue' }}</small>
                                </div>
                                <div class="transaction-terms-content">{{ \App\Services\PendingPaymentManager::quotationTermText($term['content']) }}</div>
                            </article>
                        @empty
                            <p class="text-muted mb-0">No additional terms apply to this offer.</p>
                        @endforelse
                    </div>
                </section>
            </div>

            {{-- Right Sticky Sidebar: Total & Acceptance --}}
            <aside class="t4-hub-aside">
                <form id="accept-quotation-form" method="POST" action="{{ route('checkout.quotation-accept', ['token' => $token]) }}" class="t4-hub-card t4-hub-card--accent quotation-acceptance-form">
                    @csrf
                    <input type="hidden" name="terms_hash" value="{{ $termsHash }}">
                    <div class="t4-hub-card__head">
                        <h2>Offer Summary &amp; Acceptance</h2>
                    </div>
                    <div class="t4-hub-card__body">
                        @if (!empty($quotationOptions))
                            <input id="quotation-option-id" type="hidden" name="quotation_option_id" value="{{ $defaultOption['id'] ?? '' }}">
                            <div class="quotation-selected-total t4-due-hero" aria-live="polite">
                                <span>Selected vehicle combination</span>
                                <strong id="quotation-combined-total">{{ number_format((float) data_get($defaultOption, 'totals.total_estimated', 0), $currencyDigits) }} {{ $currency }}</strong>
                                <small class="d-block mt-1 text-muted">Updates automatically as you choose one vehicle for each trip.</small>
                            </div>
                            @error('quotation_option_id')<p class="text-danger small" role="alert">{{ $message }}</p>@enderror
                        @else
                            <div class="t4-due-hero">
                                <span>Due After Acceptance</span>
                                <strong>{{ number_format($amountDue, $currencyDigits) }} {{ $currency }}</strong>
                            </div>
                            <dl class="t4-kv-list mb-3">
                                <div><dt>Total</dt><dd><strong>{{ number_format($total, $currencyDigits) }} {{ $currency }}</strong></dd></div>
                                @if ($amountPaid > 0)
                                    <div><dt>Paid</dt><dd>{{ number_format($amountPaid, $currencyDigits) }} {{ $currency }}</dd></div>
                                @endif
                            </dl>
                            <div class="t4-deposit-wrap mb-3">
                                <x-booking-refundable-deposit :booking="$booking" :currency="$currency" />
                            </div>
                        @endif

                        <label class="t4-accept-check mb-3">
                            <input id="accept-quotation-terms" type="checkbox" name="accept_terms" value="1" required aria-invalid="{{ $errors->has('accept_terms') ? 'true' : 'false' }}" @if ($errors->has('accept_terms')) aria-describedby="accept-quotation-terms-error" @endif>
                            <span>I have reviewed my selected option and the terms above. I accept this offer and understand that I will continue to payment.</span>
                        </label>
                        @error('accept_terms')
                            <p id="accept-quotation-terms-error" class="text-danger small" role="alert">{{ $message }}</p>
                        @enderror

                        <button type="submit" class="btn btn-primary w-100 t4-btn-primary">Accept &amp; Proceed to Payment</button>
                    </div>
                </form>
            </aside>
        </div>

        @if (!empty($quotationOptions))
            <script>
                (() => {
                    const form = document.getElementById('accept-quotation-form');
                    const optionField = document.getElementById('quotation-option-id');
                    const totalLabel = document.getElementById('quotation-combined-total');
                    const submitButton = form?.querySelector('button[type="submit"]');
                    const selectionMap = @json($optionSelectionMap);
                    const tripRadios = [...document.querySelectorAll('[data-trip-index]')];
                    const tripIndexes = [...new Set([...document.querySelectorAll('[data-trip-index]')].map(input => input.dataset.tripIndex))]
                        .sort((a, b) => Number(a) - Number(b));
                    const currency = @json($currency);

                    const updateSelection = () => {
                        const selectedGroups = tripIndexes.map(index =>
                            document.querySelector(`input[name="quotation_trip_vehicle_group[${index}]"]:checked`)?.value
                        );
                        const selectedOption = selectedGroups.every(Boolean)
                            ? selectionMap[selectedGroups.join('|')]
                            : null;
                        optionField.value = selectedOption?.id || '';
                        submitButton.disabled = !selectedOption;
                        if (selectedOption) {
                            totalLabel.textContent = `${Number(selectedOption.total).toFixed(2)} ${currency}`;
                        }
                    };
                    tripRadios.forEach(input => input.addEventListener('change', updateSelection));
                    updateSelection();
                })();
            </script>
        @endif
    </div>
</div>
