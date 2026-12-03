<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-checkpoint.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const ROTATION_BATCH_75_SHA256 = 'f955112ef07df2fa64720871643f7e74adb4ed30f162fa5f05105f17637bba60';
const ROTATION_BATCH_76_SHA256 = 'bdeacf1bc9f16314e6beb350d8299ef7bc8432907d489de3aeb1e3a75cec4156';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 4) {
    fwrite(STDERR, "Usage: php bin/sync-owner-decisions-16298-16299-rotation-exclusions.php --dry-run|--apply <Batch 75 JSON> <Batch 76 JSON>\n");
    exit(2);
}

$batch75 = readPinnedOwnerCheckpoint($argv[2], ROTATION_BATCH_75_SHA256);
$batch76 = readPinnedOwnerCheckpoint($argv[3], ROTATION_BATCH_76_SHA256);
$decisionsByApproval = array_column($batch76['owner_decisions_after_verifier_pin'], null, 'approval_message_id');
$groups = [
    16298 => [16297, ['CREATIVITY-272' => 276, 'CREATIVITY-286' => 290]],
    16299 => [16279, ['CREATIVITY-257' => 261, 'CREATIVITY-259' => 263, 'CREATIVITY-261' => 265,
        'CREATIVITY-262' => 266, 'CREATIVITY-263' => 267]],
];
$decisions = [];
foreach ($groups as $approval => [$request, $candidates]) {
    $dated = $decisionsByApproval[$approval];
    $original = $approval === 16298 ? $batch76 : $batch75;
    $originalRows = array_column($original['pending_owner_decisions'], null, 'candidate_id');
    if ($dated['request_message_id'] !== $request || $dated['approval_date'] !== '2026-11-24'
        || $dated['decision'] !== 'temporary_deferral' || $dated['scope'] !== ['website publication', 'daily rotation']
        || $dated['candidate_ids'] !== array_keys($candidates)) {
        throw new RuntimeException("The affected candidates or scope differ from owner approval $approval.");
    }
    foreach ($candidates as $candidate => $id) {
        $row = $originalRows[$candidate];
        if ($row['catalog_quote_id'] !== $id || $row['owner_approval_request_message_id'] !== $request
            || $row['release_eligible'] !== false || empty($row['source']['url'])) {
            throw new RuntimeException("The source or intake differs for $candidate.");
        }
        $decisions[] = [
            'candidate_id' => $candidate,
            'catalog_quote_id' => $id,
            'intake_record_id' => $row['intake_record_id'],
            'intake_text' => $row['original_catalog_text'],
            'intake_attribution' => $row['original_catalog_attribution'],
            'scope' => 'daily rotation',
            'decision' => 'excluded',
            'decision_date' => $dated['approval_date'],
            'approval_request_message_id' => $request,
            'owner_approval_event_message_id' => $approval,
            'planner_message_id' => 16662,
            'reconsideration' => $dated['reconsideration'],
            'source' => $row['source'],
            'original_checkpoint_sha256' => $approval === 16298 ? ROTATION_BATCH_76_SHA256 : ROTATION_BATCH_75_SHA256,
        ];
    }
}

$register = array_column($batch76['provenance'], null, 'title')['Daily_Quotes_Independent_Exceptions_Batch_76.csv'];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($decisions, $register): array {
    $current = $db->query('SELECT DISTINCT candidate_id FROM daily_rotation_exclusions')->fetchAll(PDO::FETCH_COLUMN);
    $expected = count($current) + count(array_diff(array_column($decisions, 'candidate_id'), $current));
    return syncRotationExclusions($db, $decisions, $register, $expected, 16317, ROTATION_BATCH_76_SHA256);
});
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
