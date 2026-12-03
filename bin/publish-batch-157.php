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
    fwrite(STDERR, "Usage: php bin/publish-batch-157.php --dry-run|--apply <Batch 156 baseline export> <Batch 157 checkpoint>\n");
    exit(2);
}

const BATCH_157_CHECKPOINT_SHA256 = 'aeafb6aa0ff6229ef0c34601e16a1d1a4a08504d5514aa2ef25d5f73fcea8d9e';
$baseline = readPinnedOwnerCheckpoint($argv[2], 'f4902efdddd0637c2a91f1fe4c92414b7e58eafefffcf5e3e27935e631a75871');
$checkpoint = readPinnedOwnerCheckpoint($argv[3], BATCH_157_CHECKPOINT_SHA256);
$expectedAuthors = [290, 290, 371, 212, 116, 296, 117, 117];

if (count($baseline['approved']) !== 998 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 998
    || $checkpoint['task'] !== 881 || $checkpoint['prior_checkpoint']['task_id'] !== 879
    || $checkpoint['checks']['cumulative_approvals'] !== 1006 || $checkpoint['checks']['independent_assessments'] !== 1284
    || !$checkpoint['checks']['exceptions_byte_identical']
    || array_column($checkpoint['approved'], 'catalog_quote_id') !== range(1270, 1277)
    || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", range(168, 175))
    || array_column(array_column($checkpoint['approved'], 'author'), 'canonical_author_id') !== $expectedAuthors
    || $checkpoint['new_exceptions'] !== [] || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 157 checkpoint differs from the accepted scope.');
}

$handoff = prepareOwnerCheckpoint($checkpoint + ['exclusion_ids' => [
    'CREATIVITY-239', 'CREATIVITY-240', 'GRATITUDE-002', 'GRATITUDE-322', 'GRATITUDE-337', 'GRATITUDE-338',
    'PEACE-016', 'WISDOM-002', 'GROWTH-100', 'GROWTH-103', 'GROWTH-154', 'GROWTH-156', 'GROWTH-157',
]]);
foreach ($handoff['new_approvals'] as &$approval) {
    $source = $approval['source'];
    $approval['audit_record']['public_citation'] = [
        'credit' => $source['credit'],
        'locator' => $source['locator'],
        'context' => $source['edition'],
    ];
}
unset($approval);

$release = [
    'handoff_messages' => [18278, 18243, 18240, 18227, 17178],
    'sha256' => BATCH_157_CHECKPOINT_SHA256,
    'publication_message' => 18291,
];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($handoff, $baseline, $release): array {
    $holds = ownerCatalogRows($db, 'SELECT id, candidate_id, review_version FROM quotes
        WHERE id IN (1214, 1222, 1233, 1247, 1261) ORDER BY id FOR UPDATE');
    if (array_map('intval', array_column($holds, 'id')) !== [1214, 1222, 1233, 1247, 1261]
        || array_column($holds, 'candidate_id') !== ['HOPE-112', 'HOPE-120', 'HOPE-131', 'HOPE-145', 'HOPE-159']
        || array_map('intval', array_column($holds, 'review_version')) !== [0, 0, 0, 0, 0]
        || ownerCatalogRows($db, 'SELECT quote_id FROM website_owner_approvals WHERE quote_id IN (1214, 1222, 1233, 1247, 1261)')) {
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
