@php
    $theme04CmsFooterLinks = \App\Models\FooterLink::bySection('links')->get();
    $theme04ServicesLinks = [];
    $theme04RoutesLinks = [];
    $theme04SupportLinks = [];

    foreach (['services' => 'theme04ServicesLinks', 'routes' => 'theme04RoutesLinks', 'support' => 'theme04SupportLinks'] as $group => $target) {
        for ($index = 1; $index <= 10; $index++) {
            if (!empty($settings["footer_{$group}_link_{$index}_text"]) && !empty($settings["footer_{$group}_link_{$index}_url"])) {
                ${$target}[] = [
                    'text' => $settings["footer_{$group}_link_{$index}_text"],
                    'url' => $settings["footer_{$group}_link_{$index}_url"],
                ];
            }
        }
    }

    $theme04Phone = $settings['company_phone'] ?? '';
    $theme04PhoneHref = preg_replace('/[^0-9+]/', '', $theme04Phone);
    $theme04Whatsapp = $settings['company_whatsapp'] ?? $theme04Phone;
    $theme04WhatsappHref = preg_replace('/[^0-9]/', '', $theme04Whatsapp);
    $theme04Email = $settings['company_email'] ?? '';
    $theme04Brand = $settings['site_name'] ?? $settings['brand_name'] ?? 'Company';
    $theme04AboutPageUrl = !empty($settings['about_page_slug'])
        ? route('cms.show', ['contentType' => 'about', 'content' => $settings['about_page_slug']])
        : route('about');
    $theme04CtaEnabled = filter_var($settings['footer_cta_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $theme04NewsletterEnabled = filter_var($settings['footer_newsletter_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $theme04FooterImage = $settings['footer_cta_image'] ?? null;
    $theme04FooterImageUrl = empty($theme04FooterImage)
        ? assetVersion('assets/img/theme-04-footer-journey.webp')
        : (is_string($theme04FooterImage) && str_starts_with($theme04FooterImage, 'media/')
            ? route('resources.assets', ['path' => $theme04FooterImage])
            : s3_asset($theme04FooterImage));
    $theme04FooterImageService = app(\App\Services\ResponsiveMediaVariantService::class);
    $theme04FooterImageSourcePath = $theme04FooterImageService->sourcePath($theme04FooterImageUrl);
    $theme04FooterImageDimensions = $theme04FooterImageService->dimensions($theme04FooterImageUrl);
    $theme04FooterImageSrcset = $theme04FooterImageSourcePath && !str_starts_with($theme04FooterImageSourcePath, 'assets/')
        ? $theme04FooterImageService->srcset($theme04FooterImageUrl)
        : null;
    $theme04QuickLinks = $theme04RoutesLinks ?: ($theme04SupportLinks ?: [
        ['text' => 'Home', 'url' => route('home')],
        ['text' => 'Our Fleet', 'url' => route('vehicles')],
        ['text' => 'About Us', 'url' => $theme04AboutPageUrl],
        ['text' => 'Contact', 'url' => route('contact')],
    ]);
    $theme04PointToPointEnabled = filter_var(app(\App\Services\WebsiteSettingsService::class)->get('point_to_point_enabled', true), FILTER_VALIDATE_BOOL);
    if (!$theme04PointToPointEnabled) {
        $theme04ServicesLinks = array_values(array_filter($theme04ServicesLinks, static function (array $link): bool {
            return trim(parse_url((string) ($link['url'] ?? ''), PHP_URL_PATH) ?: '', '/') !== 'point-to-point';
        }));
    } elseif ($theme04ServicesLinks === []) {
        $theme04ServicesLinks = [['text' => 'Airport Transfers', 'url' => route('point-to-point')]];
    }
    if (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_driver_management_enabled', true), FILTER_VALIDATE_BOOL)
        && filter_var(app(\App\Services\WebsiteSettingsService::class)->get('driver_form_public_enabled', false), FILTER_VALIDATE_BOOL)) {
        $theme04QuickLinks[] = ['text' => 'Become a Driver', 'url' => route('driver.application')];
    }
@endphp

<footer class="t4-footer">
    @if ($christmasEffectsEnabled ?? false)
        @include('partials.seasonal-accent', ['type' => 't4-footer'])
    @endif
    @if ($theme04CtaEnabled)
        <section class="t4-footer__cta">
            @if ($theme04FooterImageUrl)
                <img
                    class="t4-footer__cta-image"
                    src="{{ $theme04FooterImageUrl }}"
                    @if ($theme04FooterImageSrcset) srcset="{{ $theme04FooterImageSrcset }}" sizes="100vw" @endif
                    @if ($theme04FooterImageDimensions) width="{{ $theme04FooterImageDimensions['width'] }}" height="{{ $theme04FooterImageDimensions['height'] }}" @endif
                    alt=""
                    aria-hidden="true"
                    loading="lazy"
                    decoding="async">
            @endif
            <div class="t4-footer__cta-inner">
                @if ($christmasEffectsEnabled ?? false)
                    @include('partials.seasonal-accent', ['type' => 't4-card', 'variant' => 'footer'])
                @endif
                <div>
                    <span class="t4-footer__eyebrow">{{ $settings['footer_cta_eyebrow'] ?? 'Explore with confidence' }}</span>
                    <h2>{{ $settings['footer_cta_heading'] ?? 'Your Next Journey Starts Here' }}</h2>
                    <p>{{ $settings['footer_cta_description'] ?? 'Premium vehicles. Professional service. Unforgettable experiences.' }}</p>
                    <div class="t4-footer__cta-actions">
                        <a class="t4-footer__book" href="{{ $settings['footer_cta_book_url'] ?? route('home') }}">{{ $settings['footer_cta_book_label'] ?? 'Book Now' }} <span aria-hidden="true">→</span></a>
                        @if ($theme04WhatsappHref !== '')<a class="t4-footer__chat" href="https://wa.me/{{ $theme04WhatsappHref }}"><i class="bi bi-whatsapp" aria-hidden="true"></i> {{ $settings['footer_cta_chat_label'] ?? 'Chat on WhatsApp' }}</a>@endif
                    </div>
                </div>
                @if (!empty($settings['footer_cta_location']))<span class="t4-footer__location"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i> {{ $settings['footer_cta_location'] }}</span>@endif
            </div>
        </section>
    @endif

    <div class="t4-footer__main">
        <div class="t4-footer__brand">
            @if (!empty($settings['logo_footer'] ?? $settings['logo_header'] ?? null))
                <a href="{{ route('home') }}"><img src="{{ s3_asset($settings['logo_footer'] ?? $settings['logo_header']) }}" @if ($logoDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions(s3_asset($settings['logo_footer'] ?? $settings['logo_header']))) width="{{ $logoDimensions['width'] }}" height="{{ $logoDimensions['height'] }}" @endif @if ($logoSrcset = app(\App\Services\ResponsiveMediaVariantService::class)->srcset(s3_asset($settings['logo_footer'] ?? $settings['logo_header']))) srcset="{{ $logoSrcset }}" sizes="210px" @endif alt="{{ $settings['logo_footer_alt'] ?? $theme04Brand }}"></a>
            @endif
            @if (!empty($settings['footer_company_tagline']))<small>{{ $settings['footer_company_tagline'] }}</small>@endif
            <p>{{ ($settings['footer_description'] ?? null) ?: ($settings['site_tagline'] ?? 'Professional transport services') }}</p>
            <ul class="t4-footer__social" aria-label="Social media">
                @foreach ([
                    'social_facebook' => ['Facebook', 'bxl-facebook'],
                    'social_linkedin' => ['LinkedIn', 'bxl-linkedin'],
                    'social_youtube' => ['YouTube', 'bxl-youtube'],
                    'social_instagram' => ['Instagram', 'bxl-instagram-alt'],
                    'social_twitter' => ['X / Twitter', 'bxl-twitter'],
                    'social_tiktok' => ['TikTok', 'bxl-tiktok'],
                ] as $settingKey => [$label, $icon])
                    @if (!empty($settings[$settingKey]))
                        <li><a href="{{ $settings[$settingKey] }}" aria-label="{{ $label }}"><i class="bx {{ $icon }}" aria-hidden="true"></i></a></li>
                    @endif
                @endforeach
            </ul>
        </div>

        @foreach ([
            [$settings['footer_quick_title'] ?? 'Quick Links', $theme04QuickLinks],
            [$settings['footer_services_title'] ?? 'Our Services', $theme04ServicesLinks],
        ] as [$title, $links])
            @if (!empty($links))
                <nav class="t4-footer__links" aria-label="{{ $title }}">
                    <h3>{{ $title }}</h3>
                    <ul>@foreach ($links as $link)<li><a href="{{ $link['url'] }}">{{ $link['text'] }}</a></li>@endforeach</ul>
                </nav>
            @endif
        @endforeach
        @if ($theme04CmsFooterLinks->isNotEmpty())
            <nav class="t4-footer__links" aria-label="Footer links">
                <h3>Links</h3>
                <ul>@foreach ($theme04CmsFooterLinks as $link) @if ($link->full_url)<li><a href="{{ $link->full_url }}" target="{{ $link->target ?? '_self' }}">{{ $link->title }}</a></li>@endif @endforeach</ul>
            </nav>
        @endif

        <div class="t4-footer__contact">
            <h3>{{ $settings['footer_inquiry_heading'] ?? 'Contact Us' }}</h3>
            @if ($theme04PhoneHref !== '')<a href="tel:{{ $theme04PhoneHref }}"><i class="bi bi-telephone" aria-hidden="true"></i>{{ $theme04Phone }}</a>@endif
            @if ($theme04WhatsappHref !== '')<a href="https://wa.me/{{ $theme04WhatsappHref }}"><i class="bi bi-whatsapp" aria-hidden="true"></i>{{ $theme04Whatsapp }}</a>@endif
            @if ($theme04Email !== '')<a href="mailto:{{ $theme04Email }}"><i class="bi bi-envelope" aria-hidden="true"></i>{{ $theme04Email }}</a>@endif
            @php
                $theme04PostalAddressLines = \App\Support\BusinessPostalAddress::displayLines($settings);
            @endphp
            @if ($theme04PostalAddressLines !== [])
                <address class="t4-footer__address">
                    <i class="bi bi-geo-alt" aria-hidden="true"></i>
                    <span class="t4-footer__address-lines">
                        @foreach ($theme04PostalAddressLines as $addressLine)
                            <span>{{ $addressLine }}</span>
                        @endforeach
                    </span>
                </address>
            @elseif (!empty($settings['company_address']))
                <address class="t4-footer__address"><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ $settings['company_address'] }}</address>
            @endif
            @php
                $theme04OpeningHours = \App\Support\BusinessOpeningHours::normalize($settings['business_opening_hours'] ?? null);
            @endphp
            @if ($theme04OpeningHours !== [])
                <section class="t4-footer__hours" aria-label="Office opening hours">
                    <h4>Office hours</h4>
                    <ul>
                        @foreach ($theme04OpeningHours as $period)
                            <li>
                                <span>{{ implode(', ', array_map(static fn ($day) => str_replace('https://schema.org/', '', $day), $period['dayOfWeek'])) }}</span>
                                <span><time datetime="{{ $period['opens'] }}">{{ $period['opens'] }}</time>–<time datetime="{{ $period['closes'] }}">{{ $period['closes'] }}</time></span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
        @if ($theme04NewsletterEnabled)
            <section class="t4-footer__newsletter" aria-labelledby="t4-newsletter-title">
                <h3 id="t4-newsletter-title">{{ $settings['footer_newsletter_heading'] ?? 'Newsletter' }}</h3>
                <p>{{ $settings['footer_newsletter_subheading'] ?? 'Get travel tips, special offers and updates.' }}</p>
                @if (session('newsletter_success'))<p role="status">{{ session('newsletter_success') }}</p>@endif
                @error('email', 'newsletter')<p id="t4-newsletter-email-error" role="alert">{{ $message }}</p>@enderror
                <form action="{{ route('newsletter.subscribe') }}" method="POST">
                    @csrf
                    <label class="visually-hidden" for="t4-newsletter-email">Email address</label>
                    <input id="t4-newsletter-email" type="email" name="email" value="{{ old('email') }}" placeholder="{{ $settings['footer_newsletter_placeholder'] ?? 'Your email address' }}" autocomplete="email" aria-invalid="{{ $errors->newsletter->has('email') ? 'true' : 'false' }}" @if ($errors->newsletter->has('email')) aria-describedby="t4-newsletter-email-error" @endif required>
                    <button type="submit" aria-label="Subscribe to newsletter"><span aria-hidden="true">→</span></button>
                </form>
            </section>
        @endif
    </div>

    <div class="t4-footer__bottom">
        <p>© {{ date('Y') }} <a href="{{ ($settings['footer_copyright_url'] ?? null) ?: route('home') }}">{{ $theme04Brand }}</a>. {{ ($settings['footer_copyright_text'] ?? null) ?: 'All rights reserved.' }}</p>
        <nav aria-label="Legal links"><a href="{{ $settings['footer_privacy_url'] ?? url('/privacy-policy') }}">Privacy Policy</a><a href="{{ $settings['footer_terms_url'] ?? url('/terms-and-conditions') }}">Terms &amp; Conditions</a><a href="{{ route('sitemap') }}">Sitemap</a></nav>
        <p>Designed with <span class="t4-footer__heart" aria-label="love">♥</span> for memorable journeys</p>
        @if ($settings['footer_payment_methods_enabled'] ?? false)
            <ul aria-label="{{ $settings['footer_payment_methods_label'] ?? 'Accepted payment methods' }}">
                @if ($settings['footer_payment_mastercard'] ?? true)<li><img src="{{ asset('assets/img/home1/icon/mastar-card-icon.svg') }}" alt="Mastercard"></li>@endif
                @if ($settings['footer_payment_visa'] ?? true)<li><img src="{{ asset('assets/img/home1/icon/visa-icon.svg') }}" alt="Visa"></li>@endif
                @if ($settings['footer_payment_paypal'] ?? false)<li><img src="{{ asset('assets/img/home1/icon/paypal-icon.svg') }}" alt="PayPal"></li>@endif
                @if ($settings['footer_payment_gpay'] ?? false)<li><img src="{{ asset('assets/img/home1/icon/gpay-icon.svg') }}" alt="Google Pay"></li>@endif
            </ul>
        @endif
    </div>
</footer>
