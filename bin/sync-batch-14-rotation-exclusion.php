<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const BATCH_14_ROTATION_HANDOFF_SHA256 = '5317cfa5a591d17feef193cdebe65f35d10b68d37b7d6d00b9d2286807beecf1';
const BATCH_14_ROTATION_EXCEPTION_REVISION = '0B_CAKi86D49VaWx4ZDNhaVpKMGZDd2tONzc5N1JBM3RibHlFPQ';

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_file($path)) {
    fwrite(STDERR, "Usage: php bin/sync-batch-14-rotation-exclusion.php --dry-run|--apply <pinned addendum JSON>\n");
    exit(2);
}
$input = file_get_contents($path);
if ($input === false || hash('sha256', $input) !== BATCH_14_ROTATION_HANDOFF_SHA256) {
    throw new RuntimeException('Use the pinned rotation exclusion addendum from message 15199.');
}
$handoff = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
$register = $handoff['provenance'][2];
if ($register['revision'] !== BATCH_14_ROTATION_EXCEPTION_REVISION) {
    throw new RuntimeException('Unexpected exception-register revision.');
}
$report = runRotationExclusionSync($mode, [$handoff['decision']], $register,
    $handoff['counts']['daily_rotation_exclusions_after_application'], 15199, BATCH_14_ROTATION_HANDOFF_SHA256);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
