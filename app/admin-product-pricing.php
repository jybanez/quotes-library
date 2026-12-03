<?php
declare(strict_types=1);

require_once __DIR__ . '/commerce-prices.php';

const PADDLE_DRAFT_INTERVALS = ['day', 'week', 'month', 'year'];
const ADDON_DEFAULT_BILLING_CYCLE = ['interval' => 'month', 'frequency' => 1];
const PADDLE_DRAFT_UNSUPPORTED_COUNTRIES = 'AF AQ BY CD CF CU HT IR KP LY ML MM NI RU SD SO SS SY VE YE ZW';

function draftPriceAmount(string $currency, string $price): string
{
    [$digits, $minimum] = PADDLE_DRAFT_CURRENCIES[$currency]
        ?? throw new InputError('Choose a Paddle-supported currency.');
    $fraction = $digits === 0 ? '' : '(?:\.[0-9]{1,' . $digits . '})?';
    if (!preg_match('/\A[0-9]{1,7}' . $fraction . '\z/D', $price)) {
        throw new InputError($digits === 0 ? "$currency prices must be whole numbers." : "Enter a valid $currency price with up to $digits decimal places.");
    }
    [$whole, $decimal] = array_pad(explode('.', $price, 2), 2, '');
    $amount = (int) ($whole . str_pad($decimal, $digits, '0'));
    if ($amount !== 0 && $amount < $minimum) {
        throw new InputError('The minimum paid amount is ' . $currency . ' ' . draftPriceLabel((string) $minimum, $currency) . '.');
    }
    return (string) $amount;
}

function adminDraftPricing(array $data): array
{
    $type = $data['charge_type'] ?? null;
    if (!in_array($type, ['recurring', 'one-time'], true)) {
        throw new InputError('Choose Recurring or One-time pricing.');
    }
    $cycle = null;
    if ($type === 'recurring') {
        $interval = $data['billing_interval'] ?? null;
        $frequency = filter_var($data['billing_frequency'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if (!in_array($interval, PADDLE_DRAFT_INTERVALS, true) || $frequency === false) {
            throw new InputError('Choose a billing interval and enter a positive whole-number frequency.');
        }
        $cycle = ['interval' => $interval, 'frequency' => $frequency];
    }
    $unitPrice = ['currency_code' => 'USD', 'amount' => draftPriceAmount('USD', input($data, 'usd_price', 12, true))];
    $rows = $data['overrides'] ?? [];
    if (!is_array($rows) || count($rows) > 250) {
        throw new InputError('Enter up to 250 regional price overrides.');
    }
    $countries = $rows === [] ? [] : array_fill_keys(
        array_diff(explode(' ', TERRITORIES), explode(' ', PADDLE_DRAFT_UNSUPPORTED_COUNTRIES)), true);
    $seen = [];
    $overrides = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            throw new InputError('Enter a valid regional price override.');
        }
        $codes = preg_split('/[\s,]+/', strtoupper(input($row, 'countries', 800, true)));
        foreach ($codes as $code) {
            if (!isset($countries[$code])) {
                throw new InputError('Use Paddle-supported two-letter country codes for regional prices.');
            }
            if (isset($seen[$code])) {
                throw new InputError("Country $code appears more than once in the regional overrides.");
            }
            $seen[$code] = true;
        }
        $currency = input($row, 'currency', 3, true);
        $overrides[] = ['country_codes' => $codes, 'unit_price' => [
            'currency_code' => $currency, 'amount' => draftPriceAmount($currency, input($row, 'amount', 12, true)),
        ]];
    }
    return ['unit_price' => $unitPrice, 'billing_cycle' => $cycle, 'unit_price_overrides' => $overrides];
}

function draftPriceLabel(string $amount, string $currency = 'USD'): string
{
    return number_format((int) $amount / (10 ** PADDLE_DRAFT_CURRENCIES[$currency][0]), PADDLE_DRAFT_CURRENCIES[$currency][0], '.', '');
}

function productDraftPricing(array $product): array
{
    return isset($product['pricing']) ? json_decode($product['pricing'], true, flags: JSON_THROW_ON_ERROR) : [
        'unit_price' => ['currency_code' => 'USD', 'amount' => isset($product['monthly_usd_cents']) ? (string) $product['monthly_usd_cents'] : null],
        'billing_cycle' => ['interval' => 'month', 'frequency' => 1], 'unit_price_overrides' => [],
    ];
}

function adminPublishedPriceOverrides(int $offerId): array
{
    $prices = query('SELECT country, currency, amount_minor FROM commerce_offer_country_prices WHERE offer_id=? ORDER BY country',
        [$offerId])->fetchAll();
    $overrides = [];
    foreach ($prices as $price) {
        $key = $price['currency'] . ':' . $price['amount_minor'];
        $overrides[$key]['unit_price'] ??= ['currency_code' => $price['currency'], 'amount' => (string) $price['amount_minor']];
        $overrides[$key]['country_codes'][] = $price['country'];
    }
    return array_values($overrides);
}

function adminAddonEditorPricing(array $input, ?array $base, ?array $savedPricing): array
{
    $requested = input($input, 'sub_kind', 16);
    if (($base['sub_kind'] ?? null) === 'license') {
        throw new InputError('This License is available for history only.', 409);
    }
    $subtype = $requested === '' ? ($base === null ? 'storage' : ($base['sub_kind'] ?? null)) : $requested;
    if ($subtype !== null && $subtype !== 'storage') {
        throw new InputError('New add-ons must use the Storage type.');
    }
    $storage = input($input, 'storage_gb', 7);
    $gb = $storage === '' ? null : filter_var($storage, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
    if ($gb === false) {
        throw new InputError('Enter a valid storage allowance.');
    }
    if ($subtype === 'storage' && ($gb === null || $gb < 1)) {
        throw new InputError('Storage requires a positive whole-number allowance.');
    }
    $amount = draftPriceAmount('USD', input($input, 'usd_price', 12, true));
    $stored = $savedPricing['billing_cycle'] ?? null;
    return [$subtype, $gb, [
        'unit_price' => ['currency_code' => 'USD', 'amount' => $amount],
        'billing_cycle' => $subtype === 'storage' ? ($stored ?? ADDON_DEFAULT_BILLING_CYCLE) : $stored,
        'unit_price_overrides' => $savedPricing['unit_price_overrides'] ?? [],
    ]];
}

function adminAddonCadenceModel(string $code, string $subtype, ?array $storedCycle): array
{
    if ($subtype !== 'storage') {
        return $subtype === 'license'
            ? ['cycle' => null, 'state' => 'one-time', 'message' => '']
            : ['cycle' => $storedCycle, 'state' => 'legacy', 'message' => 'This add-on keeps its stored billing terms.'];
    }
    if ($code !== '') {
        $catalog = sandboxCatalog();
        $cadence = commerceAssignedAddonCadence($catalog, commerceAddonAssignedPlanIds($catalog, $code));
        if ($cadence['state'] !== 'unassigned') {
            return $cadence;
        }
    }
    return $storedCycle !== null
        ? ['cycle' => $storedCycle, 'state' => 'stored', 'message' => 'No plans assigned. The add-on keeps its stored billing cadence.']
        : ['cycle' => ADDON_DEFAULT_BILLING_CYCLE, 'state' => 'default', 'message' => 'Monthly until a subscription plan is assigned.'];
}

function adminRequireCompatibleAddonCadence(array $cadence): void
{
    if (in_array($cadence['state'], ['conflict', 'unavailable'], true)) {
        throw new InputError($cadence['message']);
    }
}

function adminCountryPriceMap(mixed $rows): ?array
{
    if (!is_array($rows)) return null;
    $prices = [];
    foreach ($rows as $row) {
        if (!is_array($row['country_codes'] ?? null) || !is_string($row['unit_price']['currency_code'] ?? null)
            || !is_string($row['unit_price']['amount'] ?? null)) return null;
        foreach ($row['country_codes'] as $country) {
            if (!is_string($country) || isset($prices[$country])) return null;
            $prices[$country] = [$row['unit_price']['currency_code'], $row['unit_price']['amount']];
        }
    }
    ksort($prices);
    return $prices;
}

function adminProductEditorPricing(?array $version, ?array $offer): array
{
    $pricing = productDraftPricing($version ?? []);
    if ($offer !== null && in_array((int) ($version['id'] ?? 0),
        [(int) $offer['source_version'], (int) $offer['presentation_version']], true)) {
        if (($version['kind'] ?? null) === 'addon' && !isset($version['pricing'])) {
            $pricing['billing_cycle'] = commerceOfferBillingCycle($offer);
        }
        if (!$pricing['unit_price_overrides']) {
            $pricing['unit_price_overrides'] = adminPublishedPriceOverrides((int) $offer['offer_id']);
        }
    }
    return $pricing;
}

function adminSubscriptionEditorPricing(array $input, ?array $source, array $savedPricing): array
{
    if (array_key_exists('charge_type', $input) && $input['charge_type'] !== 'recurring') {
        throw new InputError('Subscription plans require recurring pricing.');
    }
    $input['charge_type'] = 'recurring';
    unset($input['overrides']);
    $pricing = adminDraftPricing($input);
    $pricing['unit_price_overrides'] = $savedPricing['unit_price_overrides'];
    return [(int) ($source['storage_gb'] ?? 0), $pricing];
}

function draftBillingCycleLabel(?array $cycle): string
{
    if ($cycle === null) {
        return 'One-time';
    }
    return 'Every ' . ($cycle['frequency'] === 1 ? $cycle['interval'] : $cycle['frequency'] . ' ' . $cycle['interval'] . 's');
}
