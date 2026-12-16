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

function webPortraitSourcePath(int $authorId): string
{
    return webSourcesPath('portrait', (string) $authorId);
}

function webPortraitCreditSummary(string $credit, ?string $linkedLicense = null): string
{
    // The linked portrait source retains the complete, approved wording and disclosures.
    $siteEdits = '(?:further )?site (?:solo crop|crop|resize)(?:, resize,?)? and WebP conversion';
    $summary = preg_replace([
        '/(?:,\s*|\s+)via (?:Wikimedia Commons(?: and Flickr)?|Flickr(?: and Wikimedia Commons)?|WikiPortraits and Wikimedia Commons)(?=[.;,]|\s*$)/iu',
        '/(?:^|(?<=\.)\s+)(?:' . $siteEdits . '|(?:Cropped(?: again)?, )?resized and converted to WebP)\.(?=\s|$)/iu',
        '/,\s+' . $siteEdits . '(?=\.(?:\s|$)|$)/iu',
    ], '', $credit);
    $summary ??= $credit;

    if ($linkedLicense !== null && preg_match('/\ACC(?: BY(?:-SA)? [0-9]+\.[0-9]+|0(?: 1\.0)?)(?: [\p{L}]+)*\z/u', $linkedLicense)) {
        $short = preg_replace('/ (International|Generic|Unported|Universal)\z/', '', $linkedLicense);
        $license = preg_quote($linkedLicense, '/');
        if ($short !== $linkedLicense) {
            $license .= '|' . preg_quote($short, '/');
        }
        if ($short === 'CC0 1.0') {
            $license .= '|CC0';
        }
        $license = '(?:' . $license . ')';
        $summary = preg_replace([
            '/(?:^|(?<=\.)\s+)(?:Both WebP adaptations distributed under )?' . $license . '(?: applies to both adaptations)?\.(?=\s|$)/iu',
            '/(?:[,;]\s*|\s+·\s+)(?:licensed under )?' . $license . '(?=\s*(?:[.,;·]|$))/iu',
            '/\s*\(' . $license . '\)(?=[.;,]|\s*$)/iu',
        ], '', $summary) ?? $summary;
    }

    $summary = trim($summary);
    return $summary === '' ? $credit : $summary;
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

function webSourceArtwork(string $category, string $workId): ?array
{
    if ($category !== 'film-television') {
        return null;
    }

    // These exact frames were verified in Syndicatum #24970 and approved for release in #25047.
    return match ($workId) {
        'f89a3f16120f61267142f71e' => [
            'path' => '/assets/source-works/f89a3f16120f61267142f71e.jpg',
            'width' => 1920,
            'height' => 1080,
            'alt' => 'Proog in Elephants Dream',
            'credit' => 'Elephants Dream still © 2006 Blender Foundation / Netherlands Media Art Institute',
            'credit_url' => 'https://www.elephantsdream.org/',
            'credit_host' => 'www.elephantsdream.org',
            'source_url' => 'https://orange.blender.org/media-gallery/',
            'license' => 'CC BY 2.5',
            'license_url' => 'https://creativecommons.org/licenses/by/2.5/',
        ],
        '5daa1cc5e089e5a2d6fdda86' => [
            'path' => '/assets/source-works/5daa1cc5e089e5a2d6fdda86.jpg',
            'width' => 960,
            'height' => 540,
            'alt' => 'Rama, Hanuman, and Sita in the rain',
            'credit' => 'Sita Sings the Blues still by Nina Paley',
            'credit_url' => 'https://www.ninapaley.com/',
            'credit_host' => 'www.ninapaley.com',
            'source_url' => 'https://www.sitasingstheblues.com/stills.html',
            'license' => 'CC BY-SA 3.0 US',
            'license_url' => 'https://creativecommons.org/licenses/by-sa/3.0/us/',
        ],
        default => null,
    };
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
                'quote_count' => 0, 'artwork' => webSourceArtwork($slug, $key)];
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
        listed.owner_policy, q.edition, listed.work_id,
        EXISTS (SELECT 1 FROM web_work_listed attributed
            JOIN website_work_author_aliases alias ON alias.work_id = attributed.work_id
            WHERE attributed.id = listed.id AND alias.author_id = listed.author_id) AS retired_work_author,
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
            [...$params, ...$ids])->fetchAll();
        $attributions = webWorkAttributions($scope, array_column($detail, 'work_id'));
        foreach ($detail as $row) {
            $attribution = $attributions[$row['work_id']] ?? null;
            if ($attribution !== null && $attribution['source_url'] === $row['source_url']) {
                $work['attribution'] ??= $attribution;
            }
            $source = webQuoteSourceDetails($scope, $row);
            if ($source !== null) {
                $source += ['edition' => $row['edition'] ?: null, 'type_detail' => $row['source_subtype'] ?: null,
                    'original_source_date' => $row['original_source_date'] ?: null, 'published_date' => $row['published_date'] ?: null];
            }
            $quotes[] = ['id' => (int)$row['id'], 'text' => $row['exact_text'],
                'attribution' => $row['retired_work_author'] ? '' : $row['author'],
                'path' => webQuotePath($row['id']), 'source' => $source];
        }
    }
    uasort($categoryWorks, static fn(array $left, array $right): int =>
        strnatcasecmp($left['title'], $right['title']) ?: strcmp($left['id'], $right['id']));
    return ['categories' => array_values($categories), 'category' => $category, 'works' => array_values($categoryWorks),
        'work' => $work, 'quotes' => $quotes];
}
