<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-checkpoint.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const WEIL_ORIGINAL_CHECKPOINT_SHA256 = '0e1f2ee2b1ca88742ea40a69ba6a24f50e2fbfcb28e10a5a27fb489acb8875b4';
const WEIL_AMENDED_CHECKPOINT_SHA256 = 'f955112ef07df2fa64720871643f7e74adb4ed30f162fa5f05105f17637bba60';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 4) {
    fwrite(STDERR, "Usage: php bin/sync-owner-decision-16236-rotation-exclusions.php --dry-run|--apply <Batch 74 JSON> <Batch 75 JSON>\n");
    exit(2);
}

$original = readPinnedOwnerCheckpoint($argv[2], WEIL_ORIGINAL_CHECKPOINT_SHA256);
$amended = readPinnedOwnerCheckpoint($argv[3], WEIL_AMENDED_CHECKPOINT_SHA256);
$dated = array_column($amended['dated_owner_decisions'], null, 'approval_message_id')[16236];
$originalRows = array_column($original['pending_owner_decisions'], null, 'candidate_id');
$expectedIds = ['CREATIVITY-239' => 243, 'CREATIVITY-240' => 244];
if ($dated['approval_date'] !== '2026-11-24' || $dated['request_message_id'] !== 16234
    || $dated['scope'] !== ['website publication', 'daily rotation']
    || array_column($dated['affected'], 'catalog_quote_id', 'candidate_id') !== $expectedIds) {
    throw new RuntimeException('The Weil deferral differs from the dated owner decision.');
}

$decisions = [];
foreach ($dated['affected'] as $decision) {
    $row = $originalRows[$decision['candidate_id']];
    if ($row['catalog_quote_id'] !== $decision['catalog_quote_id'] || $decision['decision'] !== 'deferred'
        || $row['release_eligible'] !== false || $row['owner_approval_request_message_id'] !== 16234
        || $row['source']['url'] !== $decision['source_url'] || $row['source']['match_evidence'] !== $decision['source_evidence']) {
        throw new RuntimeException('The Weil intake or source evidence differs from the original checkpoint.');
    }

    $decisions[] = [
        'candidate_id' => $row['candidate_id'],
        'catalog_quote_id' => $row['catalog_quote_id'],
        'intake_record_id' => $row['intake_record_id'],
        'intake_text' => $row['original_catalog_text'],
        'intake_attribution' => $row['original_catalog_attribution'],
        'scope' => 'daily rotation',
        'decision' => 'excluded',
        'decision_date' => $dated['approval_date'],
        'approval_request_message_id' => $dated['request_message_id'],
        'owner_approval_event_message_id' => $dated['approval_message_id'],
        'planner_message_id' => 16634,
        'decision_basis' => $decision['decision_basis'],
        'reconsideration' => $dated['reconsideration'],
        'source' => $row['source'],
        'original_checkpoint_sha256' => WEIL_ORIGINAL_CHECKPOINT_SHA256,
    ];
}

$register = [
    'url' => 'https://drive.google.com/file/d/1JSuYWriiViTVWFmhx2LyxMJcDvMPKkAs/view',
    'revision' => '0B_CAKi86D49VSjdNUThhVWF0LzIvVlh6dXRKMVM5Ly9DNzkwPQ',
    'verified_sha256' => '5a592d3d75c9a496e8edad96db567a911cbada80fb7a0efbeb62fd934714a483',
];
$expectedTotal = count($amended['catalog_rotation_exclusion_ids_at_check']) + count($decisions);
$report = runRotationExclusionSync($mode, $decisions, $register, $expectedTotal, 16272,
    WEIL_AMENDED_CHECKPOINT_SHA256);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
