<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const BATCH_23_ROTATION_HANDOFF_SHA256 = 'ef0424cc35aff87866759c7b374d206b25be5619e3466ce3dd50276a5eec3a0a';
const BATCH_23_ROTATION_EXCEPTION_REVISION = '0B_CAKi86D49VQ0RhNmV4azNOOXpvTUhpRHhValE0Wm9rYXBVPQ';

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_file($path)) {
    fwrite(STDERR, "Usage: php bin/sync-batch-23-rotation-exclusion.php --dry-run|--apply <pinned Batch 23 JSON>\n");
    exit(2);
}
$input = file_get_contents($path);
if ($input === false || hash('sha256', $input) !== BATCH_23_ROTATION_HANDOFF_SHA256) {
    throw new RuntimeException('Use the pinned Batch 23 checkpoint from message 15361.');
}
$handoff = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
$sync = $handoff['rotation_exclusion_sync'];
$register = $sync['exception_register'];
$decision = $sync['decision'];
if ($register['revision'] !== BATCH_23_ROTATION_EXCEPTION_REVISION
    || $decision['candidate_id'] !== 'GRATITUDE-054' || $decision['catalog_quote_id'] !== 424) {
    throw new RuntimeException('The exclusion decision differs from the authorized handoff.');
}
$report = runRotationExclusionSync($mode, [$decision], $register,
    $sync['catalog_exclusions_after_sync'], 15361, BATCH_23_ROTATION_HANDOFF_SHA256);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
