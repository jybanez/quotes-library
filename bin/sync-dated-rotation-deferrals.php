<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-checkpoint.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const DATED_DEFERRALS_PLAN_SHA256 = 'b0b6624635f942c3c9f06bc7e10319d6e066e3e002b6f6919b2605443363912e';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 3) {
    fwrite(STDERR, "Usage: php bin/sync-dated-rotation-deferrals.php --dry-run|--apply <verified decision plan JSON>\n");
    exit(2);
}

$plan = readPinnedOwnerCheckpoint($argv[2], DATED_DEFERRALS_PLAN_SHA256);
$decisions = $plan['decisions'];
$candidates = array_column($decisions, 'candidate_id');
if ($plan['task'] !== 740 || count(array_unique($candidates)) !== 14) {
    throw new RuntimeException('Unexpected rotation reconciliation plan.');
}

$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($plan, $decisions, $candidates): array {
    $current = $db->query('SELECT DISTINCT candidate_id FROM daily_rotation_exclusions')->fetchAll(PDO::FETCH_COLUMN);
    $before = count($current);
    if (count(array_diff($current, $candidates)) < 45) {
        throw new RuntimeException('The accepted daily-rotation baseline has fewer than 45 inherited exclusions.');
    }
    $expected = $before + count(array_diff($candidates, $current));
    return syncRotationExclusions($db, $decisions, $plan['register'], $expected, $plan['handoff_message'],
        DATED_DEFERRALS_PLAN_SHA256) + ['starting_exclusions' => $before];
});
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
