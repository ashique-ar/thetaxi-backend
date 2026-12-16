<?php

namespace App\Http\Requests\Vehicle\Vehicle\Concerns;

use App\Models\Vehicle\Vehicle;
use App\Services\CurrencyService;

trait ValidatesAcquisitionBasisPrecision
{
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $amount = $this->input('acquisition_cost');
            if ($amount === null || $amount === '') {
                return;
            }

            $vehicle = $this->route('vehicle');
            if (is_string($vehicle)) {
                $vehicle = Vehicle::query()->find($vehicle);
            }
            $currency = strtoupper(trim((string) (
                $this->input('acquisition_currency')
                ?: ($vehicle instanceof Vehicle ? $vehicle->acquisition_currency : null)
                ?: 'LKR'
            )));
            $currencyService = app(CurrencyService::class);
            $rounded = $currencyService->roundAmount($amount, $currency);
            if (is_numeric($amount) && abs((float) $amount - $rounded) > 0.00000001) {
                $digits = $currencyService->fractionDigits($currency);
                $validator->errors()->add('acquisition_cost', "Enter no more than {$digits} decimal places for {$currency} acquisition costs.");
            }
        });
    }
}
