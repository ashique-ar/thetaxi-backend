<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use App\Models\Booking\Booking;
use App\Models\Website\WebsiteSetting;
use App\Services\CurrencyService;

class WebXPayService
{
    protected string $secretKey;
    protected string $publicKey;
    protected string $apiUrl;
    protected string $merchantApiUrl;
    protected string $checkoutUrl;
    protected string $currency;
    protected bool $enabled;
    protected ?string $apiUsername;
    protected ?string $apiPassword;
    protected ?string $merchantNumber;
    protected ?string $merchantApiToken = null;
    protected ?string $returnUrl;
    protected ?string $cancelUrl;
    protected ?string $notifyUrl;
    protected ?string $jwtToken = null;

    public function __construct()
    {
        $this->secretKey = $this->getSettingValue('webxpay_merchant_secret', config('booking.webxpay.merchant_secret'));
        $this->publicKey = $this->getSettingValue('webxpay_public_key', config('booking.webxpay.public_key'));
        $this->apiUrl = $this->getSettingValue('webxpay_api_url', config('booking.webxpay.api_url'));
        $this->merchantApiUrl = $this->getSettingValue('webxpay_merchant_api_url', config('booking.webxpay.merchant_api_url', ''));
        $this->checkoutUrl = $this->getSettingValue('webxpay_checkout_url', config('booking.webxpay.checkout_url'));
        $configuredCurrency = strtoupper(trim((string) $this->getSettingValue(
            'webxpay_currency',
            config('booking.webxpay.currency', '')
        )));
        $currencyService = app(CurrencyService::class);
        $this->currency = $configuredCurrency !== '' && $currencyService->isValidCurrency($configuredCurrency)
            ? $configuredCurrency
            : $currencyService->getDefaultCurrency();
        $settingEnabled = $this->getSettingValue('webxpay_enabled', null);
        $this->enabled = $this->normalizeBoolean($settingEnabled, (bool) config('booking.webxpay.enabled', false));
        $this->apiUsername = $this->getSettingValue('webxpay_api_username', config('booking.webxpay.api_username'));
        $this->apiPassword = $this->getSettingValue('webxpay_api_password', config('booking.webxpay.api_password'));
        $this->merchantNumber = $this->getSettingValue('webxpay_merchant_number', config('booking.webxpay.merchant_number', ''));
        $this->returnUrl = $this->getSettingValue('webxpay_return_url', config('booking.webxpay.return_url'));
        $this->cancelUrl = $this->getSettingValue('webxpay_cancel_url', config('booking.webxpay.cancel_url'));
        $this->notifyUrl = $this->getSettingValue('webxpay_notify_url', config('booking.webxpay.notify_url'));
    }

    /**
     * Check if WebXPay is enabled
     */
    public function isEnabled(): bool
    {
        return $this->enabled && !empty($this->secretKey) && !empty($this->publicKey);
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function canRetrieveTransactions(): bool
    {
        $missing = [];
        foreach ([
            'webxpay_merchant_api_url' => $this->merchantApiUrl,
            'webxpay_merchant_number' => $this->merchantNumber,
            'webxpay_api_username' => $this->apiUsername,
            'webxpay_api_password' => $this->apiPassword,
        ] as $key => $value) {
            if (! is_string($value) || trim($value) === '') $missing[] = $key;
        }
        if ($missing) {
            Log::warning('WebXPay transaction retrieval is not configured', ['missing_settings' => $missing]);
            return false;
        }
        return true;
    }

    public function retrieveTransactionByMerchantReference(string $merchantReference): ?array
    {
        Log::info('WebXPay transaction retrieval started', ['merchant_reference' => $merchantReference]);
        if (! $this->canRetrieveTransactions()) {
            Log::error('WebXPay transaction retrieval skipped because configuration is incomplete', ['merchant_reference' => $merchantReference]);
            return null;
        }

        try {
            if (! $this->merchantApiToken) {
                $login = Http::asForm()->acceptJson()->timeout(20)->post($this->merchantApiEndpoint('apiLogin'), [
                    'api_username' => $this->apiUsername,
                    'api_password' => $this->apiPassword,
                    'merchant_number' => $this->merchantNumber,
                ]);
                $token = $login->json('token') ?? $login->json('auth_token');
                if (! $login->successful() || ! is_string($token) || $token === '') {
                    Log::error('WebXPay transaction retrieval authentication failed', ['status' => $login->status(), 'merchant_reference' => $merchantReference]);

                    return null;
                }
                $this->merchantApiToken = $token;
            }

            $response = Http::withToken($this->merchantApiToken)->asForm()->acceptJson()->timeout(20)
                ->post($this->merchantApiEndpoint('getTransactionByMerchantReference'), [
                    'merchant_ref' => $merchantReference,
                    'merchant_reference' => $merchantReference,
                ]);
            if (! $response->successful() || ! is_array($response->json())) {
            Log::warning('WebXPay transaction retrieval failed', ['status' => $response->status(), 'merchant_reference' => $merchantReference]);

                return null;
            }

            $body = $response->json();
            Log::info('WebXPay transaction retrieval completed', [
                'merchant_reference' => $merchantReference,
                'http_status' => $response->status(),
                'response_keys' => array_keys($body),
                'response_status' => data_get($body, 'status'),
                'response_code' => data_get($body, 'status_code') ?? data_get($body, 'code'),
                'response_reference' => data_get($body, 'merchant_ref') ?? data_get($body, 'merchant_reference') ?? data_get($body, 'order_id'),
                'transaction_details_keys' => is_array(data_get($body, 'transaction_details')) ? array_keys(data_get($body, 'transaction_details')) : [],
            ]);
            return $body;
        } catch (\Throwable $exception) {
            Log::error('WebXPay transaction retrieval request failed', ['merchant_reference' => $merchantReference, 'exception' => get_class($exception), 'message' => $exception->getMessage()]);

            return null;
        }
    }

    private function merchantApiEndpoint(string $endpoint): string
    {
        $parts = parse_url($this->merchantApiUrl);
        parse_str((string) ($parts['query'] ?? ''), $query);
        if (isset($query['route'])) {
            $query['route'] = rtrim((string) $query['route'], '/').'/'.$endpoint;
            $url = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
            if (isset($parts['port'])) {
                $url .= ':'.$parts['port'];
            }

            return $url.($parts['path'] ?? '/index.php').'?'.http_build_query($query);
        }

        return rtrim($this->merchantApiUrl, '/').'/'.$endpoint;
    }

    public function createCorporateInvoicePayment(
        string $orderId,
        string $attemptId,
        string $settlementNumber,
        string $corporateId,
        float $amount,
        string $amountCurrency,
        array $customer,
        ?string $returnUrl = null,
        ?string $cancelUrl = null,
        ?string $notifyUrl = null,
        ?string $customFields = null,
    ): array {
        if (!$this->isEnabled()) {
            throw new \RuntimeException('WebXPay is not enabled or configured properly.');
        }

        $currencyService = app(CurrencyService::class);
        $amountCurrency = strtoupper(trim($amountCurrency));
        $invoiceAmount = $currencyService->roundAmount($amount, $amountCurrency);
        if (!is_finite($invoiceAmount) || $invoiceAmount <= 0) {
            throw new \InvalidArgumentException('Payment amount must be positive.');
        }
        // WebXPay takes whole-unit amounts; round up so a paid callback never settles an undercharged invoice.
        $gatewayAmount = ceil($this->convertBookingAmountToGatewayCurrency($invoiceAmount, $amountCurrency));
        if ($gatewayAmount <= 0) {
            throw new \InvalidArgumentException('The converted payment amount is below WebXPay minimum.');
        }
        $gatewayFxRateToLkr = $this->currency === 'LKR' ? 1.0 : $currencyService->getExchangeRate($this->currency, 'LKR');
        $fxRateToLkr = ($gatewayAmount * $gatewayFxRateToLkr) / $invoiceAmount;
        $customerData = [
            'first_name' => $customer['first_name'] ?? 'Corporate',
            'last_name' => $customer['last_name'] ?? 'Account',
            'email' => $customer['email'] ?? 'customer@example.com',
            'contact_number' => $this->formatPhoneNumber($customer['contact_number'] ?? '0000000000'),
            'address_line_one' => $customer['address_line_one'] ?? '',
            'address_line_two' => '',
            'city' => $customer['city'] ?? '',
            'state' => $this->getSettingValue('webxpay_customer_state', config('booking.webxpay.customer_state', '')),
            'postal_code' => $this->getSettingValue('webxpay_customer_postal_code', config('booking.webxpay.customer_postal_code', '')),
            'country' => $this->getSettingValue('webxpay_customer_country', config('booking.webxpay.customer_country', '')),
            'process_currency' => $this->currency,
            'cms' => $this->getSettingValue('webxpay_cms_identifier', config('booking.webxpay.cms_identifier', 'Laravel')),
        ];
        $amountFormatted = number_format($gatewayAmount, 0, '.', '');
        $encryptedPayment = $this->encryptWithPublicKey($orderId . '|' . $amountFormatted);
        if (!$encryptedPayment) {
            throw new \RuntimeException('Failed to encrypt WebXPay payment data.');
        }

        return [
            'success' => true,
            'payment_url' => $this->checkoutUrl,
            'order_id' => $orderId,
            'amount' => (float) $amountFormatted,
            'currency' => $this->currency,
            'invoice_amount' => $invoiceAmount,
            'invoice_currency' => $amountCurrency,
            'fx_rate_to_lkr' => $fxRateToLkr,
            'gateway_fx_rate_to_lkr' => $gatewayFxRateToLkr,
            'fx_rate_at' => now()->toIso8601String(),
            'encrypted_payment' => $encryptedPayment,
            'secret_key' => $this->secretKey,
            'custom_fields' => base64_encode($customFields ?? implode('|', [$attemptId, 'corporate_invoice', $settlementNumber, $corporateId])),
            'enc_method' => 'JCs3J+6oSz4V0LgE0zi/Bg==',
            'customer_data' => $customerData,
            'return_url' => $returnUrl ?? route('checkout.webxpay.corporate.callback'),
            'cancel_url' => $cancelUrl ?? URL::temporarySignedRoute(
                'checkout.webxpay.corporate.cancel',
                now()->addDay(),
                ['attempt' => $attemptId],
            ),
            'notify_url' => $notifyUrl ?? route('checkout.webxpay.corporate.notify'),
            'method' => 'rsa_redirect',
        ];
    }

    /**
     * Authenticate with WebXPay API and get JWT token
     */
    protected function authenticate(): ?string
    {
        if ($this->jwtToken) {
            return $this->jwtToken;
        }

        try {
            $response = Http::timeout(30)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                ->post($this->apiUrl . '/auth', [
                    'username' => $this->apiUsername,
                    'password' => $this->apiPassword,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $this->jwtToken = $data['token'] ?? null;
                return $this->jwtToken;
            }

            Log::error('WebXPay authentication failed', [
                'status' => $response->status(),
                'response' => $response->body()
            ]);

            return null;
        } catch (\Exception $e) {
            Log::error('WebXPay authentication exception', [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Create payment request using RSA encryption (WebXPay Redirect Method)
     * Based on official WebXPay redirect-sample-code
     */
    public function createPayment(Booking $booking, float $amount, string $paymentType = 'full', ?string $amountCurrency = null): array
    {
        if (!$this->isEnabled()) {
            throw new \Exception('WebXPay is not enabled or configured properly');
        }

        try {
            // Booking totals are stored in the currency selected at checkout.
            // WebXPay charges in its configured process currency, so convert
            // before encrypting the amount sent to the gateway.
            $workflowData = is_array($booking->workflow_data)
                ? $booking->workflow_data
                : (json_decode((string) $booking->workflow_data, true) ?: []);
            $sourceCurrency = $amountCurrency
                ?: ($workflowData['display_currency'] ?? null)
                ?: $booking->currency
                ?: app(CurrencyService::class)->getDefaultCurrency();
            $bookingCurrency = strtoupper(trim((string) $sourceCurrency));
            $bookingAmount = app(CurrencyService::class)->roundAmount($amount, $bookingCurrency);
            $gatewayAmount = $this->convertBookingAmountToGatewayCurrency($amount, $bookingCurrency);
            if (!is_finite($gatewayAmount) || $gatewayAmount <= 0) {
                throw new \InvalidArgumentException('Payment amount must be positive.');
            }

            // WebXPay requires whole units. Keep the existing round-down policy for
            // fractional converted amounts, but absorb floating-point noise when
            // an exact whole-unit fare arrives just below its integer value.
            $nearestWholeAmount = round($gatewayAmount);
            $roundingTolerance = max(1.0, abs($gatewayAmount)) * PHP_FLOAT_EPSILON * 4;
            $amount = abs($gatewayAmount - $nearestWholeAmount) <= $roundingTolerance
                ? (int) $nearestWholeAmount
                : (int) floor($gatewayAmount);
            if ($bookingAmount <= 0 || $amount <= 0) {
                throw new \InvalidArgumentException('Payment amount must be positive.');
            }
            $gatewayFxRateToLkr = $this->currency === 'LKR' ? 1.0
                : app(CurrencyService::class)->getExchangeRate($this->currency, 'LKR');
            $fxRateToLkr = $bookingCurrency === 'LKR' ? 1.0
                : ($amount * $gatewayFxRateToLkr) / $bookingAmount;
            $orderId = $booking->booking_number . '-' . time();

            // Step 1: Create plaintext payment data
            // Format: unique_order_id|total_amount
            // WebXPay receives whole-unit amounts after pricing/currency normalization.
            $amountFormatted = number_format($amount, 0, '.', '');
            $plaintext = $orderId . '|' . $amountFormatted;

            // Step 2: Encrypt with RSA public key
            $encryptedPayment = $this->encryptWithPublicKey($plaintext);

            if (!$encryptedPayment) {
                throw new \Exception('Failed to encrypt payment data');
            }

            // Step 3: Prepare customer details
            $checkoutContact = (array) ($workflowData['checkout_contact'] ?? []);
            $customerData = [
                'first_name' => $checkoutContact['first_name'] ?? $booking->customer?->user?->first_name ?? explode(' ', $booking->customer?->user?->full_name ?? 'Customer')[0],
                'last_name' => $checkoutContact['last_name'] ?? $booking->customer?->user?->last_name ?? explode(' ', $booking->customer?->user?->full_name ?? 'Customer')[1] ?? '',
                'email' => $checkoutContact['email'] ?? $booking->customer?->user?->email ?? 'customer@example.com',
                'contact_number' => $this->formatPhoneNumber($checkoutContact['phone'] ?? $booking->customer?->user?->phone ?? '0000000000'),
                'address_line_one' => $checkoutContact['address'] ?? $booking->customer?->address ?? $booking->customer?->user?->address ?? '',
                'address_line_two' => '',
                'city'             => $checkoutContact['city'] ?? $booking->customer?->city ?? $booking->customer?->user?->city ?? '',
                'state'            => $this->getSettingValue('webxpay_customer_state', config('booking.webxpay.customer_state', '')),
                'postal_code'      => $this->getSettingValue('webxpay_customer_postal_code', config('booking.webxpay.customer_postal_code', '')),
                'country'          => $checkoutContact['country'] ?? $this->getSettingValue('webxpay_customer_country', config('booking.webxpay.customer_country', '')),
                'process_currency' => $this->currency,
                'cms'              => $this->getSettingValue('webxpay_cms_identifier', config('booking.webxpay.cms_identifier', 'Laravel')),
            ];

            // Step 4: Prepare custom fields (booking_id|payment_type|booking_number|customer_id)
            $customFields = implode('|', [
                $booking->id,
                $paymentType,
                $booking->booking_number,
                $booking->customer->id ?? 'guest'
            ]);
            $encryptedCustomFields = base64_encode($customFields);

            Log::info('WebXPay payment initiated (RSA Redirect)', [
                'booking_id'   => $booking->id,
                'order_id'     => $orderId,
                'amount'       => $amountFormatted,
                'currency'     => $this->currency,
                'booking_currency' => $bookingCurrency,
                'fx_rate_to_lkr' => $fxRateToLkr,
                'gateway_fx_rate_to_lkr' => $gatewayFxRateToLkr,
                'fx_rate_at' => now()->toIso8601String(),
            ]);

            // Step 5: Return all data for form submission
            return [
                'success' => true,
                'payment_url' => $this->checkoutUrl, // e.g., https://webxpay.com/index.php?route=checkout/billing
                'order_id' => $orderId,
                'amount' => (float) $amountFormatted,
                'currency' => $this->currency,
                'booking_amount' => (float) $bookingAmount,
                'booking_currency' => $bookingCurrency,
                'fx_rate_to_lkr' => $fxRateToLkr,
                'gateway_fx_rate_to_lkr' => $gatewayFxRateToLkr,
                'fx_rate_at' => now()->toIso8601String(),
                'encrypted_payment' => $encryptedPayment,
                'secret_key' => $this->secretKey,
                'custom_fields' => $encryptedCustomFields,
                'enc_method' => 'JCs3J+6oSz4V0LgE0zi/Bg==', // Encryption method indicator (from WebXPay sample)
                'customer_data' => $customerData,
                'return_url' => $this->returnUrl,
                'cancel_url' => $this->cancelUrl,
                'notify_url' => $this->notifyUrl,
                'method' => 'rsa_redirect' // Indicates RSA form redirect
            ];

        } catch (\Exception $e) {
            Log::error('WebXPay payment creation exception', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'message' => 'Payment gateway error',
                'error' => $e->getMessage()
            ];
        }
    }

    /** Convert an amount stored in the booking currency into WebXPay currency. */
    private function convertBookingAmountToGatewayCurrency(float $amount, string $bookingCurrency): float
    {
        if ($amount < 0) {
            throw new \InvalidArgumentException('Payment amount cannot be negative.');
        }

        if ($bookingCurrency === $this->currency) {
            return $amount;
        }

        // Use the same globally configured currency table as booking and portal
        // conversions so payment initiation cannot use a separate rate path.
        $rate = app(CurrencyService::class)->getExchangeRate($bookingCurrency, $this->currency);
        if (!is_finite($rate) || $rate <= 0) {
            throw new \RuntimeException("Cannot convert payment from {$bookingCurrency} to {$this->currency}: global exchange rate is unavailable.");
        }

        return $amount * $rate;
    }

    /**
     * Encrypt data using WebXPay public key (RSA PKCS1 padding - OpenSSL compatible)
     */
    protected function encryptWithPublicKey(string $plaintext): ?string
    {
        try {
            // Use openssl_public_encrypt for compatibility with WebXPay sample code
            $success = openssl_public_encrypt($plaintext, $encrypted, $this->publicKey);

            if (!$success) {
                throw new \Exception('OpenSSL encryption failed: ' . openssl_error_string());
            }

            // Base64 encode for transmission
            return base64_encode($encrypted);

        } catch (\Exception $e) {
            Log::error('RSA encryption failed', [
                'error' => $e->getMessage(),
                'public_key_length' => strlen($this->publicKey)
            ]);
            return null;
        }
    }

    /**
     * Normalize a boolean value coming from settings.
     */
    protected function normalizeBoolean($value, bool $default = false): bool
    {
        if ($value === null) {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        $normalized = strtolower(trim((string) $value));
        if ($normalized === '') {
            return $default;
        }

        return in_array($normalized, ['1', 'true', 'yes', 'on', 'enabled'], true);
    }

    protected function getSettingValue(string $key, $default = null)
    {
        $value = WebsiteSetting::getValue($key);
        if ($value !== null && $value !== '') {
            return $value;
        }

        return $default;
    }

    /**
     * Verify payment callback using RSA signature
     * Based on official WebXPay response.php sample
     */
    public function verifyPayment(array $callbackData): array
    {
        try {
            // Step 1: Get the encrypted payment response and signature
            $encryptedPayment = $callbackData['payment'] ?? null;
            $encryptedSignature = $callbackData['signature'] ?? null;
            $encryptedCustomFields = $callbackData['custom_fields'] ?? null;

            if (!$encryptedPayment || !$encryptedSignature) {
                Log::warning('WebXPay callback rejected because required fields are missing', ['has_payment' => (bool) $encryptedPayment, 'has_signature' => (bool) $encryptedSignature]);
                return [
                    'success' => false,
                    'message' => 'Missing payment or signature data'
                ];
            }

            // Step 2: Base64 decode
            $payment = base64_decode($encryptedPayment);
            $signature = base64_decode($encryptedSignature);
            $customFields = $encryptedCustomFields ? base64_decode($encryptedCustomFields) : '';

            // Step 3: Decrypt signature with public key
            $decryptedSignature = $this->decryptWithPublicKey($signature);

            // Step 4: Verify signature matches payment data
            if ($decryptedSignature !== $payment) {
                Log::warning('WebXPay signature verification failed');

                return [
                    'success' => false,
                    'message' => 'Invalid payment signature'
                ];
            }

            // Step 5: Parse payment response
            // Team sample uses gateway|status|comment; current guide uses status|comment|gateway.
            $responseData = explode('|', $payment);

            if (count($responseData) < 5) {
                Log::warning('WebXPay callback rejected because payment response format is invalid', ['field_count' => count($responseData)]);
                return [
                    'success' => false,
                    'message' => 'Invalid payment response format'
                ];
            }

            // Step 6: Parse custom fields
            // Format: booking_id|payment_type|booking_number|customer_id
            $customData = $customFields ? explode('|', $customFields) : [];

            // Step 7: Extract payment details
            $orderId = $responseData[0] ?? null;
            $referenceNumber = $responseData[1] ?? null;
            $transactionDateTime = $responseData[2] ?? null;
            $modernStatusCodes = ['0', '00', '15'];
            $documentedOrder = in_array($responseData[3] ?? null, $modernStatusCodes, true)
                || preg_match('/^(approved|success|declined|failed)\b/i', (string) ($responseData[3] ?? '')) === 1;
            $statusCode = $documentedOrder
                ? $responseData[3]
                : ($responseData[4] ?? null);
            $comment = $documentedOrder
                ? ($responseData[4] ?? '')
                : ($responseData[5] ?? '');
            $paymentGateway = $documentedOrder
                ? ($responseData[5] ?? null)
                : ($responseData[3] ?? null);

            Log::info('WebXPay payment verified', [
                'order_id' => $orderId,
                'reference_number' => $referenceNumber,
                'status_code' => $statusCode,
                'payment_gateway' => $paymentGateway,
                'booking_number' => $customData[2] ?? null
            ]);

            // The guide defines 0/00 as approved and 15 as declined. Keep the
            // earlier team sample's 2/Approved spellings for its status field.
            $isSuccessful = in_array($statusCode, ['0', '00', '2'], true)
                || stripos((string) $statusCode, 'approved') !== false
                || stripos((string) $statusCode, 'success') !== false;

            return [
                'verified' => true,
                'success' => $isSuccessful,
                'order_id' => $orderId,
                'transaction_id' => $referenceNumber,
                'status' => $isSuccessful ? 'success' : 'failed',
                'status_code' => $statusCode,
                'payment_gateway' => $paymentGateway,
                'transaction_date' => $transactionDateTime,
                'comment' => $comment,
                'booking_id' => $customData[0] ?? null,
                'payment_type' => $customData[1] ?? null,
                'booking_number' => $customData[2] ?? null,
                'customer_id' => $customData[3] ?? null,
            ];

        } catch (\Exception $e) {
            Log::error('WebXPay verification exception', [
                'error' => $e->getMessage(),
                'exception' => get_class($e)
            ]);

            return [
                'success' => false,
                'message' => 'Payment verification error',
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Decrypt signature using WebXPay public key (OpenSSL compatible)
     */
    protected function decryptWithPublicKey(string $encrypted): ?string
    {
        try {
            // Use openssl_public_decrypt for compatibility with WebXPay sample code
            $success = openssl_public_decrypt($encrypted, $decrypted, $this->publicKey);

            if (!$success) {
                throw new \Exception('OpenSSL decryption failed: ' . openssl_error_string());
            }

            return $decrypted;

        } catch (\Exception $e) {
            Log::error('RSA decryption failed', [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Format phone number for WebXPay
     * Removes + sign and country code prefix, keeps only digits
     * Converts an international phone number into the local format expected by WebXPay.
     */
    protected function formatPhoneNumber(string $phone): string
    {
        // Remove + sign if present
        $phone = str_replace('+', '', $phone);

        // If starts with country code (94 for Sri Lanka), replace with 0
        if (str_starts_with($phone, '94')) {
            $phone = '0' . substr($phone, 2);
        }

        // Keep only digits
        $phone = preg_replace('/[^0-9]/', '', $phone);

        return $phone ?: '0000000000';
    }
}
