<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/common.php';
require __DIR__ . '/owner-publication-catalog.php';
require __DIR__ . '/owner-publication-checkpoint.php';

const CITATION_REVIEW_MESSAGE = 15677;
const CITATION_CORRECTION_MESSAGE = 15682;
const BATCH_34_PIN = 'c38b7d1e95b149757954428d03e80ac138e7ec818a2a388a55d4f3883940f889';
const BATCH_35_PIN = 'dfa896c9e4bb53896d4b452302f5d80a51ef3d5359e934312a4fe18b03ef4447';

function correctReviewedCitation(PDO $db, array $pinned, array $correction): int
{
    $history = ownerCatalogRows($db, 'SELECT a.*, HEX(a.input_sha256) AS digest, e.operation,
        e.publication_authorization_message_id AS publication_message, q.candidate_id,
        a.intake_text_sha256 = UNHEX(SHA2(q.exact_text, 256)) AS intake_matches
        FROM website_owner_publication_events e
        JOIN website_owner_approvals a ON a.id = e.approval_id AND a.quote_id = e.quote_id
        JOIN quotes q ON q.id = e.quote_id
        WHERE e.quote_id = ? ORDER BY e.id DESC LIMIT 2 FOR UPDATE', [$pinned['catalog_quote_id']]);
    $active = $history[0] ?? null;
    $corrected = (int) ($active['publication_message'] ?? 0) === CITATION_CORRECTION_MESSAGE;
    $original = $history[$corrected ? 1 : 0] ?? null;
    $source = $pinned['source'];
    if ($original === null || (int) $original['publication_message'] !== $correction['original_message']
        || $original['operation'] !== 'publish' || !(bool) $original['intake_matches']
        || $original['candidate_id'] !== $pinned['candidate_id'] || $original['approved_text'] !== $pinned['approved_display_text']
        || $original['display_attribution'] !== $pinned['approved_display_attribution'] || $original['source_url'] !== $source['url']) {
        throw new RuntimeException('The original publication requires reconciliation for ' . $pinned['candidate_id'] . '.');
    }
    $evidence = json_decode($original['evidence'], true, flags: JSON_THROW_ON_ERROR);
    $record = &$evidence['independent_record'];
    if ($evidence['handoff_sha256'] !== $correction['pin'] || $record['source'] != $source) {
        throw new RuntimeException('The original source differs from the pinned record.');
    }
    $record['source_correction'] = [
        'review_message_id' => CITATION_REVIEW_MESSAGE,
        'decision_message_id' => CITATION_CORRECTION_MESSAGE,
        'superseded_approval_id' => (int) $original['id'],
        'original_url' => $source['url'],
        'original_locator' => $source['locator'],
        'public_url' => $correction['source']['url'],
        'public_locator' => $correction['source']['locator'],
    ];
    $record['source'] = $correction['source'] + $source;
    $record['public_citation']['locator'] = $correction['source']['locator'];
    unset($record);
    $audit = jsonValue($evidence);
    $digest = hash('sha256', $audit);
    $publicUrl = $correction['source']['url'];

    if ($corrected) {
        if ($active['operation'] !== 'publish' || strtolower($active['digest']) !== $digest || $active['source_url'] !== $publicUrl
            || $active['approved_text'] !== $original['approved_text'] || $active['display_attribution'] !== $original['display_attribution']
            || $active['author_id'] !== $original['author_id'] || $active['work_id'] !== $original['work_id']) {
            throw new RuntimeException('The existing citation correction requires reconciliation.');
        }
        return 0;
    }

    [$workId, $sourceId] = ownerCatalogCitation($db, ['canonical_url' => $publicUrl, 'date_basis' => $original['date_label']] + $source);
    if ($workId !== (int) $original['work_id']) {
        throw new RuntimeException('The replacement source belongs to a different catalog work.');
    }
    query('INSERT INTO website_owner_approvals (quote_id, register_revision, authorization_message_id, input_sha256,
        intake_text_sha256, approved_text, display_attribution, author_id, work_id, source_id,
        source_title, source_url, source_date, date_label, translator, evidence)
        SELECT quote_id, register_revision, ?, UNHEX(?), intake_text_sha256, approved_text, display_attribution,
            author_id, work_id, ?, source_title, ?, source_date, date_label, translator, ?
        FROM website_owner_approvals WHERE id = ?', [CITATION_CORRECTION_MESSAGE, $digest, $sourceId, $publicUrl, $audit, $original['id']], $db);
    $approvalId = (int) $db->lastInsertId();
    query("INSERT INTO website_owner_publication_events (quote_id, approval_id, operation, actor, publication_authorization_message_id)
        VALUES (?, ?, 'publish', 'Quotes Developer (Syndicatum agent 95)', ?)", [$pinned['catalog_quote_id'], $approvalId, CITATION_CORRECTION_MESSAGE], $db);
    return 1;
}

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 4) {
    fwrite(STDERR, "Usage: php bin/correct-reviewed-citations.php --dry-run|--apply <pinned Batch 34 JSON> <pinned Batch 35 JSON>\n");
    exit(2);
}

$batch34 = readPinnedOwnerCheckpoint($argv[2], BATCH_34_PIN);
$batch35 = readPinnedOwnerCheckpoint($argv[3], BATCH_35_PIN);
$pinned = array_column([...$batch34['approved'], ...$batch35['approved']], null, 'candidate_id');
$pope = $pinned['GRATITUDE-116']['source'];
$corrections = [
    'CREATIVITY-138' => ['pin' => BATCH_35_PIN, 'original_message' => 15629, 'source' => [
        'url' => 'https://commons.wikimedia.org/wiki/File:Pudd%27nhead_Wilson_-_and_Those_extraordinary_twins_%28IA_puddnheadwilsont00twai_1%29.pdf?page=156',
        'locator' => $pinned['CREATIVITY-138']['source']['locator'] . ' (scan page 156)',
    ]],
    'CREATIVITY-277' => ['pin' => BATCH_35_PIN, 'original_message' => 15629, 'source' => [
        'url' => 'https://archive.org/download/sourcesofreligio00royc/sourcesofreligio00royc.pdf#page=114',
        'locator' => $pinned['CREATIVITY-277']['source']['locator'] . ' (PDF page 114)',
    ]],
    'GRATITUDE-116' => ['pin' => BATCH_34_PIN, 'original_message' => 15624, 'source' => [
        'url' => 'https://catholicapologetics.info/library/onlinelibrary/contemplative.pdf#page=151',
        'edition' => 'Hugh Pope’s 1914 English translation, printed p. 143',
        'credit' => 'Translated by Hugh Pope (1914), printed p. 143',
        'locator' => $pope['locator'] . ', printed p. 143 (PDF page 151)',
        'match_evidence' => str_replace('pp. 245–246', 'printed p. 143', $pope['match_evidence']),
    ]],
];

$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($pinned, $corrections): array {
    $updates = [];
    foreach ($corrections as $candidate => $correction) {
        $updates[$candidate] = correctReviewedCitation($db, $pinned[$candidate], $correction);
    }
    return ['citation_updates' => array_sum($updates), 'by_candidate' => $updates];
});
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL);
