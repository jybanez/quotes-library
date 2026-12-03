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
    fwrite(STDERR, "Usage: php bin/publish-batch-161.php --dry-run|--apply <Batch 160 baseline export> <Batch 161 checkpoint>\n");
    exit(2);
}

const BATCH_161_CHECKPOINT_SHA256 = '34ab9b595106e50633f49f3dd42f3d9f6111b5508ce5ccb21b42181ca6b5f74b';
$baseline = readPinnedOwnerCheckpoint($argv[2], 'd5bfad776fa0c2a9342c91442646273d5a4f37a9fe9497cf5d2d3c2441985149');
$checkpoint = readPinnedOwnerCheckpoint($argv[3], BATCH_161_CHECKPOINT_SHA256);
$expectedAuthors = [195, 215, 215, 215, 217, 124, 120, 120];

if (count($baseline['approved']) !== 1026 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 1026
    || $checkpoint['task'] !== 888 || $checkpoint['prior_checkpoint']['task_id'] !== 886
    || $checkpoint['checks']['cumulative_approvals'] !== 1034 || $checkpoint['checks']['independent_assessments'] !== 1316
    || !$checkpoint['checks']['prior_exception_rows_unchanged']
    || array_column($checkpoint['approved'], 'catalog_quote_id') !== range(1302, 1309)
    || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", range(200, 207))
    || array_column(array_column($checkpoint['approved'], 'author'), 'canonical_author_id') !== $expectedAuthors
    || $checkpoint['new_exceptions'] !== []
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 161 checkpoint differs from the accepted scope.');
}

$handoff = prepareOwnerCheckpoint($checkpoint + ['exclusion_ids' => [
    'CREATIVITY-239', 'CREATIVITY-240', 'GRATITUDE-002', 'GRATITUDE-322', 'GRATITUDE-337', 'GRATITUDE-338',
    'PEACE-016', 'WISDOM-002', 'GROWTH-100', 'GROWTH-103', 'GROWTH-154', 'GROWTH-156', 'GROWTH-157',
]]);
foreach ($handoff['new_approvals'] as &$approval) {
    $source = $approval['source'];
    if ($approval['candidate_id'] === 'HOPE-205') {
        $pinnedLocator = 'printed p. 88 / PDF p. 141';
        if ($source['date'] !== null || !str_contains($source['locator'], $pinnedLocator)) {
            throw new RuntimeException('The pinned Jowett witness must match the reviewed Caltech scan and have no display year.');
        }
        $correctedLocator = str_replace($pinnedLocator, 'printed p. 48 / PDF p. 141', $source['locator']);
        $approval['source']['locator'] = $correctedLocator;
        $approval['audit_record']['source_locator_correction'] = [
            'review_message_id' => 18415,
            'approval_message_id' => 18419,
            'original' => $source['locator'],
            'corrected' => $correctedLocator,
            'pdf_sha256' => '12226a1f1990ceae9ec4c4d678e5e12c11e7cb96c75a0bc1fde9f65cbe475f60',
        ];
    }
    $approval['audit_record']['public_citation'] = [
        'credit' => $source['credit'],
        'locator' => $approval['source']['locator'],
        'context' => $source['edition'],
    ];
}
unset($approval);

$release = [
    'handoff_messages' => [18405, 18415, 18419, 18333, 18330, 18315, 18324, 17178],
    'sha256' => BATCH_161_CHECKPOINT_SHA256,
    'publication_message' => 18409,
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
