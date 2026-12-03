<?php
declare(strict_types=1);

// Minor-unit precision and minimum payment amounts from Paddle's supported currencies reference.
const PADDLE_DRAFT_CURRENCIES = [
    'ARS' => [2, 78000], 'AUD' => [2, 110], 'BRL' => [2, 400], 'CAD' => [2, 100],
    'CHF' => [2, 60], 'CLP' => [0, 800], 'CNY' => [2, 510], 'COP' => [2, 298000],
    'CZK' => [2, 1550], 'DKK' => [2, 470], 'EUR' => [2, 65], 'GBP' => [2, 55],
    'HKD' => [2, 550], 'HUF' => [2, 25200], 'ILS' => [2, 250], 'INR' => [2, 6000],
    'JPY' => [0, 100], 'KRW' => [0, 980], 'MXN' => [2, 1370], 'NOK' => [2, 725],
    'NZD' => [2, 120], 'PEN' => [2, 250], 'PLN' => [2, 265], 'RUB' => [2, 5900],
    'SEK' => [2, 680], 'SGD' => [2, 90], 'THB' => [2, 2300], 'TRY' => [2, 2700],
    'TWD' => [2, 2500], 'UAH' => [2, 2900], 'USD' => [2, 70], 'VND' => [0, 20276],
    'ZAR' => [2, 1275],
];

function commerceCurrencySupported(mixed $currency): bool
{
    return is_string($currency) && isset(PADDLE_DRAFT_CURRENCIES[$currency]);
}

function commerceMoneyLabel(string $currency, int|string $amount, string $usdPrefix = 'US$'): string
{
    $digits = PADDLE_DRAFT_CURRENCIES[$currency][0];
    return ($currency === 'USD' ? $usdPrefix : $currency . ' ')
        . number_format((int) $amount / (10 ** $digits), $digits, '.', '');
}

function commerceOfferUnitPrice(array $offer, string $country = ''): array
{
    return $offer['country_prices'][$country]
        ?? ['currency_code' => $offer['currency'], 'amount' => (string) $offer['amount_minor']];
}

function commercePricingCountry(mixed $country): string
{
    return is_string($country) && preg_match('/\A[A-Z]{2}\z/D', $country) ? $country : '';
}
