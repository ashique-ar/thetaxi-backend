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
    <img class="review-provider-mark__image" src="{{ $reviewLegacyTripadvisorLogoUrl }}" alt="Tripadvisor">
@elseif ($reviewProvider === 'google')
    <span class="review-provider-mark review-provider-mark--google" aria-label="Google">
        <span class="review-provider-mark__google-g">G</span><span>oogle</span>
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
    <img class="review-provider-mark__image" src="{{ $reviewCustomLogoUrl }}" alt="{{ $reviewProviderName }}">
@else
    <span class="review-provider-mark review-provider-mark--custom">{{ $reviewProviderName }}</span>
@endif

@if ($reviewRating !== null)<span class="review-provider-stars review-provider-stars--{{ $reviewProvider }}" role="img" aria-label="{{ number_format($reviewRating, 1) }} out of 5 stars">
    <span aria-hidden="true">★★★★★</span>
    <span class="review-provider-stars__fill" aria-hidden="true" style="width: {{ $reviewRating * 20 }}%">★★★★★</span>
</span>@endif
