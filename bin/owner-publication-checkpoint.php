<?php
declare(strict_types=1);

function readPinnedOwnerCheckpoint(string $path, string $digest): array
{
    $input = is_file($path) ? file_get_contents($path) : false;
    if ($input === false || hash('sha256', $input) !== $digest) {
        throw new RuntimeException('A required handoff differs from its pinned checkpoint.');
    }
    return json_decode($input, true, flags: JSON_THROW_ON_ERROR);
}

function prepareOwnerCheckpoint(array $checkpoint): array
{
    $approvals = [];
    foreach ($checkpoint['approved'] as $row) {
        $source = $row['source'] + ['translator' => null];
        if (($source['date_precision'] ?? null) === 'month') {
            // The source schema accepts a year or full date. Keep the exact month in the citation and audit.
            $month = DateTimeImmutable::createFromFormat('!Y-m', $source['date']);
            if ($month === false || $month->format('Y-m') !== $source['date']) {
                throw new RuntimeException('The pinned citation month is invalid.');
            }
            $source['title'] .= ' · ' . $month->format('F Y');
            $source['date'] = null;
        }
        $defaultDateBasis = $source['date'] === null ? null
            : ($source['translator'] === null ? 'cited edition year' : 'English translation year');
        $approvals[] = [
            'intake' => ['text' => $row['original_catalog_text'], 'attribution' => $row['original_catalog_attribution']],
            'source' => $source + [
                'independent_evidence' => $source['match_evidence'],
                'date_basis' => $defaultDateBasis,
            ],
            'author' => $row['author'] + ['coauthor' => null],
            'audit_record' => $row,
        ] + $row;
    }
    return [
        'provenance' => $checkpoint['provenance'],
        'exclusions' => array_map(static fn(string $id): array => ['candidate_id' => $id], $checkpoint['exclusion_ids']),
        'new_approvals' => $approvals,
    ];
}

function ownerCheckpointAuthor(PDO $db, array $credit): int
{
    return ownerCatalogAuthor($db, [
        'research_profile_id' => $credit['research_profile_id'],
        'proposed_registry_id' => $credit['registry_id'] ?? $credit['proposed_registry_id'] ?? null,
        'proposed_profile_name' => $credit['name'] ?? $credit['proposed_name'],
    ]);
}

function reconcileOwnerCheckpoint(PDO $db, array $handoff, array $baseline, array $release): array
{
    $register = $handoff['provenance'][1]['revision'];
    $baselineCandidates = array_column($baseline['approved'], 'catalog_quote_id', 'candidate_id');
    $publicRows = ownerCatalogRows($db, 'SELECT listed.id,q.candidate_id,listed.exact_text,listed.author FROM ('
        . websiteOwnerListingsSql('UTC_TIMESTAMP(6)', '?') . ') listed JOIN quotes q ON q.id=listed.id', [WEBSITE_LANGUAGE]);
    $current = array_column($publicRows, null, 'candidate_id');
    $newCandidates = array_column($handoff['new_approvals'], 'catalog_quote_id', 'candidate_id');
    $other = array_diff_key($current, $baselineCandidates, $newCandidates);
    if ($other || array_diff_key($baselineCandidates, $current) || array_intersect_key($baselineCandidates, $newCandidates)) {
        throw new RuntimeException('The active website catalog differs from the pinned baseline and checkpoint additions.');
    }
    foreach ($baseline['approved'] as $row) {
        $live = $current[$row['candidate_id']];
        if ((int) $live['id'] !== $row['catalog_quote_id'] || $live['exact_text'] !== $row['approved_display_text']
            || $live['author'] !== $row['approved_display_attribution']) {
            throw new RuntimeException('The current website snapshot differs for ' . $row['candidate_id'] . '.');
        }
    }
    $exclusions = ownerCatalogRows($db, 'SELECT DISTINCT candidate_id FROM daily_rotation_exclusions');
    if (array_diff(array_column($handoff['exclusions'], 'candidate_id'), array_column($exclusions, 'candidate_id'))) {
        throw new RuntimeException('A pinned daily-rotation exclusion is missing from the catalog.');
    }

    $quote = $db->prepare('SELECT q.id,q.exact_text,q.research_author_label,q.review_version,q.language,('
        . websiteOwnerRestrictionsSql('UTC_TIMESTAMP(6)') . ') AS unblocked FROM quotes q
        WHERE q.candidate_id = ? FOR UPDATE');
    $history = $db->prepare('SELECT e.operation,a.id,a.register_revision,HEX(a.input_sha256) AS digest,
        a.approved_text,a.display_attribution,a.source_url,c.author_id AS coauthor_id,
        c.primary_credit,c.coauthor_credit,partner.research_author_id AS coauthor_profile
        FROM website_owner_publication_events e JOIN website_owner_approvals a ON a.id=e.approval_id
        LEFT JOIN website_owner_approval_coauthor c ON c.approval_id=a.id
        LEFT JOIN authors partner ON partner.id=c.author_id
        WHERE e.quote_id=? ORDER BY e.id DESC LIMIT 1');
    $approve = $db->prepare('INSERT INTO website_owner_approvals
        (quote_id,register_revision,authorization_message_id,input_sha256,intake_text_sha256,approved_text,
        display_attribution,author_id,work_id,source_id,source_title,source_url,source_date,date_label,translator,evidence)
        VALUES (?,?,15101,UNHEX(?),UNHEX(?),?,?,?,?,?,?,?,?,?,?,?)');
    $addCoauthor = $db->prepare('INSERT INTO website_owner_approval_coauthor
        (approval_id,author_id,primary_credit,coauthor_credit) VALUES (?,?,?,?)');
    $publish = $db->prepare("INSERT INTO website_owner_publication_events
        (quote_id,approval_id,operation,actor,publication_authorization_message_id)
        VALUES (?,?,'publish','Quotes Developer (Syndicatum agent 95)',?)");

    $report = ['baseline' => count($baselineCandidates), 'new_publications' => 0, 'existing_checkpoint' => 0,
        'coauthored_quote' => null, 'public' => []];
    foreach ($handoff['new_approvals'] as $row) {
        $id = $row['candidate_id'];
        $quote->execute([$id]);
        $intake = $quote->fetch();
        $source = $row['source'];
        $author = $row['author'];
        $coauthor = $author['coauthor'];
        $validCoauthorAttributions = [];
        if ($coauthor) {
            $jointCredit = $author['name'] . ' and ' . $coauthor['name'];
            $validCoauthorAttributions[] = $jointCredit;
            if ($source['translator'] !== null && trim($source['translator']) !== '') {
                $validCoauthorAttributions[] = $jointCredit . ', translated by ' . $source['translator'];
            }
            $citationCredit = $source['credit'] ?? '';
            if (str_starts_with($citationCredit, $jointCredit . ', ')) {
                $validCoauthorAttributions[] = $citationCredit;
            }
        }
        if (!$intake || (int) $intake['id'] !== $row['catalog_quote_id'] || $intake['language'] !== WEBSITE_LANGUAGE
            || $intake['exact_text'] !== $row['intake']['text'] || $intake['research_author_label'] !== $row['intake']['attribution']
            || (int) $intake['review_version'] !== $row['expected_review_version'] || !(bool) $intake['unblocked']) {
            throw new RuntimeException("Intake identity or an effective restriction requires review for $id.");
        }
        if ($row['decision'] !== 'approved' || !in_array($row['classification'], ['A','B'], true)
            || trim($source['title']) === '' || trim($source['locator']) === '' || trim($source['independent_evidence']) === ''
            || webSourceLink($source['url']) === null || ($source['date'] !== null && !validQuoteSourceDate($source['date']))
            || ($coauthor && !in_array($row['approved_display_attribution'], $validCoauthorAttributions, true))) {
            throw new RuntimeException("Approved display or citation evidence requires review for $id.");
        }
        $evidence = jsonValue(['approval_basis' => 'owner_content_approval', 'owner_directions' => [15101, 15112],
            'handoff_messages' => $release['handoff_messages'], 'handoff_sha256' => $release['sha256'], 'registers' => $handoff['provenance'],
            'independent_record' => $row['audit_record'] ?? $row]);
        $digest = hash('sha256', $evidence);
        $history->execute([$intake['id']]);
        $event = $history->fetch();
        if ($event) {
            if (!isset($current[$id]) || $event['operation'] !== 'publish' || $event['register_revision'] !== $register
                || strtolower($event['digest']) !== $digest || $event['approved_text'] !== $row['approved_display_text']
                || $event['display_attribution'] !== $row['approved_display_attribution'] || $event['source_url'] !== $source['url']
                || ($coauthor ? ((int) $event['coauthor_profile'] !== $coauthor['research_profile_id']
                    || $event['primary_credit'] !== $author['name'] || $event['coauthor_credit'] !== $coauthor['name'])
                    : $event['coauthor_id'] !== null)) {
                throw new RuntimeException("The existing publication requires reconciliation for $id.");
            }
            ++$report['existing_checkpoint'];
        } else {
            $authorId = ownerCheckpointAuthor($db, $author);
            [$workId, $sourceId] = ownerCatalogCitation($db, ['canonical_url' => $source['url']] + $source);
            $approve->execute([$intake['id'], $register, $digest, hash('sha256', $intake['exact_text']),
                $row['approved_display_text'], $row['approved_display_attribution'], $authorId, $workId, $sourceId,
                $source['title'], $source['url'], $source['date'], $source['date_basis'], $source['translator'], $evidence]);
            $approvalId = (int) $db->lastInsertId();
            if ($coauthor) {
                $addCoauthor->execute([$approvalId, ownerCheckpointAuthor($db, $coauthor), $author['name'], $coauthor['name']]);
            }
            $publish->execute([$intake['id'], $approvalId, $release['publication_message']]);
            ++$report['new_publications'];
        }
        if ($coauthor) {
            $report['coauthored_quote'] = (int) $intake['id'];
        }
        $report['public'][$id] = (int) $intake['id'];
    }
    return $report;
}

function runOwnerCheckpoint(string $mode, array $handoff, array $baseline, array $release): array
{
    return runOwnerPublicationTransaction($mode, static fn(PDO $db): array => reconcileOwnerCheckpoint($db, $handoff, $baseline, $release));
}

function runOwnerPublicationTransaction(string $mode, callable $operation): array
{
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
        $report = $operation($db);
        if ($mode === '--apply') {
            $db->commit();
        } else {
            $db->rollBack();
        }
        return $report;
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $db->query("SELECT RELEASE_LOCK('wizaya_quotes_approved_rollout')");
    }
}
