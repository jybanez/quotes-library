<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-catalog.php';
require __DIR__ . '/owner-publication-checkpoint.php';

const SCHELLING_ORIGINAL_HANDOFF = '8273eb0db225c8efa7a9aa5db4010ada291a160aa44102d7f90bbbd9aeb16f4b';
const SCHELLING_CORRECTION_MESSAGE = 16693;
const SCHELLING_FACSIMILE_URL = 'https://archive.org/download/cu31924014309235/page/111.jpg';
const SCHELLING_FACSIMILE_SHA256 = '43883d22af8f2627254d6091e63888f802e8d89a37c6586e8ce0a672400368a7';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 4) {
    fwrite(STDERR, "Usage: php bin/correct-batch-80-schelling-citation.php --dry-run|--apply <pinned Batch 80 JSON> <verified page image>\n");
    exit(2);
}

if (!is_file($argv[3]) || hash_file('sha256', $argv[3]) !== SCHELLING_FACSIMILE_SHA256) {
    throw new RuntimeException('The page image differs from the facsimile verified in #16689.');
}
$checkpoint = readPinnedOwnerCheckpoint($argv[2], SCHELLING_ORIGINAL_HANDOFF);
$pinned = array_column($checkpoint['approved'], null, 'candidate_id')['CREATIVITY-305'];
$source = $pinned['source'];

$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($pinned, $source): array {
    $history = ownerCatalogRows($db, 'SELECT a.*, HEX(a.input_sha256) AS digest, e.operation,
        e.publication_authorization_message_id AS publication_message, q.candidate_id,
        a.intake_text_sha256 = UNHEX(SHA2(q.exact_text, 256)) AS intake_matches
        FROM website_owner_publication_events e
        JOIN website_owner_approvals a ON a.id = e.approval_id AND a.quote_id = e.quote_id
        JOIN quotes q ON q.id = e.quote_id
        WHERE e.quote_id = ? ORDER BY e.id DESC LIMIT 2 FOR UPDATE', [$pinned['catalog_quote_id']]);
    $active = $history[0] ?? null;
    $corrected = (int) ($active['publication_message'] ?? 0) === SCHELLING_CORRECTION_MESSAGE;
    $original = $history[$corrected ? 1 : 0] ?? null;
    if ($original === null || (int) $original['publication_message'] !== 16681 || $original['operation'] !== 'publish'
        || !(bool) $original['intake_matches'] || $original['candidate_id'] !== $pinned['candidate_id']
        || $original['approved_text'] !== $pinned['approved_display_text']
        || $original['display_attribution'] !== $pinned['approved_display_attribution']
        || (int) $original['author_id'] !== 296 || $original['source_url'] !== $source['url']) {
        throw new RuntimeException('The original Schelling publication differs from the approved checkpoint.');
    }

    $evidence = json_decode($original['evidence'], true, flags: JSON_THROW_ON_ERROR);
    $record = &$evidence['independent_record'];
    $originalRecord = $record;
    unset($originalRecord['public_citation']);
    if ($evidence['handoff_sha256'] !== SCHELLING_ORIGINAL_HANDOFF || $originalRecord != $pinned) {
        throw new RuntimeException('The original Schelling evidence differs from the pinned record.');
    }
    $record['source_correction'] = [
        'task_id' => 732,
        'evidence_message_id' => 16689,
        'decision_message_id' => SCHELLING_CORRECTION_MESSAGE,
        'superseded_approval_id' => (int) $original['id'],
        'original_url' => $source['url'],
        'original_http_status' => 429,
        'public_url' => SCHELLING_FACSIMILE_URL,
        'public_locator' => $source['locator'],
        'page_image_sha256' => SCHELLING_FACSIMILE_SHA256,
        'holding' => 'Cornell University Library digitization',
    ];
    unset($record);
    $audit = jsonValue($evidence);
    $digest = hash('sha256', $audit);

    if ($corrected) {
        if ($active['operation'] !== 'publish' || strtolower($active['digest']) !== $digest
            || $active['source_url'] !== SCHELLING_FACSIMILE_URL || $active['approved_text'] !== $original['approved_text']
            || $active['display_attribution'] !== $original['display_attribution'] || $active['author_id'] !== $original['author_id']) {
            throw new RuntimeException('The existing Schelling citation correction requires reconciliation.');
        }
        return ['citation_updates' => 0, 'approval_id' => (int) $active['id']];
    }

    // The original PDF is a shared anthology source. Keep its existing work relationship.
    $facsimile = ownerCatalogRows($db, 'SELECT id, work_id FROM sources
        WHERE url_sha256 = UNHEX(SHA2(?,256)) AND BINARY canonical_url = BINARY ?',
        [SCHELLING_FACSIMILE_URL, SCHELLING_FACSIMILE_URL])[0] ?? null;
    if ($facsimile !== null && (int) $facsimile['work_id'] !== (int) $original['work_id']) {
        throw new RuntimeException('The facsimile is already assigned to a different catalog work.');
    }
    if ($facsimile === null) {
        query('INSERT INTO sources (title,canonical_url,work_id,source_date,date_label) VALUES (?,?,?,?,?)',
            [$source['title'], SCHELLING_FACSIMILE_URL, $original['work_id'], $source['date'], $source['date_basis']], $db);
    }
    $sourceId = (int) ($facsimile['id'] ?? $db->lastInsertId());
    query('INSERT INTO website_owner_approvals (quote_id, register_revision, authorization_message_id, input_sha256,
        intake_text_sha256, approved_text, display_attribution, author_id, work_id, source_id,
        source_title, source_url, source_date, date_label, translator, evidence)
        SELECT quote_id, register_revision, ?, UNHEX(?), intake_text_sha256, approved_text, display_attribution,
            author_id, work_id, ?, source_title, ?, source_date, date_label, translator, ?
        FROM website_owner_approvals WHERE id = ?', [SCHELLING_CORRECTION_MESSAGE, $digest, $sourceId, SCHELLING_FACSIMILE_URL, $audit, $original['id']], $db);
    $approvalId = (int) $db->lastInsertId();
    query("INSERT INTO website_owner_publication_events (quote_id, approval_id, operation, actor, publication_authorization_message_id)
        VALUES (?, ?, 'publish', 'Quotes Developer (Syndicatum agent 95)', ?)", [$pinned['catalog_quote_id'], $approvalId, SCHELLING_CORRECTION_MESSAGE], $db);
    return ['citation_updates' => 1, 'approval_id' => $approvalId];
});

fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
