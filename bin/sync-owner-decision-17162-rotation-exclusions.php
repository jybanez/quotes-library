<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-checkpoint.php';
require __DIR__ . '/rotation-exclusion-sync.php';

const BATCH_103_CHECKPOINT_SHA256 = '698ae31f2a152f78d1ba6903fa760dd9b12c2cc28e89462f427ad88497d7a69f';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 3) {
    fwrite(STDERR, "Usage: php bin/sync-owner-decision-17162-rotation-exclusions.php --dry-run|--apply <pinned Batch 103 JSON>\n");
    exit(2);
}

$checkpoint = readPinnedOwnerCheckpoint($argv[2], BATCH_103_CHECKPOINT_SHA256);
$holds = array_column($checkpoint['pending_owner_decisions'], null, 'candidate_id');
$register = [
    'title' => 'Amended Batch 126 exceptions register',
    'url' => 'https://drive.google.com/file/d/1rVr4HX_sVuwHYCzd0A1f08mjo6-fqI6p/view',
    'revision' => '0B_CAKi86D49VbWREd1dYM1hNZTBVdXNoMGVSRzhjOXJtSGtrPQ',
    'verified_sha256' => '4abbdd4e0c1a838a645d5d1435913e8111493bb9b9ea71c6342e574e27b8d3a6',
];
$candidates = ['GROWTH-100' => 836, 'GROWTH-103' => 839];
$decisions = [];
foreach ($candidates as $candidate => $id) {
    $hold = $holds[$candidate] ?? [];
    if (($hold['catalog_quote_id'] ?? null) !== $id || $hold['classification'] !== 'C'
        || $hold['decision'] !== 'pending_reuse' || $hold['release_eligible'] !== false
        || $hold['reuse_decision_request_message_id'] !== 16961) {
        throw new RuntimeException("The pinned Class C record differs for $candidate.");
    }
    $translator = $hold['source']['translator'];
    $decisions[] = [
        'candidate_id' => $candidate,
        'catalog_quote_id' => $id,
        'intake_text' => $hold['original_catalog_text'],
        'intake_attribution' => $hold['original_catalog_attribution'],
        'classification' => 'C',
        'scope' => 'daily rotation',
        'owner_approved_scope' => ['website publication', 'daily rotation'],
        'decision' => 'excluded',
        'website_disposition' => 'temporary deferral',
        'decision_date' => '2026-11-25',
        'owner_approval_timestamp' => '2026-11-25 02:05:22',
        'approval_request_message_id' => 16961,
        'owner_approval_event_message_id' => 17162,
        'verifier_amendment_message_id' => 17178,
        'planner_message_id' => 17193,
        'reconsideration' => "Document reuse for the $translator translation and retain translator credit, or select a verified reusable rendering.",
        'source' => $hold['source'],
    ];
}

$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($decisions, $register, $candidates): array {
    $current = $db->query('SELECT DISTINCT candidate_id FROM daily_rotation_exclusions')->fetchAll(PDO::FETCH_COLUMN);
    $expected = count($current) + count(array_diff(array_keys($candidates), $current));
    return syncRotationExclusions($db, $decisions, $register, $expected, 17178, BATCH_103_CHECKPOINT_SHA256)
        + ['starting_exclusions' => count($current)];
});
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
