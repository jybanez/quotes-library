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

const BATCH_13_HANDOFF_SHA256 = '462890703d7cff1981a44865f9f35ceae77c80f5930ab3b3b51433a3c99b7751';
const BATCH_13_RELEASE_MESSAGE = 15161;

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
$baselinePath = $argv[3] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_file($path) || !is_file($baselinePath)) {
    fwrite(STDERR, "Usage: php bin/publish-batch-13.php --dry-run|--apply <pinned Batch 13 JSON> <pinned Batch 12 JSON>\n");
    exit(2);
}
$input = file_get_contents($path);
$baselineInput = file_get_contents($baselinePath);
if ($input === false || hash('sha256', $input) !== BATCH_13_HANDOFF_SHA256 || $baselineInput === false
    || hash('sha256', $baselineInput) !== 'b955a1ae666a7d9d102af77a24303b2b7c53dae8b5ec5fa5a902f53d0717ad7c') {
    throw new RuntimeException('Use the pinned Batch 12 and Batch 13 handoffs.');
}
$handoff = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
$baseline = json_decode($baselineInput, true, flags: JSON_THROW_ON_ERROR);

$report = runOwnerCheckpoint($mode, $handoff, $baseline, [
    'handoff_messages' => [15154, 15163],
    'sha256' => BATCH_13_HANDOFF_SHA256,
    'publication_message' => BATCH_13_RELEASE_MESSAGE,
]);
$report = [
    'baseline' => $report['baseline'], 'new_publications' => $report['new_publications'],
    'existing_batch13' => $report['existing_checkpoint'], 'coauthored_quote' => $report['coauthored_quote'],
    'public' => $report['public'],
];
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
