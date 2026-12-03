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

const BATCH_14_HANDOFF_SHA256 = 'dec0f4fe3359bd3331a0b544dff29ef47439d7d811b2cd85217cc60795ea656c';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 5) {
    fwrite(STDERR, "Usage: php bin/publish-batch-14.php --dry-run|--apply <Batch 14 JSON> <Batch 13 JSON> <Batch 12 JSON>\n");
    exit(2);
}

$batch14 = readPinnedOwnerCheckpoint($argv[2], BATCH_14_HANDOFF_SHA256);
$batch13 = readPinnedOwnerCheckpoint($argv[3], '462890703d7cff1981a44865f9f35ceae77c80f5930ab3b3b51433a3c99b7751');
$batch12 = readPinnedOwnerCheckpoint($argv[4], 'b955a1ae666a7d9d102af77a24303b2b7c53dae8b5ec5fa5a902f53d0717ad7c');

$handoff = [
    'provenance' => $batch14['provenance'],
    'exclusions' => array_map(static fn(string $id): array => ['candidate_id' => $id], $batch14['exclusion_ids']),
    'new_approvals' => [],
];
foreach ($batch14['approved'] as $row) {
    $source = $row['source'];
    $handoff['new_approvals'][] = [
        'candidate_id' => $row['candidate_id'],
        'catalog_quote_id' => $row['catalog_quote_id'],
        'expected_review_version' => $row['review_version'],
        'intake' => ['text' => $row['original_catalog_text'], 'attribution' => $row['approved_display_attribution']],
        'approved_display_text' => $row['approved_display_text'],
        'approved_display_attribution' => $row['approved_display_attribution'],
        'classification' => $row['classification'],
        'decision' => $row['content_decision'],
        'source' => $source + [
            'independent_evidence' => $source['evidence'],
            'date_basis' => $source['translator'] === null ? 'original publication year' : 'English translation year',
        ],
        'author' => $row['author'] + ['name' => $row['author']['profile_name'], 'coauthor' => null],
        'audit_record' => $row,
    ];
}

$report = runOwnerCheckpoint($mode, $handoff, ['approved' => [...$batch12['approved'], ...$batch13['new_approvals']]], [
    'handoff_messages' => [15189],
    'sha256' => BATCH_14_HANDOFF_SHA256,
    'publication_message' => 15195,
]);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
