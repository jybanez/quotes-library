<?php
declare(strict_types=1);

function syncRotationExclusions(PDO $db, array $decisions, array $register, int $total, int $messageId,
    string $digest, ?string $requiredExclusion = null): array
{
    $report = ['inserted' => [], 'reused' => []];
    $readQuote = $db->prepare('SELECT id,exact_text,research_author_label,source_record_id FROM quotes WHERE candidate_id = ? FOR UPDATE');
    $readHistory = $db->prepare('SELECT 1 FROM website_owner_publication_events WHERE quote_id = ?
        UNION ALL SELECT 1 FROM website_publication_events WHERE quote_id = ? LIMIT 1');
    $readExisting = $db->prepare('SELECT register_revision, HEX(record_sha256) AS digest
        FROM daily_rotation_exclusions WHERE candidate_id = ?');
    if ($requiredExclusion !== null) {
        $readExisting->execute([$requiredExclusion]);
        if ($readExisting->fetchColumn() === false) {
            throw new RuntimeException("Record the $requiredExclusion daily-rotation exclusion first.");
        }
    }
    $insert = $db->prepare('INSERT INTO daily_rotation_exclusions
        (candidate_id,register_revision,decision_date,record_sha256,evidence) VALUES (?,?,?,UNHEX(?),?)');
    foreach ($decisions as $decision) {
        $candidate = $decision['candidate_id'];
        $readQuote->execute([$candidate]);
        $quote = $readQuote->fetch();
        if ($decision['scope'] !== 'daily rotation' || $decision['decision'] !== 'excluded'
            || !$quote || (int) $quote['id'] !== $decision['catalog_quote_id']
            || (isset($decision['intake_record_id']) && $quote['source_record_id'] !== $decision['intake_record_id'])
            || $quote['exact_text'] !== $decision['intake_text']
            || $quote['research_author_label'] !== ($decision['attribution'] ?? $decision['intake_attribution'])) {
            throw new RuntimeException("Decision scope or immutable intake differs for $candidate.");
        }
        $readHistory->execute([$quote['id'], $quote['id']]);
        if ($readHistory->fetchColumn()) {
            throw new RuntimeException("Unexpected publication history for $candidate.");
        }
        $evidence = jsonValue(['handoff_message' => $messageId, 'handoff_sha256' => $digest,
            'exception_register' => $register, 'decision' => $decision]);
        $recordDigest = hash('sha256', $evidence);
        $readExisting->execute([$candidate]);
        $existing = $readExisting->fetchAll();
        if ($existing) {
            if (count($existing) !== 1 || $existing[0]['register_revision'] !== $register['revision']
                || strtolower($existing[0]['digest']) !== $recordDigest) {
                throw new RuntimeException("Existing exclusion evidence differs for $candidate.");
            }
            $report['reused'][] = $candidate;
            continue;
        }
        $insert->execute([$candidate, $register['revision'], $decision['decision_date'], $recordDigest, $evidence]);
        $report['inserted'][] = $candidate;
    }
    $report['total_exclusions'] = (int) $db->query('SELECT COUNT(DISTINCT candidate_id) FROM daily_rotation_exclusions')->fetchColumn();
    if ($report['total_exclusions'] !== $total) {
        throw new RuntimeException('The cumulative rotation exclusion count differs from the pinned checkpoint.');
    }
    return $report;
}

function runRotationExclusionSync(string $mode, array $decisions, array $register, int $total, int $messageId,
    string $digest, ?string $requiredExclusion = null): array
{
    $db = connectDatabase([
        'dsn' => 'mysql:host=127.0.0.1;dbname=wizaya_quotes;charset=utf8mb4',
        'user' => getenv('QUOTES_DB_ADMIN') ?: 'root',
        'password' => getenv('QUOTES_DB_ADMIN_PASSWORD') ?: '',
    ]);
    if ((int) $db->query("SELECT GET_LOCK('wizaya_quotes_approved_rollout',10)")->fetchColumn() !== 1) {
        throw new RuntimeException('Another approved rollout is running.');
    }
    $db->beginTransaction();
    try {
        $report = syncRotationExclusions($db, $decisions, $register, $total, $messageId, $digest, $requiredExclusion);
        if ($mode === '--apply') {
            $db->commit();
        } else {
            $db->rollBack();
        }
        return $report;
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $db->query("SELECT RELEASE_LOCK('wizaya_quotes_approved_rollout')");
    }
}
