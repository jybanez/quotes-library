<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
require $root . '/app/common.php';
require $root . '/app/public-library.php';
require $root . '/app/review.php';
require $root . '/app/research-portraits.php';

$mode = $argv[1] ?? '';
$directory = $argv[2] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || !is_dir($directory)) {
    fwrite(STDERR, "Usage: php bin/stage-approved-rollout.php --dry-run|--apply <private Batch 07 register directory>\n");
    exit(2);
}

$records = [];
foreach (glob($directory . '/ledger-*.json') as $file) {
    foreach (json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) as $record) {
        $id = $record['id'];
        if (isset($records[$id]) || !preg_match('/\ACREATIVITY-[0-9]{3}\z/D', $id)) {
            throw new RuntimeException("Duplicate or invalid candidate ID $id.");
        }
        $records[$id] = $record;
    }
}
$expectedExclusions = ['001', '042', '075', '086', '088', '093', '094', '095', '098'];
$excluded = array_filter($records, static fn(array $row): bool => $row['kind'] === 'exceptions');
$approved = array_filter($records, static fn(array $row): bool => $row['kind'] === 'approved');
$expectedIds = array_map(static fn(string $value): string => 'CREATIVITY-' . $value, $expectedExclusions);
if (count($records) !== 75 || count($approved) !== 66 || array_diff($expectedIds, array_keys($excluded))
    || count($excluded) !== 9) {
    throw new RuntimeException('Batch 07 recheck requires 66 approved candidates and the nine named owner exclusions.');
}

function batch07CitationState(array $row): string
{
    if ($row['original'] !== $row['approved']) {
        return 'wording_hold';
    }
    return $row['id'] === 'CREATIVITY-014' ? 'source_hold' : 'staged';
}

function batch07SourceUrl(array $row): string
{
    // #556 identifies the print scan that supplies the documented 1876 edition and page.
    return $row['id'] === 'CREATIVITY-011'
        ? 'https://www.loc.gov/resource/gdcmassbookdig.essays07emer/?sp=195'
        : $row['url'];
}

function batch07Sources(array $approved): array
{
    $sources = [];
    foreach ($approved as $row) {
        if (batch07CitationState($row) !== 'staged') {
            continue;
        }
        $groups[batch07SourceUrl($row)][] = $row;
    }
    foreach ($groups ?? [] as $url => $quotes) {
        $works = array_unique(array_column($quotes, 'work'));
        $years = array_unique(array_filter(array_column($quotes, 'year')));
        $labels = array_unique(array_filter(array_column($quotes, 'date_label')));
        if (count($works) === 1) {
            $title = reset($works);
            $work = $title;
        } elseif (preg_match('#\Ahttps://www\.gutenberg\.org/(?:files|cache/epub)/([0-9]+)/#D', $url, $match)) {
            $title = 'Project Gutenberg eBook ' . $match[1];
            $work = null;
        } else {
            throw new RuntimeException("The shared source needs a documented title: $url");
        }
        // The register associates the Cicero collection URL with conflicting edition years.
        $date = count($years) === 1 && !str_contains($url, '/14988/') ? reset($years) : null;
        $sources[$url] = ['title' => $title, 'work' => $work, 'date' => $date,
            'label' => $date !== null && count($labels) === 1 ? reset($labels) : null];
    }
    return $sources;
}

function stageBatch07(PDO $db, array $records, array $approved, string $mode): array
{
    $sources = batch07Sources($approved);
    $report = ['approved' => 0, 'staged' => 0, 'wording_hold' => [], 'source_hold' => [],
        'excluded' => [], 'citations' => 0, 'authors' => [], 'works' => [], 'new_manifest_rows' => 0,
        'exact_replays' => 0, 'public_profiles_created' => 0];
    $statement = $db->prepare('SELECT q.id, q.exact_text, q.review_version, q.author_id, q.work_id, q.research_author_label,
        r.id AS registry_profile_id, r.registry_id, r.display_name
        FROM quotes q JOIN research_quote_authors l ON l.quote_id=q.id JOIN research_author_profiles r ON r.id=l.research_author_id
        WHERE q.candidate_id = ? FOR UPDATE');
    $prior = $db->prepare('SELECT HEX(record_sha256) FROM approved_quote_staging WHERE quote_id=? AND register_revision=?');
    $priorExclusion = $db->prepare('SELECT HEX(record_sha256) FROM daily_rotation_exclusions WHERE candidate_id=? AND register_revision=?');
    $existingExclusion = $db->prepare('SELECT 1 FROM daily_rotation_exclusions WHERE candidate_id=? LIMIT 1');
    $addExclusion = $db->prepare("INSERT INTO daily_rotation_exclusions
        (candidate_id, register_revision, decision_date, record_sha256, evidence) VALUES (?, ?, '2026-11-24', UNHEX(?), ?)");
    $findAuthor = $db->prepare('SELECT id FROM authors WHERE research_author_id=?');
    $addAuthor = $db->prepare('INSERT INTO authors (name,research_author_id) VALUES (?,?)');
    $findWork = $db->prepare('SELECT id FROM works WHERE title=? ORDER BY id LIMIT 1');
    $addWork = $db->prepare('INSERT INTO works (title) VALUES (?)');
    $findSource = $db->prepare('SELECT id,title,work_id,source_date,date_label FROM sources WHERE url_sha256=UNHEX(SHA2(?,256))');
    $addSource = $db->prepare('INSERT INTO sources (title,canonical_url,work_id,source_date,date_label) VALUES (?,?,?,?,?)');
    $findLink = $db->prepare('SELECT HEX(matched_text_sha256) FROM quote_sources WHERE quote_id=? AND source_id=?');
    $addLink = $db->prepare("INSERT INTO quote_sources (quote_id,source_id,matched_text_sha256,locator,evidence,status)
        VALUES (?,?,UNHEX(?),?,?,'pending')");
    $addStage = $db->prepare('INSERT INTO approved_quote_staging (quote_id,register_revision,approved_text_sha256,record_sha256,
        expected_review_version,author_id,work_id,source_id,display_attribution,state,evidence)
        VALUES (?,?,UNHEX(?),UNHEX(?),?,?,?,?,?,?,?)');

    foreach ($records as $candidate => $row) {
        $statement->execute([$candidate]);
        $quote = $statement->fetch();
        if (!$quote || $quote['exact_text'] !== $row['original'] || $quote['research_author_label'] !== $row['original_author']) {
            throw new RuntimeException("Intake text or author conflicts with Batch 07 for $candidate.");
        }
        $record = jsonValue($row);
        $recordHash = hash('sha256', $record);
        $revision = $row['provenance'][1][2];
        if ($row['kind'] === 'exceptions') {
            if ($row['decision'] !== 'rejected' || !preg_match('/\bexclud(?:e|ed) from daily rotation\b/', $row['basis']) || !str_contains($row['basis'], '2026-11-24')) {
                throw new RuntimeException("Missing effective owner exclusion for $candidate.");
            }
            $priorExclusion->execute([$candidate, $revision]);
            $existing = $priorExclusion->fetchColumn();
            if ($existing && !hash_equals(strtolower($existing), $recordHash)) {
                throw new RuntimeException("Exclusion evidence changed for $candidate.");
            }
            if (!$existing) {
                $addExclusion->execute([$candidate, $revision, $recordHash, $record]);
                ++$report['new_manifest_rows'];
            } else {
                ++$report['exact_replays'];
            }
            $report['excluded'][] = $candidate;
            continue;
        }

        $existingExclusion->execute([$candidate]);
        if ($existingExclusion->fetchColumn() || !in_array($row['classification'], ['A','B'], true)
            || $row['decision'] !== 'approved' || webSourceLink($row['url']) === null
            || $row['work'] === '' || $row['locator'] === '' || $row['evidence'] === '' || $row['attribution'] === '') {
            throw new RuntimeException("Missing or conflicting approval/source inputs for $candidate.");
        }
        if ($row['year'] !== null && !validQuoteSourceDate($row['year'])) {
            throw new RuntimeException("Invalid documented year for $candidate.");
        }

        $state = batch07CitationState($row);
        ++$report['approved'];
        if ($state === 'staged') {
            ++$report['staged'];
        } else {
            $report[$state][] = $candidate;
        }
        $report['citations'] += (int) ($state === 'staged');
        $profileId = $quote['registry_profile_id'];
        $portrait = researchPortrait((int) $profileId);
        $name = (int) $profileId === 16 ? 'Kahlil Gibran' : $quote['display_name'];
        $report['authors'][$quote['registry_id']] = ['name' => $name, 'staff_portrait' => !empty($portrait['has_portrait'])];
        $report['works'][$row['work']] = true;

        $prior->execute([$quote['id'], $revision]);
        $existing = $prior->fetchColumn();
        if ($existing) {
            if (!hash_equals(strtolower($existing), $recordHash)) {
                throw new RuntimeException("Staging evidence changed within an immutable revision for $candidate.");
            }
            ++$report['exact_replays'];
            continue;
        }
        if ((int) $quote['review_version'] !== 0 || $quote['author_id'] !== null || $quote['work_id'] !== null) {
            throw new RuntimeException("A Reviewer has changed the quote identity or source for $candidate.");
        }
        $findAuthor->execute([$profileId]);
        $authorId = $findAuthor->fetchColumn();
        if (!$authorId) {
            $addAuthor->execute([$name,$profileId]);
            $authorId = $db->lastInsertId();
        }
        $findWork->execute([$row['work']]);
        $workId = $findWork->fetchColumn();
        if (!$workId) {
            $addWork->execute([$row['work']]);
            $workId = $db->lastInsertId();
        }

        $approvedHash = hash('sha256', $row['approved']);
        $sourceId = null;
        if ($state === 'staged') {
            $url = batch07SourceUrl($row);
            $source = $sources[$url];
            $sourceWorkId = $source['work'] === $row['work'] ? $workId : null;
            $findSource->execute([$url]);
            $existingSource = $findSource->fetch();
            if ($existingSource) {
                if ($existingSource['title'] !== $source['title'] || $existingSource['source_date'] !== $source['date']
                    || $existingSource['date_label'] !== $source['label'] || (string)$existingSource['work_id'] !== (string)$sourceWorkId) {
                    throw new RuntimeException("Conflicting normalized source for $candidate.");
                }
                $sourceId = $existingSource['id'];
            } else {
                $addSource->execute([$source['title'],$url,$sourceWorkId,$source['date'],$source['label']]);
                $sourceId = $db->lastInsertId();
            }
            $findLink->execute([$quote['id'],$sourceId]);
            $existingLink = $findLink->fetchColumn();
            if ($existingLink && !hash_equals(strtolower($existingLink), $approvedHash)) {
                throw new RuntimeException("Conflicting source text digest for $candidate.");
            }
            if (!$existingLink) {
                $addLink->execute([$quote['id'],$sourceId,$approvedHash,$row['locator'],$row['evidence']]);
            }
        }
        $addStage->execute([$quote['id'],$revision,$approvedHash,$recordHash,$quote['review_version'],$authorId,
            $workId,$sourceId,$row['attribution'],$state,$record]);
        ++$report['new_manifest_rows'];
    }
    $report['mode'] = $mode;
    $report['unique_sources'] = count($sources);
    $report['works'] = count($report['works']);
    return $report;
}

$db = connectDatabase([
    'dsn' => 'mysql:host=127.0.0.1;dbname=wizaya_quotes;charset=utf8mb4',
    'user' => getenv('QUOTES_DB_ADMIN') ?: 'root',
    'password' => getenv('QUOTES_DB_ADMIN_PASSWORD') ?: '',
]);
if ((int) $db->query("SELECT GET_LOCK('wizaya_quotes_approved_rollout', 10)")->fetchColumn() !== 1) {
    throw new RuntimeException('Another approved rollout import is running.');
}
$db->beginTransaction();
try {
    $report = stageBatch07($db, $records, $approved, $mode);
    if ($mode === '--apply') {
        $db->commit();
    } else {
        $db->rollBack();
    }
    fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $error;
} finally {
    $db->query("SELECT RELEASE_LOCK('wizaya_quotes_approved_rollout')");
}
