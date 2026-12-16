<?php
declare(strict_types=1);

const WEB_SEARCH_BATCH = 12;

function webSearchAvailable(array $scope): bool
{
    return empty($scope['research']) && empty($scope['team'])
        && (!empty($scope['website']) || !empty($scope['preview']) || !empty($scope['public_search']));
}

function webSearchNormalize(string $text): string
{
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text, 'UTF-8')) ?? '');
}

function webSearchSourceItems(array $records): array
{
    [$categories, $works] = webSourceIndex($records);
    $sources = [];
    foreach ($works as $slug => $categoryWorks) {
        foreach ($categoryWorks as $work) {
            $id = $slug . ':' . $work['id'];
            $sources[$id] = ['id' => $id, 'title' => $work['title'], 'url' => $work['path'],
                'category' => $categories[$slug]['label'], 'quote_count' => $work['quote_count']];
        }
    }
    return $sources;
}

function webSearch(array $scope, string $query, string $cursor, bool $quotesOnly = false): array
{
    $term = webSearchNormalize($query);
    if ($term === '') {
        throw new InputError('Enter words to search for.');
    }
    $after = $cursor !== '';
    $cursorPattern = '/\A([1-9][0-9]{0,2}):(?|(author|quote|topic):([a-z]{2,24}|[1-9][0-9]{0,18})|(source):([a-z-]{2,24}:[a-f0-9]{24}))\z/D';
    if ($after && !preg_match($cursorPattern, $cursor, $position)) {
        throw new InputError('The search continuation is invalid. Submit your search again.');
    }

    $sources = !$quotesOnly && webSourcesAvailable($scope)
        ? webSearchSourceItems(webQuery($scope, webModernSourcesSql($scope) . ' ORDER BY listed.id', webListingsParams($scope))->fetchAll())
        : [];
    $sourceTitles = array_map(static fn(array $source): array => [$source['id'], $source['title']], array_values($sources));
    $authors = !empty($scope['website'])
        ? 'SELECT DISTINCT wa.author_id, a.name FROM web_author_listed wa JOIN authors a ON a.id = wa.author_id'
        : 'SELECT author_id, MIN(author) AS name FROM web_listed WHERE author_id IS NOT NULL GROUP BY author_id';
    $topics = implode(', ', array_fill(0, count(LIBRARY_TOPICS), '?'));
    $limit = WEB_SEARCH_BATCH + 1;
    $continuation = $after ? "AND (score < ? OR (score = ? AND (kind, result_id) > (?, ?)))" : '';
    $aliasRank = !$quotesOnly && !empty($scope['website']) ? "
                WHEN kind = 'author' AND EXISTS (
                    SELECT 1 FROM website_author_lookup_aliases lookup
                    WHERE lookup.author_id = CAST(result_id AS UNSIGNED) AND lookup.normalized_alias = needle
                ) THEN 99" : '';
    $params = [...webListingsParams($scope)];
    if (!$quotesOnly) {
        array_push($params, ...[...LIBRARY_TOPICS, jsonValue($sourceTitles)]);
    }
    array_push($params, $term, jsonValue(array_values(array_unique(explode(' ', $term)))));
    if ($after) {
        array_push($params, (int) $position[1], (int) $position[1], $position[2], $position[3]);
    }

    $otherItems = $quotesOnly ? '' : "
            UNION ALL
            SELECT 'author', CAST(author_id AS CHAR), name, '' FROM ($authors) AS search_authors
            UNION ALL
            SELECT 'topic', c.id, c.label, c.id FROM categories c
            WHERE c.id IN ($topics) AND EXISTS (
                SELECT 1 FROM quote_categories tags JOIN web_listed q ON q.id = tags.quote_id WHERE tags.category_id = c.id
            )
            UNION ALL
            SELECT 'source', indexed.source_id, indexed.title, ''
            FROM JSON_TABLE(CAST(? AS JSON), '\$[*]' COLUMNS (
                source_id VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin PATH '\$[0]', title TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci PATH '\$[1]'
            )) AS indexed";
    $rows = webQuery($scope, webListingsSql($scope) . ",
        search_items AS (
            SELECT 'quote' AS kind, CAST(q.id AS CHAR) AS result_id, q.exact_text AS title,
                CONCAT_WS(' ', q.author, w.title, q.source_title) AS detail
            FROM web_listed q JOIN works w ON w.id = q.work_id
            $otherItems
        ), search_fields AS (
            SELECT kind, result_id, title,
                TRIM(REGEXP_REPLACE(LOWER(title), '[^[:alnum:]]+', ' ')) COLLATE utf8mb4_0900_ai_ci AS normalized,
                TRIM(REGEXP_REPLACE(LOWER(detail), '[^[:alnum:]]+', ' ')) COLLATE utf8mb4_0900_ai_ci AS extra
            FROM search_items
        ), search_input AS (
            SELECT CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_0900_ai_ci AS needle, CAST(? AS JSON) AS terms
        ), search_rank AS (
            SELECT kind, result_id, title, CASE
                WHEN kind = 'author' AND normalized = needle THEN 100$aliasRank
                WHEN kind = 'quote' AND normalized = needle THEN 98
                WHEN kind = 'source' AND normalized = needle THEN 97
                WHEN kind = 'topic' AND (normalized = needle OR extra = needle) THEN 96
                WHEN kind = 'quote' AND LOCATE(CONCAT(needle, ' '), CONCAT(normalized, ' ')) = 1 THEN 94
                WHEN kind = 'quote' AND LOCATE(CONCAT(' ', needle, ' '), CONCAT(' ', normalized, ' ')) > 0 THEN 92
                WHEN LOCATE(needle, normalized) = 1 THEN 85
                WHEN LOCATE(needle, normalized) > 0 THEN 75
                WHEN LOCATE(needle, extra) > 0 THEN 50
                WHEN NOT EXISTS (
                    SELECT 1 FROM JSON_TABLE(terms, '\$[*]' COLUMNS (term VARCHAR(200) PATH '\$')) AS words
                    WHERE LOCATE(CONCAT(' ', words.term, ' '), CONCAT(' ', normalized, ' ', extra, ' ')) = 0
                ) THEN 40
                ELSE 0 END AS score
            FROM search_fields CROSS JOIN search_input
        )
        SELECT kind, result_id, title, score FROM search_rank WHERE score > 0 $continuation
        ORDER BY score DESC, kind, result_id LIMIT $limit", $params)->fetchAll();

    $hasMore = count($rows) > WEB_SEARCH_BATCH;
    if ($hasMore) array_pop($rows);
    $byKind = array_column($rows, 'kind');
    $ids = array_column($rows, 'result_id');
    $quoteIds = array_intersect_key($ids, array_filter($byKind, static fn(string $kind): bool => $kind === 'quote'));
    $authorIds = array_intersect_key($ids, array_filter($byKind, static fn(string $kind): bool => $kind === 'author'));
    $quotes = $quoteIds ? array_column(webPublicQuotes($scope, 'search', array_values($quoteIds)), null, 'id') : [];
    $portraits = webPublicAuthorProfiles($scope, array_values($authorIds));
    $results = [];
    foreach ($rows as $row) {
        $id = $row['result_id'];
        $kind = $row['kind'];
        $result = ['key' => "$kind:$id", 'type' => $kind, 'title' => $row['title']];
        if ($kind === 'quote') {
            $quote = $quotes[$id];
            $result += ['url' => webQuotePath($id), 'author' => webQuoteImageAuthor($quote),
                'source' => webQuoteSourceDetails($scope, $quote)['title'] ?? ''];
        } elseif ($kind === 'author') {
            $portrait = $portraits[$id] ?? [];
            $result += ['url' => webAuthorPath($id, !empty($scope['website']) ? $row['title'] : null),
                'portrait' => !empty($portrait['has_portrait']) ? webPublicPortraitUrl((int) $id, $portrait, thumbnail: true) : null];
        } elseif ($kind === 'source') {
            $source = $sources[$id];
            $result += ['url' => $source['url'], 'category' => $source['category'], 'quote_count' => $source['quote_count']];
        } else {
            $result += ['url' => webLibraryPath() . '/category/' . rawurlencode($id)];
        }
        $results[] = $result;
    }
    $last = end($rows);
    return ['results' => $results, 'next' => $hasMore ? "{$last['score']}:{$last['kind']}:{$last['result_id']}" : null];
}
