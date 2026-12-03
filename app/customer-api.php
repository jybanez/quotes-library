<?php
declare(strict_types=1);

function productionScopeParams(array $scope): array
{
    return [$scope['country'], $scope['language'], $scope['use']];
}

function latestProductionRelease(array $scope): array
{
    $release = query("SELECT release_id, catalog_version FROM catalog_releases WHERE environment = 'production'
        AND country_code = ? AND language = ? AND use_code = ? ORDER BY catalog_version DESC LIMIT 1",
        productionScopeParams($scope))->fetch();
    if (!$release) {
        throw new InputError('No published release exists for this scope.', 404);
    }
    return $release;
}

function productionCategories(array $scope): array
{
    $release = latestProductionRelease($scope);
    $envelope = query("SELECT manifest FROM catalog_releases WHERE release_id = ?", [$release['release_id']])->fetchColumn();
    $manifest = json_decode(base64_decode(json_decode($envelope, true, flags: JSON_THROW_ON_ERROR)['payload'], true),
        true, flags: JSON_THROW_ON_ERROR);
    $labels = array_column(categoryList(), 'label', 'id');
    $categories = [];
    foreach ($manifest['category_counts'] as $id => $count) {
        $categories[] = ['id' => $id, 'label' => $labels[$id] ?? $id, 'eligible_count' => $count];
    }
    return $release + ['scope' => $scope, 'categories' => $categories];
}

function publishedQuote(int $quoteId, array $scope): array
{
    $params = productionScopeParams($scope);
    db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    return transaction(function () use ($quoteId, $scope, $params): array {
        $release = latestProductionRelease($scope);
        $bytes = query('SELECT snapshot FROM catalog_release_quotes WHERE release_id = ? AND quote_id = ?',
            [$release['release_id'], $quoteId])->fetchColumn();
        $snapshot = $bytes === false ? null : json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);

        $event = query("SELECT r.sequence, r.event_type, r.effective_at, r.notice FROM catalog_revocations r
            WHERE r.environment = 'production' AND r.quote_id = ? AND r.country_code = ? AND r.language = ?
            AND r.use_code = ? AND r.effective_at <= UTC_TIMESTAMP(6)
            AND (r.event_type IN ('withdrawn', 'restricted') OR r.source_review_version >= ?)
            AND EXISTS (SELECT 1 FROM catalog_release_quotes sq JOIN catalog_releases cr ON cr.release_id = sq.release_id
                WHERE sq.quote_id = r.quote_id AND cr.environment = 'production' AND cr.country_code = r.country_code
                AND cr.language = r.language AND cr.use_code = r.use_code)
            ORDER BY FIELD(r.event_type, 'withdrawn', 'restricted', 'corrected'), r.sequence DESC LIMIT 1",
            [$quoteId, ...$params, $snapshot['revision'] ?? 0])->fetch();
        if ($event) {
            return [410, ['quote_id' => (string) $quoteId, 'scope' => $scope, 'status' => $event['event_type'],
                'notice' => $event['notice'], 'effective_at' => catalogTime($event['effective_at']),
                'sequence' => (int) $event['sequence']]];
        }
        if ($snapshot === null) {
            throw new InputError('Quote not found in the latest published release for this scope.', 404);
        }
        return [200, $release + ['scope' => $scope, 'quote' => $snapshot]];
    });
}

function dispatchCustomerApi(string $path): never
{
    $quoteMatch = [];
    $packMatch = [];
    $isQuote = preg_match('#\A/v1/quotes/([1-9][0-9]{0,18})\z#D', $path, $quoteMatch) === 1;
    $isPack = preg_match('#\A/v1/releases/([0-9a-f]{32})/pack\z#D', $path, $packMatch) === 1;
    if (!$isQuote && !$isPack && !in_array($path, ['/v1/categories', '/v1/releases/latest', '/v1/revocations'], true)) {
        throw new InputError('API route not found.', 404);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new InputError('Method not allowed.', 405);
    }
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
    if ($authorization === null) {
        $headers = array_change_key_case((array) getallheaders(), CASE_LOWER);
        $authorization = $headers['authorization'] ?? '';
    }
    requireCustomerBearer($authorization);
    if (catalogEnvironment() !== 'production') {
        throw new InputError('No published release exists for this scope.', 404);
    }
    [$country, $use, $language] = catalogScope($_GET);
    $scope = catalogScopeData($country, $use, $language);
    if ($isQuote) {
        [$status, $data] = publishedQuote(positiveId($quoteMatch[1]), $scope);
        reply($data, $status);
    }
    if ($isPack) {
        $found = query("SELECT pack FROM catalog_releases WHERE environment = 'production' AND release_id = ?
            AND country_code = ? AND language = ? AND use_code = ?", [$packMatch[1], ...productionScopeParams($scope)])->fetchColumn();
        if ($found === false) {
            throw new InputError('Published pack not found for this scope.', 404);
        }
        downloadCatalogJson($found, 'quotes-' . $packMatch[1] . '-pack.json');
    }
    switch ($path) {
        case '/v1/categories':
            reply(productionCategories($scope));
        case '/v1/releases/latest':
            $release = latestProductionRelease($scope);
            $manifest = query('SELECT manifest FROM catalog_releases WHERE release_id = ?', [$release['release_id']])->fetchColumn();
            downloadCatalogJson($manifest, 'quotes-' . $release['release_id'] . '-manifest.json');
        case '/v1/revocations':
            $feed = signedRevocationFeed($scope, revocationCursor($_GET), 'production', 'latestProductionRelease');
            downloadCatalogJson($feed, 'quotes-revocations.json');
    }
}
