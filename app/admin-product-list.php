<?php
declare(strict_types=1);

require_once __DIR__ . '/admin-product-identity.php';

function adminProductCurrentEntries(bool $sandboxEnabled): array
{
    if (!$sandboxEnabled) {
        return [currentProducts(), []];
    }
    $published = sandboxPublishedBillingOffers() + sandboxDisplayPlanOffers() + sandboxPublishedFixtureOffers();
    $current = array_map(static fn(array $offer): array => [
        'label' => $offer['label'], 'monthly_usd_cents' => $offer['amount_minor'], 'storage_gb' => $offer['capacity_gb'],
        'one_time' => $offer['kind'] === 'instruction' && $offer['billing_interval'] === null,
        'amount_minor' => $offer['amount_minor'], 'source_version' => $offer['source_version'], 'presentation_version' => $offer['presentation_version'],
    ], $published);
    return [$current, $published];
}

function adminProductMonthlyPrice(mixed $cents): string
{
    return $cents === null ? '—' : 'US$' . number_format((int) $cents / 100, 2) . '/month';
}

function adminProductCurrentPrice(array $item): string
{
    return !empty($item['one_time'])
        ? 'US$' . number_format((int) $item['amount_minor'] / 100, 2) . ' one-time'
        : adminProductMonthlyPrice($item['monthly_usd_cents']);
}

function adminProductHasDraft(array $product, ?array $current, ?array $job): bool
{
    return $product['state'] === 'draft' && ($job['status'] ?? null) !== 'published'
        && (int) ($current['presentation_version'] ?? $current['source_version'] ?? 0) !== (int) $product['id'];
}

function adminProductCatalogBatch(bool $sandboxEnabled, array $fixtureIds): array
{
    $kind = input($_GET, 'kind', 16);
    $status = input($_GET, 'status', 8);
    $search = input($_GET, 'search', 100);
    $after = input($_GET, 'after', 64);
    $row = input($_GET, 'row', 20);
    if (!in_array($kind, ['subscription', 'addon'], true) || !in_array($status, ['', 'active', 'inactive', 'retired'], true)
        || ($row !== '' && !commerceProductId($row))
        || ($after !== '' && (!preg_match('/\A(subscription|addon):([0-9]+)\z/D', $after, $cursor)
            || $cursor[1] !== $kind || !commerceProductId($cursor[2])))) {
        throw new InputError('Choose valid filters and a catalog cursor.');
    }
    [$current] = adminProductCurrentEntries($sandboxEnabled);
    $where = ['p.kind = ?'];
    $params = [$kind];
    if ($row !== '') {
        $where[] = 'p.id = CAST(CAST(? AS CHAR) AS UNSIGNED)';
        $params[] = $row;
    }
    if ($status !== '') {
        $where[] = 'p.status = ?';
        $params[] = $status;
    }
    if (!$sandboxEnabled && $fixtureIds !== []) {
        $where[] = 'p.id NOT IN (' . implode(',', array_fill(0, count($fixtureIds), 'CAST(CAST(? AS CHAR) AS UNSIGNED)')) . ')';
        array_push($params, ...$fixtureIds);
    }
    if ($search !== '') {
        $pattern = '%' . strtr(mb_strtolower($search, 'UTF-8'), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $matches = array_keys(array_filter($current, static fn(array $product): bool => mb_stripos($product['label'], $search) !== false));
        $byName = "LOWER(v.label) LIKE ? ESCAPE '!'";
        if ($matches !== []) {
            $byName .= ' OR p.id IN (' . implode(',', array_fill(0, count($matches), 'CAST(CAST(? AS CHAR) AS UNSIGNED)')) . ')';
        }
        $where[] = '(' . $byName . ')';
        array_push($params, $pattern, ...array_map('strval', $matches));
    }
    if ($after !== '') {
        $where[] = 'p.id > CAST(CAST(? AS CHAR) AS UNSIGNED)';
        $params[] = $cursor[2];
    }
    $condition = implode(' AND ', $where);
    $products = query("SELECT CAST(p.id AS CHAR) AS product_id, p.kind, p.status AS product_status, v.label
        FROM commerce_products p JOIN commerce_product_versions v ON v.id = (
            SELECT MAX(latest.id) FROM commerce_product_versions latest WHERE latest.product_id = p.id)
        WHERE $condition ORDER BY p.id LIMIT 21", $params)->fetchAll();
    $more = count($products) > 20;
    if ($more) {
        array_pop($products);
    }

    $rows = [];
    foreach ($products as $product) {
        $id = $product['product_id'];
        $offer = $current[$id] ?? null;
        $rows[] = ['id' => $id, 'name' => $offer['label'] ?? $product['label'],
            'type' => $product['kind'] === 'addon' ? 'Add-on' : 'Subscription plan', 'status' => ucfirst($product['product_status']),
            'price' => $offer === null ? '—' : adminProductCurrentPrice($offer)];
    }
    $last = end($products);
    return ['rows' => $rows, 'next' => $more ? $last['kind'] . ':' . $last['product_id'] : null];
}
