<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/common.php';
require_once dirname(__DIR__) . '/app/review.php';
require_once dirname(__DIR__) . '/app/publisher.php';
require_once dirname(__DIR__) . '/app/public-library.php';
require_once dirname(__DIR__) . '/app/public-sources.php';
require_once dirname(__DIR__) . '/app/website-publication.php';

function assertSources(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

$talk = 'https://www.ted.com/talks/example';
$book = 'https://example.com/edition-one';
$secondBook = 'https://example.com/edition-two';
[$categories, $works] = webSourceIndex([
    ['id' => 1, 'source_title' => 'A TED talk', 'source_url' => "$talk?view=transcript", 'source_type' => 'TED/TEDx'],
    ['id' => 2, 'source_title' => 'A TED talk', 'source_url' => "$talk?language=en&view=transcript", 'source_type' => 'TED/TEDx'],
    ['id' => 3, 'source_title' => 'A shared title', 'source_url' => $book, 'source_type' => 'Books and memoirs'],
    ['id' => 4, 'source_title' => 'A shared title', 'source_url' => $secondBook, 'source_type' => 'Books and memoirs'],
    ['id' => 5, 'source_title' => 'Missing public credit', 'source_url' => 'javascript:invalid', 'source_type' => 'Books and memoirs'],
]);
assertSources(count($categories) === 9 && $categories['ted-tedx']['work_count'] === 1
    && $categories['ted-tedx']['quote_count'] === 2, 'English TED transcript variants must represent one work and two quotes.');
assertSources($categories['books-memoirs']['work_count'] === 2
    && array_keys($works['books-memoirs']) === [webSourceWorkId($book), webSourceWorkId($secondBook)],
    'Separate editions with the same title must remain independently addressable.');
assertSources($works['books-memoirs'][webSourceWorkId($book)]['artwork'] === null,
    'A work without approved artwork must allow the category fallback.');

if (($argv[1] ?? '') !== '--verify-published') {
    fwrite(STDOUT, "Source identity fixture passed.\n");
    exit;
}

$scope = ['website' => true, 'preview' => false, 'country' => 'PH', 'language' => 'en',
    'now' => (string)query('SELECT UTC_TIMESTAMP(6)')->fetchColumn()];
db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
db()->beginTransaction();
try {
    $landing = webSourcesPage($scope, null, null);
    assertSources(count($landing['categories']) === 9, 'Expected nine public categories.');
    $published = query('SELECT COUNT(*) FROM (' . websiteOwnerListingsSql('UTC_TIMESTAMP(6)', "'en'") .
        ") owner JOIN quotes q ON q.id=owner.id WHERE q.source_dataset='Modern Voices'")->fetchColumn();
    assertSources((int)$published === array_sum(array_column($landing['categories'], 'quote_count')),
        'Directory totals do not cover exactly the published Modern Voices rows.');
    foreach ($landing['categories'] as $category) {
        $page = webSourcesPage($scope, $category['slug'], null);
        assertSources(count($page['works']) === $category['work_count']
            && array_sum(array_column($page['works'], 'quote_count')) === $category['quote_count'],
            'Work counts differ from the category.');
    }

    $tedId = webSourceWorkId('https://www.ted.com/talks/sharmeen_obaid_chinoy_how_film_transforms_the_way_we_see_the_world');
    $detail = webSourcesPage($scope, 'ted-tedx', $tedId);
    assertSources(count($detail['quotes']) === 2 && $detail['work']['quote_count'] === 2,
        'Expected both signed-off excerpts from the same Sharmeen Obaid-Chinoy talk.');
    foreach ($detail['quotes'] as $quote) {
        $public = webPublicQuotes($scope, 'quote', $quote['id'])[0] ?? null;
        $credits = $public === null ? null : webQuoteSourceDetails($scope, $public);
        assertSources($public !== null && $quote['path'] === webQuotePath($quote['id'])
            && $quote['attribution'] === $public['author'] && $quote['source']['citation'] === $credits['citation']
            && $quote['source']['url'] === $credits['url'], 'Source detail differs from the published quote and credit.');
    }
    foreach ([
        [$scope, 'missing', null],
        [$scope, 'film-television', $tedId],
        [$scope, 'interviews', webSourceWorkId('https://diff.wikimedia.org/2026/08/30/the-people-made-me-stay-meet-mari-avetisyan-the-wikimedian-of-the-year/')],
        [$scope + ['research' => true], null, null],
    ] as [$requestedScope, $slug, $workId]) {
        try {
            webSourcesPage($requestedScope, $slug, $workId);
            throw new RuntimeException('Missing, held, cross-category or research route was accepted.');
        } catch (InputError $error) {
            assertSources($error->status === 404, 'Unavailable directory requests must return 404.');
        }
    }

    fwrite(STDOUT, sprintf("%d categories, %d works, %d published quotes, date/credit parity and 404 cases passed.\n",
        count($landing['categories']), array_sum(array_column($landing['categories'], 'work_count')), $published));
} finally {
    db()->rollBack();
}
