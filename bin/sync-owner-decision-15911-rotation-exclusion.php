<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const ROTATION_15911_HANDOFF_SHA256 = '0e4c43d4ee32228ea2459913b464f65e3c80802781b1984a904d4b5bcc409f79';
const ROTATION_15911_EXCEPTION_REVISION = '0B_CAKi86D49VVlNNYVhRTzdWc1F2cDlMaWNia0plbnVNVG00PQ';
const ROTATION_15911_EXCEPTION_SHA256 = 'ed5522156f9646580ff0ca4c39fed187e6267bd4140c59e651f04a7839c68668';

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_file($path)) {
    fwrite(STDERR, "Usage: php bin/sync-owner-decision-15911-rotation-exclusion.php --dry-run|--apply <pinned reconciliation JSON>\n");
    exit(2);
}

$input = file_get_contents($path);
if ($input === false || hash('sha256', $input) !== ROTATION_15911_HANDOFF_SHA256) {
    throw new RuntimeException('Use the dated catalog reconciliation pinned in message 15937.');
}
$handoff = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
$register = $handoff['provenance'][2];
$decisions = $handoff['decisions'];
if ($register['revision'] !== ROTATION_15911_EXCEPTION_REVISION
    || $register['verified_sha256'] !== ROTATION_15911_EXCEPTION_SHA256
    || count($decisions) !== 1 || $decisions[0]['candidate_id'] !== 'CREATIVITY-184'
    || $decisions[0]['catalog_quote_id'] !== 188 || $decisions[0]['approval_request_message_id'] !== 15414
    || $decisions[0]['owner_approval_event_message_id'] !== 15911) {
    throw new RuntimeException('The rotation decision differs from authorization 15944.');
}

$report = runRotationExclusionSync($mode, $decisions, $register,
    $handoff['counts']['daily_rotation_exclusions_after_application'], 15937, ROTATION_15911_HANDOFF_SHA256,
    'CREATIVITY-362');
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
