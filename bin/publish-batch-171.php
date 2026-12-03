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
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 10) {
    fwrite(STDERR, "Usage: php bin/publish-batch-171.php --dry-run|--apply <Batch 164 baseline export> <Batch 165 checkpoint> <Batch 166 checkpoint> <Batch 167 checkpoint> <Batch 168 checkpoint> <Batch 169 checkpoint> <Batch 170 checkpoint> <Batch 171 checkpoint>\n");
    exit(2);
}

const BATCH_171_CHECKPOINT_SHA256 = '0b2af8246ebfa3395337e42eefcf1368d8b834d64a83d758033a78b5d9b2c3e4';
$baseline = readPinnedOwnerCheckpoint($argv[2], '93d4dc11257769750718607eb1cd4fc13e5d98a09a4571cd0713b4864fc70d8b');
$prior = readPinnedOwnerCheckpoint($argv[3], 'e2bd14a3ba173ccfca767a7bde2dd5e3a0b435637c51e7c009dc4da429614641');
$previous = readPinnedOwnerCheckpoint($argv[4], '8700bf1b6dced9e0fa1ab591737660cfafcbf68beb797190524464c5bee36d5d');
$batch167 = readPinnedOwnerCheckpoint($argv[5], '79e5b7185b5108840a13ce77a9ef2ddd8cc21ff462b843eb88f436c4a7220eee');
$batch168 = readPinnedOwnerCheckpoint($argv[6], 'bef17f8577aeb93905d4ce7659066659fc0a16c55141bc1b9737525e0052d37d');
$batch169 = readPinnedOwnerCheckpoint($argv[7], '21539efacfa77878c13bc089ca92a4f710cca2b28a83e7b51361dd14d676d891');
$batch170 = readPinnedOwnerCheckpoint($argv[8], '1cc7a40740d336994893fc5e959a3bf12e13106a215593c1091c17d7b4c373eb');
$checkpoint = readPinnedOwnerCheckpoint($argv[9], BATCH_171_CHECKPOINT_SHA256);
$baseline['approved'] = array_merge($baseline['approved'], $prior['approved'], $previous['approved'], $batch167['approved'], $batch168['approved'], $batch169['approved'], $batch170['approved']);
$expectedAuthors = [133, 133, 245, 245, 245, 225, 225, 123];

if (count($baseline['approved']) !== 1106 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 1106
    || $checkpoint['task'] !== 903 || $checkpoint['prior_verified_checkpoint']['task_id'] !== 900
    || $checkpoint['checks']['cumulative_approvals'] !== 1114 || $checkpoint['checks']['independent_assessments'] !== 1396
    || !$checkpoint['checks']['prior_exception_rows_unchanged']
    || array_column($checkpoint['approved'], 'catalog_quote_id') !== range(1382, 1389)
    || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", range(280, 287))
    || array_column(array_column($checkpoint['approved'], 'author'), 'canonical_author_id') !== $expectedAuthors
    || array_map(static fn(array $row): int => substr_count($row['approved_display_text'], "\n") + 1,
        array_slice($checkpoint['approved'], 2, 3)) !== [2, 2, 2]
    || $checkpoint['new_exceptions'] !== []
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 171 checkpoint differs from the accepted scope.');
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
    'handoff_messages' => [18617, 18520, 18516, 18501, 18622, 18664, 18672, 18674, 17178],
    'sha256' => BATCH_171_CHECKPOINT_SHA256,
    'publication_message' => 18674,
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
    foreach ($handoff['new_approvals'] as &$approval) {
        $author = $approval['author'];
        $canonical = ownerCatalogRows($db, 'SELECT a.id FROM authors a
            JOIN research_author_profiles r ON r.id = a.research_author_id
            WHERE r.id = ? AND r.registry_id = ? AND BINARY a.name = BINARY ?
              AND BINARY r.display_name = BINARY ? FOR UPDATE',
            [$author['research_profile_id'], $author['registry_id'], $author['name'], $author['research_profile_name']]);
        if ($author['canonical_profile_action'] !== 'reuse'
            || array_map('intval', array_column($canonical, 'id')) !== [$author['canonical_author_id']]) {
            throw new RuntimeException('Canonical author mapping differs for ' . $approval['candidate_id'] . '.');
        }
        $reused[$author['name']] = $author['canonical_author_id'];
        // The registry uses Khalil, while the canonical public profile uses Kahlil.
        $approval['author']['name'] = $author['research_profile_name'];
    }
    unset($approval);

    return reconcileOwnerCheckpoint($db, $handoff, $baseline, $release) + ['reused_authors' => $reused];
});
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
