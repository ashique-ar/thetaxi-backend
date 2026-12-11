<?php

namespace App\Services;

use App\Support\InstallationCacheKey;
use App\Models\Currency;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class CurrencyService
{
    private array $currencyValidityCache = [];
    private array $usableExchangeRateCache = [];
    private ?string $defaultCurrencyCache = null;
    private ?string $bookingBaseCurrencyCache = null;
    private ?string $selectedCurrencyCache = null;
    private array $fractionDigitsCache = [];
    private ?array $currencyLookupCache = null;

    public function fractionDigits(string $currencyCode): int
    {
        $currencyCode = strtoupper(trim($currencyCode));
        if (!array_key_exists($currencyCode, $this->fractionDigitsCache)) {
            $configuredDigits = $this->currencyData($currencyCode)['decimal_places'] ?? null;
            if ($configuredDigits !== null) {
                $this->fractionDigitsCache[$currencyCode] = max(0, min(4, (int) $configuredDigits));

                return $this->fractionDigitsCache[$currencyCode];
            }

            if (!class_exists(\NumberFormatter::class)) {
                $this->fractionDigitsCache[$currencyCode] = 2;

                return 2;
            }

            $formatter = new \NumberFormatter('en', \NumberFormatter::CURRENCY);
            $formatter->setTextAttribute(\NumberFormatter::CURRENCY_CODE, $currencyCode);
            $digits = $formatter->getAttribute(\NumberFormatter::MAX_FRACTION_DIGITS);
            $this->fractionDigitsCache[$currencyCode] = is_int($digits) && $digits >= 0 && $digits <= 4 ? $digits : 2;
        }

        return $this->fractionDigitsCache[$currencyCode];
    }

    /**
     * Normalize calculated monetary amounts for customer-facing totals and charges.
     */
    public function normalizeAmount(float|int|string|null $amount): float
    {
        $numericAmount = is_numeric($amount) ? (float) $amount : 0.0;

        return max(0.0, $numericAmount);
    }

    /** Round a booked or displayed amount using the currency's minor unit. */
    public function roundAmount(float|int|string|null $amount, string $currencyCode): float
    {
        $numericAmount = is_numeric($amount) ? (float) $amount : 0.0;
        return round($numericAmount, $this->fractionDigits($currencyCode));
    }

    /**
     * Convert amount from one currency to another
     */
    public function convert(float $amount, string $fromCurrency, string $toCurrency): float
    {
        if ($fromCurrency === $toCurrency) {
            return $this->roundAmount($amount, $toCurrency);
        }

        $exchangeRate = $this->getExchangeRate($fromCurrency, $toCurrency);
        return $this->roundAmount($amount * $exchangeRate, $toCurrency);
    }

    /**
     * Get exchange rate between two currencies
     */
    public function getExchangeRate(string $fromCurrency, string $toCurrency): float
    {
        $fromCurrency = strtoupper(trim($fromCurrency));
        $toCurrency = strtoupper(trim($toCurrency));
        if (!$this->isValidCurrency($fromCurrency) || !$this->isValidCurrency($toCurrency)) {
            throw new \RuntimeException("Exchange rate unavailable for {$fromCurrency} to {$toCurrency}");
        }

        if ($fromCurrency === $toCurrency) {
            return 1.0;
        }

        // Version the key so currency admin changes invalidate every pair
        // immediately, including old cached 1:1 fallback values.
        $rateVersion = (int) Cache::get(InstallationCacheKey::make('currency.exchange_rates.v'), 0);
        $cacheKey = InstallationCacheKey::make("exchange_rate.v{$rateVersion}_{$fromCurrency}_{$toCurrency}");
        
        return Cache::remember($cacheKey, 3600, function () use ($fromCurrency, $toCurrency) {
            $fromCurrencyData = $this->currencyData($fromCurrency);
            $toCurrencyData = $this->currencyData($toCurrency);

            if (!$fromCurrencyData || !$toCurrencyData) {
                Log::warning("Currency not found for conversion", [
                    'from' => $fromCurrency,
                    'to' => $toCurrency
                ]);
                throw new \RuntimeException("Exchange rate unavailable for {$fromCurrency} to {$toCurrency}");
            }

            // Currency exrates are maintained by the system against its configured base.
            $fromRate = is_numeric($fromCurrencyData['exrate']) ? (float) $fromCurrencyData['exrate'] : 0.0;
            $toRate = is_numeric($toCurrencyData['exrate']) ? (float) $toCurrencyData['exrate'] : 0.0;

            if ($fromRate <= 0 || $toRate <= 0) {
                Log::error('Invalid exchange rate for conversion', [
                    'from' => $fromCurrency,
                    'to' => $toCurrency,
                    'from_rate' => $fromRate,
                    'to_rate' => $toRate,
                ]);
                throw new \RuntimeException("Invalid exchange rate for {$fromCurrency} to {$toCurrency}");
            }

            // Convert: amount_in_from -> amount_in_base -> amount_in_to
            return $toRate / $fromRate;
        });
    }

    /**
     * Get all available currencies
     */
    public function getAvailableCurrencies(): array
    {
        return Cache::remember(InstallationCacheKey::make('available_currencies'), 3600, function () {
            return Currency::select('id', 'code', 'name', 'symbol', 'exrate')
                ->orderBy('code')
                ->get()
                ->toArray();
        });
    }

    /**
     * Format amount with currency
     */
    public function formatAmount(float $amount, string $currencyCode): string
    {
        $currencyCode = strtoupper(trim($currencyCode));
        $symbol = $this->getCurrencySymbol($currencyCode);
        
        $digits = $this->fractionDigits($currencyCode);
        return $symbol . ' ' . number_format($this->roundAmount($amount, $currencyCode), $digits);
    }

    /**
     * Get default currency
     */
    public function getDefaultCurrency(): string
    {
        if ($this->defaultCurrencyCache !== null) {
            return $this->defaultCurrencyCache;
        }

        $configured = strtoupper(trim((string) (
            app(WebsiteSettingsService::class)->get('default_currency')
            ?: config('app.default_currency', '')
        )));
        if ($configured !== '' && $this->hasUsableExchangeRate($configured)) {
            return $this->defaultCurrencyCache = $configured;
        }

        $availableCurrencies = $this->currencyLookup();
        ksort($availableCurrencies);
        $available = null;
        foreach ($availableCurrencies as $code => $currency) {
            if (is_numeric($currency['exrate'] ?? null) && (float) $currency['exrate'] > 0) {
                $available = $code;
                break;
            }
        }
        if ($available) {
            return $this->defaultCurrencyCache = strtoupper((string) $available);
        }

        throw new \RuntimeException('No valid currencies are configured in system settings.');
    }

    public function getBookingBaseCurrency(): string
    {
        if ($this->bookingBaseCurrencyCache !== null) {
            return $this->bookingBaseCurrencyCache;
        }

        $settings = app(WebsiteSettingsService::class)->getBookingSettings();
        $configured = strtoupper(trim((string) (
            $settings['booking_base_currency']
            ?? config('booking.base_currency', '')
        )));

        $this->bookingBaseCurrencyCache = $configured !== '' && $this->isValidCurrency($configured)
            ? $configured
            : $this->getDefaultCurrency();

        return $this->bookingBaseCurrencyCache;
    }

    /**
     * Validate currency code
     */
    public function isValidCurrency(string $currencyCode): bool
    {
        $currencyCode = strtoupper(trim($currencyCode));
        if (!preg_match('/\A[A-Z]{3}\z/', $currencyCode)) {
            return false;
        }

        if (!array_key_exists($currencyCode, $this->currencyValidityCache)) {
            $this->currencyValidityCache[$currencyCode] = $this->currencyData($currencyCode) !== null;
        }

        return $this->currencyValidityCache[$currencyCode];
    }

    private function hasUsableExchangeRate(string $currencyCode): bool
    {
        $currencyCode = strtoupper(trim($currencyCode));
        if (!array_key_exists($currencyCode, $this->usableExchangeRateCache)) {
            $currency = $this->currencyData($currencyCode);
            $this->usableExchangeRateCache[$currencyCode] = is_numeric($currency['exrate'] ?? null)
                && (float) $currency['exrate'] > 0;
        }

        return $this->usableExchangeRateCache[$currencyCode];
    }

    /**
     * Convert amount from LKR to target currency
     * This is the main conversion function for the public website
     * Exchange rate format: 1 LKR = X units of foreign currency
     */
    public function convertFromLKR(float $lkrAmount, string $targetCurrencyCode): float
    {
        if ($targetCurrencyCode === 'LKR') {
            return $this->roundAmount($lkrAmount, $targetCurrencyCode);
        }

        $targetCurrency = $this->currencyData($targetCurrencyCode);
        if (!$targetCurrency || !$targetCurrency['exrate'] || (float) $targetCurrency['exrate'] <= 0) {
            Log::warning("Invalid currency or exchange rate for conversion", [
                'target_currency' => $targetCurrencyCode,
                'exrate' => $targetCurrency['exrate'] ?? null
            ]);
            throw new \RuntimeException("Exchange rate unavailable for LKR to {$targetCurrencyCode}");
        }

        $exchangeRate = (float) $targetCurrency['exrate'];
        // Since exrate is "1 LKR = X foreign currency", multiply by the rate
        return $this->roundAmount($lkrAmount * $exchangeRate, $targetCurrencyCode);
    }

    /**
     * Convert amount from target currency to LKR
     * Exchange rate format: 1 LKR = X units of foreign currency
     */
    public function convertToLKR(float $amount, string $fromCurrencyCode): float
    {
        if ($fromCurrencyCode === 'LKR') {
            return $this->roundAmount($amount, 'LKR');
        }

        $fromCurrency = $this->currencyData($fromCurrencyCode);
        if (!$fromCurrency || !$fromCurrency['exrate'] || (float) $fromCurrency['exrate'] <= 0) {
            Log::warning("Invalid currency or exchange rate for conversion", [
                'from_currency' => $fromCurrencyCode,
                'exrate' => $fromCurrency['exrate'] ?? null
            ]);
            throw new \RuntimeException("Exchange rate unavailable for {$fromCurrencyCode} to LKR");
        }

        $exchangeRate = (float) $fromCurrency['exrate'];
        // Since exrate is "1 LKR = X foreign currency", divide by the rate to get LKR
        return $this->roundAmount($amount / $exchangeRate, 'LKR');
    }

    /**
     * Get current user's selected currency from session
     */
    public function getSelectedCurrency(): string
    {
        if ($this->selectedCurrencyCache !== null) {
            return $this->selectedCurrencyCache;
        }

        $selected = strtoupper(trim((string) session('selected_currency', '')));
        $this->selectedCurrencyCache = $selected !== '' && $this->isValidCurrency($selected)
            ? $selected
            : $this->getDefaultCurrency();

        return $this->selectedCurrencyCache;
    }

    /**
     * Set user's selected currency in session
     */
    public function setSelectedCurrency(string $currencyCode): void
    {
        $currencyCode = strtoupper(trim($currencyCode));
        if ($this->isValidCurrency($currencyCode)) {
            session(['selected_currency' => $currencyCode]);
            $this->selectedCurrencyCache = $currencyCode;
        }
    }

    /**
     * Format amount with current selected currency
     */
    public function formatAmountInSelectedCurrency(float $lkrAmount): string
    {
        $selectedCurrency = $this->getSelectedCurrency();
        $convertedAmount = $this->convertFromLKR($lkrAmount, $selectedCurrency);
        return $this->formatAmount($convertedAmount, $selectedCurrency);
    }

    /**
     * Get available currencies for display (only those with valid exchange rates)
     */
    public function getAvailableCurrenciesForDisplay(): array
    {
        return Cache::remember(InstallationCacheKey::make('display_currencies'), 3600, function () {
            return Currency::select('id', 'code', 'name', 'symbol', 'exrate')
                ->whereNotNull('exrate')
                ->where('exrate', '>', 0)
                ->orderBy('code')
                ->get()
                ->toArray();
        });
    }

    public function getCurrencySymbol(?string $currencyCode = null): string
    {
        $currencyCode = strtoupper(trim((string) ($currencyCode ?: $this->getSelectedCurrency())));
        $symbol = $this->currencyData($currencyCode)['symbol'] ?? null;

        return is_string($symbol) && $symbol !== '' ? $symbol : $currencyCode;
    }

    /**
     * Drop the per-request lookup after currency administration changes.
     */
    public function clearRequestCurrencyLookup(): void
    {
        $this->currencyLookupCache = null;
        if (app()->bound('request')) {
            request()->attributes->remove(InstallationCacheKey::make('currency.request_lookup'));
        }
    }

    private function currencyData(string $currencyCode): ?array
    {
        $currencyCode = strtoupper(trim($currencyCode));

        return $this->currencyLookup()[$currencyCode] ?? null;
    }

    private function currencyLookup(): array
    {
        $request = app()->bound('request') ? request() : null;
        $requestKey = InstallationCacheKey::make('currency.request_lookup');
        if ($request) {
            if ($request->attributes->has($requestKey)) {
                return $request->attributes->get($requestKey);
            }
        } elseif ($this->currencyLookupCache !== null) {
            return $this->currencyLookupCache;
        }

        $lookup = Currency::query()
            ->get(['code', 'symbol', 'exrate', 'decimal_places'])
            ->mapWithKeys(static fn (Currency $currency) => [strtoupper((string) $currency->code) => [
                'symbol' => $currency->symbol,
                'exrate' => $currency->exrate,
                'decimal_places' => $currency->decimal_places,
            ]])
            ->all();

        if ($request) {
            $request->attributes->set($requestKey, $lookup);
        } else {
            $this->currencyLookupCache = $lookup;
        }

        return $lookup;
    }

    /**
     * Convert pricing structure to different currency
     */
    public function convertPricingStructure(array $pricing, string $fromCurrency, string $toCurrency): array
    {
        if ($fromCurrency === $toCurrency) {
            return $pricing;
        }

        $exchangeRate = $this->getExchangeRate($fromCurrency, $toCurrency);
        $convertedPricing = $pricing;

        // Convert main amounts
        $amountFields = ['total_amount', 'base_amount', 'subtotal', 'addons_total', 'discount_amount', 'tax_amount', 'total'];
        
        foreach ($amountFields as $field) {
            if (isset($convertedPricing[$field])) {
                $convertedPricing[$field] = $this->roundAmount($convertedPricing[$field] * $exchangeRate, $toCurrency);
            }
        }

        // Convert breakdown items
        if (isset($convertedPricing['breakdown']) && is_array($convertedPricing['breakdown'])) {
            foreach ($convertedPricing['breakdown'] as &$item) {
                if (isset($item['amount'])) {
                    $item['amount'] = $this->roundAmount($item['amount'] * $exchangeRate, $toCurrency);
                }
            }
        }

        // Convert base pricing items
        if (isset($convertedPricing['base_pricing']) && is_array($convertedPricing['base_pricing'])) {
            foreach ($convertedPricing['base_pricing'] as &$item) {
                if (isset($item['amount'])) {
                    $item['amount'] = $this->roundAmount($item['amount'] * $exchangeRate, $toCurrency);
                }
                if (isset($item['original_amount'])) {
                    $item['original_amount'] = $this->roundAmount($item['original_amount'] * $exchangeRate, $toCurrency);
                }
            }

        }

        // Adjustment metadata is displayed alongside the converted total.
        // Convert its monetary fields too, or cards show base-currency savings
        // with a selected-currency symbol.
        if (isset($convertedPricing['adjustment_details']) && is_array($convertedPricing['adjustment_details'])) {
            $adjustmentDetails = &$convertedPricing['adjustment_details'];
            foreach (['original_amount', 'final_amount', 'total_adjustment', 'total_discount', 'total_increase', 'total_savings', 'total_markup'] as $field) {
                if (isset($adjustmentDetails[$field])) {
                    $adjustmentDetails[$field] = $this->roundAmount((float) $adjustmentDetails[$field] * $exchangeRate, $toCurrency);
                }
            }
            foreach ($adjustmentDetails['adjustments'] ?? [] as &$adjustment) {
                foreach (['amount', 'adjustment_amount', 'applied_amount', 'original_amount', 'final_amount', 'discount_amount'] as $field) {
                    if (isset($adjustment[$field])) {
                        $adjustment[$field] = $this->roundAmount((float) $adjustment[$field] * $exchangeRate, $toCurrency);
                    }
                }
            }
            unset($adjustment, $adjustmentDetails);
            $convertedPricing['adjustment_details']['savings_display'] = null;
        }

        // Convert addon items
        if (isset($convertedPricing['addons_pricing']['addons']) && is_array($convertedPricing['addons_pricing']['addons'])) {
            foreach ($convertedPricing['addons_pricing']['addons'] as &$addon) {
                if (isset($addon['unit_price'])) {
                    $addon['unit_price'] = $this->roundAmount($addon['unit_price'] * $exchangeRate, $toCurrency);
                }
                if (isset($addon['total_price'])) {
                    $addon['total_price'] = $this->roundAmount($addon['total_price'] * $exchangeRate, $toCurrency);
                }
                if (isset($addon['original_price'])) {
                    $addon['original_price'] = $this->roundAmount($addon['original_price'] * $exchangeRate, $toCurrency);
                }
            }
        }

        // Update currency information
        $convertedPricing['currency'] = $toCurrency;
        $convertedPricing['exchange_rate'] = $exchangeRate;
        $convertedPricing['original_currency'] = $fromCurrency;

        return $convertedPricing;
    }
}
