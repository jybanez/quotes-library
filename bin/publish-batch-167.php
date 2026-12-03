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
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 6) {
    fwrite(STDERR, "Usage: php bin/publish-batch-167.php --dry-run|--apply <Batch 164 baseline export> <Batch 165 checkpoint> <Batch 166 checkpoint> <Batch 167 checkpoint>\n");
    exit(2);
}

const BATCH_167_CHECKPOINT_SHA256 = '79e5b7185b5108840a13ce77a9ef2ddd8cc21ff462b843eb88f436c4a7220eee';
$baseline = readPinnedOwnerCheckpoint($argv[2], '93d4dc11257769750718607eb1cd4fc13e5d98a09a4571cd0713b4864fc70d8b');
$prior = readPinnedOwnerCheckpoint($argv[3], 'e2bd14a3ba173ccfca767a7bde2dd5e3a0b435637c51e7c009dc4da429614641');
$previous = readPinnedOwnerCheckpoint($argv[4], '8700bf1b6dced9e0fa1ab591737660cfafcbf68beb797190524464c5bee36d5d');
$checkpoint = readPinnedOwnerCheckpoint($argv[5], BATCH_167_CHECKPOINT_SHA256);
$baseline['approved'] = array_merge($baseline['approved'], $prior['approved'], $previous['approved']);
$expectedAuthors = [318, 318, 109, 109, 109, 109, 221, 123];

if (count($baseline['approved']) !== 1074 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 1074
    || $checkpoint['task'] !== 897 || $checkpoint['prior_checkpoint']['task_id'] !== 896
    || $checkpoint['checks']['cumulative_approvals'] !== 1082 || $checkpoint['checks']['independent_assessments'] !== 1364
    || !$checkpoint['checks']['prior_exception_rows_unchanged']
    || array_column($checkpoint['approved'], 'catalog_quote_id') !== range(1350, 1357)
    || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", range(248, 255))
    || array_column(array_column($checkpoint['approved'], 'author'), 'canonical_author_id') !== $expectedAuthors
    || $checkpoint['new_exceptions'] !== []
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 167 checkpoint differs from the accepted scope.');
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
    'handoff_messages' => [18559, 18455, 18450, 18432, 18554, 18581, 17178],
    'sha256' => BATCH_167_CHECKPOINT_SHA256,
    'publication_message' => 18563,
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
