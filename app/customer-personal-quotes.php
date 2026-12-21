<?php
declare(strict_types=1);

function personalQuoteRow(int $userId, int $id, bool $lock = false): array
{
    $row = query('SELECT * FROM customer_personal_quotes WHERE user_id = ? AND id = ?' . ($lock ? ' FOR UPDATE' : ''),
        [$userId, $id])->fetch();
    if (!$row) {
        throw new InputError('Personal quote not found.', 404);
    }
    return $row;
}

function personalQuoteSnapshot(array $row): array
{
    return ['id' => (string) $row['id'], 'version' => (int) $row['version'],
        'text' => $row['quote_text'], 'attribution' => $row['attribution']];
}

function personalQuoteEditor(array $snapshot): array
{
    return [
        'id' => 'personal-' . $snapshot['id'], 'personalQuoteId' => $snapshot['id'], 'personalQuoteVersion' => $snapshot['version'],
        'text' => $snapshot['text'], 'author' => $snapshot['attribution'], 'authorRequired' => false,
        'translator' => '', 'translatorRequired' => false, 'credits' => [], 'source' => '', 'details' => '',
        'scene' => '/library/scenes/wisdom.webp',
    ];
}

function personalQuoteList(int $userId, string $search, ?int $after): array
{
    $sql = 'SELECT q.*, s.status AS review_status, s.quote_version AS review_version
        FROM customer_personal_quotes q LEFT JOIN personal_quote_submissions s
            ON s.personal_quote_id = q.id AND s.id = (
                SELECT MAX(latest.id) FROM personal_quote_submissions latest WHERE latest.personal_quote_id = q.id
            ) WHERE q.user_id = ?';
    $params = [$userId];
    if ($search !== '') {
        $sql .= ' AND (LOCATE(?, q.quote_text) OR LOCATE(?, q.attribution))';
        array_push($params, $search, $search);
    }
    if ($after !== null) {
        $sql .= ' AND q.id < ?';
        $params[] = $after;
    }
    $rows = query($sql . ' ORDER BY q.id DESC LIMIT 26', $params)->fetchAll();
    $more = count($rows) > 25;
    if ($more) {
        array_pop($rows);
    }
    return ['quotes' => array_map(static fn(array $row): array => personalQuoteSnapshot($row) + [
        'date' => $row['quote_date'], 'notes' => $row['notes'],
        'authorId' => $row['personal_author_id'] === null ? null : (string) $row['personal_author_id'],
        'reviewStatus' => $row['review_status'], 'reviewVersion' => $row['review_version'] === null ? null : (int) $row['review_version'],
    ], $rows), 'next' => $more ? (string) end($rows)['id'] : null];
}

function personalAuthorRow(int $userId, int $id): array
{
    $row = query('SELECT * FROM customer_personal_authors WHERE user_id = ? AND id = ? FOR UPDATE', [$userId, $id])->fetch();
    if (!$row) {
        throw new InputError('Personal author not found.', 404);
    }
    return $row;
}

function personalAuthorModel(array $row): array
{
    return ['id' => (string) $row['id'], 'name' => $row['name'], 'version' => (int) $row['version']];
}

function personalAuthors(int $userId): array
{
    return array_map('personalAuthorModel', query(
        'SELECT id, name, version FROM customer_personal_authors WHERE user_id = ? ORDER BY name, id', [$userId]
    )->fetchAll());
}

function personalAuthorWrite(int $userId, string $intent, array $payload): array
{
    $name = $intent === 'delete-author' ? null : input($payload, 'name', 160, true);
    if ($intent === 'create-author') {
        query('INSERT INTO customer_personal_authors (user_id, name) VALUES (?, ?)', [$userId, $name]);
        return ['author' => ['id' => db()->lastInsertId(), 'name' => $name, 'version' => 1]];
    }
    $id = positiveId($payload['id'] ?? null);
    $version = positiveId($payload['version'] ?? null);
    return transaction(static function () use ($userId, $id, $version, $intent, $name): array {
        $author = personalAuthorRow($userId, $id);
        if ($version !== (int) $author['version']) {
            throw new InputError('This author changed. Reopen Manage authors and try again.', 409);
        }
        if ($intent === 'delete-author') {
            query('UPDATE customer_personal_quotes SET personal_author_id = NULL, version = version + 1,
                updated_at = UTC_TIMESTAMP(6) WHERE personal_author_id = ? AND user_id = ?', [$id, $userId]);
            query('DELETE FROM customer_personal_authors WHERE id = ? AND user_id = ?', [$id, $userId]);
            return ['deleted' => true];
        }
        if ($name !== $author['name']) {
            query('UPDATE customer_personal_authors SET name = ?, version = version + 1 WHERE id = ? AND user_id = ?', [$name, $id, $userId]);
            query('UPDATE customer_personal_quotes SET attribution = ?, version = version + 1,
                updated_at = UTC_TIMESTAMP(6) WHERE personal_author_id = ? AND user_id = ?', [$name, $id, $userId]);
            $author['name'] = $name;
            $author['version'] = $version + 1;
        }
        return ['author' => personalAuthorModel($author)];
    });
}

function personalQuoteFields(int $userId, array $payload): array
{
    $date = input($payload, 'date', 10);
    if ($date !== '' && (strlen($date) !== 10 || !validQuoteSourceDate($date))) {
        throw new InputError('Enter a valid quote date.');
    }
    $authorId = input($payload, 'authorId', 19);
    $author = $authorId !== '' ? personalAuthorRow($userId, positiveId($authorId)) : null;
    return [
        input($payload, 'text', 1000, true), $author['name'] ?? input($payload, 'attribution', 160),
        $date ?: null, input($payload, 'notes', 2000), $author === null ? null : (string) $author['id'],
    ];
}

function personalQuoteWrite(int $userId, array $payload): array
{
    $intent = input($payload, 'intent', 12, true);
    if ($intent === 'create') {
        return transaction(static function () use ($userId, $payload): array {
            query('INSERT INTO customer_personal_quotes (user_id, quote_text, attribution, quote_date, notes, personal_author_id)
                VALUES (?, ?, ?, ?, ?, ?)', [$userId, ...personalQuoteFields($userId, $payload)]);
            return ['id' => db()->lastInsertId()];
        });
    }
    if (!in_array($intent, ['update', 'delete', 'submit'], true)) {
        throw new InputError('Choose a personal quote action.');
    }
    $id = positiveId($payload['id'] ?? null);
    $version = positiveId($payload['version'] ?? null);
    return transaction(static function () use ($userId, $id, $version, $intent, $payload): array {
        // Take the author lock before the quote lock, the same order used by author management.
        $fields = $intent === 'update' ? personalQuoteFields($userId, $payload) : null;
        $row = personalQuoteRow($userId, $id, true);
        if ($version !== (int) $row['version']) {
            throw new InputError('This quote changed. Reload it and try again.', 409);
        }
        if ($intent === 'update') {
            $previousAuthor = $row['personal_author_id'] === null ? null : (string) $row['personal_author_id'];
            if ($fields !== [$row['quote_text'], $row['attribution'], $row['quote_date'], $row['notes'], $previousAuthor]) {
                query('UPDATE customer_personal_quotes SET quote_text = ?, attribution = ?, quote_date = ?, notes = ?,
                    personal_author_id = ?, version = version + 1, updated_at = UTC_TIMESTAMP(6)
                    WHERE id = ? AND user_id = ?', [...$fields, $id, $userId]);
            }
        } elseif ($intent === 'delete') {
            query('DELETE FROM customer_personal_quotes WHERE id = ? AND user_id = ?', [$id, $userId]);
        } else {
            $attribution = input($payload, 'attribution', 160);
            query('INSERT INTO personal_quote_submissions (personal_quote_id, quote_version, quote_text, attribution)
                VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id', [$id, $version, $row['quote_text'], $attribution]);
        }
        return ['id' => (string) $id];
    });
}

function personalQuoteReviewRequest(array $user, string $method): never
{
    if (!isReviewer($user)) {
        throw new InputError('Reviewer access is required.', 403);
    }
    if ($method === 'GET') {
        $after = isset($_GET['after']) ? positiveId($_GET['after']) : 0;
        $rows = query("SELECT id, quote_text, attribution, submitted_at FROM personal_quote_submissions
            WHERE status = 'submitted' AND id > ? ORDER BY id LIMIT 26", [$after])->fetchAll();
        $more = count($rows) > 25;
        if ($more) {
            array_pop($rows);
        }
        reply(['submissions' => $rows, 'next' => $more ? (string) end($rows)['id'] : null]);
    }
    $id = positiveId($_POST['id'] ?? null);
    $decision = input($_POST, 'decision', 12, true);
    if (!in_array($decision, ['accept', 'decline'], true)) {
        throw new InputError('Choose a review decision.');
    }
    $candidateId = transaction(static function () use ($id, $decision): ?int {
        $row = query('SELECT * FROM personal_quote_submissions WHERE id = ? FOR UPDATE', [$id])->fetch();
        if (!$row || $row['status'] !== 'submitted') {
            throw new InputError('This submission is no longer pending.', 409);
        }
        $candidateId = $decision === 'accept' ? insertQuoteCandidate(
            $row['quote_text'], $row['attribution'], input($_POST, 'category', 24, true), input($_POST, 'language', 12, true)
        ) : null;
        query('UPDATE personal_quote_submissions SET status = ?, candidate_id = ? WHERE id = ?',
            [$candidateId === null ? 'declined' : 'accepted', $candidateId, $id]);
        return $candidateId;
    });
    reply(['candidateId' => $candidateId]);
}

function customerPersonalQuotesRequest(array $user, string $method): never
{
    if ($user['role'] !== 'customer') {
        throw new InputError('Personal Quotes requires a customer account.', 403);
    }
    $userId = (int) $user['id'];
    session_write_close();
    if ($method === 'GET') {
        if (($_GET['view'] ?? null) === 'authors') {
            reply(['authors' => personalAuthors($userId)]);
        }
        reply(personalQuoteList($userId, '', isset($_GET['after']) ? positiveId($_GET['after']) : null));
    }
    if (in_array($_POST['intent'] ?? null, ['create-author', 'update-author', 'delete-author'], true)) {
        reply(personalAuthorWrite($userId, $_POST['intent'], $_POST));
    }
    if (($_POST['intent'] ?? null) === 'search') {
        reply(personalQuoteList($userId, input($_POST, 'q', 160), isset($_POST['after']) ? positiveId($_POST['after']) : null));
    }
    reply(personalQuoteWrite($userId, $_POST));
}
