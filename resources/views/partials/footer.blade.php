<!-- Footer Section Start-->
<footer class="footer-section">
    <div class="container">
        <div class="footer-contact-wrap">
            <div class="inquiry-area">
                <svg width="36" height="36" viewBox="0 0 36 36" xmlns="http://www.w3.org/2000/svg">
                    <g>
                        <path
                            d="M35.8703 28.2548L33.7795 22.1697C34.7873 20.1094 35.3199 17.8181 35.3235 15.5126C35.3297 11.5039 33.7788 7.71355 30.9563 4.83988C28.1332 1.96565 24.3714 0.347686 20.3636 0.284193C16.2077 0.218522 12.3015 1.79929 9.36472 4.73596C6.53295 7.56766 4.96231 11.3008 4.9126 15.29C2.12162 17.3914 0.474267 20.6676 0.479681 24.167C0.482282 25.8045 0.850861 27.4323 1.54927 28.9043L0.109064 33.0955C-0.138507 33.816 0.0423371 34.5983 0.581071 35.1371C0.960196 35.5162 1.46005 35.7181 1.9741 35.7181C2.19038 35.7181 2.4092 35.6824 2.62259 35.6091L6.81385 34.1688C8.28584 34.8673 9.91365 35.2358 11.5512 35.2384H11.5687C15.1201 35.2383 18.4213 33.5485 20.515 30.6891C22.6938 30.6317 24.8495 30.1043 26.7983 29.1509L32.8835 31.2419C33.1314 31.3274 33.3918 31.3712 33.654 31.3715C34.2649 31.3715 34.8589 31.1316 35.3095 30.6809C35.9497 30.0407 36.1645 29.1111 35.8703 28.2548ZM11.5685 33.0956H11.5545C10.1051 33.0934 8.66574 32.7361 7.39231 32.0624C7.2628 31.9939 7.12062 31.9526 6.97456 31.9412C6.82849 31.9299 6.68164 31.9485 6.54308 31.9961L2.24537 33.4729L3.72214 29.1753C3.76974 29.0367 3.78843 28.8898 3.77703 28.7438C3.76564 28.5977 3.72442 28.4555 3.65591 28.326C2.98217 27.0525 2.62484 25.6132 2.62259 24.1637C2.61901 21.8322 3.52597 19.6224 5.11201 17.9676C5.63007 21.1258 7.13525 24.036 9.46836 26.3277C11.7842 28.6023 14.6953 30.0506 17.8363 30.5241C16.1778 32.1588 13.9421 33.0956 11.5685 33.0956ZM33.7942 29.1656C33.7332 29.2266 33.6609 29.2432 33.5796 29.2152L27.0653 26.9767C26.9268 26.9291 26.7799 26.9104 26.6339 26.9218C26.4878 26.9332 26.3456 26.9744 26.2162 27.043C24.3562 28.0269 22.2544 28.5488 20.1379 28.552H20.1176C13.0257 28.552 7.16774 22.791 7.05538 15.7008C6.99877 12.13 8.35707 8.77401 10.88 6.25112C13.4028 3.72824 16.7593 2.37044 20.3297 2.42669C27.4267 2.53926 33.1917 8.40803 33.1807 15.5092C33.1774 17.6258 32.6556 19.7276 31.6717 21.5875C31.6032 21.717 31.562 21.8592 31.5506 22.0052C31.5392 22.1513 31.5579 22.2981 31.6055 22.4367L33.8439 28.951C33.8718 29.0326 33.8551 29.1048 33.7942 29.1656Z"/>
                        <path
                            d="M26.5002 9.80957H13.7343C13.1426 9.80957 12.6629 10.2893 12.6629 10.881C12.6629 11.4727 13.1426 11.9524 13.7343 11.9524H26.5002C27.092 11.9524 27.5717 11.4727 27.5717 10.881C27.5717 10.2893 27.092 9.80957 26.5002 9.80957ZM26.5002 14.2161H13.7343C13.1426 14.2161 12.6629 14.6959 12.6629 15.2875C12.6629 15.8792 13.1426 16.359 13.7343 16.359H26.5002C27.092 16.359 27.5717 15.8792 27.5717 15.2875C27.5717 14.6959 27.092 14.2161 26.5002 14.2161ZM21.5862 18.6225H13.7342C13.1425 18.6225 12.6628 19.1023 12.6628 19.694C12.6628 20.2857 13.1426 20.7654 13.7342 20.7654H21.5862C22.1779 20.7654 22.6576 20.2856 22.6576 19.694C22.6576 19.1023 22.178 18.6225 21.5862 18.6225Z"/>
                    </g>
                </svg>
                <div class="content">
                    <h6>{{ $settings['footer_inquiry_heading'] ?? 'Need Help Booking?' }}</h6>
                    <span>{{ $settings['footer_inquiry_subheading'] ?? 'Call or message us for quick assistance.' }}</span>
                </div>
            </div>
            <ul class="contact-area">
                <li class="single-contact">
                    <div class="icon">
                        <img src="{{ asset('assets/img/home1/icon/whatsapp-icon2.svg') }}" alt="">
                    </div>
                    <div class="content">
                        <span>{{ $settings['footer_whatsapp_label'] ?? 'WhatsApp' }}</span>
                        <a href="https://wa.me/{{ preg_replace('/[^0-9+]/', '', $settings['company_whatsapp'] ?? $settings['company_phone'] ?? '') }}">{{ $settings['company_whatsapp'] ?? $settings['company_phone'] ?? 'Call us' }}</a>
                    </div>
                </li>
                <li class="single-contact">
                    <div class="icon">
                        <img src="{{ asset('assets/img/home1/icon/mail-icon2.svg') }}" alt="">
                    </div>
                    <div class="content">
                        <span>{{ $settings['footer_email_label'] ?? 'Mail Us' }}</span>
                        <a href="mailto:{{ $settings['company_email'] ?? '' }}">{{ $settings['company_email'] ?? 'Email us' }}</a>
                    </div>
                </li>
                <li class="single-contact">
                    <div class="icon">
                        <img src="{{ asset('assets/img/home1/icon/call-icon.svg') }}" alt="">
                    </div>
                    <div class="content">
                        <span>{{ $settings['footer_phone_label'] ?? 'Call Us' }}</span>
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $settings['company_phone'] ?? '') }}">{{ $settings['company_phone'] ?? 'Call us' }}</a>
                    </div>
                </li>
            </ul>
        </div>
        <svg class="divider" width="1320" height="6" viewBox="0 0 1320 6" xmlns="http://www.w3.org/2000/svg">
            <path
                d="M5 2.5L0 0.113249V5.88675L5 3.5V2.5ZM1315 3.5L1320 5.88675V0.113249L1315 2.5V3.5ZM4.5 3.5H1315.5V2.5H4.5V3.5Z"/>
        </svg>
        <div class="footer-menu-wrap">
            <div class="row gy-md-4 gy-5">
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <div class="footer-logo-and-addition-info">
                        @if (!empty($settings['logo_footer'] ?? $settings['logo_header'] ?? null))
                            <a href="{{ route('home') }}" class="footer-logo">
                                <img src="{{ s3_asset($settings['logo_footer'] ?? $settings['logo_header']) }}" @if ($logoDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions(s3_asset($settings['logo_footer'] ?? $settings['logo_header']))) width="{{ $logoDimensions['width'] }}" height="{{ $logoDimensions['height'] }}" @endif @if ($logoSrcset = app(\App\Services\ResponsiveMediaVariantService::class)->srcset(s3_asset($settings['logo_footer'] ?? $settings['logo_header']))) srcset="{{ $logoSrcset }}" sizes="210px" @endif alt="{{ $settings['logo_footer_alt'] ?? $settings['site_name'] ?? $settings['brand_name'] ?? 'Company' }}">
                            </a>
                        @endif
                        <div class="address-area">
                            <span>{{ $settings['footer_company_tagline'] ?? ($settings['site_tagline'] ?? $settings['brand_tagline'] ?? 'Professional Services') }}</span>
                            @php
                                $footerPostalAddressLines = \App\Support\BusinessPostalAddress::displayLines($settings);
                            @endphp
                            @if ($footerPostalAddressLines !== [])
                                <address class="footer-company-address">
                                    @foreach ($footerPostalAddressLines as $addressLine)
                                        <span>{{ $addressLine }}</span>@if (!$loop->last)<br>@endif
                                    @endforeach
                                </address>
                            @elseif (trim((string) ($settings['company_address'] ?? '')) !== '')
                                <address class="footer-company-address">{{ trim((string) $settings['company_address']) }}</address>
                            @endif
                            @php
                                $footerOpeningHours = \App\Support\BusinessOpeningHours::normalize($settings['business_opening_hours'] ?? null);
                            @endphp
                            @if ($footerOpeningHours !== [])
                                <section class="footer-business-hours" aria-label="Office opening hours">
                                    <span>Office hours</span>
                                    <ul>
                                        @foreach ($footerOpeningHours as $period)
                                            <li>
                                                <span>{{ implode(', ', array_map(static fn ($day) => str_replace('https://schema.org/', '', $day), $period['dayOfWeek'])) }}</span>
                                                <span><time datetime="{{ $period['opens'] }}">{{ $period['opens'] }}</time>–<time datetime="{{ $period['closes'] }}">{{ $period['closes'] }}</time></span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </section>
                            @endif
                        </div>
                        <ul class="social-list">
                            @if($settings['social_facebook'] ?? null)
                            <li><a href="{{ $settings['social_facebook'] }}"><i class="bx bxl-facebook"></i></a></li>
                            @endif
                            @if($settings['social_linkedin'] ?? null)
                            <li><a href="{{ $settings['social_linkedin'] }}"><i class="bx bxl-linkedin"></i></a></li>
                            @endif
                            @if($settings['social_youtube'] ?? null)
                            <li><a href="{{ $settings['social_youtube'] }}"><i class="bx bxl-youtube"></i></a></li>
                            @endif
                            @if($settings['social_instagram'] ?? null)
                            <li><a href="{{ $settings['social_instagram'] }}"><i class="bx bxl-instagram-alt"></i></a></li>
                            @endif
                            @if($settings['social_twitter'] ?? null)
                            <li><a href="{{ $settings['social_twitter'] }}"><i class="bx bxl-twitter"></i></a></li>
                            @endif
                            @if($settings['social_tiktok'] ?? null)
                            <li><a href="{{ $settings['social_tiktok'] }}"><i class="bx bxl-tiktok"></i></a></li>
                            @endif
                            @if(!($settings['social_facebook'] ?? null) && !($settings['social_linkedin'] ?? null) && !($settings['social_youtube'] ?? null) && !($settings['social_instagram'] ?? null))
                            <li><a href="https://www.facebook.com/"><i class="bx bxl-facebook"></i></a></li>
                            <li><a href="https://www.linkedin.com/"><i class="bx bxl-linkedin"></i></a></li>
                            <li><a href="https://www.youtube.com/"><i class="bx bxl-youtube"></i></a></li>
                            <li><a href="https://www.instagram.com/"><i class="bx bxl-instagram-alt"></i></a></li>
                            @endif
                        </ul>
                        <div class="language-area">
                            <div class="language-btn">
                                <div class="icon-and-content">
                                    <svg width="14" height="14" viewBox="0 0 14 14" xmlns="http://www.w3.org/2000/svg">
                                        <g>
                                            <path
                                                d="M7 14C5.13023 14 3.37239 13.2719 2.05023 11.9498C0.728137 10.6276 0 8.86977 0 7C0 5.13023 0.728137 3.37239 2.05023 2.05023C3.37239 0.728137 5.13023 0 7 0C8.86977 0 10.6276 0.728137 11.9498 2.05023C13.2719 3.37239 14 5.13023 14 7C14 8.86977 13.2719 10.6276 11.9498 11.9498C10.6276 13.2719 8.86977 14 7 14ZM7 0.583324C3.46183 0.583324 0.583324 3.46183 0.583324 7C0.583324 10.5382 3.46183 13.4166 7 13.4166C10.5382 13.4166 13.4166 10.5382 13.4166 7C13.4166 3.46183 10.5382 0.583324 7 0.583324Z"/>
                                            <path
                                                d="M7 14C5.90297 14 4.8854 13.2486 4.13468 11.8841C3.41431 10.5747 3.01758 8.84018 3.01758 7C3.01758 5.15982 3.41431 3.42527 4.13468 2.11589C4.8854 0.751433 5.90297 0 7 0C8.09704 0 9.11461 0.751433 9.8653 2.11589C10.5857 3.42527 10.9824 5.15982 10.9824 7C10.9824 8.84018 10.5857 10.5747 9.8653 11.8841C9.11461 13.2486 8.09704 14 7 14ZM7 0.583324C6.12536 0.583324 5.2893 1.22746 4.64579 2.39709C3.97198 3.62179 3.6009 5.25645 3.6009 7C3.6009 8.74355 3.97198 10.3782 4.64576 11.6029C5.28927 12.7725 6.12533 13.4166 6.99998 13.4166C7.87462 13.4166 8.71068 12.7725 9.35419 11.6029C10.028 10.3782 10.3991 8.74355 10.3991 7C10.3991 5.25645 10.028 3.62179 9.35419 2.39709C8.71071 1.22746 7.87462 0.583324 7 0.583324Z"/>
                                            <path
                                                d="M6.99968 13.9573C6.8386 13.9573 6.70801 13.8267 6.70801 13.6657V0.334156C6.70801 0.173074 6.83857 0.0424805 6.99968 0.0424805C7.16077 0.0424805 7.29136 0.173074 7.29136 0.334156V13.6657C7.29136 13.8267 7.16077 13.9573 6.99968 13.9573Z"/>
                                            <path
                                                d="M13.6661 7.29147H0.334644C0.173562 7.29147 0.0429688 7.16088 0.0429688 6.99979C0.0429688 6.83871 0.173562 6.70812 0.334644 6.70812H13.6661C13.8272 6.70812 13.9578 6.83868 13.9578 6.99979C13.9578 7.16088 13.8272 7.29147 13.6661 7.29147ZM12.7022 3.81187H1.29862C1.13754 3.81187 1.00695 3.6813 1.00695 3.52019C1.00695 3.35908 1.13751 3.22852 1.29862 3.22852H12.7022C12.8633 3.22852 12.9939 3.35908 12.9939 3.52019C12.9939 3.6813 12.8632 3.81187 12.7022 3.81187ZM12.7022 10.771H1.29862C1.13754 10.771 1.00695 10.6404 1.00695 10.4794C1.00695 10.3183 1.13751 10.1877 1.29862 10.1877H12.7022C12.8633 10.1877 12.9939 10.3183 12.9939 10.4794C12.9939 10.6404 12.8632 10.771 12.7022 10.771Z"/>
                                        </g>
                                    </svg>
                                    <span>EN</span>
                                </div>
                                <i class="bi bi-caret-down-fill"></i>
                            </div>
                            <ul class="language-list">
                                <li><a href="#"><img src="{{ asset('assets/img/home1/england-flag.png') }}" alt="">English</a></li>
                                <li><a href="#"><img src="{{ asset('assets/img/home1/netherlands-flag.png') }}" alt="">Dutch</a></li>
                                <li><a href="#"><img src="{{ asset('assets/img/home1/japan-flag.png') }}" alt="">Japanese</a></li>
                                <li><a href="#"><img src="{{ asset('assets/img/home1/korea-flag.png') }}" alt="">Korean</a></li>
                                <li><a href="#"><img src="{{ asset('assets/img/home1/china-flag.png') }}" alt="">Chinese</a></li>
                            </ul>
                        </div>
                        {{-- <a href="#"><img src="{{ asset('assets/img/home1/icon/google-play.svg') }}" alt=""></a> --}}
                    </div>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6 d-flex justify-content-md-end">
                    <div class="footer-widget">
                        <div class="widget-title">
                            <h5>{{ $settings['footer_services_title'] ?? 'Our Services' }}</h5>
                        </div>

                        @php
                            $servicesLinks = [];
                            $i = 1;
                            while(isset($settings["footer_services_link_{$i}_text"]) && $settings["footer_services_link_{$i}_text"]) {
                                $servicesLinks[] = [
                                    'text' => $settings["footer_services_link_{$i}_text"],
                                    'url' => $settings["footer_services_link_{$i}_url"] ?? '#'
                                ];
                                $i++;
                            }
                        @endphp

                        @if(!empty($servicesLinks))
                            <ul class="widget-list">
                                @foreach($servicesLinks as $link)
                                    <li><a href="{{ $link['url'] }}">{{ $link['text'] }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6 d-flex justify-content-md-end">
                    <div class="footer-widget">
                        <div class="widget-title">
                            <h5>{{ $settings['footer_routes_title'] ?? 'Popular Routes' }}</h5>
                        </div>

                        @php
                            $routesLinks = [];
                            $i = 1;
                            while(isset($settings["footer_routes_link_{$i}_text"]) && $settings["footer_routes_link_{$i}_text"]) {
                                $routesLinks[] = [
                                    'text' => $settings["footer_routes_link_{$i}_text"],
                                    'url' => $settings["footer_routes_link_{$i}_url"] ?? '#'
                                ];
                                $i++;
                            }
                        @endphp

                        @if(!empty($routesLinks))
                            <ul class="widget-list">
                                @foreach($routesLinks as $link)
                                    <li><a href="{{ $link['url'] }}">{{ $link['text'] }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
                <div class="col-lg-3 col-sm-6 d-flex justify-content-lg-end">
                    <div class="footer-widget">
                        <div class="widget-title">
                            <h5>{{ $settings['footer_support_title'] ?? 'Support' }}</h5>
                        </div>

                        @php
                            $supportLinks = [];
                            $i = 1;
                            while(isset($settings["footer_support_link_{$i}_text"]) && $settings["footer_support_link_{$i}_text"]) {
                                $supportLinks[] = [
                                    'text' => $settings["footer_support_link_{$i}_text"],
                                    'url' => $settings["footer_support_link_{$i}_url"] ?? '#'
                                ];
                                $i++;
                            }
                        @endphp

                        @if(!empty($supportLinks) || (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_driver_management_enabled', true), FILTER_VALIDATE_BOOL) && filter_var(app(\App\Services\WebsiteSettingsService::class)->get('driver_form_public_enabled', false), FILTER_VALIDATE_BOOL)))
                            <ul class="widget-list">
                                @foreach($supportLinks as $link)
                                    <li><a href="{{ $link['url'] }}">{{ $link['text'] }}</a></li>
                                @endforeach
                                @if(filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_driver_management_enabled', true), FILTER_VALIDATE_BOOL) && filter_var(app(\App\Services\WebsiteSettingsService::class)->get('driver_form_public_enabled', false), FILTER_VALIDATE_BOOL))
                                    <li><a href="{{ route('driver.application') }}">Become a Driver</a></li>
                                @endif
                            </ul>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            <div class="container">
                <div class="copyright-and-payment-method-area">
                    <p>{{ $settings['footer_copyright_text'] ?? 'Copyright ' . date('Y')  }} <a href="{{ ($settings['footer_copyright_url'] ?? null) ?: route('home') }}">{{ $settings['site_name'] ?? $settings['brand_name'] ?? 'Company' }}</a> | All Rights Reserved.</p>
                    {{-- <div class="payment-method-area">
                        <span>Accepted Payment Methods :</span>
                        <ul>
                            <li><img src="{{ asset('assets/img/home1/icon/mastar-card-icon.svg') }}" alt="Mastercard"></li>
                            <li><img src="{{ asset('assets/img/home1/icon/visa-icon.svg') }}" alt="Visa"></li>
                            <li><img src="{{ asset('assets/img/home1/icon/paypal-icon.svg') }}" alt="PayPal"></li>
                            <li><img src="{{ asset('assets/img/home1/icon/gpay-icon.svg') }}" alt="Google Pay"></li>
                        </ul>
                    </div> --}}
                </div>
            </div>
        </div>
    </div>
</footer>
<!-- Footer Section End-->


