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
    fwrite(STDERR, "Usage: php bin/publish-batch-158.php --dry-run|--apply <Batch 157 baseline export> <Batch 158 checkpoint>\n");
    exit(2);
}

const BATCH_158_CHECKPOINT_SHA256 = '29b6768399a31842833771c2cad8112ee2dac61d5a678436a1723a9b5fae09d8';
$baseline = readPinnedOwnerCheckpoint($argv[2], '9fdc904b691dd901cb47946ad10f7dec65d48d25f62f7199d6c62af748d9f032');
$checkpoint = readPinnedOwnerCheckpoint($argv[3], BATCH_158_CHECKPOINT_SHA256);
$ids = array_column($checkpoint['approved'], 'catalog_quote_id');
if (count($baseline['approved']) !== 1006 || count(array_unique(array_column($baseline['approved'], 'catalog_quote_id'))) !== 1006
    || $checkpoint['prior_checkpoint']['task_id'] !== 881
    || $checkpoint['checks']['cumulative_approvals'] !== 1013 || $checkpoint['checks']['independent_assessments'] !== 1292
    || $ids !== range(1278, 1284) || array_column($checkpoint['approved'], 'candidate_id') !== array_map(
        static fn(int $number): string => "HOPE-$number", range(176, 182))
    || $checkpoint['task'] !== 882
    || array_column($checkpoint['new_exceptions'], 'candidate_id') !== ['HOPE-183']
    || array_column($checkpoint['new_exceptions'], 'catalog_quote_id') !== [1285]
    || $checkpoint['new_source_holds'] !== []) {
    throw new RuntimeException('The Batch 158 checkpoint differs from the accepted scope.');
}

$profiles = [
    49 => [
        'aliases' => ['%husserl%', '%huserl%'],
        'biography' => 'Edmund Husserl (1859–1938) was a philosopher and mathematician who established phenomenology as a method for studying how things appear in experience.',
        'source' => 'https://www.husserlarchiv.uni-freiburg.de/husserl-en',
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
    if ($approval['candidate_id'] === 'HOPE-176') {
        if ($source['license_name'] !== 'CC BY 4.0'
            || $source['license_url'] !== 'https://creativecommons.org/licenses/by/4.0/'
            || webSourceLink($source['edition_url']) === null
            || $approval['approved_display_attribution'] !== $source['public_display_credit']) {
            throw new RuntimeException('The Gaskill excerpt is missing its pinned attribution or reuse information.');
        }
        $citation = &$approval['audit_record']['public_citation'];
        $citation['credit'] = implode(' · ', [$source['copyright_notice'], $source['license_name'],
            $source['excerpt_changes']]);
        $citation['credit_links'] = [$source['license_name'] => $source['license_url']];
        unset($citation);
    }
    if (isset($profiles[$approval['author']['research_profile_id']])) {
        $profile = $profiles[$approval['author']['research_profile_id']];
        unset($profile['aliases']);
        $approval['audit_record']['author_profile_evidence'] = $profile;
    }
}
unset($approval);

$release = [
    'handoff_messages' => [18296, 18261, 18258, 18245, 17178],
    'sha256' => BATCH_158_CHECKPOINT_SHA256,
    'publication_message' => 18301,
];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($handoff, $baseline, $release, $profiles): array {
    $holds = ownerCatalogRows($db, 'SELECT id, candidate_id, review_version FROM quotes
        WHERE id IN (1214, 1222, 1233, 1247, 1261, 1285) ORDER BY id FOR UPDATE');
    if (array_map('intval', array_column($holds, 'id')) !== [1214, 1222, 1233, 1247, 1261, 1285]
        || array_column($holds, 'candidate_id') !== ['HOPE-112', 'HOPE-120', 'HOPE-131', 'HOPE-145', 'HOPE-159', 'HOPE-183']
        || array_map('intval', array_column($holds, 'review_version')) !== [0, 0, 0, 0, 0, 0]
        || ownerCatalogRows($db, 'SELECT quote_id FROM website_owner_approvals WHERE quote_id IN (1214, 1222, 1233, 1247, 1261, 1285)')) {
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
