<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const BATCH_51_ROTATION_HANDOFF_SHA256 = 'ef71a1ca8f8cf59e5816ecbafab46cb73ce6eb4c8483f73a943c0d55cf30f7fb';
const BATCH_51_EXCEPTION_REVISION = '0B_CAKi86D49Vekg0c2ZZaXN1aEhVMnhiWDdjMW9jbWRRaVFzPQ';
const BATCH_51_EXCEPTION_SHA256 = '63a4abc8eee56ac21ae52ae4c6d5b8a9e5fca815810be262042846dbabf2f057';

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_file($path)) {
    fwrite(STDERR, "Usage: php bin/sync-batch-51-rotation-exclusions.php --dry-run|--apply <pinned reconciliation JSON>\n");
    exit(2);
}
$input = file_get_contents($path);
if ($input === false || hash('sha256', $input) !== BATCH_51_ROTATION_HANDOFF_SHA256) {
    throw new RuntimeException('Use the pinned reconciliation from message 15844.');
}
$handoff = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
$register = $handoff['provenance'][2];
$decisions = $handoff['decisions'];
if ($register['revision'] !== BATCH_51_EXCEPTION_REVISION || $register['verified_sha256'] !== BATCH_51_EXCEPTION_SHA256
    || array_column($decisions, 'catalog_quote_id', 'candidate_id') !== ['GRATITUDE-153' => 523, 'GRATITUDE-219' => 589]) {
    throw new RuntimeException('The rotation decisions differ from the authorized reconciliation.');
}
$report = runRotationExclusionSync($mode, $decisions, $register,
    $handoff['counts']['daily_rotation_exclusions_after_application'], 15844, BATCH_51_ROTATION_HANDOFF_SHA256);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
