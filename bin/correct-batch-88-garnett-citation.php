<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-catalog.php';
require __DIR__ . '/owner-publication-checkpoint.php';

const GARNETT_ORIGINAL_HANDOFF = '6dd2c910d378aa6aa20c6caa09e6405472bca020b1301862bcf31c852b2181df';
const GARNETT_CORRECTION_MESSAGE = 16844;
const GARNETT_FACSIMILE_URL = 'https://archive.org/download/in.ernet.dli.2015.208252/page/n62.jpg';
const GARNETT_FACSIMILE_SHA256 = '2961d94abd6ac7d1cb5b248d7ad84a1b93c153e964aa22893a15f2100f93559c';
const GARNETT_PUBLIC_DATE = '1951';
const GARNETT_PUBLIC_DATE_BASIS = 'Heinemann impression of the 1912 Garnett translation';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 4) {
    fwrite(STDERR, "Usage: php bin/correct-batch-88-garnett-citation.php --dry-run|--apply <pinned Batch 88 JSON> <verified page image>\n");
    exit(2);
}

if (!is_file($argv[3]) || hash_file('sha256', $argv[3]) !== GARNETT_FACSIMILE_SHA256) {
    throw new RuntimeException('The page image differs from the facsimile verified in #16842.');
}
$checkpoint = readPinnedOwnerCheckpoint($argv[2], GARNETT_ORIGINAL_HANDOFF);
$pinned = array_column($checkpoint['approved'], null, 'candidate_id')['GRATITUDE-343'];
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
    $corrected = (int) ($active['publication_message'] ?? 0) === GARNETT_CORRECTION_MESSAGE;
    $original = $history[$corrected ? 1 : 0] ?? null;
    if ($original === null || (int) $original['publication_message'] !== 16775 || $original['operation'] !== 'publish'
        || !(bool) $original['intake_matches'] || $original['candidate_id'] !== $pinned['candidate_id']
        || $original['approved_text'] !== $pinned['approved_display_text']
        || $original['display_attribution'] !== $pinned['approved_display_attribution']
        || (int) $original['author_id'] !== 365 || $original['source_url'] !== $source['url']) {
        throw new RuntimeException('The original Garnett publication differs from the approved checkpoint.');
    }

    $evidence = json_decode($original['evidence'], true, flags: JSON_THROW_ON_ERROR);
    $record = &$evidence['independent_record'];
    $originalRecord = $record;
    unset($originalRecord['public_citation']);
    if ($evidence['handoff_sha256'] !== GARNETT_ORIGINAL_HANDOFF || $originalRecord != $pinned) {
        throw new RuntimeException('The original Garnett evidence differs from the pinned record.');
    }
    $locator = 'Part I, Book II, Chapter IV, “A Lady of Little Faith”, printed p. 52.';
    $record['public_citation']['locator'] = $locator;
    $record['source_correction'] = [
        'task_id' => 748,
        'evidence_message_id' => 16842,
        'decision_message_id' => GARNETT_CORRECTION_MESSAGE,
        'superseded_approval_id' => (int) $original['id'],
        'original_url' => $source['url'],
        'original_fetch_result' => 'timeout',
        'original_locator' => $source['locator'],
        'original_edition' => $source['edition'],
        'original_date' => $source['date'],
        'public_url' => GARNETT_FACSIMILE_URL,
        'public_locator' => $locator,
        'public_edition' => 'William Heinemann Ltd, 1951 impression of Constance Garnett’s 1912 translation',
        'page_image_sha256' => GARNETT_FACSIMILE_SHA256,
        'page_image_bytes' => 1509546,
        'title_page_url' => 'https://archive.org/download/in.ernet.dli.2015.208252/page/n5.jpg',
        'impression_page_url' => 'https://archive.org/download/in.ernet.dli.2015.208252/page/n6.jpg',
        'chapter_html_url' => 'https://www.ccel.org/d/dostoevsky/karamozov/htm/book02/chapter04.html',
    ];
    unset($record);
    $audit = jsonValue($evidence);
    $digest = hash('sha256', $audit);

    if ($corrected) {
        if ($active['operation'] !== 'publish' || strtolower($active['digest']) !== $digest
            || $active['source_date'] !== GARNETT_PUBLIC_DATE || $active['date_label'] !== GARNETT_PUBLIC_DATE_BASIS
            || $active['source_url'] !== GARNETT_FACSIMILE_URL || $active['approved_text'] !== $original['approved_text']
            || $active['display_attribution'] !== $original['display_attribution'] || $active['author_id'] !== $original['author_id']) {
            throw new RuntimeException('The existing Garnett citation correction requires reconciliation.');
        }
        return ['citation_updates' => 0, 'approval_id' => (int) $active['id']];
    }

    [$workId, $sourceId] = ownerCatalogCitation($db, ['canonical_url' => GARNETT_FACSIMILE_URL, 'date' => GARNETT_PUBLIC_DATE, 'date_basis' => GARNETT_PUBLIC_DATE_BASIS] + $source);
    if ($workId !== (int) $original['work_id']) {
        throw new RuntimeException('The facsimile refers to a different catalog work.');
    }
    query('INSERT INTO website_owner_approvals (quote_id, register_revision, authorization_message_id, input_sha256,
        intake_text_sha256, approved_text, display_attribution, author_id, work_id, source_id,
        source_title, source_url, source_date, date_label, translator, evidence)
        SELECT quote_id, register_revision, ?, UNHEX(?), intake_text_sha256, approved_text, display_attribution,
            author_id, work_id, ?, source_title, ?, ?, ?, translator, ?
        FROM website_owner_approvals WHERE id = ?', [GARNETT_CORRECTION_MESSAGE, $digest, $sourceId, GARNETT_FACSIMILE_URL, GARNETT_PUBLIC_DATE, GARNETT_PUBLIC_DATE_BASIS, $audit, $original['id']], $db);
    $approvalId = (int) $db->lastInsertId();
    query("INSERT INTO website_owner_publication_events (quote_id, approval_id, operation, actor, publication_authorization_message_id)
        VALUES (?, ?, 'publish', 'Quotes Developer (Syndicatum agent 95)', ?)", [$pinned['catalog_quote_id'], $approvalId, GARNETT_CORRECTION_MESSAGE], $db);
    return ['citation_updates' => 1, 'approval_id' => $approvalId];
});

fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
