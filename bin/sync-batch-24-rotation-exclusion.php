<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const BATCH_24_ROTATION_HANDOFF_SHA256 = '1f23f18f0d3275bf0bd4c1956b44e7fb06d2214514c296223768c88f0c7946a5';
const BATCH_24_ROTATION_EXCEPTION_REVISION = '0B_CAKi86D49VQkozRDRwQWt4ejkxRGtHRHZLdGlpb3d1MzdRPQ';

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_file($path)) {
    fwrite(STDERR, "Usage: php bin/sync-batch-24-rotation-exclusion.php --dry-run|--apply <pinned Batch 24 JSON>\n");
    exit(2);
}
$input = file_get_contents($path);
if ($input === false || hash('sha256', $input) !== BATCH_24_ROTATION_HANDOFF_SHA256) {
    throw new RuntimeException('Use the pinned Batch 24 checkpoint from message 15365.');
}
$handoff = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
$sync = $handoff['rotation_exclusion_sync'];
$register = $sync['exception_register'];
$decision = $sync['decision'];
if ($register['revision'] !== BATCH_24_ROTATION_EXCEPTION_REVISION
    || $decision['candidate_id'] !== 'GRATITUDE-065' || $decision['catalog_quote_id'] !== 435) {
    throw new RuntimeException('The exclusion decision differs from the authorized handoff.');
}
$report = runRotationExclusionSync($mode, [$decision], $register,
    $sync['catalog_exclusions_after_batch_24_sync'], 15365, BATCH_24_ROTATION_HANDOFF_SHA256, 'GRATITUDE-054');
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
