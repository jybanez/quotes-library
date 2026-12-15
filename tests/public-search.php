<?php
declare(strict_types=1);

$root = dirname(__DIR__);
foreach (['common', 'review', 'publisher', 'public-library', 'public-sources', 'public-search', 'public-portraits', 'website-publication'] as $file) {
    require_once "$root/app/$file.php";
}

function assertSearch(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$type = 'Books and memoirs';
$fixtures = [
    ['id' => 1, 'source_title' => 'A Shared Title', 'source_url' => 'https://example.com/edition?a=1', 'source_type' => $type],
    ['id' => 2, 'source_title' => 'A Shared Title', 'source_url' => 'https://example.com/edition?a=1', 'source_type' => $type],
    ['id' => 3, 'source_title' => 'A Shared Title', 'source_url' => 'https://example.com/edition?a=2', 'source_type' => $type],
    ['id' => 4, 'source_title' => 'No public source', 'source_url' => '', 'source_type' => $type],
];
$items = webSearchSourceItems($fixtures);
assertSearch(count($items) === 2 && count(array_unique(array_column($items, 'url'))) === 2
    && array_values(array_column($items, 'quote_count')) === [2, 1]
    && array_unique(array_column($items, 'title')) === ['A Shared Title'],
    'Search must keep distinct same-title editions, group repeated excerpts, and skip an unmapped work.');

if (!in_array('--verify-published', $argv, true)) {
    fwrite(STDOUT, "Search source identity fixtures passed.\n");
    exit;
}

$scope = ['website' => true, 'preview' => false, 'country' => 'PH', 'language' => 'en',
    'now' => (string) query('SELECT UTC_TIMESTAMP(6)')->fetchColumn()];
db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
db()->beginTransaction();
try {
    $cooperKey = 'source:books-memoirs:ec0a39eda4056886e4eea6f0';
    $cooperUrl = '/library/sources/books-memoirs/ec0a39eda4056886e4eea6f0';
    foreach (['A Voice from the South', 'A VOICE—from THE SOUTH!', 'voice from the sou'] as $term) {
        $hits = webSearch($scope, $term, '')['results'];
        assertSearch(array_column($hits, 'key') === [$cooperKey, 'quote:4130'] || (
            $term === 'voice from the sou' && $hits[0]['key'] === $cooperKey
        ), 'Cooper title variants must find the work, with a separate quote for exact normalized matches.');
        assertSearch($hits[0] === ['key' => $cooperKey, 'type' => 'source', 'title' => 'A Voice from the South',
            'url' => $cooperUrl, 'category' => 'Books and memoirs', 'quote_count' => 1],
            'Cooper source path or metadata differs from the directory.');
    }

    $ted = webSearch($scope, 'How film transforms the way we see the world', '')['results'];
    assertSearch(array_column($ted, 'key') === [
        'source:ted-tedx:b0ff6ec5ff317659e6ad4902', 'quote:3742', 'quote:3995',
    ] && $ted[0]['quote_count'] === 2, 'TED transcript variants must share one Source row and keep both quotes.');

    $rest = webSearch($scope, 'A Voice from the South', '97:' . $cooperKey);
    assertSearch(array_column($rest['results'], 'key') === ['quote:4130'] && $rest['next'] === null,
        'A continuation after a Source row must keep the remaining quote.');
    $first = webSearch($scope, 'writing', '');
    assertSearch(count($first['results']) === WEB_SEARCH_BATCH && $first['next'] !== null
        && in_array('source', array_column($first['results'], 'type'), true), 'Expected mixed search and a continuation.');
    $second = webSearch($scope, 'writing', $first['next']);
    assertSearch($second['results'] && !array_intersect(array_column($first['results'], 'key'), array_column($second['results'], 'key')),
        'Continuation must not duplicate or drop the remaining page.');
    $firstQuotes = webSearch($scope, 'writing', '', quotesOnly: true);
    assertSearch(count($firstQuotes['results']) === WEB_SEARCH_BATCH && $firstQuotes['next'] !== null,
        'Quote-only search must fill pages with quotes.');
    $nextQuotes = webSearch($scope, 'writing', $firstQuotes['next'], quotesOnly: true);
    assertSearch($nextQuotes['results']
        && array_unique(array_column([...$firstQuotes['results'], ...$nextQuotes['results']], 'type')) === ['quote']
        && !array_intersect(array_column($firstQuotes['results'], 'key'), array_column($nextQuotes['results'], 'key')),
        'Quote-only search must exclude other result types across pages.');

    assertSearch(webSearch($scope, 'Anna Julia Cooper', '')['results'][0]['key'] === 'author:1640'
        && webSearch($scope, 'wisdom', '')['results'][0]['key'] === 'topic:wisdom',
        'Existing exact author and topic ranking must remain.');
    foreach (['The people made me stay meet Mari Avetisyan the Wikimedian of the Year', 'Gibran on Friendship'] as $term) {
        assertSearch(!in_array('source', array_column(webSearch($scope, $term, '')['results'], 'type'), true),
            'Unpublished and unmapped works must not appear as Sources.');
    }
    assertSearch(webSearch($scope, 'zzqplkmvx-unmatched-fictional-search', '') === ['results' => [], 'next' => null],
        'Unmatched search must return no results.');
    try {
        webSearch($scope, 'writing', '97:source:books-memoirs:invalid');
        throw new RuntimeException('Malformed Source cursor was accepted.');
    } catch (InputError $error) {
        assertSearch($error->status === 422, 'Malformed Source cursor must produce a validation error.');
    }

    fwrite(STDOUT, "Published search ranking, normalization, continuation, visibility and source identity passed.\n");
} finally {
    db()->rollBack();
}
