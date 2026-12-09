<?php
declare(strict_types=1);

require_once __DIR__ . '/profile-images.php';

function reflectionPublicId(array $data, string $field = 'reflection_id'): string
{
    $id = input($data, $field, 32, true);
    if (!preg_match('/\A[a-f0-9]{32}\z/D', $id)) {
        throw new InputError('Choose a valid reflection.');
    }
    return $id;
}

function readReflectionReplies(array $scope, int $quoteId): array
{
    if (empty($scope['website']) || $scope['preview']) {
        throw new InputError('Quote not found.', 404);
    }
    $id = reflectionPublicId($_GET);
    db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    return transaction(function () use ($scope, $quoteId, $id): array {
        if (!webPublicQuotes($scope, 'quote', $quoteId)) {
            throw new InputError('Quote not found.', 404);
        }
        requireReflection($quoteId, $id);
        return webReflectionReplies($quoteId, $id);
    });
}

function requireReflection(int $quoteId, string $id, bool $lock = false): void
{
    $row = query('SELECT 1 FROM quote_reflections WHERE quote_id = ? AND public_id = UNHEX(?)' . ($lock ? ' FOR SHARE' : ''),
        [$quoteId, $id])->fetchColumn();
    if (!$row) {
        throw new InputError('Reflection not found.', 404);
    }
}

function webReflectionReplies(int $quoteId, string $id): array
{
    $rows = query('SELECT r.id, r.body, r.created_at, u.full_name, u.avatar_version FROM reflection_replies r
        LEFT JOIN users u ON u.id = r.user_id AND u.active = TRUE
        WHERE r.reflection_id = UNHEX(?) ORDER BY r.id', [$id])->fetchAll();
    $html = '';
    foreach ($rows as $row) {
        $date = new DateTimeImmutable($row['created_at'], new DateTimeZone('UTC'));
        $name = trim($row['full_name'] ?? '') ?: 'Reader';
        $avatarPath = $row['avatar_version']
            ? webQuotePath($quoteId) . '/reply-avatar/' . $row['id'] . '/' . $row['avatar_version'] : null;
        $html .= '<li class="reflection-reply" id="reflection-' . webE($id) . '-reply-' . webE($row['id']) . '" tabindex="-1">'
            . webReaderAvatar(webInitials($name), $avatarPath, 30)
            . '<div><div class="reflection-meta"><strong>' . webE($name) . '</strong><time datetime="' . $date->format('Y-m-d')
            . '">' . $date->format('M j, Y') . '</time></div><div class="reflection-text">' . webReflectionText($row['body']) . '</div></div></li>';
    }
    return ['replies' => $html, 'count' => count($rows)];
}

function webQuoteReplyAvatar(int $quoteId, int $replyId, string $version): ?string
{
    $image = profileImageColumns('u.avatar_webp', 'u.avatar');
    return profileImageRead(query("SELECT $image FROM reflection_replies reply
        JOIN quote_reflections reflection ON reflection.public_id = reply.reflection_id
        JOIN users u ON u.id = reply.user_id AND u.active = TRUE
        WHERE reply.id = ? AND reflection.quote_id = ? AND u.avatar_version = ?", [$replyId, $quoteId, $version])->fetch());
}

function webReflectionLikes(string $id, int $userId): array
{
    $likes = query('SELECT COUNT(*) AS like_count, COALESCE(MAX(user_id = ?), 0) AS liked
        FROM reflection_likes WHERE reflection_id = UNHEX(?)', [$userId, $id])->fetch();
    return ['liked' => (bool) $likes['liked'], 'count' => (int) $likes['like_count']];
}

function changeReflectionInteraction(int $quoteId, int $userId, string $action): array
{
    $id = reflectionPublicId($_POST);
    if ($action !== 'reply') {
        requireReflection($quoteId, $id, true);
        if ($action === 'unlike') {
            query('DELETE FROM reflection_likes WHERE reflection_id = UNHEX(?) AND user_id = ?', [$id, $userId]);
        } else {
            try {
                query('INSERT INTO reflection_likes (reflection_id, user_id) VALUES (UNHEX(?), ?)', [$id, $userId]);
            } catch (PDOException $error) {
                if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                    throw $error;
                }
                return webReflectionLikes($id, $userId);
            }
            notifyCustomerActivity($quoteId, $userId, likedReflection: $id);
        }
        return webReflectionLikes($id, $userId);
    }

    $requestId = reflectionPublicId($_POST, 'request_id');
    $body = reflectionInput('Write a reply before posting.');
    $limit = lockReflectionPostLimit($userId);
    requireReflection($quoteId, $id, true);
    $existing = query('SELECT body FROM reflection_replies WHERE reflection_id = UNHEX(?) AND user_id = ? AND request_id = UNHEX(?)',
        [$id, $userId, $requestId])->fetchColumn();
    if ($existing !== false) {
        if ($existing !== $body) {
            throw new InputError('This reply was already submitted.', 409);
        }
        return webReflectionReplies($quoteId, $id);
    }
    enforceReflectionPostLimit($limit);
    query('INSERT INTO reflection_replies (reflection_id, user_id, request_id, body, created_at) VALUES (UNHEX(?), ?, UNHEX(?), ?, ?)',
        [$id, $userId, $requestId, $body, $limit['posted_at']]);
    notifyCustomerActivity($quoteId, $userId, (int) db()->lastInsertId());
    recordReflectionPost($userId, $limit);
    return webReflectionReplies($quoteId, $id);
}
