@php
    $reviewProvider = $provider ?? 'tripadvisor';
    $reviewProviderName = $providerName ?? 'Tripadvisor';
    $reviewCustomLogoUrl = filled($customLogo ?? null) ? s3_asset($customLogo) : null;
    $reviewLegacyTripadvisorLogoUrl = filled($legacyTripadvisorLogo ?? null)
        ? s3_asset($legacyTripadvisorLogo)
        : asset('assets/img/home1/icon/tripadvisor-logo.svg');
    $reviewRating = is_numeric($rating ?? null) ? min(5, max(0, (float) $rating)) : null;
@endphp

@if ($reviewProvider === 'tripadvisor')
    <img class="review-provider-mark__image" src="{{ $reviewLegacyTripadvisorLogoUrl }}" @if (blank($legacyTripadvisorLogo ?? null)) width="135" height="28" @endif alt="Tripadvisor">
@elseif ($reviewProvider === 'google')
    <span class="review-provider-mark review-provider-mark--google" aria-label="Google">
        <svg class="review-provider-mark__google-icon" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#4285F4" d="M43.6 24.5c0-1.4-.1-2.8-.4-4.1H24v7.8h11a9.4 9.4 0 0 1-4.1 6.2v5.1h6.6c3.9-3.6 6.1-8.8 6.1-15z"/><path fill="#34A853" d="M24 44c5.5 0 10.1-1.8 13.5-4.8l-6.6-5.1c-1.8 1.2-4 1.9-6.9 1.9-5.3 0-9.8-3.6-11.4-8.4H5.8v5.3A20 20 0 0 0 24 44z"/><path fill="#FBBC05" d="M12.6 27.6a12 12 0 0 1 0-7.2v-5.3H5.8a20 20 0 0 0 0 17.8l6.8-5.3z"/><path fill="#EA4335" d="M24 12c3 0 5.7 1 7.8 3.1l5.8-5.8C34.1 6.1 29.5 4 24 4A20 20 0 0 0 5.8 15.1l6.8 5.3C14.2 15.6 18.7 12 24 12z"/></svg>
        <span>Google</span>
    </span>
@elseif ($reviewProvider === 'trustpilot')
    <span class="review-provider-mark review-provider-mark--trustpilot" aria-label="Trustpilot">
        <span class="review-provider-mark__trustpilot-star" aria-hidden="true">★</span><span>Trustpilot</span>
    </span>
@elseif ($reviewProvider === 'facebook')
    <span class="review-provider-mark review-provider-mark--facebook" aria-label="Facebook">
        <span class="review-provider-mark__facebook-f" aria-hidden="true">f</span><span>Facebook</span>
    </span>
@elseif ($reviewCustomLogoUrl)
    <span class="review-provider-mark review-provider-mark--custom-logo">
        <img class="review-provider-mark__image" src="{{ $reviewCustomLogoUrl }}" alt="">
        <span>{{ $reviewProviderName }}</span>
    </span>
@else
    <span class="review-provider-mark review-provider-mark--custom">{{ $reviewProviderName }}</span>
@endif

@if ($reviewRating !== null)<span class="review-provider-stars review-provider-stars--{{ $reviewProvider }}" role="img" aria-label="{{ number_format($reviewRating, 1) }} out of 5 stars">
    <span aria-hidden="true">★★★★★</span>
    <span class="review-provider-stars__fill" aria-hidden="true" style="width: {{ $reviewRating * 20 }}%">★★★★★</span>
</span>@endif
