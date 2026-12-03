<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-catalog.php';
require __DIR__ . '/owner-publication-checkpoint.php';

const KIPLING_ORIGINAL_HANDOFF = '0e1f2ee2b1ca88742ea40a69ba6a24f50e2fbfcb28e10a5a27fb489acb8875b4';
const KIPLING_CORRECTION_MESSAGE = 16644;
const KIPLING_FACSIMILE_URL = 'https://archive.org/download/doctorsanaddress00kipluoft/page/31.jpg';
const KIPLING_FACSIMILE_SHA256 = '13d4361bc09e602e2a8053e6fdb9d69c918a77bb10f665ccaada2a8caebe0b48';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 4) {
    fwrite(STDERR, "Usage: php bin/correct-batch-74-kipling-citation.php --dry-run|--apply <pinned Batch 74 JSON> <verified page image>\n");
    exit(2);
}

if (!is_file($argv[3]) || hash_file('sha256', $argv[3]) !== KIPLING_FACSIMILE_SHA256) {
    throw new RuntimeException('The page image differs from the facsimile verified in #16640.');
}
$checkpoint = readPinnedOwnerCheckpoint($argv[2], KIPLING_ORIGINAL_HANDOFF);
$pinned = array_column($checkpoint['approved'], null, 'candidate_id')['CREATIVITY-245'];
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
    $corrected = (int) ($active['publication_message'] ?? 0) === KIPLING_CORRECTION_MESSAGE;
    $original = $history[$corrected ? 1 : 0] ?? null;
    if ($original === null || (int) $original['publication_message'] !== 16622 || $original['operation'] !== 'publish'
        || !(bool) $original['intake_matches'] || $original['candidate_id'] !== $pinned['candidate_id']
        || $original['approved_text'] !== $pinned['approved_display_text']
        || $original['display_attribution'] !== $pinned['approved_display_attribution']
        || (int) $original['author_id'] !== 328 || $original['source_url'] !== $source['url']) {
        throw new RuntimeException('The original Kipling publication differs from the approved checkpoint.');
    }

    $evidence = json_decode($original['evidence'], true, flags: JSON_THROW_ON_ERROR);
    $record = &$evidence['independent_record'];
    $originalRecord = $record;
    unset($originalRecord['public_citation']);
    if ($evidence['handoff_sha256'] !== KIPLING_ORIGINAL_HANDOFF || $originalRecord != $pinned) {
        throw new RuntimeException('The original Kipling evidence differs from the pinned record.');
    }
    $record['source_correction'] = [
        'task_id' => 729,
        'evidence_message_id' => 16640,
        'decision_message_id' => KIPLING_CORRECTION_MESSAGE,
        'superseded_approval_id' => (int) $original['id'],
        'original_url' => $source['url'],
        'original_http_status' => 503,
        'public_url' => KIPLING_FACSIMILE_URL,
        'public_locator' => $source['locator'],
        'page_image_sha256' => KIPLING_FACSIMILE_SHA256,
        'holding' => 'Robarts Library, University of Toronto',
    ];
    unset($record);
    $audit = jsonValue($evidence);
    $digest = hash('sha256', $audit);

    if ($corrected) {
        if ($active['operation'] !== 'publish' || strtolower($active['digest']) !== $digest
            || $active['source_url'] !== KIPLING_FACSIMILE_URL || $active['approved_text'] !== $original['approved_text']
            || $active['display_attribution'] !== $original['display_attribution'] || $active['author_id'] !== $original['author_id']) {
            throw new RuntimeException('The existing Kipling citation correction requires reconciliation.');
        }
        return ['citation_updates' => 0, 'approval_id' => (int) $active['id']];
    }

    [$workId, $sourceId] = ownerCatalogCitation($db, ['canonical_url' => KIPLING_FACSIMILE_URL] + $source);
    if ($workId !== (int) $original['work_id']) {
        throw new RuntimeException('The facsimile refers to a different catalog work.');
    }
    query('INSERT INTO website_owner_approvals (quote_id, register_revision, authorization_message_id, input_sha256,
        intake_text_sha256, approved_text, display_attribution, author_id, work_id, source_id,
        source_title, source_url, source_date, date_label, translator, evidence)
        SELECT quote_id, register_revision, ?, UNHEX(?), intake_text_sha256, approved_text, display_attribution,
            author_id, work_id, ?, source_title, ?, source_date, date_label, translator, ?
        FROM website_owner_approvals WHERE id = ?', [KIPLING_CORRECTION_MESSAGE, $digest, $sourceId, KIPLING_FACSIMILE_URL, $audit, $original['id']], $db);
    $approvalId = (int) $db->lastInsertId();
    query("INSERT INTO website_owner_publication_events (quote_id, approval_id, operation, actor, publication_authorization_message_id)
        VALUES (?, ?, 'publish', 'Quotes Developer (Syndicatum agent 95)', ?)", [$pinned['catalog_quote_id'], $approvalId, KIPLING_CORRECTION_MESSAGE], $db);
    return ['citation_updates' => 1, 'approval_id' => $approvalId];
});

fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
