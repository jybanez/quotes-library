<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const BATCH_25_ROTATION_HANDOFF_SHA256 = 'd1a5491e418dec50ded86f8715b50d92526fdee15853ea8418ed6266cb5d1ac0';
const BATCH_25_ROTATION_EXCEPTION_REVISION = '0B_CAKi86D49VQklVdTlWYkYzTEd0S1I4a2tqRlFSWG8xNXZFPQ';

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_file($path)) {
    fwrite(STDERR, "Usage: php bin/sync-batch-25-rotation-exclusions.php --dry-run|--apply <pinned addendum JSON>\n");
    exit(2);
}
$input = file_get_contents($path);
if ($input === false || hash('sha256', $input) !== BATCH_25_ROTATION_HANDOFF_SHA256) {
    throw new RuntimeException('Use the pinned Batch 25 addendum from message 15438.');
}
$handoff = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
$register = $handoff['provenance'][2];
$decisions = $handoff['decisions'];
if ($register['revision'] !== BATCH_25_ROTATION_EXCEPTION_REVISION
    || array_column($decisions, 'catalog_quote_id', 'candidate_id') !== ['CREATIVITY-115' => 119, 'CREATIVITY-118' => 122]) {
    throw new RuntimeException('The exclusion decisions differ from the authorized handoff.');
}
$report = runRotationExclusionSync($mode, $decisions, $register,
    $handoff['counts']['daily_rotation_exclusions_after_application'], 15438, BATCH_25_ROTATION_HANDOFF_SHA256);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
