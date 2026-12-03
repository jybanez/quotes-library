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
    fwrite(STDERR, "Usage: php bin/publish-batch-159.php --dry-run|--apply <Batch 158 baseline export> <Batch 159 checkpoint>\n");
    exit(2);
}

const BATCH_159_CHECKPOINT_SHA256 = '05a9c8d92f3434c9c2fba1c44ca596a3fcf9222c279fa29d8927d371de2eb5ec';
$baseline = readPinnedOwnerCheckpoint($argv[2], '3120f4c8de637459630144da81fd2b925383dc77c18d101795f443922f33e444');
$checkpoint = readPinnedOwnerCheckpoint($argv[3], BATCH_159_CHECKPOINT_SHA256);
$expectedAuthors = [304, 304, 305, 305, 306, 306];

if (count($baseline['approved']) !== 1013 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 1013
    || $checkpoint['task'] !== 883 || $checkpoint['prior_checkpoint']['task_id'] !== 882
    || $checkpoint['checks']['cumulative_approvals'] !== 1019 || $checkpoint['checks']['independent_assessments'] !== 1300
    || !$checkpoint['checks']['prior_exception_rows_unchanged']
    || array_column($checkpoint['approved'], 'catalog_quote_id') !== [1287, 1288, 1290, 1291, 1292, 1293]
    || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", [185, 186, 188, 189, 190, 191])
    || array_column(array_column($checkpoint['approved'], 'author'), 'canonical_author_id') !== $expectedAuthors
    || array_column($checkpoint['new_exceptions'], 'catalog_quote_id') !== [1286]
    || array_column($checkpoint['new_source_holds'], 'catalog_quote_id') !== [1289]) {
    throw new RuntimeException('The Batch 159 checkpoint differs from the accepted scope.');
}

$handoff = prepareOwnerCheckpoint($checkpoint + ['exclusion_ids' => [
    'CREATIVITY-239', 'CREATIVITY-240', 'GRATITUDE-002', 'GRATITUDE-322', 'GRATITUDE-337', 'GRATITUDE-338',
    'PEACE-016', 'WISDOM-002', 'GROWTH-100', 'GROWTH-103', 'GROWTH-154', 'GROWTH-156', 'GROWTH-157',
]]);
foreach ($handoff['new_approvals'] as &$approval) {
    $source = $approval['source'];
    if ($approval['candidate_id'] === 'HOPE-190') {
        if ($source['date'] !== '1921' || !str_contains($source['locator'], 'printed p. 7 / PDF p. 11')) {
            throw new RuntimeException('The Cleanthes citation differs from the verified Blakeney scan.');
        }
        // Keep the earlier verifier label in the pinned audit record.
        $approval['source']['date_basis'] = '1921 on the title page of the linked Blakeney edition';
    }
    $approval['audit_record']['public_citation'] = [
        'credit' => $source['credit'],
        'locator' => $source['locator'],
        'context' => $source['edition'],
    ];
}
unset($approval);

$release = [
    'handoff_messages' => [18313, 18276, 18273, 18265, 17178],
    'sha256' => BATCH_159_CHECKPOINT_SHA256,
    'publication_message' => 18319,
];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($handoff, $baseline, $release): array {
    $holds = ownerCatalogRows($db, 'SELECT id, candidate_id, review_version FROM quotes
        WHERE id IN (1214, 1222, 1233, 1247, 1261, 1285, 1286, 1289) ORDER BY id FOR UPDATE');
    if (array_map('intval', array_column($holds, 'id')) !== [1214, 1222, 1233, 1247, 1261, 1285, 1286, 1289]
        || array_column($holds, 'candidate_id') !== ['HOPE-112', 'HOPE-120', 'HOPE-131', 'HOPE-145', 'HOPE-159', 'HOPE-183', 'HOPE-184', 'HOPE-187']
        || array_map('intval', array_column($holds, 'review_version')) !== [0, 0, 0, 0, 0, 0, 0, 0]
        || ownerCatalogRows($db, 'SELECT quote_id FROM website_owner_approvals WHERE quote_id IN (1214, 1222, 1233, 1247, 1261, 1285, 1286, 1289)')) {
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
