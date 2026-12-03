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
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 15) {
    fwrite(STDERR, "Usage: php bin/publish-batch-176.php --dry-run|--apply <Batch 164 baseline export> <Batch 165 checkpoint> <Batch 166 checkpoint> <Batch 167 checkpoint> <Batch 168 checkpoint> <Batch 169 checkpoint> <Batch 170 checkpoint> <Batch 171 checkpoint> <Batch 172 checkpoint> <Batch 173 checkpoint> <Batch 174 checkpoint> <Batch 175 checkpoint> <Batch 176 checkpoint>\n");
    exit(2);
}

const BATCH_176_CHECKPOINT_SHA256 = 'd867afd2d6349480b386eb8bd63160b74c6a49ec88faf0598c9598615fb66229';
$baseline = readPinnedOwnerCheckpoint($argv[2], '93d4dc11257769750718607eb1cd4fc13e5d98a09a4571cd0713b4864fc70d8b');
$prior = readPinnedOwnerCheckpoint($argv[3], 'e2bd14a3ba173ccfca767a7bde2dd5e3a0b435637c51e7c009dc4da429614641');
$previous = readPinnedOwnerCheckpoint($argv[4], '8700bf1b6dced9e0fa1ab591737660cfafcbf68beb797190524464c5bee36d5d');
$batch167 = readPinnedOwnerCheckpoint($argv[5], '79e5b7185b5108840a13ce77a9ef2ddd8cc21ff462b843eb88f436c4a7220eee');
$batch168 = readPinnedOwnerCheckpoint($argv[6], 'bef17f8577aeb93905d4ce7659066659fc0a16c55141bc1b9737525e0052d37d');
$batch169 = readPinnedOwnerCheckpoint($argv[7], '21539efacfa77878c13bc089ca92a4f710cca2b28a83e7b51361dd14d676d891');
$batch170 = readPinnedOwnerCheckpoint($argv[8], '1cc7a40740d336994893fc5e959a3bf12e13106a215593c1091c17d7b4c373eb');
$batch171 = readPinnedOwnerCheckpoint($argv[9], '0b2af8246ebfa3395337e42eefcf1368d8b834d64a83d758033a78b5d9b2c3e4');
$batch172 = readPinnedOwnerCheckpoint($argv[10], 'fb7e972cf7b7cc7b3a97283675ac4d27e20592065c3ff9e521265e9afb12b16b');
$batch173 = readPinnedOwnerCheckpoint($argv[11], '11181291f1fee36179b0350b9126db3ed44b88dc923e1fa5cb1e9de046e155cf');
$batch174 = readPinnedOwnerCheckpoint($argv[12], 'd47205f04e6bf1d5bf277768ae0008ca754c95cadf301601530ba25c6223731a');
$batch175 = readPinnedOwnerCheckpoint($argv[13], 'f1f3c7dd3da0bb9b8a12df10a721e830b9ce7163f4174542b0abe9be6de6630c');
$checkpoint = readPinnedOwnerCheckpoint($argv[14], BATCH_176_CHECKPOINT_SHA256);
$baseline['approved'] = array_merge($baseline['approved'], $prior['approved'], $previous['approved'], $batch167['approved'], $batch168['approved'], $batch169['approved'], $batch170['approved'], $batch171['approved'], $batch172['approved'], $batch173['approved'], $batch174['approved'], $batch175['approved']);
$expectedAuthors = [140, 140, 130, 130, 130, 322, 322, 322];

if (count($baseline['approved']) !== 1146 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 1146
    || $checkpoint['task'] !== 919 || $checkpoint['prior_verified_checkpoint']['task_id'] !== 909
    || $checkpoint['checks']['cumulative_approvals'] !== 1154 || $checkpoint['checks']['independent_assessments'] !== 1436
    || !$checkpoint['checks']['prior_exception_rows_unchanged']
    || array_column($checkpoint['approved'], 'catalog_quote_id') !== range(1422, 1429)
    || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", range(320, 327))
    || array_column(array_column($checkpoint['approved'], 'author'), 'canonical_author_id') !== $expectedAuthors
    || $checkpoint['new_exceptions'] !== []
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 176 checkpoint differs from the accepted scope.');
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
    'handoff_messages' => [18707, 18705, 18615, 18608, 18699, 18702, 17178],
    'sha256' => BATCH_176_CHECKPOINT_SHA256,
    'publication_message' => 18711,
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
