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
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 5) {
    fwrite(STDERR, "Usage: php bin/publish-batch-166.php --dry-run|--apply <Batch 164 baseline export> <Batch 165 checkpoint> <Batch 166 checkpoint>\n");
    exit(2);
}

const BATCH_166_CHECKPOINT_SHA256 = '8700bf1b6dced9e0fa1ab591737660cfafcbf68beb797190524464c5bee36d5d';
const BATCH_166_PAINE_DATE_LABEL = 'Date from the title page of the companion facsimile.';
$baseline = readPinnedOwnerCheckpoint($argv[2], '93d4dc11257769750718607eb1cd4fc13e5d98a09a4571cd0713b4864fc70d8b');
$prior = readPinnedOwnerCheckpoint($argv[3], 'e2bd14a3ba173ccfca767a7bde2dd5e3a0b435637c51e7c009dc4da429614641');
$checkpoint = readPinnedOwnerCheckpoint($argv[4], BATCH_166_CHECKPOINT_SHA256);
$baseline['approved'] = array_merge($baseline['approved'], $prior['approved']);
$expectedAuthors = [124, 124, 221, 221, 109, 109, 124, 318];

if (count($baseline['approved']) !== 1066 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 1066
    || $checkpoint['task'] !== 896 || $checkpoint['prior_checkpoint']['task_id'] !== 893
    || $checkpoint['checks']['cumulative_approvals'] !== 1074 || $checkpoint['checks']['independent_assessments'] !== 1356
    || !$checkpoint['checks']['prior_exception_rows_unchanged']
    || array_column($checkpoint['approved'], 'catalog_quote_id') !== range(1342, 1349)
    || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", range(240, 247))
    || array_column(array_column($checkpoint['approved'], 'author'), 'canonical_author_id') !== $expectedAuthors
    || $checkpoint['new_exceptions'] !== []
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 166 checkpoint differs from the accepted scope.');
}

$handoff = prepareOwnerCheckpoint($checkpoint + ['exclusion_ids' => [
    'CREATIVITY-239', 'CREATIVITY-240', 'GRATITUDE-002', 'GRATITUDE-322', 'GRATITUDE-337', 'GRATITUDE-338',
    'PEACE-016', 'WISDOM-002', 'GROWTH-100', 'GROWTH-103', 'GROWTH-154', 'GROWTH-156', 'GROWTH-157',
]]);
foreach ($handoff['new_approvals'] as &$approval) {
    $source = $approval['source'];
    if (in_array($approval['candidate_id'], ['HOPE-244', 'HOPE-245'], true)) {
        $approval['source']['date_basis'] = BATCH_166_PAINE_DATE_LABEL;
    }
    $context = $source['edition'];
    if ($approval['candidate_id'] === 'HOPE-245') {
        $context .= ' The Thomas Paine Historical Association transcription places this passage at the end of chapter IX.';
    }
    $approval['audit_record']['public_citation'] = [
        'credit' => $source['credit'],
        'locator' => $source['locator'],
        'context' => $context,
    ];
}
unset($approval);

$release = [
    'handoff_messages' => [18547, 18444, 18441, 18412, 18514, 18526, 17178],
    'sha256' => BATCH_166_CHECKPOINT_SHA256,
    'publication_message' => 18554,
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
