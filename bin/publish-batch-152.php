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
    fwrite(STDERR, "Usage: php bin/publish-batch-152.php --dry-run|--apply <Batch 151 baseline export> <Batch 152 checkpoint>\n");
    exit(2);
}

const BATCH_152_CHECKPOINT_SHA256 = 'f08e3152eef0456e06b734911c7068137118d22c6f814bf26c82a1ef545fd270';
$baseline = readPinnedOwnerCheckpoint($argv[2], '85c933d87d613ebd9f760dd27ceea567555419650346a9ecc8a77dac177283af');
$checkpoint = readPinnedOwnerCheckpoint($argv[3], BATCH_152_CHECKPOINT_SHA256);
$ids = array_column($checkpoint['approved'], 'catalog_quote_id');
$exceptions = $checkpoint['new_exceptions'];
if (count($baseline['approved']) !== 961 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 961
    || $checkpoint['prior_checkpoint']['release_task_id'] !== 870
    || $checkpoint['checks']['cumulative_approvals'] !== 968 || $checkpoint['checks']['independent_assessments'] !== 1244
    || $ids !== [1230, 1231, 1232, 1234, 1235, 1236, 1237] || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", [128, 129, 130, 132, 133, 134, 135])
    || count($exceptions) !== 1 || $exceptions[0]['catalog_quote_id'] !== 1233 || $exceptions[0]['candidate_id'] !== 'HOPE-131'
    || $exceptions[0]['classification'] !== 'C' || $exceptions[0]['decision'] !== 'pending'
    || $exceptions[0]['publication'] !== 'hold' || $exceptions[0]['rotation'] !== 'hold'
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 152 checkpoint differs from the accepted scope.');
}

$profiles = [
    60 => [
        'aliases' => ['%vico%'],
        'biography' => 'Giambattista Vico (1668–1744) was an Italian philosopher and professor of rhetoric at the University of Naples. His major work, The New Science, examined how human societies and institutions developed.',
        'source' => 'https://plato.stanford.edu/entries/vico/',
    ],
    91 => [
        'aliases' => ['%dogen%', '%dōgen%', '%道元%'],
        'biography' => 'Dōgen (1200–1253) was a Japanese Buddhist monk and teacher of Sōtō Zen. He established Eiheiji in 1244.',
        'source' => 'https://www.mlit.go.jp/tagengo-db/common/001564808.pdf',
    ],
];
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
    if (isset($profiles[$approval['author']['research_profile_id']])) {
        $profile = $profiles[$approval['author']['research_profile_id']];
        unset($profile['aliases']);
        $approval['audit_record']['author_profile_evidence'] = $profile;
    }
}
unset($approval);

$release = [
    'handoff_messages' => [18127, 18115, 18111, 17178],
    'sha256' => BATCH_152_CHECKPOINT_SHA256,
    'publication_message' => 18133,
];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($handoff, $baseline, $release, $profiles): array {
    $hold = ownerCatalogRows($db, 'SELECT candidate_id, review_version FROM quotes WHERE id = 1233 FOR UPDATE');
    if (count($hold) !== 1 || $hold[0]['candidate_id'] !== 'HOPE-131' || (int) $hold[0]['review_version'] !== 0
        || ownerCatalogRows($db, 'SELECT quote_id FROM website_owner_approvals WHERE quote_id = 1233')) {
        throw new RuntimeException('The HOPE-131 translation and underlying-work reuse hold requires reconciliation.');
    }

    $resolved = [];
    foreach ($handoff['new_approvals'] as $approval) {
        $author = $approval['author'];
        $profileId = $author['research_profile_id'];
        if (isset($profiles[$profileId])) {
            $profile = $profiles[$profileId];
            $aliasMatch = implode(' OR ', array_fill(0, count($profile['aliases']), 'LOWER(name) LIKE ?'));
            $matches = ownerCatalogRows($db, 'SELECT id, name, research_author_id FROM authors WHERE
                research_author_id = ? OR ' . $aliasMatch . ' FOR UPDATE',
                [$profileId, ...$profile['aliases']]);
            if ($author['canonical_profile_action'] !== 'resolve_before_publication' || count($matches) > 1
                || ($matches && ((int) $matches[0]['research_author_id'] !== $profileId || $matches[0]['name'] !== $author['name']))) {
                throw new RuntimeException('Canonical aliases require reconciliation for ' . $author['name'] . '.');
            }
            $authorId = ownerCheckpointAuthor($db, $author);
            $public = ownerCatalogRows($db, "SELECT biography, biography_approved_at FROM public_author_profiles
                WHERE author_id = ? AND country_code = 'PH' FOR UPDATE", [$authorId]);
            if (!$public) {
                $db->prepare("INSERT INTO public_author_profiles (author_id, country_code, biography, biography_approved_at)
                    VALUES (?, 'PH', ?, UTC_TIMESTAMP(6))")->execute([$authorId, $profile['biography']]);
            } elseif ($public[0]['biography'] !== $profile['biography'] || !$public[0]['biography_approved_at']) {
                throw new RuntimeException('The existing biography requires reconciliation for ' . $author['name'] . '.');
            }
            $resolved[$author['name']] = $authorId;
            continue;
        }
        $canonical = ownerCatalogRows($db, 'SELECT a.id FROM authors a
            JOIN research_author_profiles r ON r.id = a.research_author_id
            WHERE r.id = ? AND r.registry_id = ? AND BINARY a.name = BINARY ? FOR UPDATE',
            [$author['research_profile_id'], $author['registry_id'], $author['name']]);
        if ($author['canonical_profile_action'] !== 'reuse'
            || array_map('intval', array_column($canonical, 'id')) !== [$author['canonical_author_id']]) {
            throw new RuntimeException('Canonical author mapping differs for ' . $approval['candidate_id'] . '.');
        }
    }
    return reconcileOwnerCheckpoint($db, $handoff, $baseline, $release) + ['resolved_authors' => $resolved];
});
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);

