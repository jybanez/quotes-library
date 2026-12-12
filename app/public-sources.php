<?php
declare(strict_types=1);

const MODERN_VOICES_SOURCE_TYPES = [
    'books-memoirs' => 'Books and memoirs',
    'speeches' => 'Speeches',
    'ted-tedx' => 'TED/TEDx',
    'interviews' => 'Interviews',
    'science-technology' => 'Science and technology',
    'sports-achievement' => 'Sports and achievement',
    'music-songwriting' => 'Music and songwriting',
    'film-television' => 'Film and television',
    'open-knowledge-community' => 'Open knowledge and community voices',
];

function webSourcesPath(?string $category = null, ?string $workId = null): string
{
    return LIBRARY_PATH . '/sources' . ($category === null ? '' : '/' . rawurlencode($category))
        . ($workId === null ? '' : '/' . rawurlencode($workId));
}

function webSourceCategories(): array
{
    $categories = [];
    foreach (MODERN_VOICES_SOURCE_TYPES as $slug => $label) {
        $categories[$slug] = ['slug' => $slug, 'label' => $label, 'path' => webSourcesPath($slug),
            'work_count' => 0, 'quote_count' => 0];
    }
    return $categories;
}

function webSourceWorkId(string $url): string
{
    $parts = parse_url($url);
    // The English transcript and the explicit English-language transcript are the same TED talk.
    // Keep query parameters and locators on all other sources, where they can identify an edition.
    if (is_array($parts) && strtolower($parts['host'] ?? '') === 'www.ted.com'
        && !empty($parts['path']) && str_starts_with($parts['path'], '/talks/')
        && preg_match('/\A(?:view=transcript|language=en)(?:&(?:view=transcript|language=en))?\z/D', $parts['query'] ?? '')) {
        $url = 'https://www.ted.com' . $parts['path'];
    }
    return substr(hash('sha256', $url), 0, 24);
}

function webSourceIndex(array $records): array
{
    $categories = webSourceCategories();
    $works = [];
    $quoteIds = [];
    foreach ($records as $row) {
        $identity = webSourceIdentity($row);
        if ($identity === null) {
            continue;
        }
        [$slug, $key] = $identity;
        if (!isset($works[$slug][$key])) {
            $works[$slug][$key] = ['id' => $key, 'title' => $row['source_title'], 'path' => webSourcesPath($slug, $key),
                'quote_count' => 0, 'artwork' => null];
            $categories[$slug]['work_count']++;
        }
        $quoteIds[$slug][$key][] = (int)$row['id'];
        $works[$slug][$key]['quote_count']++;
        $categories[$slug]['quote_count']++;
    }

    return [$categories, $works, $quoteIds];
}

function webSourceIdentity(array $row): ?array
{
    $slug = array_search($row['source_type'] ?? '', MODERN_VOICES_SOURCE_TYPES, true);
    if ($slug === false || trim($row['source_title'] ?? '') === '' || webSourceLink($row['source_url'] ?? null) === null) {
        return null;
    }
    return [$slug, webSourceWorkId($row['source_url'])];
}

function webSourcesAvailable(array $scope): bool
{
    return !empty($scope['website']) && empty($scope['preview']) && empty($scope['research']);
}

function webQuoteSourceWorkPath(array $scope, int $quoteId): ?string
{
    if (!webSourcesAvailable($scope)) {
        return null;
    }
    $row = webQuery($scope, webModernSourcesSql($scope) . ' AND listed.id = ?',
        [...webListingsParams($scope), $quoteId])->fetch();
    $identity = $row === false ? null : webSourceIdentity($row);
    return $identity === null ? null : webSourcesPath(...$identity);
}

function webModernSourcesSql(array $scope, bool $includeQuotes = false): string
{
    $details = $includeQuotes ? ",
        listed.exact_text, listed.author, listed.source_date, listed.date_label, listed.translator,
        listed.owner_policy, q.edition,
        JSON_UNQUOTE(JSON_EXTRACT(approval.evidence, '$.independent_record.source_subtype')) AS source_subtype,
        JSON_UNQUOTE(JSON_EXTRACT(approval.evidence, '$.independent_record.source_date')) AS original_source_date,
        JSON_UNQUOTE(JSON_EXTRACT(approval.evidence, '$.independent_record.publication_date')) AS published_date,
        JSON_EXTRACT(approval.evidence, '$.independent_record.public_citation') AS public_citation" : '';
    return webListingsSql($scope) . "
        SELECT listed.id, listed.source_url, listed.source_title,
            JSON_UNQUOTE(JSON_EXTRACT(approval.evidence, '$.independent_record.source_type')) AS source_type
            $details
        FROM web_listed listed
        JOIN quotes q ON q.id=listed.id
        JOIN website_owner_approvals approval ON approval.id=listed.owner_approval_id
        WHERE q.source_dataset='Modern Voices'";
}

function webSourcesPage(array $scope, ?string $categorySlug, ?string $workId): array
{
    if (!webSourcesAvailable($scope)
        || ($categorySlug !== null && !isset(MODERN_VOICES_SOURCE_TYPES[$categorySlug]))) {
        throw new InputError('Source not found.', 404);
    }
    $params = webListingsParams($scope);
    $directorySql = webModernSourcesSql($scope) . ' ORDER BY listed.id';
    [$categories, $works, $quoteIds] = webSourceIndex(webQuery($scope, $directorySql, $params)->fetchAll());
    $category = $categories[$categorySlug] ?? null;
    $categoryWorks = $works[$categorySlug] ?? [];
    $work = $categoryWorks[$workId] ?? null;
    $quotes = [];
    if ($workId !== null) {
        if ($work === null) {
            throw new InputError('Source not found.', 404);
        }
        $ids = $quoteIds[$categorySlug][$workId];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $detail = webQuery($scope, webModernSourcesSql($scope, includeQuotes: true) . " AND listed.id IN ($placeholders) ORDER BY listed.id",
            [...$params, ...$ids]);
        foreach ($detail as $row) {
            $source = webQuoteSourceDetails($scope, $row);
            if ($source !== null) {
                $source += ['edition' => $row['edition'] ?: null, 'type_detail' => $row['source_subtype'] ?: null,
                    'original_source_date' => $row['original_source_date'] ?: null, 'published_date' => $row['published_date'] ?: null];
            }
            $quotes[] = ['id' => (int)$row['id'], 'text' => $row['exact_text'], 'attribution' => $row['author'],
                'path' => webQuotePath($row['id']), 'source' => $source];
        }
    }
    uasort($categoryWorks, static fn(array $left, array $right): int =>
        strnatcasecmp($left['title'], $right['title']) ?: strcmp($left['id'], $right['id']));
    return ['categories' => array_values($categories), 'category' => $category, 'works' => array_values($categoryWorks),
        'work' => $work, 'quotes' => $quotes];
}
