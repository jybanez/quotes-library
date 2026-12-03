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

const OWNER_APPROVAL_MESSAGE = 15101;
const OWNER_REGION_HOLD_RELEASES = ['CREATIVITY-147' => 15115];
const OWNER_PUBLICATION_REFERENCES = [
    'CREATIVITY-147' => [
        OWNER_APPROVAL_MESSAGE => 'owner_direction',
        15112 => 'owner_direction',
        15110 => 'supporting_research',
    ],
];
const OWNER_PUBLICATION_ACTOR = 'Quotes Developer (Syndicatum agent 95)';
const BATCH_08_APPROVED = '0B_CAKi86D49Vb2dWeUFxT1F4WWVTazlXMTZYREhtbVg5Z0U4PQ';

$mode = $argv[1] ?? '';
$directory = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_dir($directory)) {
    fwrite(STDERR, "Usage: php bin/publish-owner-approved.php --dry-run|--apply <private reconciled Batch 08 directory>\n");
    exit(2);
}

function loadOwnerRegisters(string $directory): array
{
    $reconciliation = json_decode(file_get_contents($directory . '/reconciliation.json'), true, flags: JSON_THROW_ON_ERROR);
    if ($reconciliation['registerRevisions']['approved'] !== BATCH_08_APPROVED
        || count($reconciliation['exclusions']) !== 9 || count($reconciliation['conditional']) !== 30) {
        throw new RuntimeException('The manifest does not match the reconciled Batch 08 revision.');
    }
    $rows = [];
    foreach (glob($directory . '/approved-*.json') as $file) {
        foreach (json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) as $entry) {
            $id = $entry['id'];
            if (isset($rows[$id]) || !preg_match('/\ACREATIVITY-[0-9]{3}\z/D', $id)) {
                throw new RuntimeException("Duplicate or invalid approval ID $id.");
            }
            $rows[$id] = $entry;
        }
    }
    if (count($rows) !== 72 || array_intersect(array_keys($rows), [...$reconciliation['conditional'], ...$reconciliation['exclusions']])) {
        throw new RuntimeException('The approved register must contain exactly 72 unique candidates.');
    }
    return [$rows, $reconciliation];
}

function ownerCitation(array $row, ?array $staged): array
{
    $citation = [
        'url' => $staged['canonical_url'] ?? $row['source'],
        'date' => $staged['source_date'] ?? null,
        'date_label' => $staged['date_label'] ?? null,
        'translator' => $staged['translator'] ?? null,
        'edition_evidence' => null,
    ];
    $choice = match ($row['id']) {
        'CREATIVITY-014' => ['url' => $row['primary_source'], 'date' => '1888', 'date_label' => 'English edition',
            'translator' => 'Charles Duke Yonge', 'edition_evidence' => 'Verified exact sentence against section XXVI of the 1888 print scan and translator against the Wikisource edition index.'],
        'CREATIVITY-052' => ['url' => 'https://celt.ucc.ie/document/E800003-011/', 'date' => null, 'date_label' => null,
            'edition_evidence' => 'Verified the exact concluding passage of The Truth of Masks in the University College Cork CELT edition. The independent register’s scholarly quotation is retained as separate evidence.'],
        'CREATIVITY-122' => ['date' => '1911', 'date_label' => 'English translation edition', 'translator' => 'Arthur Mitchell'],
        'CREATIVITY-133' => ['date' => '1908', 'date_label' => 'English translation edition', 'translator' => 'W. F. Trotter'],
        'CREATIVITY-134' => ['translator' => 'Benjamin Jowett'],
        'CREATIVITY-146' => ['translator' => 'R. H. M. Elwes'],
        'CREATIVITY-147' => ['date' => '1890', 'date_label' => 'original work year'],
        'CREATIVITY-157' => ['translator' => 'James Legge'],
        default => [],
    };
    return $choice + $citation;
}

function ownerAuthor(PDO $db, array $quote, string $candidate): int
{
    $profile = (int) $quote['registry_profile_id'];
    // The approved Theaetetus excerpt names Plato as the author and Socrates as the dialogue speaker.
    $profile = $candidate === 'CREATIVITY-134' ? 4 : $profile;
    $find = $db->prepare('SELECT id FROM authors WHERE research_author_id = ?');
    $find->execute([$profile]);
    $author = $find->fetchColumn();
    if ($author !== false) {
        return (int) $author;
    }
    $add = $db->prepare('INSERT INTO authors (name, research_author_id) SELECT display_name, id FROM research_author_profiles WHERE id = ?');
    $add->execute([$profile]);
    if ($add->rowCount() !== 1) {
        throw new RuntimeException("Missing canonical author profile for $candidate.");
    }
    return (int) $db->lastInsertId();
}

function ownerWork(PDO $db, string $title, ?array $staged): int
{
    if ($staged) {
        return (int) $staged['work_id'];
    }
    $find = $db->prepare('SELECT id FROM works WHERE title = ? ORDER BY id LIMIT 1');
    $find->execute([$title]);
    $id = $find->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    $db->prepare('INSERT INTO works (title) VALUES (?)')->execute([$title]);
    return (int) $db->lastInsertId();
}

function ownerSource(PDO $db, array $row, array $citation, int $work): int
{
    $find = $db->prepare('SELECT id FROM sources WHERE url_sha256 = UNHEX(SHA2(?,256)) AND BINARY canonical_url = BINARY ?');
    $find->execute([$citation['url'], $citation['url']]);
    $id = $find->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    $db->prepare('INSERT INTO sources (title, canonical_url, work_id, source_date, date_label) VALUES (?,?,?,?,?)')
        ->execute([$row['work'],$citation['url'],$work,$citation['date'],$citation['date_label']]);
    return (int) $db->lastInsertId();
}

function reconcileOwnerPublication(PDO $db, array $rows, array $revision): array
{
    $report = ['candidates' => count($rows), 'new_approvals' => 0, 'new_publications' => 0,
        'existing_publications' => 0, 'held' => [], 'public' => []];
    $readQuote = $db->prepare('SELECT q.id,q.exact_text,q.research_author_label,q.language,r.id AS registry_profile_id, ('
        . websiteOwnerRestrictionsSql('UTC_TIMESTAMP(6)') . ') AS unblocked FROM quotes q
        JOIN research_quote_authors l ON l.quote_id=q.id JOIN research_author_profiles r ON r.id=l.research_author_id
        WHERE q.candidate_id=? FOR UPDATE');
    $readStage = $db->prepare("SELECT stage.work_id,s.canonical_url,s.source_date,s.date_label,
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(stage.evidence,'$.translator')), 'null') AS translator
        FROM approved_quote_staging stage LEFT JOIN sources s ON s.id = stage.source_id
        WHERE stage.quote_id=? AND stage.register_revision=?");
    $readApproval = $db->prepare('SELECT id, HEX(input_sha256) AS digest FROM website_owner_approvals
        WHERE quote_id=? AND register_revision=? AND authorization_message_id=?');
    $addApproval = $db->prepare('INSERT INTO website_owner_approvals
        (quote_id,register_revision,authorization_message_id,input_sha256,intake_text_sha256,approved_text,
        display_attribution,author_id,work_id,source_id,source_title,source_url,source_date,date_label,translator,evidence)
        VALUES (?,?,?,UNHEX(?),UNHEX(?),?,?,?,?,?,?,?,?,?,?,?)');
    $latest = $db->prepare('SELECT id,approval_id,operation FROM website_owner_publication_events WHERE quote_id=? ORDER BY id DESC LIMIT 1');
    $publish = $db->prepare("INSERT INTO website_owner_publication_events
        (quote_id,approval_id,operation,actor,publication_authorization_message_id) VALUES (?,?,'publish',?,?)");
    $addReference = $db->prepare('INSERT INTO website_owner_publication_references
        (publication_event_id,message_id,reference_kind) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE reference_kind = website_owner_publication_references.reference_kind');
    $excluded = $db->prepare('SELECT 1 FROM daily_rotation_exclusions WHERE candidate_id=? LIMIT 1');

    foreach ($revision['exclusions'] as $candidate) {
        $excluded->execute([$candidate]);
        if (!$excluded->fetchColumn() || isset($rows[$candidate])) {
            throw new RuntimeException("Missing or conflicting effective daily-rotation exclusion for $candidate.");
        }
    }
    foreach ($rows as $candidate => $row) {
        $readQuote->execute([$candidate]);
        $quote = $readQuote->fetch();
        if (!$quote || $quote['language'] !== WEBSITE_LANGUAGE || $quote['exact_text'] !== $row['original']
            || $quote['research_author_label'] !== $row['original_author']) {
            $report['held'][$candidate] = 'Intake wording, language, or author did not match the master ledger.';
            continue;
        }
        if ($row['decision'] !== 'approved' || !str_contains($row['basis'], 'Standing owner authorization')
            || !in_array($row['classification'], ['A','B'], true)
            || trim($row['approved']) === '' || trim($row['display']) === '' || trim($row['work']) === ''
            || trim($row['locator']) === '' || trim($row['evidence']) === '') {
            $report['held'][$candidate] = 'Independent approval or citation evidence is incomplete.';
            continue;
        }
        $readStage->execute([$quote['id'],$revision['priorRegisterRevisions']['approved']]);
        $staged = $readStage->fetch() ?: null;
        $citation = ownerCitation($row, $staged);
        if (webSourceLink($citation['url']) === null || ($citation['date'] !== null && !validQuoteSourceDate($citation['date']))) {
            $report['held'][$candidate] = 'The approved citation URL or date is invalid.';
            continue;
        }

        $evidence = jsonValue([
            'approval_basis' => 'owner_content_approval', 'directive' => OWNER_APPROVAL_MESSAGE,
            'approved_register' => $revision['registerFiles']['approved'],
            'master_register' => $revision['registerFiles']['master'],
            'master_revision' => $revision['registerRevisions']['master'],
            'independent_record' => $row, 'citation' => $citation,
        ]);
        $hash = hash('sha256', $evidence);
        $readApproval->execute([$quote['id'],BATCH_08_APPROVED,OWNER_APPROVAL_MESSAGE]);
        $prior = $readApproval->fetch();
        if ($prior && !hash_equals(strtolower($prior['digest']),$hash)) {
            $report['held'][$candidate] = 'The reconciled evidence conflicts with an existing immutable owner approval.';
            continue;
        }
        if ($prior) {
            $approval = (int) $prior['id'];
        } else {
            $author = ownerAuthor($db,$quote,$candidate);
            $work = ownerWork($db,$row['work'],$staged);
            $source = ownerSource($db,$row,$citation,$work);
            $addApproval->execute([$quote['id'],BATCH_08_APPROVED,OWNER_APPROVAL_MESSAGE,$hash,hash('sha256',$quote['exact_text']),
                $row['approved'],$row['display'],$author,$work,$source,$row['work'],$citation['url'],$citation['date'],
                $citation['date_label'],$citation['translator'],$evidence]);
            $approval = (int) $db->lastInsertId();
            ++$report['new_approvals'];
        }
        $publicationAuthorization = OWNER_REGION_HOLD_RELEASES[$candidate] ?? null;
        if (!(bool) $quote['unblocked']
            || ($publicationAuthorization === null && str_contains($row['rights_risk'], 'final region check if distributed globally'))) {
            $report['held'][$candidate] = !(bool) $quote['unblocked']
                ? 'An explicit website restriction or withdrawal is effective.'
                : 'The research ledger calls for a final region check before global distribution.';
            continue;
        }
        $latest->execute([$quote['id']]);
        $event = $latest->fetch();
        if ($event) {
            if ($event['operation'] !== 'publish' || (int) $event['approval_id'] !== $approval) {
                $report['held'][$candidate] = 'A separate publication event needs reconciliation before publishing.';
                continue;
            }
            ++$report['existing_publications'];
            $publicationEventId = (int) $event['id'];
        } else {
            $publish->execute([$quote['id'], $approval, OWNER_PUBLICATION_ACTOR, $publicationAuthorization]);
            $publicationEventId = (int) $db->lastInsertId();
            ++$report['new_publications'];
        }
        foreach (OWNER_PUBLICATION_REFERENCES[$candidate] ?? [] as $messageId => $referenceKind) {
            $addReference->execute([$publicationEventId, $messageId, $referenceKind]);
        }
        $report['public'][$candidate] = (int) $quote['id'];
    }
    return $report;
}

[$rows,$revisions] = loadOwnerRegisters($directory);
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
    $report = reconcileOwnerPublication($db,$rows,$revisions);
    if ($mode === '--apply') {
        $db->commit();
    } else {
        $db->rollBack();
    }
    fwrite(STDOUT, json_encode($report,JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $error;
} finally {
    $db->query("SELECT RELEASE_LOCK('wizaya_quotes_approved_rollout')");
}
