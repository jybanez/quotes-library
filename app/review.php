<?php
declare(strict_types=1);

function queue(array $data): array
{
    $size = max(1, min(50, (int) input($data, 'pageSize', 4)));
    $page = max(1, min(100000, (int) input($data, 'page', 8)));
    $offset = ($page - 1) * $size;
    $search = input($data, 'search', 200);
    $where = '';
    $params = [];
    if ($search !== '') {
        $where = 'WHERE LOCATE(?, q.exact_text) OR LOCATE(?, q.candidate_id) OR LOCATE(?, q.research_author_label) OR LOCATE(?, a.name)';
        $params = array_fill(0, 4, $search);
    }
    $sorts = ['id' => 'q.id', 'candidate_id' => 'q.candidate_id', 'exact_text' => 'q.exact_text',
        'author' => 'author', 'source_status' => 'q.source_status'];
    $sort = $sorts[input($data, 'sortBy', 40)] ?? 'q.id';
    $direction = input($data, 'sortDir', 5) === 'asc' ? 'ASC' : 'DESC';
    $from = 'FROM quotes q LEFT JOIN authors a ON a.id = q.author_id';
    return [
        'total' => (int) query("SELECT COUNT(*) $from $where", $params)->fetchColumn(),
        'rows' => query("SELECT q.id, q.candidate_id, LEFT(q.exact_text, 180) exact_text,
            COALESCE(a.name, q.research_author_label, '—') author, q.source_status,
            (SELECT GROUP_CONCAT(c.label ORDER BY c.label SEPARATOR ', ') FROM quote_categories qc
                JOIN categories c ON c.id = qc.category_id WHERE qc.quote_id = q.id) categories
            $from $where ORDER BY $sort $direction, q.id DESC LIMIT $size OFFSET $offset", $params)->fetchAll(),
    ];
}

function candidate(int $id): array
{
    $quote = query('SELECT q.*, a.name author_name, a.research_author_id AS author_research_id, w.title work_title FROM quotes q
        LEFT JOIN authors a ON a.id = q.author_id LEFT JOIN works w ON w.id = q.work_id WHERE q.id = ?', [$id])->fetch();
    if (!$quote) {
        throw new InputError('Candidate not found.', 404);
    }
    $quote['proposed_author'] = proposedResearchAuthor($id);
    $quote['categories'] = query('SELECT c.label FROM quote_categories qc JOIN categories c ON c.id = qc.category_id
        WHERE qc.quote_id = ? ORDER BY c.label', [$id])->fetchAll(PDO::FETCH_COLUMN);
    $quote['history'] = query('SELECT e.created_at, u.email actor, e.previous_status, e.decision, e.reason, e.evidence_snapshot
        FROM quote_review_events e JOIN users u ON u.id = e.actor_id WHERE e.quote_id = ? ORDER BY e.id DESC', [$id])->fetchAll();
    foreach ($quote['history'] as &$event) {
        $event['evidence_snapshot'] = json_decode($event['evidence_snapshot'], true, flags: JSON_THROW_ON_ERROR);
    }
    unset($event);
    $quote['editorial_history'] = query('SELECT e.id, e.disposition, e.canonical_quote_id, e.reason,
        e.source_review_version, e.decided_at, u.email actor FROM quote_editorial_decisions e
        JOIN users u ON u.id = e.actor_id WHERE e.quote_id = ? ORDER BY e.id DESC', [$id])->fetchAll();
    $quote['rights_history'] = query('SELECT r.id, r.country_code, r.use_code, r.status, r.basis, r.evidence, r.restrictions,
        r.expires_on, r.source_review_version, r.decided_at, r.author_attribution_required, r.translator_attribution_required,
        u.email actor FROM quote_rights_decisions r
        JOIN users u ON u.id = r.actor_id WHERE r.quote_id = ? ORDER BY r.id DESC', [$id])->fetchAll();
    return $quote;
}

function validQuoteLanguage(string $language): bool
{
    return (bool) preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?$/D', $language);
}

function validQuoteSourceDate(string $date): bool
{
    if (!preg_match('/\A([0-9]{4})(?:-([0-9]{2})-([0-9]{2}))?\z/D', $date, $parts) || (int) $parts[1] === 0) {
        return false;
    }
    return !isset($parts[2]) || checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

function createCandidate(array $data): int
{
    $text = input($data, 'exact_text', 10000, true);
    $author = input($data, 'research_author_label', 255);
    $category = input($data, 'category', 24, true);
    $language = input($data, 'language', 12, true);
    return transaction(static fn(): int => insertQuoteCandidate($text, $author, $category, $language));
}

function insertQuoteCandidate(string $text, string $author, string $category, string $language): int
{
    if (!validQuoteLanguage($language)) {
        throw new InputError('Enter a language tag such as en.');
    }
    requireCategory($category);
    query('INSERT INTO quotes (exact_text, language, research_author_label, created_by) VALUES (?, ?, ?, ?)',
        [$text, $language, $author ?: null, userId()]);
    $id = (int) db()->lastInsertId();
    query('INSERT INTO quote_categories (quote_id, category_id) VALUES (?, ?)', [$id, $category]);
    return $id;
}

function linkedRecord(array $data, string $field): ?array
{
    $isAuthor = $field === 'author';
    $table = $isAuthor ? 'authors' : 'works';
    $label = $isAuthor ? 'name' : 'title';
    $id = input($data, $field . '_id', 20);
    $value = input($data, $field . '_new', 255);
    if ($value !== '' && $id !== '') {
        throw new InputError("Choose an existing $field or enter a new one.");
    }
    if ($value !== '') {
        query("INSERT INTO $table ($label) VALUES (?)", [$value]);
        return ['id' => (int) db()->lastInsertId(), 'label' => $value];
    }
    if ($id === '') {
        return null;
    }
    $record = query("SELECT id, $label AS label FROM $table WHERE id = ?", [positiveId($id)])->fetch();
    if (!$record) {
        throw new InputError("The selected $field does not exist.");
    }
    return $record;
}

function reviewQuoteForUpdate(int $id, array $data): array
{
    $version = input($data, 'review_version', 10, true);
    $current = query('SELECT * FROM quotes WHERE id = ? FOR UPDATE', [$id])->fetch();
    if (!$current) {
        throw new InputError('Candidate not found.', 404);
    }
    if ((string) $current['review_version'] !== $version) {
        throw new InputError('Another reviewer saved a decision. Reopen the candidate to continue.', 409);
    }
    return $current;
}

function recordQuoteReview(int $id, string $previous, string $decision, string $reason, array $snapshot): void
{
    query('INSERT INTO quote_review_events (quote_id, actor_id, previous_status, decision, reason, evidence_snapshot)
        VALUES (?, ?, ?, ?, ?, ?)', [$id, userId(), $previous, $decision, $reason, jsonValue($snapshot)]);
}

function proposedResearchAuthor(int $id): ?array
{
    $proposal = query('SELECT a.id, a.registry_id, a.display_name, a.reference_url
        FROM research_quote_authors l JOIN research_author_profiles a ON a.id = l.research_author_id
        WHERE l.quote_id = ?', [$id])->fetch();
    if (!$proposal) {
        return null;
    }
    $reference = $proposal['reference_url'] ?? '';
    $parts = filter_var($reference, FILTER_VALIDATE_URL) ? parse_url($reference) : [];
    $proposal['reference_url'] = ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && !isset($parts['pass']) ? $reference : null;
    return $proposal;
}

function canonicalResearchAuthor(array $profile): array
{
    $existing = query('SELECT id, name AS label FROM authors WHERE research_author_id = ?', [$profile['id']])->fetch();
    if ($existing) {
        return $existing;
    }
    try {
        query('INSERT INTO authors (name, research_author_id) VALUES (?, ?)', [$profile['display_name'], $profile['id']]);
        return ['id' => (int) db()->lastInsertId(), 'label' => $profile['display_name']];
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) === 1062) {
            $existing = query('SELECT id, name AS label FROM authors WHERE research_author_id = ? FOR SHARE',
                [$profile['id']])->fetch();
            if ($existing) {
                return $existing;
            }
        }
        throw $error;
    }
}

function saveAuthorAssociation(int $id, array $data): bool
{
    $reason = input($data, 'reason', 5000, true);
    $choice = input($data, 'author_choice', 16, true);
    return transaction(function () use ($id, $data, $reason, $choice): bool {
        $current = reviewQuoteForUpdate($id, $data);
        $registryId = null;
        if ($choice === 'research') {
            $proposal = proposedResearchAuthor($id);
            if (!$proposal || (string) $proposal['id'] !== input($data, 'research_author_id', 10, true)) {
                throw new InputError('The research suggestion changed. Reopen the candidate.', 409);
            }
            $author = canonicalResearchAuthor($proposal);
            $registryId = $proposal['registry_id'];
        } elseif ($choice === 'existing') {
            $author = query('SELECT a.id, a.name AS label, r.registry_id FROM authors a
                LEFT JOIN research_author_profiles r ON r.id = a.research_author_id WHERE a.id = ?',
                [positiveId($data['author_id'] ?? null)])->fetch();
            if (!$author) {
                throw new InputError('The selected author does not exist.');
            }
            $registryId = $author['registry_id'];
            unset($author['registry_id']);
        } elseif ($choice === 'unresolved') {
            $author = null;
        } else {
            throw new InputError('Choose a suggested author, an existing author, or unresolved.');
        }

        $authorId = $author['id'] ?? null;
        if ($current['author_id'] === $authorId) {
            return false;
        }
        $previousAuthor = $current['author_id'] === null ? null : query('SELECT id, name AS label FROM authors WHERE id = ?',
            [$current['author_id']])->fetch();
        $source = $current['source_status'] === 'source_verified' ? 'source_traced' : $current['source_status'];
        query("UPDATE quotes SET author_id = ?, attribution_status = 'unresolved', source_status = ?,
            editorial_status = IF(editorial_status = 'approved', 'pending', editorial_status),
            review_version = review_version + 1 WHERE id = ?", [$authorId, $source, $id]);
        recordQuoteReview($id, $current['source_status'], $source, $reason, [
            'kind' => 'author_association', 'previous_author' => $previousAuthor, 'author' => $author,
            'research_registry_id' => $registryId, 'attribution_status' => 'unresolved',
            'previous_review_version' => $current['review_version'],
            'review_version' => (int) $current['review_version'] + 1,
        ]);
        return true;
    });
}

function saveReview(int $id, array $data): void
{
    $decision = input($data, 'decision', 24, true);
    $attribution = input($data, 'attribution_status', 24, true);
    if (!in_array($decision, ['candidate', 'source_traced', 'source_verified', 'disputed', 'rejected'], true)
        || !in_array($attribution, ['unresolved', 'credited', 'anonymous_documented'], true)) {
        throw new InputError('Choose a valid decision and attribution status.');
    }
    $reason = input($data, 'reason', 5000, true);
    $evidence = [
        'attribution_status' => $attribution, 'edition' => input($data, 'edition', 255),
        'locator' => input($data, 'locator', 255), 'translator' => input($data, 'translator', 255),
        'evidence_url' => input($data, 'evidence_url', 2048), 'evidence' => input($data, 'evidence', 10000),
    ];
    $sourceDate = array_key_exists('source_date', $data) ? input($data, 'source_date', 10) : null;
    if ($sourceDate !== null && $sourceDate !== '' && !validQuoteSourceDate($sourceDate)) {
        throw new InputError('Enter a valid original source date as YYYY or YYYY-MM-DD.');
    }
    if ($evidence['evidence_url'] !== '' && (!filter_var($evidence['evidence_url'], FILTER_VALIDATE_URL)
        || !in_array(parse_url($evidence['evidence_url'], PHP_URL_SCHEME), ['https', 'http'], true))) {
        throw new InputError('Enter an HTTP or HTTPS source evidence URL.');
    }
    if ($decision === 'source_verified' && ($attribution === 'unresolved' || $evidence['edition'] === ''
        || $evidence['locator'] === '' || $evidence['evidence'] === '')) {
        throw new InputError('Verification requires resolved attribution, edition, exact location, and an evidence note.');
    }
    transaction(function () use ($id, $data, $decision, $attribution, $reason, $evidence, $sourceDate): void {
        $current = reviewQuoteForUpdate($id, $data);
        $evidence['source_date'] = $sourceDate === '' ? null : ($sourceDate ?? $current['source_date']);
        $author = linkedRecord($data, 'author');
        $work = linkedRecord($data, 'work');
        if (($attribution === 'credited' && !$author) || ($attribution === 'anonymous_documented' && $author)
            || ($decision === 'source_verified' && !$work)) {
            throw new InputError('Link the credited author and the work used for verification, or document anonymous attribution.');
        }
        query("UPDATE quotes SET source_status = ?, author_id = ?, work_id = ?, attribution_status = ?, edition = ?,
            locator = ?, translator = ?, evidence_url = ?, evidence = ?, source_date = ?,
            editorial_status = IF(editorial_status = 'approved', 'pending', editorial_status),
            review_version = review_version + 1 WHERE id = ?", [
            $decision, $author['id'] ?? null, $work['id'] ?? null, $attribution, $evidence['edition'],
            $evidence['locator'], $evidence['translator'], $evidence['evidence_url'], $evidence['evidence'], $evidence['source_date'], $id,
        ]);
        $snapshot = $evidence + ['author' => $author, 'work' => $work, 'exact_text' => $current['exact_text']];
        recordQuoteReview($id, $current['source_status'], $decision, $reason, $snapshot);
    });
}
