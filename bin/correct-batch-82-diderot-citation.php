<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-catalog.php';
require __DIR__ . '/owner-publication-checkpoint.php';

const DIDEROT_ORIGINAL_HANDOFF = '8eb452b7718b14f463d5a5a8812f7699ef030be231303cf89c5f69d3189637e1';
const DIDEROT_CORRECTION_MESSAGE = 16719;
const DIDEROT_FACSIMILE_URL = 'https://archive.org/download/diderotencyclopd02morl/page/268.jpg';
const DIDEROT_FACSIMILE_SHA256 = '573e843bd1c993a4213ce3b815d5a4165d65654d990377e80c57b668e55d13bc';

const DIDEROT_TRANSCRIPTION_SHA256 = 'f28ca5133d228802dd28f512c3f526b44039b12b4152de83c08930c4788a7692';
const DIDEROT_PUBLIC_DATE = '1914';
const DIDEROT_PUBLIC_DATE_BASIS = 'Year of the 1914 Macmillan reprint shown in the facsimile.';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 5) {
    fwrite(STDERR, "Usage: php bin/correct-batch-82-diderot-citation.php --dry-run|--apply <pinned Batch 82 JSON> <verified page image> <verified 1905 transcription>\n");
    exit(2);
}

if (!is_file($argv[3]) || hash_file('sha256', $argv[3]) !== DIDEROT_FACSIMILE_SHA256) {
    throw new RuntimeException('The page image differs from the facsimile verified in #16715.');
}
if (!is_file($argv[4]) || hash_file('sha256', $argv[4]) !== DIDEROT_TRANSCRIPTION_SHA256) {
    throw new RuntimeException('The 1905 transcription differs from the witness verified in #16715.');
}
$checkpoint = readPinnedOwnerCheckpoint($argv[2], DIDEROT_ORIGINAL_HANDOFF);
$pinned = array_column($checkpoint['approved'], null, 'candidate_id')['CREATIVITY-323'];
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
    $corrected = (int) ($active['publication_message'] ?? 0) === DIDEROT_CORRECTION_MESSAGE;
    $original = $history[$corrected ? 1 : 0] ?? null;
    if ($original === null || (int) $original['publication_message'] !== 16696 || $original['operation'] !== 'publish'
        || !(bool) $original['intake_matches'] || $original['candidate_id'] !== $pinned['candidate_id']
        || $original['approved_text'] !== $pinned['approved_display_text']
        || $original['display_attribution'] !== $pinned['approved_display_attribution']
        || (int) $original['author_id'] !== 305 || $original['source_url'] !== $source['url']) {
        throw new RuntimeException('The original Diderot publication differs from the approved checkpoint.');
    }

    $evidence = json_decode($original['evidence'], true, flags: JSON_THROW_ON_ERROR);
    $record = &$evidence['independent_record'];
    $originalRecord = $record;
    unset($originalRecord['public_citation']);
    if ($evidence['handoff_sha256'] !== DIDEROT_ORIGINAL_HANDOFF || $originalRecord != $pinned) {
        throw new RuntimeException('The original Diderot evidence differs from the pinned record.');
    }
    $locator = 'Diderot §LVI. Morley, Diderot and the Encyclopædists, vol. II, 1914 Macmillan reprint, chapter IX, “Conclusion,” printed p. 268.';
    $record['public_citation']['locator'] = $locator;
    $record['source_correction'] = [
        'task_id' => 734,
        'evidence_message_id' => 16715,
        'decision_message_id' => DIDEROT_CORRECTION_MESSAGE,
        'superseded_approval_id' => (int) $original['id'],
        'original_url' => $source['url'],
        'original_http_status' => 503,
        'public_url' => DIDEROT_FACSIMILE_URL,
        'original_locator' => $source['locator'],
        'public_locator' => $locator,
        'page_image_sha256' => DIDEROT_FACSIMILE_SHA256,
        'original_edition' => $source['edition'],
        'original_date' => $source['date'],
        'transcription_1905_url' => 'https://archive.org/download/diderotandtheenc22797gut/pg22797.txt',
        'transcription_1905_sha256' => DIDEROT_TRANSCRIPTION_SHA256,
        'public_edition' => 'Macmillan, 1914 reprint',
        'printed_punctuation' => 'A period after How followed by three spaced omission points in the 1914 facsimile.',
        'french_witness' => $source['french_witness'],
        'sentence_boundary' => 'The French §LVI sentence ends at comment. The approved English ends with a single period after How.',
        'holding' => 'Internet Archive scan diderotencyclopd02morl',
    ];
    unset($record);
    $audit = jsonValue($evidence);
    $digest = hash('sha256', $audit);

    if ($corrected) {
        if ($active['operation'] !== 'publish' || strtolower($active['digest']) !== $digest
            || $active['source_date'] !== DIDEROT_PUBLIC_DATE || $active['date_label'] !== DIDEROT_PUBLIC_DATE_BASIS
            || $active['source_url'] !== DIDEROT_FACSIMILE_URL || $active['approved_text'] !== $original['approved_text']
            || $active['display_attribution'] !== $original['display_attribution'] || $active['author_id'] !== $original['author_id']) {
            throw new RuntimeException('The existing Diderot citation correction requires reconciliation.');
        }
        return ['citation_updates' => 0, 'approval_id' => (int) $active['id']];
    }

    [$workId, $sourceId] = ownerCatalogCitation($db, ['canonical_url' => DIDEROT_FACSIMILE_URL, 'date' => DIDEROT_PUBLIC_DATE, 'date_basis' => DIDEROT_PUBLIC_DATE_BASIS] + $source);
    if ($workId !== (int) $original['work_id']) {
        throw new RuntimeException('The facsimile refers to a different catalog work.');
    }
    query('INSERT INTO website_owner_approvals (quote_id, register_revision, authorization_message_id, input_sha256,
        intake_text_sha256, approved_text, display_attribution, author_id, work_id, source_id,
        source_title, source_url, source_date, date_label, translator, evidence)
        SELECT quote_id, register_revision, ?, UNHEX(?), intake_text_sha256, approved_text, display_attribution,
            author_id, work_id, ?, source_title, ?, ?, ?, translator, ?
        FROM website_owner_approvals WHERE id = ?', [DIDEROT_CORRECTION_MESSAGE, $digest, $sourceId, DIDEROT_FACSIMILE_URL, DIDEROT_PUBLIC_DATE, DIDEROT_PUBLIC_DATE_BASIS, $audit, $original['id']], $db);
    $approvalId = (int) $db->lastInsertId();
    query("INSERT INTO website_owner_publication_events (quote_id, approval_id, operation, actor, publication_authorization_message_id)
        VALUES (?, ?, 'publish', 'Quotes Developer (Syndicatum agent 95)', ?)", [$pinned['catalog_quote_id'], $approvalId, DIDEROT_CORRECTION_MESSAGE], $db);
    return ['citation_updates' => 1, 'approval_id' => $approvalId];
});

fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
