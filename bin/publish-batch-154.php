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
    fwrite(STDERR, "Usage: php bin/publish-batch-154.php --dry-run|--apply <Batch 153 baseline export> <Batch 154 checkpoint>\n");
    exit(2);
}

const BATCH_154_CHECKPOINT_SHA256 = '7c81a1fc96db110fae167c2bc588842acb90abf6fa1da590d87cdf7314a68222';
$baseline = readPinnedOwnerCheckpoint($argv[2], '01966c122324cc15c0c857da08a95b3996df02fb970ef39a1ffdac3ffb8df048');
$checkpoint = readPinnedOwnerCheckpoint($argv[3], BATCH_154_CHECKPOINT_SHA256);
$ids = array_column($checkpoint['approved'], 'catalog_quote_id');
$exceptions = $checkpoint['new_exceptions'];
if (count($baseline['approved']) !== 976 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 976
    || $checkpoint['prior_checkpoint']['release_task_id'] !== 873
    || $checkpoint['checks']['cumulative_approvals'] !== 983 || $checkpoint['checks']['independent_assessments'] !== 1260
    || $ids !== [1246, 1248, 1249, 1250, 1251, 1252, 1253] || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", [144, 146, 147, 148, 149, 150, 151])
    || count($exceptions) !== 1 || $exceptions[0]['catalog_quote_id'] !== 1247 || $exceptions[0]['candidate_id'] !== 'HOPE-145'
    || $exceptions[0]['classification'] !== 'C' || $exceptions[0]['decision'] !== 'pending'
    || $exceptions[0]['publication'] !== 'hold' || $exceptions[0]['rotation'] !== 'hold'
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 154 checkpoint differs from the accepted scope.');
}

$profiles = [
    99 => [
        'aliases' => ['%cusa%', '%kues%', '%küs%', '%cryfftz%', '%crifftz%', '%nikolaus krebs%', '%nicholas krebs%', '%nicolaus krebs%'],
        'biography' => 'Nicholas of Cusa (1401–1464) was a German philosopher and cardinal. In On Learned Ignorance, he explored the limits of human knowledge.',
        'source' => 'https://plato.stanford.edu/entries/cusanus/',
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
    'handoff_messages' => [18179, 18168, 18161, 18167, 17178],
    'sha256' => BATCH_154_CHECKPOINT_SHA256,
    'publication_message' => 18200,
];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($handoff, $baseline, $release, $profiles): array {
    $hold = ownerCatalogRows($db, 'SELECT candidate_id, review_version FROM quotes WHERE id = 1247 FOR UPDATE');
    if (count($hold) !== 1 || $hold[0]['candidate_id'] !== 'HOPE-145' || (int) $hold[0]['review_version'] !== 0
        || ownerCatalogRows($db, 'SELECT quote_id FROM website_owner_approvals WHERE quote_id = 1247')) {
        throw new RuntimeException('The HOPE-145 provenance and reuse hold requires reconciliation.');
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


