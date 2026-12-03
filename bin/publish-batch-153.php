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
    fwrite(STDERR, "Usage: php bin/publish-batch-153.php --dry-run|--apply <Batch 152 baseline export> <Batch 153 checkpoint>\n");
    exit(2);
}

const BATCH_153_CHECKPOINT_SHA256 = '3423889f8de3c8992e4cd3fe65a3e24de72aeb3e3d99b7f91ff4418b01f8b00d';
$baseline = readPinnedOwnerCheckpoint($argv[2], '4cb018f6a77e7eefa98c4058210c35b8349878ea2c0df892aff51ddc7989c90c');
$checkpoint = readPinnedOwnerCheckpoint($argv[3], BATCH_153_CHECKPOINT_SHA256);
$ids = array_column($checkpoint['approved'], 'catalog_quote_id');
if (count($baseline['approved']) !== 968 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 968
    || $checkpoint['prior_checkpoint']['release_task_id'] !== 871
    || $checkpoint['checks']['cumulative_approvals'] !== 976 || $checkpoint['checks']['independent_assessments'] !== 1252
    || $ids !== range(1238, 1245) || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", range(136, 143))
    || $checkpoint['new_exceptions'] !== []
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 153 checkpoint differs from the accepted scope.');
}

$handoff = prepareOwnerCheckpoint($checkpoint + ['exclusion_ids' => [
    'CREATIVITY-239', 'CREATIVITY-240', 'GRATITUDE-002', 'GRATITUDE-322', 'GRATITUDE-337', 'GRATITUDE-338',
    'PEACE-016', 'WISDOM-002', 'GROWTH-100', 'GROWTH-103', 'GROWTH-154', 'GROWTH-156', 'GROWTH-157',
]]);
foreach ($handoff['new_approvals'] as &$approval) {
    $source = $approval['source'];
    // Keep the checkpoint's original IRI in evidence and use a valid URL for the public link.
    $approval['source']['url'] = preg_replace_callback('/[^\x00-\x7f]+/u',
        static fn(array $match): string => rawurlencode($match[0]), $source['url']);
    $approval['audit_record']['public_citation'] = [
        'credit' => $source['credit'],
        'locator' => $source['locator'],
        'context' => implode(' ', array_filter([$source['edition'], $source['context'] ?? null])),
    ];
}
unset($approval);

$release = [
    'handoff_messages' => [18154, 18142, 18130, 18151, 17178],
    'sha256' => BATCH_153_CHECKPOINT_SHA256,
    'publication_message' => 18158,
];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($handoff, $baseline, $release): array {
    $holds = ownerCatalogRows($db, 'SELECT id, candidate_id, review_version FROM quotes
        WHERE id IN (1214, 1222, 1233) ORDER BY id FOR UPDATE');
    if (array_map('intval', array_column($holds, 'id')) !== [1214, 1222, 1233]
        || array_column($holds, 'candidate_id') !== ['HOPE-112', 'HOPE-120', 'HOPE-131']
        || array_map('intval', array_column($holds, 'review_version')) !== [0, 0, 0]
        || ownerCatalogRows($db, 'SELECT quote_id FROM website_owner_approvals WHERE quote_id IN (1214, 1222, 1233)')) {
        throw new RuntimeException('An inherited HOPE hold requires reconciliation.');
    }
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
    }
    return reconcileOwnerCheckpoint($db, $handoff, $baseline, $release);
});
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);

