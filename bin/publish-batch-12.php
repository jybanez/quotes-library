<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
require $root . '/app/common.php';
require $root . '/app/review.php';
require $root . '/app/public-library.php';
require $root . '/app/website-publication.php';
require __DIR__ . '/owner-publication-catalog.php';

const BATCH_12_HANDOFF_SHA256 = 'b955a1ae666a7d9d102af77a24303b2b7c53dae8b5ec5fa5a902f53d0717ad7c';
const OWNER_DIRECTION_MESSAGE = 15101;
const BATCH_12_RELEASE_MESSAGE = 15151;
const BATCH_12_SOURCE_REPLACEMENTS = [
    'CREATIVITY-145' => [
        'url' => 'https://oll-resources.s3.us-east-2.amazonaws.com/oll3/store/titles/1711/Spinoza_1321.02_EBk_v6.0.pdf',
        'verification' => 'The Elwes translation in The Chief Works of Benedict de Spinoza, vol. 2, p. 133, matches the approved proposition body.',
    ],
    'GROWTH-006' => [
        'url' => 'https://www.tha.de/~harsch/anglica/Chronology/19thC/WJames/jam_pra8.html',
        'verification' => 'The Bibliotheca Augustana transcription of the 1907 Lecture VIII matches the approved sentence.',
    ],
];

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_file($path)) {
    fwrite(STDERR, "Usage: php bin/publish-batch-12.php --dry-run|--apply <pinned reconciliation JSON>\n");
    exit(2);
}
$input = file_get_contents($path);
if ($input === false || hash('sha256', $input) !== BATCH_12_HANDOFF_SHA256) {
    throw new RuntimeException('Use the pinned Batch 12 handoff from message 15145.');
}
$handoff = json_decode($input, true, flags: JSON_THROW_ON_ERROR);

function reconcileBatch12(PDO $db, array $handoff): array
{
    $report = ['existing_batch08' => 0, 'existing_batch12' => 0, 'new_publications' => 0,
        'new_exclusions' => 0, 'held' => [], 'public' => []];
    $approvalRegister = $handoff['provenance'][1];
    $exceptionRegister = $handoff['provenance'][2];
    $readQuote = $db->prepare('SELECT q.id,q.exact_text,q.review_version,q.language,('
        . websiteOwnerRestrictionsSql('UTC_TIMESTAMP(6)') . ') AS unblocked
        FROM quotes q WHERE q.candidate_id = ? FOR UPDATE');
    $approve = $db->prepare('INSERT INTO website_owner_approvals
        (quote_id,register_revision,authorization_message_id,input_sha256,intake_text_sha256,approved_text,
        display_attribution,author_id,work_id,source_id,source_title,source_url,source_date,date_label,translator,evidence)
        VALUES (?,?,?,UNHEX(?),UNHEX(?),?,?,?,?,?,?,?,?,?,?,?)');
    $publish = $db->prepare("INSERT INTO website_owner_publication_events
        (quote_id,approval_id,operation,actor,publication_authorization_message_id)
        VALUES (?,?,'publish','Quotes Developer (Syndicatum agent 95)',?)");
    $active = $db->prepare('SELECT e.id AS event_id,e.operation,a.id AS approval_id,a.register_revision,
        HEX(a.input_sha256) AS evidence_sha256,a.approved_text,a.display_attribution,a.source_title,a.source_url,
        a.source_date,a.translator FROM website_owner_publication_events e
        JOIN website_owner_approvals a ON a.id = e.approval_id AND a.quote_id = e.quote_id
        WHERE e.quote_id = ? ORDER BY e.id DESC LIMIT 1');
    $readExclusion = $db->prepare('SELECT register_revision, HEX(record_sha256) AS digest
        FROM daily_rotation_exclusions WHERE candidate_id = ?');
    $addExclusion = $db->prepare('INSERT INTO daily_rotation_exclusions
        (candidate_id,register_revision,decision_date,record_sha256,evidence) VALUES (?,?,?,UNHEX(?),?)');

    foreach ($handoff['exclusions'] as $row) {
        $candidate = $row['candidate_id'];
        if ($row['scope'] !== 'daily rotation' || $row['decision'] !== 'excluded') {
            throw new RuntimeException("Invalid daily-rotation exclusion for $candidate.");
        }
        $readExclusion->execute([$candidate]);
        $existing = $readExclusion->fetchAll();
        $evidence = jsonValue(['decision' => $row, 'register' => $exceptionRegister, 'handoff_message' => 15145]);
        $digest = hash('sha256', $evidence);
        if ($existing) {
            foreach ($existing as $record) {
                if ($record['register_revision'] === $exceptionRegister['revision']
                    && strtolower($record['digest']) !== $digest) {
                    throw new RuntimeException("Existing exclusion evidence differs for $candidate.");
                }
            }
            continue;
        }
        $addExclusion->execute([$candidate, $exceptionRegister['revision'], '2026-11-24', $digest, $evidence]);
        ++$report['new_exclusions'];
    }

    foreach ($handoff['approved'] as $row) {
        $candidate = $row['candidate_id'];
        $readQuote->execute([$candidate]);
        $quote = $readQuote->fetch();
        if (!$quote || (int) $quote['id'] !== $row['catalog_quote_id'] || $quote['language'] !== WEBSITE_LANGUAGE
            || $quote['exact_text'] !== $row['original_catalog_text'] || !(bool) $quote['unblocked']) {
            $report['held'][$candidate] = 'Intake identity or wording changed, or an explicit website restriction is effective.';
            continue;
        }
        $active->execute([$quote['id']]);
        $event = $active->fetch();
        $snapshot = $row['current_live_snapshot'];
        if ($snapshot !== null) {
            if (!$event || $event['operation'] !== 'publish' || (int) $event['event_id'] !== $snapshot['event_id']
                || (int) $event['approval_id'] !== $snapshot['approval_id']
                || $event['approved_text'] !== $row['approved_display_text']
                || $event['display_attribution'] !== $row['approved_display_attribution']
                || $event['source_title'] !== $snapshot['title'] || $event['source_url'] !== $snapshot['url']
                || $event['source_date'] !== $snapshot['date'] || $event['translator'] !== $snapshot['translator']) {
                $report['held'][$candidate] = 'The pre-existing publication does not match the reconciled snapshot.';
                continue;
            }
            ++$report['existing_batch08'];
            $report['public'][$candidate] = (int) $quote['id'];
            continue;
        }
        $citation = $row['citation'];
        $sourceReplacement = BATCH_12_SOURCE_REPLACEMENTS[$candidate] ?? null;
        if ($sourceReplacement !== null) {
            $citation['canonical_url'] = $sourceReplacement['url'];
        }
        if ($row['decision'] !== 'approved' || (int) $quote['review_version'] !== $row['expected_review_version']
            || trim($citation['title']) === '' || trim($citation['locator']) === ''
            || trim($citation['verification_evidence']) === '' || webSourceLink($citation['canonical_url']) === null
            || ($citation['date'] !== null && !validQuoteSourceDate($citation['date']))) {
            $report['held'][$candidate] = 'Approval scope, review version, or citation requires reconciliation.';
            continue;
        }
        $evidence = jsonValue(['approval_basis' => 'owner_content_approval', 'owner_directions' => [15101, 15112],
            'handoff_message' => 15145, 'handoff_sha256' => BATCH_12_HANDOFF_SHA256,
            'registers' => $handoff['provenance'], 'independent_record' => $row,
            'public_citation_replacement' => $sourceReplacement]);
        $digest = hash('sha256', $evidence);
        if ($event) {
            if ($event['operation'] !== 'publish' || $event['register_revision'] !== $approvalRegister['revision']
                || strtolower($event['evidence_sha256']) !== $digest
                || $event['approved_text'] !== $row['approved_display_text']
                || $event['display_attribution'] !== $row['approved_display_attribution']
                || $event['source_title'] !== $citation['title'] || $event['source_url'] !== $citation['canonical_url']
                || $event['source_date'] !== $citation['date'] || $event['translator'] !== $citation['translator']) {
                $report['held'][$candidate] = 'A separate publication event requires reconciliation.';
                continue;
            }
            ++$report['existing_batch12'];
        } else {
            $authorId = ownerCatalogAuthor($db, $row['author']);
            [$workId, $sourceId] = ownerCatalogCitation($db, $citation);
            $approve->execute([$quote['id'], $approvalRegister['revision'], OWNER_DIRECTION_MESSAGE, $digest,
                hash('sha256', $quote['exact_text']), $row['approved_display_text'], $row['approved_display_attribution'],
                $authorId, $workId, $sourceId, $citation['title'], $citation['canonical_url'], $citation['date'],
                $citation['date_basis'], $citation['translator'], $evidence]);
            $publish->execute([$quote['id'], (int) $db->lastInsertId(), BATCH_12_RELEASE_MESSAGE]);
            ++$report['new_publications'];
        }
        $report['public'][$candidate] = (int) $quote['id'];
    }
    return $report;
}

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
    $report = reconcileBatch12($db, $handoff);
    if ($mode === '--apply') {
        $db->commit();
    } else {
        $db->rollBack();
    }
    fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    $db->query("SELECT RELEASE_LOCK('wizaya_quotes_approved_rollout')");
}
