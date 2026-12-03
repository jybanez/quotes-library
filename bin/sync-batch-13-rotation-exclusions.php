<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const ROTATION_HANDOFF_SHA256 = '55cf97a3b5db86e5728a9058cef463c3aa8cbc54f13e9b356025d087bf4426b8';
const ROTATION_EXCEPTION_REVISION = '0B_CAKi86D49VQjBGVXpvNFpibmhqRDVjU0NWN2ZIbUJxM3lvPQ';

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_file($path)) {
    fwrite(STDERR, "Usage: php bin/sync-batch-13-rotation-exclusions.php --dry-run|--apply <pinned delta JSON>\n");
    exit(2);
}
$input = file_get_contents($path);
if ($input === false || hash('sha256', $input) !== ROTATION_HANDOFF_SHA256) {
    throw new RuntimeException('Use the pinned rotation exclusion handoff from message 15174.');
}
$handoff = json_decode($input, true, flags: JSON_THROW_ON_ERROR);

$register = $handoff['revised_provenance'][2];
if ($register['revision'] !== ROTATION_EXCEPTION_REVISION) {
    throw new RuntimeException('Unexpected exception-register revision.');
}
$report = runRotationExclusionSync($mode, $handoff['decisions'], $register,
    $handoff['counts']['checkpoint_daily_rotation_exclusions'], 15174, ROTATION_HANDOFF_SHA256);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
