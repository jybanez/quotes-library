<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const ROTATION_15896_HANDOFF_SHA256 = 'c5dc77d84fd95a95ec8bb33b0e9e58c5c97622d14fca253c93e887d2505ecb40';
const ROTATION_15896_EXCEPTION_REVISION = '0B_CAKi86D49VcFp0YXNwS09WZElqVm40aFp2TGl3QytJVklFPQ';
const ROTATION_15896_EXCEPTION_SHA256 = '2402dc0b426619bf49900e7d03339a43e064bd48bfdbb1a55fdbdc54aeac867f';

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_file($path)) {
    fwrite(STDERR, "Usage: php bin/sync-owner-decision-15896-rotation-exclusion.php --dry-run|--apply <pinned reconciliation JSON>\n");
    exit(2);
}

$input = file_get_contents($path);
if ($input === false || hash('sha256', $input) !== ROTATION_15896_HANDOFF_SHA256) {
    throw new RuntimeException('Use the dated catalog reconciliation pinned in message 15930.');
}
$handoff = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
$register = $handoff['provenance'][2];
$decisions = $handoff['decisions'];
if ($register['revision'] !== ROTATION_15896_EXCEPTION_REVISION
    || $register['verified_sha256'] !== ROTATION_15896_EXCEPTION_SHA256
    || count($decisions) !== 1 || $decisions[0]['candidate_id'] !== 'CREATIVITY-362'
    || $decisions[0]['catalog_quote_id'] !== 366 || $decisions[0]['approval_request_message_id'] !== 15227
    || $decisions[0]['owner_approval_message_id'] !== 15896) {
    throw new RuntimeException('The rotation decision differs from authorization 15932.');
}

// The temporary deferrals live in the dated reconciliation evidence.
$report = runRotationExclusionSync($mode, $decisions, $register,
    $handoff['counts']['daily_rotation_exclusions_after_application'], 15930, ROTATION_15896_HANDOFF_SHA256);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
