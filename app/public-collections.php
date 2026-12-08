<?php
declare(strict_types=1);

const PUBLIC_COLLECTION_PAGE_SIZE = 12;
const PUBLIC_COLLECTION_LEGACY_DATE = '1000-01-01 00:00:00.000000';

function publicCollectionCards(array $scope, ?int $visitorId, ?int $ownerId = null, ?int $collectionId = null,
    ?string $topic = null, ?array $after = null, bool $popular = false, int $limit = PUBLIC_COLLECTION_PAGE_SIZE + 1,
    ?array $collectionIds = null): array
{
    $filters = ['c.public_token IS NOT NULL'];
    $params = webListingsParams($scope);
    $weeklyJoin = $popular ? 'JOIN (
        SELECT collection_id, COUNT(*) AS recent_likes FROM public_collection_likes
        WHERE liked_at >= UTC_TIMESTAMP(6) - INTERVAL 7 DAY GROUP BY collection_id
    ) weekly ON weekly.collection_id = c.id' : '';
    if ($ownerId !== null) {
        $filters[] = 'c.user_id = ?';
        $params[] = $ownerId;
    }
    if ($collectionId !== null) {
        $filters[] = 'c.id = ?';
        $params[] = $collectionId;
    }
    if ($collectionIds !== null) {
        $filters[] = 'c.id IN (' . implode(',', array_fill(0, count($collectionIds), '?')) . ')';
        array_push($params, ...$collectionIds);
    }
    if ($topic !== null) {
        $filters[] = 'EXISTS (SELECT 1 FROM customer_collection_quotes saved JOIN web_listed q ON q.id = saved.quote_id
            WHERE saved.collection_id = c.id AND (q.primary_category_id = ? OR EXISTS
                (SELECT 1 FROM quote_categories tags WHERE tags.quote_id = q.id AND tags.category_id = ?)))';
        array_push($params, $topic, $topic);
    }
    if ($after !== null) {
        if ($after[0] === PUBLIC_COLLECTION_LEGACY_DATE) {
            $filters[] = '(c.published_at IS NULL AND c.id < CAST(? AS UNSIGNED))';
            $params[] = $after[1];
        } else {
            $filters[] = '(c.published_at IS NULL OR (c.published_at, c.id) < (?, CAST(? AS UNSIGNED)))';
            array_push($params, ...$after);
        }
    }
    $where = implode(' AND ', $filters);
    $weeklyCount = $popular ? 'weekly.recent_likes' : '0';
    $order = ($popular ? 'recent_likes DESC, ' : '') . 'c.published_at DESC, c.id DESC';
    $bookmarkVisitorId = ($scope['visitor']['role'] ?? null) === 'customer' ? $visitorId : null;
    array_push($params, $bookmarkVisitorId, $visitorId, $bookmarkVisitorId);
    return webQuery($scope, webListingsSql($scope) . ",
        selected_collections AS (
            SELECT c.id, c.user_id, c.name, c.description, c.public_token, c.cover_image_id, c.music_enabled,
                c.published_at, $weeklyCount AS recent_likes
            FROM customer_collections c $weeklyJoin WHERE $where ORDER BY $order LIMIT $limit
        )
        SELECT c.*, p.handle AS owner_handle,
            CASE WHEN p.handle IS NOT NULL AND LOWER(TRIM(u.full_name)) <> LOWER(u.email)
                THEN u.full_name END AS owner_name,
            CASE WHEN c.user_id <> ? THEN c.public_token END AS bookmark_token,
            (SELECT COUNT(*) FROM customer_collection_quotes saved JOIN web_listed q ON q.id = saved.quote_id
                WHERE saved.collection_id = c.id) AS visible_count,
            (SELECT COUNT(*) FROM public_collection_likes likes WHERE likes.collection_id = c.id) AS like_count,
            EXISTS (SELECT 1 FROM public_collection_likes likes WHERE likes.collection_id = c.id AND likes.user_id = ?) AS liked,
            EXISTS (SELECT 1 FROM customer_collection_bookmarks b WHERE b.collection_id = c.id AND b.user_id = ?) AS bookmarked,
            " . COLLECTION_FIRST_TRACK . " AS first_track
        FROM selected_collections c
        LEFT JOIN users u ON u.id = c.user_id AND u.active
        LEFT JOIN public_member_profiles p ON p.user_id = u.id AND p.profile_enabled
        ORDER BY $order", $params)->fetchAll();
}

function publicCollectionCard(array $row): array
{
    $token = $row['public_token'];
    $url = customerCollectionPublicPath($token);
    return ['title' => $row['name'], 'description' => $row['description'], 'count' => (int) $row['visible_count'],
        'cover_url' => customerCollectionCover($row, $token), 'url' => $url,
        'start_track' => isset($row['first_track']) ? customerCollectionTrackUrl((int) $row['first_track'], $token) : null,
        'like_url' => $url . '/like', 'liked' => (bool) $row['liked'], 'like_count' => (int) $row['like_count'],
        'owner_url' => $row['owner_handle'] === null ? null : memberProfilePath($row['owner_handle']),
        'owner_name' => $row['owner_handle'] === null ? null : ($row['owner_name'] ?: '@' . $row['owner_handle']),
        'bookmark_token' => $row['bookmark_token'], 'bookmarked' => (bool) $row['bookmarked']];
}

function publicCollectionCursor(string $after): ?array
{
    if ($after === '') {
        return null;
    }
    if (!preg_match('/\A(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6})~([1-9]\d{0,19})\z/D', $after, $cursor)) {
        throw new InputError('Invalid collections continuation.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $cursor[1]);
    if (!$date || $date->format('Y-m-d H:i:s.u') !== $cursor[1]
        || (strlen($cursor[2]) === 20 && strcmp($cursor[2], '18446744073709551615') > 0)) {
        throw new InputError('Invalid collections continuation.');
    }
    return [$cursor[1], $cursor[2]];
}

function publicCollectionPage(array $scope, string $path, string $after, ?int $visitorId,
    ?int $ownerId = null, ?string $topic = null): array
{
    $rows = publicCollectionCards($scope, $visitorId, ownerId: $ownerId, topic: $topic, after: publicCollectionCursor($after));
    $next = null;
    if (count($rows) > PUBLIC_COLLECTION_PAGE_SIZE) {
        array_pop($rows);
        $last = end($rows);
        $next = $path . '?' . http_build_query(array_filter([
            'topic' => $topic, 'after' => ($last['published_at'] ?? PUBLIC_COLLECTION_LEGACY_DATE) . '~' . $last['id'],
        ]), '', '&', PHP_QUERY_RFC3986);
    }
    return ['cards' => array_map('publicCollectionCard', $rows), 'next' => $next];
}

function publicCollectionsDirectory(array $scope, ?string $topic, string $after, ?int $visitorId): array
{
    $labels = array_column(categoryList(), 'label', 'id');
    $topics = [];
    foreach (LIBRARY_TOPICS as $id) {
        if (isset($labels[$id])) {
            $topics[] = ['id' => $id, 'label' => $labels[$id], 'url' => '/collections/?topic=' . rawurlencode($id)];
        }
    }
    $page = publicCollectionPage($scope, '/collections/', $after, $visitorId, topic: $topic);
    return ['popular' => array_map('publicCollectionCard', publicCollectionCards($scope, $visitorId, popular: true, limit: 6)),
        'recent' => $page['cards'], 'topics' => $topics, 'topic' => $topic, 'next' => $page['next']];
}

function publicCollectionLikeState(int $collectionId, ?int $visitorId): array
{
    $state = query('SELECT COUNT(*) AS like_count, MAX(user_id = ?) AS liked FROM public_collection_likes
        WHERE collection_id = ?', [$visitorId, $collectionId])->fetch();
    return ['liked' => (bool) $state['liked'], 'like_count' => (int) $state['like_count']];
}

function changePublicCollectionLike(string $token, int $userId, string $liked): array
{
    if (!in_array($liked, ['0', '1'], true)) {
        throw new InputError('Choose whether to like this collection.');
    }
    return transaction(static function () use ($token, $userId, $liked): array {
        $collectionId = query('SELECT id FROM customer_collections WHERE public_token = ? FOR UPDATE', [$token])->fetchColumn();
        if ($collectionId === false) {
            throw new InputError('Collection not found.', 404);
        }
        $params = [$collectionId, $userId];
        $before = publicCollectionLikeState((int) $collectionId, $userId);
        if ($liked === '0' && $before['liked']) {
            query('DELETE FROM public_collection_likes WHERE collection_id = ? AND user_id = ?', $params);
            return ['liked' => false, 'like_count' => $before['like_count'] - 1];
        }
        if ($liked === '1' && !$before['liked']) {
            query('INSERT INTO public_collection_likes (collection_id, user_id) VALUES (?, ?)', $params);
            return ['liked' => true, 'like_count' => $before['like_count'] + 1];
        }
        return $before;
    });
}
