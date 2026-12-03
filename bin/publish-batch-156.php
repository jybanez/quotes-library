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
    fwrite(STDERR, "Usage: php bin/publish-batch-156.php --dry-run|--apply <Batch 155 baseline export> <Batch 156 checkpoint>\n");
    exit(2);
}

const BATCH_156_CHECKPOINT_SHA256 = '7aed5a96b1e52497ce54586ef4f4f5a165783c69aa468817494a85945498f4ae';
$baseline = readPinnedOwnerCheckpoint($argv[2], '979f2fb33814bce2c22e7e4784831370836298ea9f3cc175b526c46f35d656a9');
$checkpoint = readPinnedOwnerCheckpoint($argv[3], BATCH_156_CHECKPOINT_SHA256);
$ids = array_column($checkpoint['approved'], 'catalog_quote_id');
if (count($baseline['approved']) !== 990 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 990
    || $checkpoint['prior_checkpoint']['task_id'] !== 875
    || $checkpoint['checks']['cumulative_approvals'] !== 998 || $checkpoint['checks']['independent_assessments'] !== 1276
    || $ids !== range(1262, 1269) || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", range(160, 167))
    || $checkpoint['new_exceptions'] !== []
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 156 checkpoint differs from the accepted scope.');
}

$profiles = [
    75 => [
        'aliases' => ['%khald%', '%chald%', '%خلدون%'],
        'biography' => 'Ibn Khaldun (1332–1406) was an Arab historian. His Muqaddimah introduces his universal history and examines how societies and states develop.',
        'source' => 'https://www.loc.gov/item/2021666190/',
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
    'handoff_messages' => [18233, 18207, 18194, 18219, 17178],
    'sha256' => BATCH_156_CHECKPOINT_SHA256,
    'publication_message' => 18238,
];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($handoff, $baseline, $release, $profiles): array {
    $holds = ownerCatalogRows($db, 'SELECT id, candidate_id, review_version FROM quotes
        WHERE id IN (1214, 1222, 1233, 1247, 1261) ORDER BY id FOR UPDATE');
    if (array_map('intval', array_column($holds, 'id')) !== [1214, 1222, 1233, 1247, 1261]
        || array_column($holds, 'candidate_id') !== ['HOPE-112', 'HOPE-120', 'HOPE-131', 'HOPE-145', 'HOPE-159']
        || array_map('intval', array_column($holds, 'review_version')) !== [0, 0, 0, 0, 0]
        || ownerCatalogRows($db, 'SELECT quote_id FROM website_owner_approvals WHERE quote_id IN (1214, 1222, 1233, 1247, 1261)')) {
        throw new RuntimeException('An inherited HOPE hold requires reconciliation.');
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




