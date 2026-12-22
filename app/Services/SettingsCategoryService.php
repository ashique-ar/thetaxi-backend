<?php

namespace App\Services;

use App\Models\Currency;
use App\Services\WebsiteSettingsService;

class SettingsCategoryService
{
    protected WebsiteSettingsService $settingsService;
    protected ?array $currencyOptions = null;

    public function __construct(WebsiteSettingsService $settingsService)
    {
        $this->settingsService = $settingsService;
    }

    /**
     * Get all setting categories with their configurations
     */
    public function getAllSettingCategories(): array
    {
        return [
            'general' => $this->getGeneralSettingsConfig(),
            'seo' => $this->getSeoSettingsConfig(),
            'social_media' => $this->getSocialMediaSettingsConfig(),
            'contact' => $this->getContactSettingsConfig(),
            'payment' => $this->getPaymentSettingsConfig(),
            'security' => $this->getSecuritySettingsConfig(),
            'email' => $this->getEmailSettingsConfig(),
            'homepage' => $this->getHomepageSettingsConfig(),
            'header' => $this->getHeaderSettingsConfig(),
            'booking' => $this->getBookingSettingsConfig(),
            'branding' => $this->getBrandingSettingsConfig(),
            'appearance' => $this->getAppearanceSettingsConfig(),
        ];
    }

    public function getHeaderSettingsConfig(): array
    {
        return [
            'title' => 'Header',
            'description' => 'Labels and media shared by every website theme',
            'icon' => 'web_asset',
            'settings' => [
                'header_help_label' => ['label' => 'Help Label', 'type' => 'text'],
                'header_cart_label' => ['label' => 'Cart Label', 'type' => 'text'],
                'header_contact_label' => ['label' => 'Contact Label', 'type' => 'text'],
                'header_menu_label' => ['label' => 'Menu Label', 'type' => 'text'],
                'header_mobile_cart_label' => ['label' => 'Mobile Cart Label', 'type' => 'text'],
                'header_search_placeholder' => ['label' => 'Search Placeholder', 'type' => 'text'],
                'header_quick_search_label' => ['label' => 'Quick Search Label', 'type' => 'text'],
                'header_quick_search_1' => ['label' => 'Quick Search 1', 'type' => 'text'],
                'header_quick_search_2' => ['label' => 'Quick Search 2', 'type' => 'text'],
                'header_quick_search_3' => ['label' => 'Quick Search 3', 'type' => 'text'],
                'header_quick_search_4' => ['label' => 'Quick Search 4', 'type' => 'text'],
                'logo_header' => ['label' => 'Header Logo', 'type' => 'file', 'accept' => 'image/*'],
                'logo_header_alt' => ['label' => 'Header Logo Alt Text', 'type' => 'text'],
                'logo_mobile' => ['label' => 'Mobile Logo', 'type' => 'file', 'accept' => 'image/*'],
                'logo_mobile_alt' => ['label' => 'Mobile Logo Alt Text', 'type' => 'text'],
            ],
        ];
    }

    /**
     * Get general site settings configuration
     */
    public function getGeneralSettingsConfig(): array
    {
        return [
            'title' => 'General Settings',
            'description' => 'Basic website information and configuration',
            'icon' => 'settings',
            'settings' => [
                'site_name' => [
                    'label' => 'Site Name',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => 'Company - Transport Service',
                    'description' => 'The main name of your website'
                ],
                'site_tagline' => [
                    'label' => 'Site Tagline',
                    'type' => 'text',
                    'placeholder' => 'Your Reliable Transportation Partner',
                    'description' => 'A short description of your service'
                ],
                'company_name' => [
                    'label' => 'Company Name',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => 'Company',
                    'description' => 'Official company name'
                ],
                'company_phone' => [
                    'label' => 'Company Phone',
                    'type' => 'tel',
                    'required' => true,
                    'placeholder' => 'Primary company phone',
                    'description' => 'Main contact phone number'
                ],
                'company_whatsapp' => [
                    'label' => 'Company WhatsApp',
                    'type' => 'tel',
                    'placeholder' => 'WhatsApp number if different',
                    'description' => 'WhatsApp/mobile number. Leave blank to use the main company phone.'
                ],
                'company_email' => [
                    'label' => 'Company Email',
                    'type' => 'email',
                    'required' => true,
                    'placeholder' => 'info@example.com',
                    'description' => 'Main contact email address'
                ],
                'company_address' => [
                    'label' => 'Company Address',
                    'type' => 'textarea',
                    'placeholder' => 'Street, city, region, postal code, country',
                    'description' => 'Full company address'
                ],
                'business_address_street' => [
                    'label' => 'Public street address',
                    'type' => 'text',
                    'description' => 'Street address for public pages and structured data. Enter only a confirmed public address.'
                ],
                'business_address_locality' => [
                    'label' => 'Public city or locality',
                    'type' => 'text',
                    'description' => 'City or locality for the public business address.'
                ],
                'business_address_region' => [
                    'label' => 'Public region or state (optional)',
                    'type' => 'text',
                    'description' => 'Region, province, or state for the public business address, if applicable.'
                ],
                'business_address_postal_code' => [
                    'label' => 'Public postal code (optional)',
                    'type' => 'text',
                    'description' => 'Postal code for the public business address, if applicable.'
                ],
                'business_address_country' => [
                    'label' => 'Public address country',
                    'type' => 'text',
                    'description' => 'Country name or ISO country code for the public business address.'
                ],
                'company_website' => [
                    'label' => 'Company Website',
                    'type' => 'url',
                    'placeholder' => 'https://www.example.com',
                    'description' => 'Company website URL'
                ],
                'business_support_24_7' => [
                    'label' => 'Show 24/7 support wording',
                    'type' => 'toggle',
                    'description' => 'When enabled, public pages may describe support as available 24/7. When disabled, the alternate message is shown and booking and contact actions remain available. Enabled by default.'
                ],
                'business_support_offline_text' => [
                    'label' => 'Alternate support message',
                    'type' => 'textarea',
                    'description' => 'Shown in place of availability wording when the setting above is disabled.'
                ],
                'business_opening_hours' => [
                    'label' => 'Public office opening hours',
                    'type' => 'textarea',
                    'placeholder' => '[{"dayOfWeek":["Monday"],"opens":"09:00","closes":"17:00"}]',
                    'description' => 'Optional real office hours, stored in the client settings. Enter a JSON list of weekday time periods in 24-hour HH:MM format, or leave blank. These hours do not change booking, dispatch, or support availability.'
                ],
                'site_timezone' => [
                    'label' => 'Site Timezone',
                    'type' => 'select',
                    'options' => $this->getTimezoneOptions(),
                    'description' => 'Default timezone for the website'
                ],
                'default_currency' => [
                    'label' => 'Default Currency',
                    'type' => 'select',
                    'options' => $this->getCurrencyOptions(),
                    'description' => 'Default currency for pricing'
                ],
                'default_country_code' => [
                    'label' => 'Default Country Code',
                    'type' => 'text',
                    'placeholder' => 'Two-letter ISO country code',
                    'description' => 'Country used for public booking search and default phone country. Leave blank to search worldwide.'
                ]
            ]
        ];
    }

    /**
     * Get SEO settings configuration
     */
    public function getSeoSettingsConfig(): array
    {
        return [
            'title' => 'SEO Settings',
            'description' => 'Search engine optimization configuration',
            'icon' => 'search',
            'settings' => [
                'seo_title_template' => [
                    'label' => 'Title Template',
                    'type' => 'text',
                    'placeholder' => '{page_title} | Company - Transport Service',
                    'description' => 'Template for page titles (use {page_title} placeholder)'
                ],
                'seo_meta_description' => [
                    'label' => 'Default Meta Description',
                    'type' => 'textarea',
                    'placeholder' => 'Describe your services and service area...',
                    'description' => 'Default meta description for pages without specific descriptions'
                ],
                'seo_keywords' => [
                    'label' => 'Site Keywords',
                    'type' => 'textarea',
                    'placeholder' => 'taxi service, car rental, transfer service, service area',
                    'description' => 'Comma-separated keywords for your website'
                ],
                'seo_og_image' => [
                    'label' => 'Default OG Image',
                    'type' => 'file',
                    'accept' => 'image/*',
                    'description' => 'Default image for social media sharing'
                ],
                'seo_twitter_card' => [
                    'label' => 'Twitter Card Type',
                    'type' => 'select',
                    'options' => [
                        'summary' => 'Summary',
                        'summary_large_image' => 'Summary Large Image',
                    ],
                    'description' => 'Twitter card type for social sharing'
                ],
                'seo_indexable' => [
                    'label' => 'Allow Search Engines to Index This Site',
                    'type' => 'toggle',
                    'description' => 'Turn off for staging or private sites. When unset, the server SEO_INDEXABLE value remains the fallback.'
                ],
                'seo_robots_custom_rules' => [
                    'label' => 'Crawler Access Rules',
                    'type' => 'textarea',
                    'placeholder' => "User-agent: CrawlerName\nDisallow: /private-path/",
                    'description' => 'Optional robots.txt groups for specific crawlers. Use User-agent, Allow, and Disallow lines. Search and model-training crawlers can have separate groups. Check the public robots.txt after saving because a server or CDN may override it.'
                ],
                'google_analytics_id' => [
                    'label' => 'Google Analytics ID',
                    'type' => 'text',
                    'placeholder' => 'G-XXXXXXXXXX',
                    'description' => 'Google Analytics measurement ID. If this is also configured in Google Tag Manager, avoid loading it twice.'
                ],
                'google_maps_browser_api_key' => [
                    'label' => 'Google Maps Browser API Key',
                    'type' => 'text',
                    'placeholder' => 'AIza…',
                    'description' => 'Optional browser key for map widgets. Restrict it to this site in Google Cloud. If blank, the server Google Maps key remains the fallback.'
                ],
                'google_analytics_via_tag_manager' => [
                    'label' => 'Google Analytics is managed by Tag Manager',
                    'type' => 'toggle',
                    'description' => 'Turn this on only after the same GA4 ID is set up in the Tag Manager container. This stops the site from loading GA4 directly.'
                ],
                'tracking_consent_required' => [
                    'label' => 'Require consent before tracking',
                    'type' => 'toggle',
                    'description' => 'When enabled, analytics and advertising tags wait for the consent platform to call setWebsiteTrackingConsent({ analytics: true|false, advertising: true|false }). Configure your consent platform and policies before enabling this setting. The site does not show a consent banner or save consent choices.'
                ],
                'google_analytics_contact_events' => [
                    'label' => 'Measure contact link clicks',
                    'type' => 'toggle',
                    'description' => 'Optionally send phone, email, and WhatsApp link clicks to the selected analytics integration. The event includes only the contact method, not the destination address or number.'
                ],
                'google_tag_manager_id' => [
                    'label' => 'Google Tag Manager ID',
                    'type' => 'text',
                    'placeholder' => 'GTM-XXXXXXX',
                    'description' => 'Google Tag Manager container ID. Configure Google Analytics here or directly, but avoid configuring the same measurement ID in both.'
                ],
                'defer_tracking_scripts' => [
                    'label' => 'Load tracking after page content',
                    'type' => 'toggle',
                    'description' => 'Delay analytics, ad, and session replay scripts until the page finishes loading. This can improve the first view; very quick exits may happen before tracking starts.'
                ],
                'google_analytics_booking_events' => [
                    'label' => 'Send booking confirmation events to Google Analytics',
                    'type' => 'toggle',
                    'description' => 'Optional. Sends booking_confirmed after a booking payment succeeds. Check the Tag Manager container first to avoid counting the same booking twice.'
                ],
                'microsoft_clarity_id' => [
                    'label' => 'Microsoft Clarity Project ID',
                    'type' => 'text',
                    'placeholder' => 'Project ID',
                    'description' => 'Optional. Leave blank to disable Microsoft Clarity for this website.'
                ],
                'website_legacy_redirects' => [
                    'label' => 'Legacy URL Redirects',
                    'type' => 'textarea',
                    'placeholder' => '{"/old-page":"/new-page"}',
                    'description' => 'Optional JSON map of old same-site paths to approved same-site targets. Targets may include query parameters or a #section anchor.'
                ],
                'facebook_pixel_id' => [
                    'label' => 'Facebook Pixel ID',
                    'type' => 'text',
                    'placeholder' => '123456789012345',
                    'description' => 'Facebook Pixel ID for tracking'
                ]
            ]
        ];
    }

    /**
     * Get social media settings configuration
     */
    public function getSocialMediaSettingsConfig(): array
    {
        return [
            'title' => 'Social Media',
            'description' => 'Social media links and integration',
            'icon' => 'share',
            'settings' => [
                'social_facebook' => [
                    'label' => 'Facebook URL',
                    'type' => 'url',
                    'placeholder' => 'https://facebook.com/company',
                    'description' => 'Facebook page URL'
                ],
                'social_twitter' => [
                    'label' => 'Twitter URL',
                    'type' => 'url',
                    'placeholder' => 'https://twitter.com/company',
                    'description' => 'Twitter profile URL'
                ],
                'social_instagram' => [
                    'label' => 'Instagram URL',
                    'type' => 'url',
                    'placeholder' => 'https://instagram.com/company',
                    'description' => 'Instagram profile URL'
                ],
                'social_linkedin' => [
                    'label' => 'LinkedIn URL',
                    'type' => 'url',
                    'placeholder' => 'https://linkedin.com/company/company',
                    'description' => 'LinkedIn company page URL'
                ],
                'social_youtube' => [
                    'label' => 'YouTube URL',
                    'type' => 'url',
                    'placeholder' => 'https://youtube.com/@company',
                    'description' => 'YouTube channel URL'
                ],
                'social_tiktok' => [
                    'label' => 'TikTok URL',
                    'type' => 'url',
                    'placeholder' => 'https://tiktok.com/@company',
                    'description' => 'TikTok profile URL'
                ]
            ]
        ];
    }

    /**
     * Get contact settings configuration
     */
    public function getContactSettingsConfig(): array
    {
        return [
            'title' => 'Contact Information',
            'description' => 'Contact details and office information',
            'icon' => 'contact_mail',
            'settings' => [
                'contact_page_title' => [
                    'label' => 'Contact Page Title',
                    'type' => 'text',
                    'placeholder' => 'Contact Us',
                    'description' => 'Title for the contact page'
                ],
                'contact_hero_heading' => [
                    'label' => 'Contact Hero Heading',
                    'type' => 'text',
                    'placeholder' => 'Get in Touch',
                    'description' => 'Main heading on contact page'
                ],
                'contact_address_1_title' => [
                    'label' => 'Office 1 Title',
                    'type' => 'text',
                    'placeholder' => 'Head Office',
                    'description' => 'Title for first office location'
                ],
                'contact_address_1_address' => [
                    'label' => 'Office 1 Address',
                    'type' => 'textarea',
                    'placeholder' => 'Street, city, region, postal code, country',
                    'description' => 'Full address for first office'
                ],
                'contact_address_1_phone' => [
                    'label' => 'Office 1 Phone',
                    'type' => 'tel',
                    'placeholder' => 'Use company phone',
                    'description' => 'Phone number for first office. Leave blank to use the main company phone.'
                ],
                'contact_address_1_email' => [
                    'label' => 'Office 1 Email',
                    'type' => 'email',
                    'placeholder' => 'info@example.com',
                    'description' => 'Email for first office'
                ],
                'contact_address_2_title' => [
                    'label' => 'Office 2 Title',
                    'type' => 'text',
                    'placeholder' => 'Branch Office',
                    'description' => 'Title for second office location'
                ],
                'contact_address_2_address' => [
                    'label' => 'Office 2 Address',
                    'type' => 'textarea',
                    'placeholder' => 'Street, city, region, postal code, country',
                    'description' => 'Full address for second office'
                ],
                'contact_address_2_phone' => [
                    'label' => 'Office 2 Phone',
                    'type' => 'tel',
                    'placeholder' => 'Branch phone',
                    'description' => 'Phone number for second office'
                ],
                'contact_address_2_email' => [
                    'label' => 'Office 2 Email',
                    'type' => 'email',
                    'placeholder' => 'kandy@example.com',
                    'description' => 'Email for second office'
                ],
                'contact_map_latitude' => [
                    'label' => 'Map Latitude',
                    'type' => 'number',
                    'step' => 'any',
                    'placeholder' => '6.9271',
                    'description' => 'Latitude for map center'
                ],
                'contact_map_longitude' => [
                    'label' => 'Map Longitude',
                    'type' => 'number',
                    'step' => 'any',
                    'placeholder' => '79.8612',
                    'description' => 'Longitude for map center'
                ],
                'emergency_contact' => [
                    'label' => '24/7 Emergency Contact',
                    'type' => 'tel',
                    'placeholder' => 'Emergency contact number',
                    'description' => '24-hour emergency contact number'
                ]
            ]
        ];
    }

    /**
     * Get payment settings configuration
     */
    public function getPaymentSettingsConfig(): array
    {
        return [
            'title' => 'Payment Settings',
            'description' => 'Payment methods and gateway configuration',
            'icon' => 'payment',
            'settings' => [
                'payment_online_enabled' => [
                    'label' => 'Online Payments Enabled',
                    'type' => 'toggle',
                    'description' => 'Allow online payments during checkout'
                ],
                'payment_offline_enabled' => [
                    'label' => 'Offline Payments Enabled',
                    'type' => 'toggle',
                    'description' => 'Allow pay-on-check-in payments'
                ],
                'payment_methods_enabled' => [
                    'label' => 'Enabled Payment Methods',
                    'type' => 'checkbox_group',
                    'options' => [
                        'cash' => 'Cash Payment',
                        'bank_transfer' => 'Bank Transfer',
                        'online_banking' => 'Online Banking',
                        'credit_card' => 'Credit Card',
                        'webxpay' => 'WebXPay Gateway'
                    ],
                    'description' => 'Select available payment methods'
                ],
                'webxpay_enabled' => [
                    'label' => 'WebXPay Gateway Enabled',
                    'type' => 'toggle',
                    'description' => 'Enable WebXPay payment gateway'
                ],
                'webxpay_public_key' => [
                    'label' => 'WebXPay Public Key',
                    'type' => 'textarea',
                    'description' => 'RSA public key used for WebXPay encryption'
                ],
                'webxpay_api_url' => [
                    'label' => 'WebXPay API URL',
                    'type' => 'url',
                    'placeholder' => 'https://tokenize.webxpay.com/v1/api',
                    'description' => 'WebXPay token API base URL'
                ],
                'webxpay_api_username' => [
                    'label' => 'WebXPay Merchant API Username',
                    'type' => 'text',
                    'description' => 'API username for merchant authentication and transaction retrieval'
                ],
                'webxpay_api_password' => [
                    'label' => 'WebXPay Merchant API Password',
                    'type' => 'password',
                    'description' => 'API password for merchant authentication and transaction retrieval'
                ],
                'webxpay_merchant_api_url' => [
                    'label' => 'WebXPay Merchant Retrieval API URL',
                    'type' => 'url',
                    'placeholder' => 'https://webxpay.com/index.php?route=api/merchant_api',
                    'description' => 'Merchant API base URL used to reconcile payment status when a callback is delayed or missed'
                ],
                'webxpay_merchant_number' => [
                    'label' => 'WebXPay Merchant Number',
                    'type' => 'text',
                    'description' => 'Merchant number used by WebXPay transaction retrieval authentication'
                ],
                'webxpay_checkout_url' => [
                    'label' => 'WebXPay Checkout URL',
                    'type' => 'url',
                    'placeholder' => 'https://webxpay.com/index.php?route=checkout/billing',
                    'description' => 'WebXPay redirect URL for checkout'
                ],
                'webxpay_return_url' => [
                    'label' => 'WebXPay Return URL',
                    'type' => 'url',
                    'description' => 'Callback URL after payment completion'
                ],
                'webxpay_cancel_url' => [
                    'label' => 'WebXPay Cancel URL',
                    'type' => 'url',
                    'description' => 'Callback URL when the user cancels payment'
                ],
                'webxpay_notify_url' => [
                    'label' => 'WebXPay Notify URL',
                    'type' => 'url',
                    'description' => 'Webhook URL for asynchronous notifications'
                ],
                'webxpay_currency' => [
                    'label' => 'WebXPay Currency',
                    'type' => 'text',
                    'placeholder' => 'ISO 4217 currency code',
                    'description' => 'Currency used for WebXPay transactions'
                ],
                'advance_payment_enabled' => [
                    'label' => 'Advance Payment Required',
                    'type' => 'toggle',
                    'description' => 'Require advance payment for bookings'
                ],
                'advance_payment_percentage' => [
                    'label' => 'Advance Payment Percentage',
                    'type' => 'number',
                    'min' => 0,
                    'max' => 100,
                    'placeholder' => '50',
                    'description' => 'Percentage of total amount required as advance'
                ],
                'advance_payment_min_amount' => [
                    'label' => 'Advance Payment Minimum Amount',
                    'type' => 'number',
                    'min' => 0,
                    'placeholder' => '1000',
                    'description' => 'Minimum advance payment amount'
                ],
                'service_fee_enabled' => [
                    'label' => 'Service Fee Enabled',
                    'type' => 'toggle',
                    'description' => 'Add service fee to bookings'
                ],
                'service_fee_type' => [
                    'label' => 'Service Fee Type',
                    'type' => 'select',
                    'options' => [
                        'fixed' => 'Fixed',
                        'percentage' => 'Percentage',
                    ],
                    'description' => 'How the service fee is calculated'
                ],
                'service_fee_amount' => [
                    'label' => 'Service Fee Amount',
                    'type' => 'number',
                    'step' => '0.01',
                    'placeholder' => '0.00',
                    'description' => 'Fixed service fee amount'
                ],
                'service_fee_min_amount' => [
                    'label' => 'Service Fee Minimum',
                    'type' => 'number',
                    'step' => '0.01',
                    'placeholder' => '0.00',
                    'description' => 'Minimum service fee amount'
                ],
                'service_fee_max_amount' => [
                    'label' => 'Service Fee Maximum',
                    'type' => 'number',
                    'step' => '0.01',
                    'placeholder' => '0.00',
                    'description' => 'Maximum service fee amount (leave blank for no limit)'
                ],
                'tax_enabled' => [
                    'label' => 'Tax Enabled',
                    'type' => 'toggle',
                    'description' => 'Apply the configured tax'
                ],
                'tax_rate' => [
                    'label' => 'Tax Rate (%)',
                    'type' => 'number',
                    'step' => '0.001',
                    'placeholder' => '0',
                    'description' => 'Tax rate as percentage'
                ],
                'tax_label' => [
                    'label' => 'Tax Label',
                    'type' => 'text',
                    'placeholder' => 'Tax',
                    'description' => 'Label shown for tax on invoices'
                ],
                'tax_description' => [
                    'label' => 'Tax Description',
                    'type' => 'textarea',
                    'placeholder' => 'Tax applied to booking',
                    'description' => 'Description for tax'
                ],
                'vat_enabled' => [
                    'label' => 'VAT Enabled',
                    'type' => 'toggle',
                    'description' => 'Apply Value Added Tax'
                ],
                'vat_rate' => [
                    'label' => 'VAT Rate (%)',
                    'type' => 'number',
                    'step' => '0.1',
                    'placeholder' => '18.0',
                    'description' => 'VAT rate as percentage'
                ],
                'vat_label' => [
                    'label' => 'VAT Label',
                    'type' => 'text',
                    'placeholder' => 'VAT',
                    'description' => 'Label shown for VAT on invoices'
                ],
                'vat_description' => [
                    'label' => 'VAT Description',
                    'type' => 'textarea',
                    'placeholder' => 'Value Added Tax',
                    'description' => 'Description for VAT'
                ],
                'vat_applies_to_service_fee' => [
                    'label' => 'VAT Applies to Service Fee',
                    'type' => 'toggle',
                    'description' => 'Include service fee in VAT calculation'
                ]
            ]
        ];
    }

    /**
     * Get security settings configuration
     */
    public function getSecuritySettingsConfig(): array
    {
        return [
            'title' => 'Security Settings',
            'description' => 'Website security and privacy configuration',
            'icon' => 'security',
            'settings' => [
                'ssl_force' => [
                    'label' => 'Force HTTPS',
                    'type' => 'toggle',
                    'description' => 'Redirect all HTTP traffic to HTTPS'
                ],
                'security_headers_enabled' => [
                    'label' => 'Security Headers',
                    'type' => 'toggle',
                    'description' => 'Enable security headers (HSTS, CSP, etc.)'
                ],
                'content_security_policy' => [
                    'label' => 'Content Security Policy',
                    'type' => 'textarea',
                    'placeholder' => "default-src 'self'; script-src 'self' 'unsafe-inline';",
                    'description' => 'CSP header content'
                ],
                'content_security_policy_report_only' => [
                    'label' => 'Test Content Security Policy first',
                    'type' => 'toggle',
                    'description' => 'Send the policy as a warning only while checking the site in a browser.'
                ],
                'rate_limiting_enabled' => [
                    'label' => 'API Rate Limiting',
                    'type' => 'toggle',
                    'description' => 'Enable rate limiting for API endpoints'
                ],
                'rate_limit_per_minute' => [
                    'label' => 'Rate Limit (per minute)',
                    'type' => 'number',
                    'placeholder' => '60',
                    'description' => 'Maximum requests per minute per IP'
                ],
                'maintenance_mode' => [
                    'label' => 'Maintenance Mode',
                    'type' => 'toggle',
                    'description' => 'Enable maintenance mode'
                ],
                'maintenance_message' => [
                    'label' => 'Maintenance Message',
                    'type' => 'textarea',
                    'placeholder' => 'We are currently performing scheduled maintenance...',
                    'description' => 'Message displayed during maintenance'
                ]
            ]
        ];
    }

    /**
     * Get email settings configuration
     */
    public function getEmailSettingsConfig(): array
    {
        return [
            'title' => 'Email Settings',
            'description' => 'Email configuration and templates',
            'icon' => 'email',
            'settings' => [
                'mail_from_name' => [
                    'label' => 'From Name',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => 'Company Support',
                    'description' => 'Name used in outgoing emails'
                ],
                'mail_from_address' => [
                    'label' => 'From Email',
                    'type' => 'email',
                    'required' => true,
                    'placeholder' => 'noreply@example.com',
                    'description' => 'Email address used for outgoing emails'
                ],
                'booking_confirmation_enabled' => [
                    'label' => 'Booking Confirmation Emails',
                    'type' => 'toggle',
                    'description' => 'Send confirmation emails for bookings'
                ],
                'booking_reminder_enabled' => [
                    'label' => 'Booking Reminder Emails',
                    'type' => 'toggle',
                    'description' => 'Send reminder emails before booking date'
                ],
                'contact_form_notification' => [
                    'label' => 'Contact Form Notifications',
                    'type' => 'email',
                    'placeholder' => 'admin@example.com',
                    'description' => 'Email to receive contact form submissions'
                ],
                'email_footer_text' => [
                    'label' => 'Email Footer Text',
                    'type' => 'textarea',
                    'placeholder' => 'Thank you for choosing us. Safe travels!',
                    'description' => 'Text to include in email footers'
                ],
                'email_header_subtitle' => [
                    'label' => 'Email Header Subtitle',
                    'type' => 'text',
                    'placeholder' => 'Premium Taxi Service',
                    'description' => 'Tagline shown under the company name in the email header'
                ]
            ]
        ];
    }

    /**
     * Get homepage settings configuration
     */
    public function getHomepageSettingsConfig(): array
    {
        return [
            'title' => 'Homepage Content',
            'description' => 'Homepage sections and content management',
            'icon' => 'home',
            'settings' => [
                'banner_heading' => [
                    'label' => 'Banner Heading',
                    'type' => 'text',
                    'placeholder' => 'All-in-one Travel Booking',
                    'description' => 'Fallback heading used when a hero slide has no heading'
                ],
                'banner_subheading' => [
                    'label' => 'Banner Subheading',
                    'type' => 'text',
                    'placeholder' => 'Best travel agency in world-wide & achieve',
                    'description' => 'Fallback description used when a hero slide has no description'
                ],
                'search_hero_image' => [
                    'label' => 'Vehicle Search Hero Image',
                    'type' => 'file',
                    'accept' => 'image/*',
                    'description' => 'Banner image displayed above vehicle search results'
                ],
                'homepage_breadcrumb_image' => [
                    'label' => 'Default Inner Page Banner Image',
                    'type' => 'file',
                    'accept' => 'image/*',
                    'description' => 'Fallback banner used on fleet and CMS listing pages'
                ],
                'about_section_title' => [
                    'label' => 'About Section Title',
                    'type' => 'text',
                    'placeholder' => 'Why Choose Us',
                    'description' => 'Title for about section on homepage'
                ],
                'about_section_description' => [
                    'label' => 'About Section Description',
                    'type' => 'textarea',
                    'placeholder' => 'We provide reliable and comfortable transportation...',
                    'description' => 'Description for about section'
                ],
                'features_section_title' => [
                    'label' => 'Features Section Title',
                    'type' => 'text',
                    'placeholder' => 'Our Services',
                    'description' => 'Title for features section'
                ],
                'testimonials_section_title' => [
                    'label' => 'Testimonials Section Title',
                    'type' => 'text',
                    'placeholder' => 'What Our Clients Say',
                    'description' => 'Title for testimonials section'
                ]
            ]
        ];
    }

    /**
     * Get booking settings configuration
     */
    public function getBookingSettingsConfig(): array
    {
        return [
            'title' => 'Booking Settings',
            'description' => 'Booking system configuration and rules',
            'icon' => 'event_seat',
            'settings' => [
                'booking_base_currency' => [
                    'label' => 'Booking Base Currency',
                    'type' => 'select',
                    'options' => $this->getCurrencyOptions(),
                    'description' => 'Base currency for booking calculations'
                ],
                'booking_advance_hours' => [
                    'label' => 'Minimum Advance Booking (hours)',
                    'type' => 'number',
                    'placeholder' => '2',
                    'description' => 'Minimum hours in advance for booking'
                ],
                'customer_portal_booking_advance_hours' => [
                    'label' => 'Customer Portal Minimum Advance (hours)',
                    'type' => 'number',
                    'placeholder' => '6',
                    'description' => 'Minimum notice required for customer portal booking requests'
                ],
                'corporate_portal_booking_advance_hours' => [
                    'label' => 'Corporate Portal Minimum Advance (hours)',
                    'type' => 'number',
                    'placeholder' => '6',
                    'description' => 'Minimum notice required for corporate portal booking requests'
                ],
                'booking_notice_html' => [
                    'label' => 'Public Booking Notice',
                    'type' => 'textarea',
                    'placeholder' => 'Booking Notice: Bookings must be made at least <strong>4 hours</strong> in advance.',
                    'description' => 'Shown below the public booking form. Supports basic formatting and tel: links.'
                ],
                'booking_confirmation_cc_creator' => [
                    'label' => 'CC Creator on Booking and Quotation Emails',
                    'type' => 'toggle',
                    'description' => 'Copy the user who created the booking or quotation when a customer email is sent.'
                ],
                'booking_create_default_send_sms' => [
                    'label' => 'Default SMS on Create Booking',
                    'type' => 'toggle',
                    'description' => 'Tick the Send SMS notification checkbox by default when creating or quoting a booking.'
                ],
                'booking_create_default_send_email' => [
                    'label' => 'Default Email on Create Booking',
                    'type' => 'toggle',
                    'description' => 'Tick the Send email notification checkbox by default when creating or quoting a booking.'
                ],
                // Service visibility toggles
                'enable_airport_transfers' => [
                    'label' => 'Enable Airport Transfers',
                    'type' => 'toggle',
                    'description' => 'Show Airport Transfers search form on public booking widget'
                ],
                'enable_ride_now' => [
                    'label' => 'Enable Drop & Pickup (Ride Now)',
                    'type' => 'toggle',
                    'description' => 'Show Drop & Pickup search form on public booking widget'
                ],
                'fleet_page_enabled' => [
                    'label' => 'Enable Vehicle Fleet Page',
                    'type' => 'toggle',
                    'description' => 'Show the public Vehicle Fleet page (/fleet) listing opted-in vehicle groups'
                ],
                'enable_day_rental' => [
                    'label' => 'Enable Day Rental',
                    'type' => 'toggle',
                    'description' => 'Show Day Rental search form on public booking widget'
                ],
                'enable_selfdrive' => [
                    'label' => 'Enable Self Drive',
                    'type' => 'toggle',
                    'description' => 'Enable Self Drive service tab/form'
                ],
                'enable_with_drive' => [
                    'label' => 'Enable With Driver',
                    'type' => 'toggle',
                    'description' => 'Enable With Driver service tab/form'
                ],
                'enable_wedding' => [
                    'label' => 'Enable Wedding',
                    'type' => 'toggle',
                    'description' => 'Enable Wedding service tab/form'
                ],
                'enable_corporate' => [
                    'label' => 'Enable Corporate Transport',
                    'type' => 'toggle',
                    'description' => 'Enable Corporate Transport service tab/form'
                ],
                'tour_ai_itinerary_enabled' => [
                    'label' => 'AI Tour Itinerary Suggestions',
                    'type' => 'toggle',
                    'description' => 'Let customers request an editable itinerary draft based only on published tour places. Customers review the draft before applying it; manual planning remains available.',
                ],
                'tour_round_trip_default' => [
                    'label' => 'Require Tour to Return to Start',
                    'type' => 'toggle',
                    'description' => 'Lock the final day finish location to the tour start. When disabled, customers can choose the final finish location.',
                ],
                'show_return_trip_toggle' => [
                    'label' => 'Show Return Trip Toggle',
                    'type' => 'toggle',
                    'description' => 'Show/Hide "Add Return Trip" option in rentals'
                ],
                'include_garage_distance_in_pricing' => [
                    'label' => 'Include Garage Distance in Pricing',
                    'type' => 'toggle',
                    'description' => 'When enabled, pricing includes distance from garage to pickup and dropoff to garage (garage-to-garage). When disabled, only the journey distance is used for pricing calculations.'
                ],
                'assignment_enable_qc_stage' => [
                    'label' => 'Enable QC Stage in Assignment Flow',
                    'type' => 'toggle',
                    'description' => 'When enabled, Assignment Management includes QC/Inspection after return. Requires Vehicle Return Management.'
                ],
                'assignment_enable_maintenance_stage' => [
                    'label' => 'Enable Maintenance Stage in Assignment Flow',
                    'type' => 'toggle',
                    'description' => 'When enabled, Assignment Management shows the Maintenance stage/tab.'
                ],
                'booking_max_days' => [
                    'label' => 'Maximum Advance Booking (days)',
                    'type' => 'number',
                    'placeholder' => '365',
                    'description' => 'Maximum days in advance for booking'
                ],
                'cancellation_allowed' => [
                    'label' => 'Cancellation Allowed',
                    'type' => 'toggle',
                    'description' => 'Allow customers to cancel bookings'
                ],
                'cancellation_hours' => [
                    'label' => 'Cancellation Window (hours)',
                    'type' => 'number',
                    'placeholder' => '24',
                    'description' => 'Hours before trip when cancellation is allowed'
                ],
                'auto_dispatch_enabled' => [
                    'label' => 'Auto Dispatch',
                    'type' => 'toggle',
                    'description' => 'Automatically assign vehicles to bookings'
                ],
                'guest_booking_enabled' => [
                    'label' => 'Guest Booking',
                    'type' => 'toggle',
                    'description' => 'Allow bookings without account registration'
                ],
                'checkout_returning_customer_lookup_enabled' => [
                    'label' => 'Returning Customer Verification',
                    'type' => 'toggle',
                    'description' => 'Let returning customers verify one contact method before the booking form to load saved details'
                ],
                'checkout_customer_verification_resend_seconds' => [
                    'label' => 'Verification Code Resend Delay (seconds)',
                    'type' => 'number',
                    'min' => 30,
                    'max' => 600,
                    'description' => 'Wait this long before another email or mobile verification code can be requested.'
                ],
                'feature_corporate_management_enabled' => [
                    'label' => 'Corporate Management',
                    'type' => 'toggle',
                    'description' => 'Enable corporate accounts, corporate portal, employees, departments, approvals, and staff transport features. Disabled by default.'
                ],
                'feature_vehicle_return_management_enabled' => [
                    'label' => 'Vehicle Return Management',
                    'type' => 'toggle',
                    'description' => 'Enable rental return processing and post-return workflows. Leave disabled for taxi or trip-based businesses that complete directly after service. Disabled by default.'
                ],
                'feature_gate_pass_enabled' => ['label' => 'Gate Pass Control', 'type' => 'toggle', 'description' => 'Require an approved gate pass before a controlled vehicle departure. Disabled by default.'],
                'gate_pass_approval_required' => ['label' => 'Gate Pass Approval Required', 'type' => 'toggle', 'description' => 'Require manager approval before security may release a vehicle.'],
                'gate_pass_return_inspection_required' => ['label' => 'Gate Pass Return Inspection', 'type' => 'toggle', 'description' => 'Require security to record a return condition check before closing a pass.'],
                'gate_pass_odometer_required' => ['label' => 'Gate Pass Odometer Required', 'type' => 'toggle', 'description' => 'Require odometer readings at vehicle exit and return.'],
                'gate_pass_photo_required_for_exceptions' => ['label' => 'Require Photos for Gate Pass Exceptions', 'type' => 'toggle', 'description' => 'Require a photo attachment before a damage or return exception can be submitted.'],
                'feature_hr_management_enabled' => [
                    'label' => 'HR Management',
                    'type' => 'toggle',
                    'description' => 'Enable or disable the complete HR module.'
                ],
                'feature_hr_attendance_ingestion_enabled' => [
                    'label' => 'Hikvision Attendance Ingestion',
                    'type' => 'toggle',
                    'description' => 'Allow signed attendance connectors to submit raw attendance events after HR, privacy, and site approval.'
                ],
                'feature_sales_management_enabled' => [
                    'label' => 'Sales Management',
                    'type' => 'toggle',
                    'description' => 'Enable or disable the complete Sales module.'
                ],
                'feature_respond_io_enabled' => [
                    'label' => 'Respond.io Leads', 'type' => 'toggle',
                    'description' => 'Show and enable the Respond.io lead integration.'
                ],
                'feature_3cx_enabled' => [
                    'label' => '3CX Call Centre', 'type' => 'toggle',
                    'description' => 'Show and enable the 3CX call centre integration.'
                ],
                'feature_driver_management_enabled' => [
                    'label' => 'Driver Management',
                    'type' => 'toggle',
                    'description' => 'Enable driver operations, APIs, and tracking.'
                ],
                'driver_form_public_enabled' => [
                    'label' => 'Driver Form available for public website',
                    'type' => 'toggle',
                    'description' => 'Show a driver application form on the public website.'
                ]
            ]
        ];
    }

    /**
     * Get appearance settings configuration
     */
    public function getAppearanceSettingsConfig(): array
    {
        return [
            'title' => 'Appearance',
            'description' => 'Website theme and visual settings',
            'icon' => 'palette',
            'settings' => [
                'primary_color' => [
                    'label' => 'Primary Color',
                    'type' => 'color',
                    'placeholder' => '#BF2629',
                    'description' => 'Main theme color for the website'
                ],
                'secondary_color' => [
                    'label' => 'Secondary Color',
                    'type' => 'color',
                    'placeholder' => '#717171',
                    'description' => 'Secondary theme color'
                ],
                'logo_header' => [
                    'label' => 'Header Logo',
                    'type' => 'file',
                    'accept' => 'image/*',
                    'description' => 'Logo displayed in website header'
                ],
                'logo_footer' => [
                    'label' => 'Footer Logo',
                    'type' => 'file',
                    'accept' => 'image/*',
                    'description' => 'Logo displayed in website footer'
                ],
                'favicon' => [
                    'label' => 'Favicon',
                    'type' => 'file',
                    'accept' => '.ico,image/*',
                    'description' => 'Website favicon (16x16 or 32x32 pixels)'
                ],
                'cms_content_placeholder_image' => [
                    'label' => 'CMS Placeholder Image',
                    'type' => 'file',
                    'accept' => 'image/*',
                    'description' => 'Fallback image shown for CMS content without a thumbnail or featured image'
                ]
            ]
        ];
    }

    /**
     * Get white-label branding settings configuration
     */
    public function getBrandingSettingsConfig(): array
    {
        return [
            'title' => 'Branding',
            'description' => 'Portal logos, brand identity, and theme colors',
            'icon' => 'brush',
            'settings' => [
                'brand_name' => [
                    'label' => 'Brand Name',
                    'type' => 'text',
                    'placeholder' => 'The Taxi',
                    'description' => 'Customer-facing brand name'
                ],
                'brand_tagline' => [
                    'label' => 'Brand Tagline',
                    'type' => 'text',
                    'placeholder' => 'Your Trusted Transport Partner',
                    'description' => 'Short brand message shown in portal and auth screens'
                ],
                'brand_short_name' => [
                    'label' => 'Brand Short Name',
                    'type' => 'text',
                    'placeholder' => 'The Taxi',
                    'description' => 'Short display name for compact spaces'
                ],
                'portal_title' => [
                    'label' => 'Portal Title',
                    'type' => 'text',
                    'placeholder' => 'The Taxi | Portal',
                    'description' => 'Browser title for the portal'
                ],
                'brand_logo_primary' => [
                    'label' => 'Primary Logo',
                    'type' => 'file',
                    'accept' => 'image/*',
                    'description' => 'Main brand logo'
                ],
                'brand_logo_secondary' => [
                    'label' => 'Secondary Logo',
                    'type' => 'file',
                    'accept' => 'image/*',
                    'description' => 'Logo variant for dark or alternate backgrounds'
                ],
                'brand_logo_icon' => [
                    'label' => 'Logo Icon',
                    'type' => 'file',
                    'accept' => 'image/*',
                    'description' => 'Compact logo or icon'
                ],
                'brand_favicon' => [
                    'label' => 'Favicon',
                    'type' => 'file',
                    'accept' => '.ico,image/*',
                    'description' => 'Browser favicon'
                ],
                'portal_logo' => [
                    'label' => 'Portal Logo',
                    'type' => 'file',
                    'accept' => 'image/*',
                    'description' => 'Logo used in portal loading, auth, and dashboard screens'
                ],
                'brand_color_primary' => [
                    'label' => 'Primary Color',
                    'type' => 'color',
                    'placeholder' => '#BF2629',
                    'description' => 'Main portal action color'
                ],
                'brand_color_primary_light' => [
                    'label' => 'Primary Light Color',
                    'type' => 'color',
                    'placeholder' => '#F4E2E2',
                    'description' => 'Light primary shade'
                ],
                'brand_color_primary_dark' => [
                    'label' => 'Primary Dark Color',
                    'type' => 'color',
                    'placeholder' => '#891318',
                    'description' => 'Dark primary shade'
                ],
                'brand_color_secondary' => [
                    'label' => 'Secondary Color',
                    'type' => 'color',
                    'placeholder' => '#717171',
                    'description' => 'Secondary/accent portal color'
                ],
                'brand_color_secondary_light' => [
                    'label' => 'Secondary Light Color',
                    'type' => 'color',
                    'placeholder' => '#E5E5E5',
                    'description' => 'Light secondary shade'
                ],
                'brand_color_secondary_dark' => [
                    'label' => 'Secondary Dark Color',
                    'type' => 'color',
                    'placeholder' => '#404040',
                    'description' => 'Dark secondary shade'
                ],
                'brand_color_accent' => [
                    'label' => 'Accent Color',
                    'type' => 'color',
                    'placeholder' => '#FFFFFF',
                    'description' => 'Additional brand accent color'
                ],
                'brand_color_accent_light' => [
                    'label' => 'Accent Light Color',
                    'type' => 'color',
                    'placeholder' => '#FFFFFF',
                    'description' => 'Light accent shade'
                ],
                'brand_color_accent_dark' => [
                    'label' => 'Accent Dark Color',
                    'type' => 'color',
                    'placeholder' => '#F5F5F5',
                    'description' => 'Dark accent shade'
                ],
                'portal_theme' => [
                    'label' => 'Portal Theme',
                    'type' => 'select',
                    'options' => [
                        'theme-brand' => 'Brand',
                        'theme-default' => 'Default',
                        'theme-casons' => 'Customer Brand (legacy)',
                        'theme-teal' => 'Teal',
                        'theme-rose' => 'Rose',
                        'theme-purple' => 'Purple',
                        'theme-amber' => 'Amber',
                    ],
                    'description' => 'Base portal theme class'
                ],
                'portal_scheme' => [
                    'label' => 'Portal Scheme',
                    'type' => 'select',
                    'options' => [
                        'light' => 'Light',
                        'dark' => 'Dark',
                        'auto' => 'Auto',
                    ],
                    'description' => 'Light, dark, or operating-system driven portal scheme'
                ],
                'portal_sidebar_appearance' => [
                    'label' => 'Sidebar Appearance',
                    'type' => 'select',
                    'options' => [
                        'default' => 'Default',
                        'dense' => 'Dense',
                        'thin' => 'Thin',
                        'compact' => 'Compact',
                    ],
                    'description' => 'Sidebar density and label behavior'
                ],
                'portal_sidebar_style' => [
                    'label' => 'Sidebar Style',
                    'type' => 'select',
                    'options' => [
                        'dark' => 'Dark',
                        'light' => 'Light',
                        'brand' => 'Brand Color',
                    ],
                    'description' => 'Sidebar background style'
                ],
                'footer_copyright_text' => [
                    'label' => 'Footer Copyright Text',
                    'type' => 'text',
                    'placeholder' => 'The Taxi. All rights reserved.',
                    'description' => 'Text shown with the company name in the website footer'
                ],
                'footer_copyright_url' => [
                    'label' => 'Footer Copyright Link',
                    'type' => 'url',
                    'placeholder' => 'https://example.com',
                    'description' => 'Destination for the company name in the website footer; blank links to the home page'
                ],
                'footer_company_name' => [
                    'label' => 'Footer Company Name',
                    'type' => 'text',
                    'placeholder' => 'The Taxi',
                    'description' => 'Company name shown in portal footer'
                ],
            ]
        ];
    }

    /**
     * Get settings for a specific category
     */
    public function getCategorySettings(string $category): array
    {
        $categories = $this->getAllSettingCategories();

        if (!isset($categories[$category])) {
            throw new \InvalidArgumentException("Invalid settings category: {$category}");
        }

        $config = $categories[$category];
        $settingTypes = array_keys($config['settings']);

        // Get actual values from the settings service
        $values = $this->settingsService->getMultiple($settingTypes);
        if ($category === 'booking') {
            $values['checkout_customer_verification_resend_seconds'] = $this->settingsService
                ->getBookingSettings()['checkout_customer_verification_resend_seconds'];
        }

        return [
            'config' => $config,
            'values' => $values
        ];
    }

    /**
     * Get all settings with their configurations and current values
     */
    public function getAllSettingsWithValues(): array
    {
        $categories = $this->getAllSettingCategories();
        $result = [];

        foreach ($categories as $categoryKey => $categoryConfig) {
            $settingTypes = array_keys($categoryConfig['settings']);
            $values = $this->settingsService->getMultiple($settingTypes);

            $result[$categoryKey] = [
                'config' => $categoryConfig,
                'values' => $values
            ];
        }

        return $result;
    }

    /**
     * Update settings for a specific category
     */
    public function updateCategorySettings(string $category, array $settings): void
    {
        $categories = $this->getAllSettingCategories();

        if (!isset($categories[$category])) {
            throw new \InvalidArgumentException("Invalid settings category: {$category}");
        }

        $validSettings = array_keys($categories[$category]['settings']);

        foreach ($settings as $type => $value) {
            if (in_array($type, $validSettings)) {
                $this->settingsService->set($type, $value);
            }
        }
    }

    private function getCurrencyOptions(): array
    {
        return $this->currencyOptions ??= Currency::query()
            ->whereNotNull('exrate')
            ->where('exrate', '>', 0)
            ->orderBy('code')
            ->get(['code', 'name'])
            ->mapWithKeys(static fn (Currency $currency): array => [
                $currency->code => "{$currency->name} ({$currency->code})",
            ])
            ->all();
    }

    private function getTimezoneOptions(): array
    {
        $timezones = array_unique(array_merge(['UTC'], \DateTimeZone::listIdentifiers()));

        return array_combine($timezones, $timezones);
    }
}
