<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-catalog.php';
require __DIR__ . '/owner-publication-checkpoint.php';

const PESSOA_ORIGINAL_HANDOFF = 'bd42aac9c7f217964b91dca914c0e11f1a7f34973cdcff75c908635eee97ffb8';
const PESSOA_CORRECTION_MESSAGE = 16704;
const PESSOA_FACSIMILE_URL = 'https://archive.org/download/sonnets00pess/page/n20.jpg';
const PESSOA_FACSIMILE_SHA256 = '6f07ea35a068915894bc1b7cca322ff631951f12a15cbdd32756de98d4e81aab';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 4) {
    fwrite(STDERR, "Usage: php bin/correct-batch-81-pessoa-citation.php --dry-run|--apply <pinned Batch 81 JSON> <verified page image>\n");
    exit(2);
}

if (!is_file($argv[3]) || hash_file('sha256', $argv[3]) !== PESSOA_FACSIMILE_SHA256) {
    throw new RuntimeException('The page image differs from the facsimile verified in #16700.');
}
$checkpoint = readPinnedOwnerCheckpoint($argv[2], PESSOA_ORIGINAL_HANDOFF);
$pinned = array_column($checkpoint['approved'], null, 'candidate_id')['CREATIVITY-308'];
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
    $corrected = (int) ($active['publication_message'] ?? 0) === PESSOA_CORRECTION_MESSAGE;
    $original = $history[$corrected ? 1 : 0] ?? null;
    if ($original === null || (int) $original['publication_message'] !== 16686 || $original['operation'] !== 'publish'
        || !(bool) $original['intake_matches'] || $original['candidate_id'] !== $pinned['candidate_id']
        || $original['approved_text'] !== $pinned['approved_display_text']
        || $original['display_attribution'] !== $pinned['approved_display_attribution']
        || (int) $original['author_id'] !== 374 || $original['source_url'] !== $source['url']) {
        throw new RuntimeException('The original Pessoa publication differs from the approved checkpoint.');
    }

    $evidence = json_decode($original['evidence'], true, flags: JSON_THROW_ON_ERROR);
    $record = &$evidence['independent_record'];
    $originalRecord = $record;
    unset($originalRecord['public_citation']);
    if ($evidence['handoff_sha256'] !== PESSOA_ORIGINAL_HANDOFF || $originalRecord != $pinned) {
        throw new RuntimeException('The original Pessoa evidence differs from the pinned record.');
    }
    $locator = 'Sonnet XXVI, lines 13–14, closing couplet, unnumbered scan leaf n20.';
    $record['public_citation']['locator'] = $locator;
    $record['source_correction'] = [
        'task_id' => 733,
        'evidence_message_id' => 16700,
        'decision_message_id' => PESSOA_CORRECTION_MESSAGE,
        'superseded_approval_id' => (int) $original['id'],
        'original_url' => $source['url'],
        'original_http_status' => 503,
        'public_url' => PESSOA_FACSIMILE_URL,
        'original_locator' => $source['locator'],
        'public_locator' => $locator,
        'page_image_sha256' => PESSOA_FACSIMILE_SHA256,
        'holding' => 'Internet Archive scan sonnets00pess',
    ];
    unset($record);
    $audit = jsonValue($evidence);
    $digest = hash('sha256', $audit);

    if ($corrected) {
        if ($active['operation'] !== 'publish' || strtolower($active['digest']) !== $digest
            || $active['source_url'] !== PESSOA_FACSIMILE_URL || $active['approved_text'] !== $original['approved_text']
            || $active['display_attribution'] !== $original['display_attribution'] || $active['author_id'] !== $original['author_id']) {
            throw new RuntimeException('The existing Pessoa citation correction requires reconciliation.');
        }
        return ['citation_updates' => 0, 'approval_id' => (int) $active['id']];
    }

    [$workId, $sourceId] = ownerCatalogCitation($db, ['canonical_url' => PESSOA_FACSIMILE_URL] + $source);
    if ($workId !== (int) $original['work_id']) {
        throw new RuntimeException('The facsimile refers to a different catalog work.');
    }
    query('INSERT INTO website_owner_approvals (quote_id, register_revision, authorization_message_id, input_sha256,
        intake_text_sha256, approved_text, display_attribution, author_id, work_id, source_id,
        source_title, source_url, source_date, date_label, translator, evidence)
        SELECT quote_id, register_revision, ?, UNHEX(?), intake_text_sha256, approved_text, display_attribution,
            author_id, work_id, ?, source_title, ?, source_date, date_label, translator, ?
        FROM website_owner_approvals WHERE id = ?', [PESSOA_CORRECTION_MESSAGE, $digest, $sourceId, PESSOA_FACSIMILE_URL, $audit, $original['id']], $db);
    $approvalId = (int) $db->lastInsertId();
    query("INSERT INTO website_owner_publication_events (quote_id, approval_id, operation, actor, publication_authorization_message_id)
        VALUES (?, ?, 'publish', 'Quotes Developer (Syndicatum agent 95)', ?)", [$pinned['catalog_quote_id'], $approvalId, PESSOA_CORRECTION_MESSAGE], $db);
    return ['citation_updates' => 1, 'approval_id' => $approvalId];
});

fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
