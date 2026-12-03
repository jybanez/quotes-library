<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
require $root . '/app/common.php';
require $root . '/app/review.php';
require $root . '/app/public-library.php';
require $root . '/app/website-publication.php';
require __DIR__ . '/owner-publication-catalog.php';
require __DIR__ . '/owner-publication-checkpoint.php';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 4) {
    fwrite(STDERR, "Usage: php bin/publish-batch-160.php --dry-run|--apply <Batch 159 baseline export> <Batch 160 checkpoint>\n");
    exit(2);
}

const BATCH_160_CHECKPOINT_SHA256 = 'd6f4aa7bf63fc5cf9a197fed8232e082dc73233cba9e355548ab3219d538e2fb';
$baseline = readPinnedOwnerCheckpoint($argv[2], '83462938680dbe06887d666f82a1c99ba9c63c8ad4145a9e5260b4910e2ea02c');
$checkpoint = readPinnedOwnerCheckpoint($argv[3], BATCH_160_CHECKPOINT_SHA256);
$expectedAuthors = [193, 193, 193, 311, 194, 194, 312];

if (count($baseline['approved']) !== 1019 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 1019
    || $checkpoint['task'] !== 886 || $checkpoint['prior_checkpoint']['task_id'] !== 883
    || $checkpoint['checks']['cumulative_approvals'] !== 1026 || $checkpoint['checks']['independent_assessments'] !== 1308
    || !$checkpoint['checks']['prior_exception_rows_unchanged']
    || array_column($checkpoint['approved'], 'catalog_quote_id') !== [1294, 1295, 1296, 1297, 1298, 1299, 1301]
    || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", [192, 193, 194, 195, 196, 197, 199])
    || array_column(array_column($checkpoint['approved'], 'author'), 'canonical_author_id') !== $expectedAuthors
    || array_column($checkpoint['new_exceptions'], 'catalog_quote_id') !== [1300]
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 160 checkpoint differs from the accepted scope.');
}

$handoff = prepareOwnerCheckpoint($checkpoint + ['exclusion_ids' => [
    'CREATIVITY-239', 'CREATIVITY-240', 'GRATITUDE-002', 'GRATITUDE-322', 'GRATITUDE-337', 'GRATITUDE-338',
    'PEACE-016', 'WISDOM-002', 'GROWTH-100', 'GROWTH-103', 'GROWTH-154', 'GROWTH-156', 'GROWTH-157',
]]);
foreach ($handoff['new_approvals'] as &$approval) {
    $source = $approval['source'];
    if ($approval['candidate_id'] === 'HOPE-197' && $source['date'] !== null) {
        throw new RuntimeException('The pinned English epigraph must have no display date.');
    }
    $approval['audit_record']['public_citation'] = [
        'credit' => $source['credit'],
        'locator' => $source['locator'],
        'context' => $source['edition'],
    ];
}
unset($approval);

$release = [
    'handoff_messages' => [18377, 18312, 18305, 18287, 17178],
    'sha256' => BATCH_160_CHECKPOINT_SHA256,
    'publication_message' => 18382,
];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($handoff, $baseline, $release): array {
    $holds = ownerCatalogRows($db, 'SELECT id, candidate_id, review_version FROM quotes
        WHERE id IN (1214, 1222, 1233, 1247, 1261, 1285, 1286, 1289, 1300) ORDER BY id FOR UPDATE');
    if (array_map('intval', array_column($holds, 'id')) !== [1214, 1222, 1233, 1247, 1261, 1285, 1286, 1289, 1300]
        || array_column($holds, 'candidate_id') !== ['HOPE-112', 'HOPE-120', 'HOPE-131', 'HOPE-145', 'HOPE-159', 'HOPE-183', 'HOPE-184', 'HOPE-187', 'HOPE-198']
        || array_map('intval', array_column($holds, 'review_version')) !== [0, 0, 0, 0, 0, 0, 0, 0, 0]
        || ownerCatalogRows($db, 'SELECT quote_id FROM website_owner_approvals WHERE quote_id IN (1214, 1222, 1233, 1247, 1261, 1285, 1286, 1289, 1300)')) {
        throw new RuntimeException('An inherited HOPE hold requires reconciliation.');
    }

    $reused = [];
    foreach ($handoff['new_approvals'] as $approval) {
        $author = $approval['author'];
        $canonical = ownerCatalogRows($db, 'SELECT a.id FROM authors a
            JOIN research_author_profiles r ON r.id = a.research_author_id
            WHERE r.id = ? AND r.registry_id = ? AND BINARY a.name = BINARY ? FOR UPDATE',
            [$author['research_profile_id'], $author['registry_id'], $author['name']]);
        if ($author['canonical_profile_action'] !== 'reuse'
            || array_map('intval', array_column($canonical, 'id')) !== [$author['canonical_author_id']]) {
            throw new RuntimeException('Canonical author mapping differs for ' . $approval['candidate_id'] . '.');
        }
        $reused[$author['name']] = $author['canonical_author_id'];
    }

    return reconcileOwnerCheckpoint($db, $handoff, $baseline, $release) + ['reused_authors' => $reused];
});
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
