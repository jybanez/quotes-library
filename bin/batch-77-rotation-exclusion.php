<?php
declare(strict_types=1);

require_once __DIR__ . '/rotation-exclusion-sync.php';

const BATCH_77_DEFERRAL_SHA256 = 'a80e5f0f021c3c077e9e6826ed949c3a069d71ff067ecf87b685e7ff79711eea';

function readBatch77RotationDeferral(string $path): array
{
    $amendment = readPinnedOwnerCheckpoint($path, BATCH_77_DEFERRAL_SHA256);
    $matches = array_values(array_filter($amendment['owner_approved_deferrals'],
        static fn(array $row): bool => $row['candidate_id'] === 'GRATITUDE-322'));
    $row = $matches[0] ?? [];
    if (count($matches) !== 1 || $row['catalog_quote_id'] !== 692
        || $row['decision'] !== 'temporary_deferral' || $row['release_eligible'] !== false
        || $row['owner_approval_message_id'] !== 16471 || $row['owner_approval_date'] !== '2026-11-24'
        || $row['scope'] !== ['website publication', 'daily rotation']) {
        throw new RuntimeException('The Batch 77 rotation deferral differs from the owner approval.');
    }

    $decision = [
        'candidate_id' => $row['candidate_id'],
        'catalog_quote_id' => $row['catalog_quote_id'],
        'intake_record_id' => $row['intake_record_id'],
        'intake_text' => $row['original_catalog_text'],
        'intake_attribution' => $row['original_catalog_attribution'],
        'scope' => 'daily rotation',
        'decision' => 'excluded',
        'decision_date' => $row['owner_approval_date'],
        'approval_request_message_id' => $row['owner_approval_request_message_id'],
        'owner_approval_event_message_id' => $row['owner_approval_message_id'],
        'planner_message_id' => 16517,
        'owner_deferral' => $row,
    ];

    return ['decision' => $decision, 'register' => $amendment['amendment']['revised_exception_register']];
}

function syncBatch77RotationDeferral(PDO $db, array $deferral): array
{
    $candidate = $deferral['decision']['candidate_id'];
    $exclusions = $db->query('SELECT DISTINCT candidate_id FROM daily_rotation_exclusions')->fetchAll(PDO::FETCH_COLUMN);
    $expected = count($exclusions) + (in_array($candidate, $exclusions, true) ? 0 : 1);

    return syncRotationExclusions($db, [$deferral['decision']], $deferral['register'], $expected, 16514,
        BATCH_77_DEFERRAL_SHA256);
}
