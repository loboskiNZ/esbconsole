<?php

namespace App\Http\Requests\Concerns;

use App\Support\Iso4217;
use App\Support\Money;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

trait ValidatesPerformanceProfit
{
    /**
     * @return array<string, mixed>
     */
    protected function performanceProfitRules(): array
    {
        return [
            'profit' => ['nullable', 'string', 'max:20'],
            'profit_currency' => ['nullable', 'string', 'max:3'],
        ];
    }

    protected function validatePerformanceProfit(Validator $validator): void
    {
        $amount = trim((string) $this->input('profit', ''));
        $currency = strtoupper(trim((string) $this->input('profit_currency', '')));

        if ($amount === '') {
            return;
        }

        if ($currency === '') {
            $validator->errors()->add('profit_currency', 'Enter a currency for the profit.');

            return;
        }

        if (! Iso4217::isValid($currency)) {
            $validator->errors()->add('profit_currency', 'Enter an ISO 4217 currency code.');

            return;
        }

        try {
            Money::minorUnits($amount, $currency);
        } catch (InvalidArgumentException $exception) {
            $validator->errors()->add('profit', $exception->getMessage());
        }
    }

    /**
     * @return array{profit_amount_minor: int|null, profit_currency: string|null}
     */
    protected function profitPayload(): array
    {
        $amount = trim((string) $this->input('profit', ''));
        $currency = strtoupper(trim((string) $this->input('profit_currency', '')));

        if ($amount === '' || $currency === '') {
            return [
                'profit_amount_minor' => null,
                'profit_currency' => null,
            ];
        }

        return [
            'profit_amount_minor' => Money::minorUnits($amount, $currency),
            'profit_currency' => $currency,
        ];
    }
}
