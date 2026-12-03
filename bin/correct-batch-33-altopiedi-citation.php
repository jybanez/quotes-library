<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-catalog.php';
require __DIR__ . '/owner-publication-checkpoint.php';

const BATCH_33_ORIGINAL_HANDOFF = 'f5dbfdb6a7592ec4dab453ee387c93338746a66b1a2d4d6b203dffb5f7f252e5';
const ALTOPIEDI_CORRECTION = 15619;
const ALTOPIEDI_PUBLISHER_PDF = 'https://ojs.unito.it/index.php/jihi/article/download/6327/5867#page=12';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 3) {
    fwrite(STDERR, "Usage: php bin/correct-batch-33-altopiedi-citation.php --dry-run|--apply <pinned Batch 33 JSON>\n");
    exit(2);
}

$checkpoint = readPinnedOwnerCheckpoint($argv[2], BATCH_33_ORIGINAL_HANDOFF);
$pinned = array_column($checkpoint['approved'], null, 'candidate_id')['GRATITUDE-110'];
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
    $corrected = (int) ($active['publication_message'] ?? 0) === ALTOPIEDI_CORRECTION;
    $original = $history[$corrected ? 1 : 0] ?? null;
    if ($original === null || (int) $original['publication_message'] !== 15604 || $original['operation'] !== 'publish'
        || !(bool) $original['intake_matches'] || $original['candidate_id'] !== $pinned['candidate_id']
        || $original['approved_text'] !== $pinned['approved_display_text']
        || $original['display_attribution'] !== $pinned['approved_display_attribution']
        || $original['source_url'] !== $source['url']) {
        throw new RuntimeException('The original published approval requires reconciliation.');
    }
    $evidence = json_decode($original['evidence'], true, flags: JSON_THROW_ON_ERROR);
    $record = &$evidence['independent_record'];
    if ($evidence['handoff_sha256'] !== BATCH_33_ORIGINAL_HANDOFF || $record['source'] != $source) {
        throw new RuntimeException('The original published source differs from the pinned evidence.');
    }
    $credit = str_replace('p. 6:9', 'p. 6:10', $source['credit']);
    $locator = str_replace('Journal page 6:9', 'Journal page 6:10', $source['locator']);
    $record['public_citation']['credit'] = $credit;
    $record['public_citation']['locator'] = $locator;
    $record['source_correction'] = [
        'request_message_id' => 15618,
        'decision_message_id' => ALTOPIEDI_CORRECTION,
        'superseded_approval_id' => (int) $original['id'],
        'original_url' => $source['url'],
        'original_http_status' => 403,
        'original_locator' => $source['locator'],
        'public_url' => ALTOPIEDI_PUBLISHER_PDF,
        'public_locator' => $locator,
    ];
    unset($record);
    $audit = jsonValue($evidence);
    $digest = hash('sha256', $audit);
    if ($corrected) {
        if ($active['operation'] !== 'publish' || strtolower($active['digest']) !== $digest
            || $active['source_url'] !== ALTOPIEDI_PUBLISHER_PDF || $active['approved_text'] !== $original['approved_text']
            || $active['display_attribution'] !== $original['display_attribution'] || $active['author_id'] !== $original['author_id']) {
            throw new RuntimeException('The existing citation correction requires reconciliation.');
        }
        return ['citation_updates' => 0, 'approval_id' => (int) $active['id']];
    }

    [$workId, $sourceId] = ownerCatalogCitation($db, ['canonical_url' => ALTOPIEDI_PUBLISHER_PDF] + $source);
    if ($workId !== (int) $original['work_id']) {
        throw new RuntimeException('The publisher PDF belongs to a different catalog work.');
    }
    query('INSERT INTO website_owner_approvals (quote_id, register_revision, authorization_message_id, input_sha256,
        intake_text_sha256, approved_text, display_attribution, author_id, work_id, source_id,
        source_title, source_url, source_date, date_label, translator, evidence)
        SELECT quote_id, register_revision, ?, UNHEX(?), intake_text_sha256, approved_text, display_attribution,
            author_id, work_id, ?, source_title, ?, source_date, date_label, translator, ?
        FROM website_owner_approvals WHERE id = ?', [ALTOPIEDI_CORRECTION, $digest, $sourceId, ALTOPIEDI_PUBLISHER_PDF, $audit, $original['id']], $db);
    $approvalId = (int) $db->lastInsertId();
    query("INSERT INTO website_owner_publication_events (quote_id, approval_id, operation, actor, publication_authorization_message_id)
        VALUES (?, ?, 'publish', 'Quotes Developer (Syndicatum agent 95)', ?)", [$pinned['catalog_quote_id'], $approvalId, ALTOPIEDI_CORRECTION], $db);
    return ['citation_updates' => 1, 'approval_id' => $approvalId];
});

fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
