<?php
declare(strict_types=1);

require_once __DIR__ . '/profile-images.php';

function webQuoteEngagement(int $quoteId, ?array $visitor): array
{
    $userId = $visitor === null ? null : (int) $visitor['id'];
    $reflections = query('SELECT r.user_id, r.body, r.created_at, LOWER(HEX(r.public_id)) AS public_id,
        u.full_name AS author_name, u.avatar_version,
        (SELECT COUNT(*) FROM reflection_likes l WHERE l.reflection_id = r.public_id) AS like_count,
        EXISTS (SELECT 1 FROM reflection_likes l WHERE l.reflection_id = r.public_id AND l.user_id = ?) AS liked,
        (SELECT COUNT(*) FROM reflection_replies reply WHERE reply.reflection_id = r.public_id) AS reply_count
        FROM quote_reflections r
        LEFT JOIN users u ON u.id = r.user_id AND u.active = TRUE
        WHERE r.quote_id = ? ORDER BY r.created_at DESC, r.user_id DESC', [$userId, $quoteId])->fetchAll();
    $reflected = false;
    foreach ($reflections as &$reflection) {
        $reflection['own'] = $userId !== null && (int) $reflection['user_id'] === $userId;
        $avatarVersion = $reflection['avatar_version'];
        $reflection['avatar_path'] = $reflection['own'] ? webOwnReflectionAvatarPath($avatarVersion)
            : ($avatarVersion ? webQuotePath($quoteId) . '/reflection-avatar/' . $reflection['public_id'] . '/' . $avatarVersion : null);
        unset($reflection['user_id'], $reflection['avatar_version']);
        $reflected = $reflected || $reflection['own'];
    }
    unset($reflection);
    return compact('reflections', 'reflected') + webQuoteReaction($quoteId, $userId);
}

function webOwnReflectionAvatarPath(?string $version): ?string
{
    return $version ? '/?action=account-avatar&v=' . rawurlencode($version) : null;
}

function webQuoteReflectionAvatar(int $quoteId, string $reflectionId, string $version): ?string
{
    $image = profileImageColumns('u.avatar_webp', 'u.avatar');
    return profileImageRead(query("SELECT $image FROM quote_reflections r JOIN users u ON u.id = r.user_id AND u.active = TRUE
        WHERE r.quote_id = ? AND r.public_id = UNHEX(?) AND u.avatar_version = ?", [$quoteId, $reflectionId, $version])->fetch());
}

function webQuoteReaction(int $quoteId, ?int $userId): array
{
    $reaction = query('SELECT COUNT(*) AS reaction_count, COALESCE(MAX(user_id = ?), 0) AS reacted
        FROM quote_reactions WHERE quote_id = ?', [$userId, $quoteId])->fetch();
    return ['reacted' => (bool) $reaction['reacted'], 'count' => (int) $reaction['reaction_count']];
}

function webReflectionText(string $body): string
{
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    $paragraphs = preg_split('/\n(?:[^\S\n]*\n)+/u', $body);
    return implode('', array_map(static function (string $paragraph): string {
        $text = preg_replace_callback('/(?<!\*)(\*\*|\*)(?![\s*])([^*\n]+?)(?<!\s)\1(?!\*)/u',
            static function (array $match): string {
                $tag = $match[1] === '**' ? 'strong' : 'em';
                return '<' . $tag . '>' . $match[2] . '</' . $tag . '>';
            }, webE($paragraph));
        return '<p>' . $text . '</p>';
    }, $paragraphs));
}

function webReaderAvatar(string $initials, ?string $avatarPath, int $size = 39): string
{
    $avatar = $avatarPath
        ? '<img class="reader-photo" alt="" width="' . $size . '" height="' . $size . '" src="' . webE($avatarPath) . '">'
        : webE($initials);
    return '<span class="reader-initials" aria-hidden="true">' . $avatar . '</span>';
}

function webReflectionEntry(string $body, bool $own, string $createdAt, ?string $avatarPath = null, ?string $authorName = null,
    ?array $interaction = null, bool $signedIn = true): string
{
    $name = $own ? 'You' : (trim($authorName ?? '') ?: 'Reader');
    $date = new DateTimeImmutable($createdAt, new DateTimeZone('UTC'));
    $version = reflectionVersion($createdAt, $body);
    $id = $interaction['public_id'] ?? null;
    $attributes = $own
        ? ' data-reflection-draft="' . webE($body) . '" data-reflection-version="' . $version . '"'
        : ($signedIn && $id !== null ? ' data-reflection-report="' . webE($id) . '" data-report-version="' . $version . '"' : '');
    $menu = $own || ($signedIn && $id !== null) ? webReflectionMenuButton() : '';
    $actions = $id === null ? '' : webReflectionActions($interaction, $signedIn);
    if ($id !== null) {
        $attributes .= ' id="reflection-' . webE($id) . '" data-reflection-id="' . webE($id) . '" tabindex="-1"';
    }
    return '<li class="reflection-entry"' . $attributes . '>' . webReaderAvatar(webInitials($name), $avatarPath)
        . '<div><div class="reflection-meta"><h3>' . webE($name) . '</h3>'
        . '<time datetime="' . $date->format('Y-m-d') . '">' . $date->format('M j, Y') . '</time></div>'
        . '<div class="reflection-text">' . webReflectionText($body) . '</div>' . $actions . '</div>' . $menu . '</li>';
}

function webReflectionMenuButton(): string
{
    return '<button class="button reflection-menu-trigger" type="button" data-reflection-menu aria-label="Reflection actions" hidden></button>';
}

function webReflectionActions(array $reflection, bool $signedIn): string
{
    $thread = 'reflection-replies-' . webE($reflection['public_id']);
    $likes = (int) ($reflection['like_count'] ?? 0);
    $replies = (int) ($reflection['reply_count'] ?? 0);
    $auth = $signedIn ? '' : ' data-auth="sign-in" aria-haspopup="dialog"';
    $pressed = $signedIn ? ' aria-pressed="' . (!empty($reflection['liked']) ? 'true' : 'false') . '"' : '';
    return '<div class="reflection-actions">'
        . '<button type="button" class="button" data-reflection-like' . $auth . $pressed . '>Like <span data-like-count>'
        . number_format($likes) . '</span></button>'
        . '<button type="button" class="button" data-reflection-reply' . $auth . ' aria-controls="' . $thread . '">Reply</button>'
        . '<button type="button" class="button" data-reflection-thread data-count="' . $replies . '" aria-expanded="false" aria-controls="' . $thread . '"'
        . ($replies ? '' : ' hidden') . '>' . number_format($replies) . ($replies === 1 ? ' reply' : ' replies') . '</button></div>'
        . webReflectionThreadPanel($thread, $signedIn);
}

function webReflectionThreadPanel(string $thread, bool $signedIn, bool $replyInside = false): string
{
    $thread = webE($thread);
    $formId = $thread . '-form';
    return '<p class="status" data-thread-status role="status"></p>'
        . '<div id="' . $thread . '" class="reflection-thread" data-thread-panel hidden>'
        . '<ul aria-label="Replies" data-thread-replies></ul>'
        . ($replyInside ? '<button type="button" class="button" data-reflection-reply aria-controls="' . $formId . '" aria-expanded="false">Reply</button>' : '')
        . ($signedIn ? '<form id="' . $formId . '" data-thread-form hidden><label>Write a reply<textarea name="reply" rows="2" maxlength="500" required></textarea></label>'
            . '<div class="reflection-actions"><button type="submit" class="button">Post reply</button>'
            . '<button type="button" class="button" data-reply-cancel>Cancel</button></div></form>' : '') . '</div>';
}

function reflectionVersion(string $createdAt, string $body): string
{
    return hash('sha256', $createdAt . "\n" . $body);
}

function lockReflectionPostLimit(int $userId): array
{
    query('INSERT INTO reflection_post_limits (user_id, day_utc) VALUES (?, UTC_DATE())
        ON DUPLICATE KEY UPDATE user_id = user_id', [$userId]);
    return query('SELECT IF(day_utc = UTC_DATE(), posts_today, 0) AS posts_today,
        TIMESTAMPDIFF(MICROSECOND, last_posted_at, UTC_TIMESTAMP(6)) AS elapsed,
        TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), UTC_DATE() + INTERVAL 1 DAY) AS until_tomorrow,
        UTC_TIMESTAMP(6) AS posted_at, UTC_DATE() AS today FROM reflection_post_limits WHERE user_id = ? FOR UPDATE', [$userId])->fetch();
}

function enforceReflectionPostLimit(array $limit): void
{
    if ((int) $limit['posts_today'] >= 10) {
        header('Retry-After: ' . max(1, (int) $limit['until_tomorrow']));
        throw new InputError('You can post up to 10 reflections and replies per UTC day. Try again after midnight UTC.', 429);
    }
    if ($limit['elapsed'] !== null && $limit['elapsed'] < 30_000_000) {
        $seconds = (int) ceil((30_000_000 - $limit['elapsed']) / 1_000_000);
        header('Retry-After: ' . $seconds);
        throw new InputError('Wait ' . $seconds . ' seconds before posting again.', 429);
    }
}

function recordReflectionPost(int $userId, array $limit): void
{
    query('UPDATE reflection_post_limits SET day_utc = ?, posts_today = ?, last_posted_at = ? WHERE user_id = ?',
        [$limit['today'], (int) $limit['posts_today'] + 1, $limit['posted_at'], $userId]);
}

function reflectionInput(string $emptyMessage): string
{
    $reflection = $_POST['reflection'] ?? null;
    if (is_string($reflection)) {
        $reflection = str_replace(["\r\n", "\r"], "\n", $reflection);
    }
    $body = input(['reflection' => $reflection], 'reflection', 500, true);
    if (!preg_match('/[^\s\p{Z}]/u', $body)) {
        throw new InputError($emptyMessage);
    }
    return $body;
}

function changeQuoteEngagement(array $scope, int $quoteId): array
{
    if (empty($scope['website']) || $scope['preview']) {
        throw new InputError('Quote not found.', 404);
    }
    $visitor = $scope['visitor'];
    if ($visitor === null) {
        throw new InputError('Sign in to continue.', 401);
    }
    if (!hash_equals($scope['auth_token'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        throw new InputError('This session changed. Reload the page and try again.', 403);
    }
    $action = input($_POST, 'action', 12, true);
    $userId = (int) $visitor['id'];
    db()->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    return transaction(function () use ($scope, $quoteId, $action, $userId, $visitor): array {
        if (!webPublicQuotes($scope, 'quote', $quoteId)) {
            throw new InputError('Quote not found.', 404);
        }
        if ($action === 'unreact') {
            query('DELETE FROM quote_reactions WHERE quote_id = ? AND user_id = ?', [$quoteId, $userId]);
            return webQuoteReaction($quoteId, $userId);
        }
        if ($action === 'react') {
            try {
                query('INSERT INTO quote_reactions (quote_id, user_id, created_at) VALUES (?, ?, UTC_TIMESTAMP(6))', [$quoteId, $userId]);
            } catch (PDOException $error) {
                if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                    throw $error;
                }
                return webQuoteReaction($quoteId, $userId);
            }
            notifyCustomerActivity($quoteId, $userId);
            return webQuoteReaction($quoteId, $userId);
        }
        if ($action === 'report') {
            reportReflection($quoteId, $userId, $_POST);
            return ['reported' => true];
        }
        if (in_array($action, ['like', 'unlike', 'reply'], true)) {
            return changeReflectionInteraction($quoteId, $userId, $action);
        }
        if (!in_array($action, ['reflect', 'edit', 'delete'], true)) {
            throw new InputError('Choose a valid quote action.');
        }
        $owner = [$quoteId, $userId];
        if ($action !== 'reflect') {
            $version = input($_POST, 'version', 64, true);
            $posted = query('SELECT body, created_at FROM quote_reflections WHERE quote_id = ? AND user_id = ? FOR UPDATE', $owner)->fetch();
            if (!$posted) {
                throw new InputError('Your reflection was not found.', 404);
            }
            if (!hash_equals(reflectionVersion($posted['created_at'], $posted['body']), $version)) {
                throw new InputError('Your reflection changed. Reload the page and try again.', 409);
            }
            if ($action === 'delete') {
                query('DELETE FROM quote_reflections WHERE quote_id = ? AND user_id = ?', $owner);
                return ['deleted' => true];
            }
        }
        $body = reflectionInput('Write a reflection before posting.');
        if ($action === 'edit') {
            query('UPDATE quote_reflections SET body = ? WHERE quote_id = ? AND user_id = ?', [$body, ...$owner]);
            return ['reflection' => webReflectionEntry($body, true, $posted['created_at'], webOwnReflectionAvatarPath($visitor['avatar_version'] ?? null))];
        }
        $limit = lockReflectionPostLimit($userId);
        $posted = query('SELECT body, created_at FROM quote_reflections WHERE quote_id = ? AND user_id = ? FOR SHARE',
            $owner)->fetch();
        if ($posted) {
            if (str_replace(["\r\n", "\r"], "\n", $posted['body']) !== $body) {
                throw new InputError('You already posted a reflection on this quote.', 409);
            }
            $createdAt = $posted['created_at'];
        } else {
            enforceReflectionPostLimit($limit);
            $createdAt = $limit['posted_at'];
            query('INSERT INTO quote_reflections (quote_id, user_id, body, created_at) VALUES (?, ?, ?, ?)',
                [...$owner, $body, $createdAt]);
            recordReflectionPost($userId, $limit);
        }
        $id = query('SELECT LOWER(HEX(public_id)) FROM quote_reflections WHERE quote_id = ? AND user_id = ?', $owner)->fetchColumn();
        $likes = webReflectionLikes($id, $userId);
        $interaction = ['public_id' => $id, 'like_count' => $likes['count'], 'liked' => $likes['liked'],
            'reply_count' => query('SELECT COUNT(*) FROM reflection_replies WHERE reflection_id = UNHEX(?)', [$id])->fetchColumn()];
        return ['reflection' => webReflectionEntry($body, true, $createdAt,
            webOwnReflectionAvatarPath($visitor['avatar_version'] ?? null), interaction: $interaction)];
    });
}
