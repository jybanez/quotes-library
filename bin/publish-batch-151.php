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
    fwrite(STDERR, "Usage: php bin/publish-batch-151.php --dry-run|--apply <Batch 150 baseline export> <Batch 151 checkpoint>\n");
    exit(2);
}

const BATCH_151_CHECKPOINT_SHA256 = 'b2777f80a8a38f9b8ddea53c5c3572af8f8fbbed8847dec4e769246a8efd6bf1';
$baseline = readPinnedOwnerCheckpoint($argv[2], '6f148a4859fbcfeb5350aac3bab13e465d799a595d2b1f285a3fd07d3d226682');
$checkpoint = readPinnedOwnerCheckpoint($argv[3], BATCH_151_CHECKPOINT_SHA256);
$ids = array_column($checkpoint['approved'], 'catalog_quote_id');
$exceptions = $checkpoint['new_exceptions'];
if (count($baseline['approved']) !== 954 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 954
    || $checkpoint['prior_checkpoint']['release_acceptance_message_id'] !== 18044
    || $checkpoint['checks']['cumulative_approvals'] !== 961 || $checkpoint['checks']['independent_assessments'] !== 1236
    || $ids !== range(1223, 1229) || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", range(121, 127))
    || count($exceptions) !== 1 || $exceptions[0]['catalog_quote_id'] !== 1222 || $exceptions[0]['candidate_id'] !== 'HOPE-120'
    || $exceptions[0]['classification'] !== 'C' || $exceptions[0]['decision'] !== 'pending'
    || $exceptions[0]['publication'] !== 'hold' || $exceptions[0]['rotation'] !== 'hold'
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 151 checkpoint differs from the accepted scope.');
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
    'handoff_messages' => [18119, 18107, 18104, 18044, 17178],
    'sha256' => BATCH_151_CHECKPOINT_SHA256,
    'publication_message' => 18125,
];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($handoff, $baseline, $release): array {
    $hold = ownerCatalogRows($db, 'SELECT candidate_id, review_version FROM quotes WHERE id = 1222 FOR UPDATE');
    if (count($hold) !== 1 || $hold[0]['candidate_id'] !== 'HOPE-120' || (int) $hold[0]['review_version'] !== 0
        || ownerCatalogRows($db, 'SELECT quote_id FROM website_owner_approvals WHERE quote_id = 1222')) {
        throw new RuntimeException('The HOPE-120 translation and reuse hold requires reconciliation.');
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
