<?php
declare(strict_types=1);

function recordQuoteSourceClick(array $scope, string $view, bool $canReadCatalog, int $quoteId): void
{
    $contentType = explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0];
    if (!$canReadCatalog || ($_SERVER['HTTP_ORIGIN'] ?? '') !== $scope['origin']
        || ($_SERVER['HTTP_X_QUOTES_LIBRARY_FRAGMENT'] ?? '') !== $view || $contentType !== 'application/json') {
        throw new InputError('Source click unavailable.', 404);
    }

    $body = json_decode((string) file_get_contents('php://input', length: 129), true);
    $key = $body['source'] ?? null;
    if (!is_string($key) || !preg_match('/\A[0-9a-f]{64}\z/D', $key)) {
        throw new InputError('Source click unavailable.', 404);
    }

    $quote = webPublicQuotes($scope, 'quote', $quoteId)[0] ?? null;
    $url = $quote === null ? null : webQuoteSourceUrl(webQuoteSourceDetails($scope, $quote));
    if ($url === null || !hash_equals(hash('sha256', $url), $key)) {
        throw new InputError('Source click unavailable.', 404);
    }

    webQuery($scope, 'INSERT INTO quote_source_clicks (click_day, view_scope, quote_id, source_sha256, click_count)
        VALUES (UTC_DATE(), ?, ?, UNHEX(?), 1)
        ON DUPLICATE KEY UPDATE click_count = click_count + 1', [$view, $quoteId, $key]);
}
