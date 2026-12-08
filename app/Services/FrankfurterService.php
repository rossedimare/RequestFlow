<?php

namespace App\Services;

use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class FrankfurterService
{
    /**
     * Get the list of supported currencies.
     *
     * @return list<array{iso_code: string, name: string, symbol: string|null, type: string}>
     */
    public function getCurrencies(): array
    {
        return Cache::remember('frankfurter_currencies', now()->addDay(), function () {
            $response = Http::timeout(10)
                ->get('https://api.frankfurter.dev/v2/currencies');

            $response->throw();

            $data = $response->json();

            if (! is_array($data) || ! array_is_list($data)) {
                throw new UnexpectedValueException('Invalid currencies response.');
            }

            $currencies = [];

            foreach ($data as $currency) {
                if (! is_array($currency) || ! is_string($currency['type'] ?? null)) {
                    throw new UnexpectedValueException('Invalid currency structure.');
                }

                if ($currency['type'] !== 'currency') {
                    continue;
                }

                $isoCode = $currency['iso_code'] ?? null;
                $name = $currency['name'] ?? null;
                $symbol = $currency['symbol'] ?? null;

                if (
                    ! is_string($isoCode)
                    || ! preg_match('/^[A-Z]{3}$/D', $isoCode)
                    || ! is_string($name)
                    || trim($name) === ''
                    || ($symbol !== null && ! is_string($symbol))
                ) {
                    throw new UnexpectedValueException('Invalid currency data.');
                }

                $currencies[] = [
                    'iso_code' => $isoCode,
                    'name' => $name,
                    'symbol' => $symbol,
                    'type' => 'currency',
                ];
            }

            if ($currencies === []) {
                throw new UnexpectedValueException('No supported currencies found.');
            }

            return $currencies;
        });
    }

    /**
     * Get the exchange rate from USD to the target currency.
     *
     * @return array{rate: float, date: string}
     */
    public function getExchangeRate(string $targetCurrency): array
    {
        $response = Http::timeout(10)
            ->get("https://api.frankfurter.dev/v2/rate/USD/{$targetCurrency}");

        $response->throw();

        $data = $response->json();

        if (! is_array($data)) {
            throw new UnexpectedValueException('Invalid exchange rate response.');
        }

        $rate = $data['rate'] ?? null;
        $date = $data['date'] ?? null;

        if (
            ! is_numeric($rate)
            || ! is_finite((float) $rate)
            || (float) $rate <= 0
        ) {
            throw new UnexpectedValueException('Invalid exchange rate.');
        }

        if (
            ! is_string($date)
            || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
        ) {
            throw new UnexpectedValueException('Invalid exchange rate date.');
        }

        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $date) {
            throw new UnexpectedValueException('Invalid exchange rate date.');
        }

        return [
            'rate' => (float) $rate,
            'date' => $date,
        ];
    }

    public function isSupportedCurrency(string $currencyCode): bool
    {
        return collect($this->getCurrencies())
            ->contains('iso_code', $currencyCode);
    }
}
