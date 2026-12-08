<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-images.php';

const COLLECTION_QUOTE_ORDER = 'saved.sort_position, saved.added_at DESC, saved.quote_id DESC';
const COLLECTION_FIRST_TRACK = '(SELECT music.id FROM customer_collection_tracks saved
    JOIN customer_music music ON music.id = saved.track_id AND music.user_id = c.user_id
    WHERE saved.collection_id = c.id AND c.music_enabled = TRUE ORDER BY saved.position LIMIT 1)';

function customerCollectionPath(?int $id = null): string
{
    return '/dashboard/?section=collections' . ($id === null ? '' : '&collection=' . $id);
}

function collectionQuoteCount(int $count): string
{
    return number_format($count) . ($count === 1 ? ' saved quote' : ' saved quotes');
}

function customerCollectionPublicPath(string $token): string
{
    return LIBRARY_PATH . '/collection/' . $token;
}

function customerCollectionPlayerPath(int $id): string
{
    return LIBRARY_PATH . '/collection-player/' . $id;
}

function customerCollectionCover(array $collection, ?string $publicToken = null): ?string
{
    if (!isset($collection['cover_image_id'])) {
        return null;
    }
    $id = (int) $collection['cover_image_id'];
    return $publicToken === null
        ? '/?action=customer-image-file&thumbnail=1&id=' . $id
        : customerCollectionPublicPath($publicToken) . '/cover/' . $id;
}

function customerCollectionResponse(array $collection): array
{
    $token = $collection['public_token'];
    unset($collection['public_token']);
    $collection['visibility'] = $token === null ? 'private' : 'public';
    $collection['public_url'] = $token === null ? null : 'https://quotes.wizaya.com' . customerCollectionPublicPath($token);
    $collection['cover_url'] = customerCollectionCover($collection);
    $collection['count_label'] = collectionQuoteCount((int) $collection['quote_count']);
    $collection['path'] = customerCollectionPath((int) $collection['id']);
    return $collection;
}

function prepareCustomerCollections(array $scope, int $userId, int $page, string $method): array
{
    requireCustomerFeature($userId, 'collections');
    $id = isset($_GET['collection']) ? positiveId($_GET['collection']) : null;
    $collection = $id === null ? null : customerCollectionResponse(customerCollection($userId, $id));
    $search = $id === null ? '' : input($_GET, 'q', 100);
    $json = ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
    $errorMessage = '';
    if ($method === 'POST') {
        $supplied = $_POST['csrf'] ?? null;
        if (!is_string($supplied) || !hash_equals(csrf(), $supplied)) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        try {
            $intent = input($_POST, 'intent', 20, true);
            $savedId = $id;
            $movePage = $page;
            if ($intent === 'move-quote' && $id !== null) {
                $movePage = moveCustomerCollectionQuote($userId, $id);
            } elseif ($intent === 'playback' && $id !== null) {
                saveCustomerCollectionPlayback($userId, $id);
            } elseif ($intent === 'cover' && $id !== null) {
                saveCustomerCollectionCover($userId, $id);
            } else {
                $savedId = changeCustomerCollection($scope, $userId, $id, $intent);
            }
            $path = customerCollectionPath($savedId);
            if ($intent === 'delete') {
                $_SESSION['collection_deleted_notice'] = $userId;
            }
            if ($json) {
                if ($savedId === null) {
                    reply(['deleted' => true, 'path' => $path]);
                }
                $saved = customerCollectionResponse(customerCollection($userId, $savedId));
                if ($intent === 'playback') {
                    $saved['start_track'] = customerCollectionStartTrack($savedId);
                }
                if (in_array($intent, ['add-quote', 'remove-quote', 'undo-remove', 'move-quote'], true)) {
                    $rows = customerCollectionQuotes($scope, $savedId, $movePage);
                    ob_start();
                    $customerPage = $movePage;
                    $searchPath = $path;
                    require __DIR__ . '/views/customer-collection-saved.php';
                    $saved['saved_html'] = ob_get_clean();
                    $saved['can_undo'] = isset($_SESSION['collection_undo'][$savedId]);
                    $saved['page'] = $movePage;
                }
                reply($saved);
            }
            if ($search !== '' && $intent === 'add-quote') {
                $path .= '&q=' . rawurlencode($search);
            }
            if ($intent === 'move-quote' && $movePage > 1) {
                $path .= '&page=' . $movePage;
            }
            header('Location: ' . $path, true, 303);
            exit;
        } catch (InputError $error) {
            if ($json || !in_array($error->status, [409, 422], true)) {
                throw $error;
            }
            http_response_code($error->status);
            $errorMessage = $error->getMessage();
        }
    } elseif (!in_array($method, ['GET', 'HEAD'], true)) {
        throw new InputError('Method not allowed.', 405);
    }
    if ($json) {
        if ($id === null) {
            throw new InputError('Enter a quote, author, or quote ID.');
        }
        if (!isset($_GET['q'])) {
            if (($_GET['playback'] ?? null) === '1') {
                reply(customerCollectionPlaybackEditor($userId, $id));
            }
            reply($collection);
        }
        if ($search === '') {
            throw new InputError('Enter a quote, author, or quote ID.');
        }
        reply(['matches' => searchCollectionQuotes($scope, $id, $search)]);
    }
    $rows = $id === null ? customerCollections($userId, $page) : customerCollectionQuotes($scope, $id, $page);
    $matches = $search === '' ? [] : searchCollectionQuotes($scope, $id, $search);
    $deletedNotice = $id === null && $method === 'GET' && ($_SESSION['collection_deleted_notice'] ?? null) === $userId;
    if ($deletedNotice) {
        unset($_SESSION['collection_deleted_notice']);
    }
    return compact('collection', 'rows', 'search', 'matches', 'errorMessage', 'deletedNotice');
}

function customerCollections(int $userId, int $page): array
{
    $offset = ($page - 1) * 20;
    return query("SELECT c.id, c.name, c.public_token, c.cover_image_id, (SELECT COUNT(*) FROM customer_collection_quotes saved WHERE saved.collection_id = c.id) AS quote_count, "
        . COLLECTION_FIRST_TRACK . " AS first_track
        FROM customer_collections c WHERE c.user_id = ? ORDER BY c.name, c.id LIMIT 21 OFFSET $offset", [$userId])->fetchAll();
}

function customerCollection(int $userId, int $id, bool $lock = false): array
{
    $row = query('SELECT c.id, c.name, c.description, c.public_token, c.cover_image_id,
        (SELECT COUNT(*) FROM customer_collection_quotes saved WHERE saved.collection_id = c.id) AS quote_count
        FROM customer_collections c WHERE c.id = ? AND c.user_id = ?' . ($lock ? ' FOR UPDATE' : ''),
        [$id, $userId])->fetch();
    if (!$row) {
        throw new InputError('Collection not found.', 404);
    }
    return $row;
}

function publicCustomerCollection(array $scope, string $token, int $page, ?int $visitorId = null, bool $canBookmark = false, ?int $commentsPage = null): array
{
    return transaction(function () use ($scope, $token, $page, $visitorId, $canBookmark, $commentsPage): array {
        $collection = publishedCustomerCollection($token);
        $bookmarkToken = $canBookmark && $visitorId !== (int) $collection['user_id'] ? $token : null;
        $bookmarked = $bookmarkToken !== null && (bool) query('SELECT 1 FROM customer_collection_bookmarks
            WHERE user_id = ? AND collection_id = ?', [$visitorId, $collection['id']])->fetchColumn();
        $offset = ($page - 1) * 20;
        $rows = query(webListingsSql($scope) . " SELECT q.id, q.exact_text, q.author
            FROM customer_collection_quotes saved JOIN web_listed q ON q.id = saved.quote_id
            WHERE saved.collection_id = ? ORDER BY " . COLLECTION_QUOTE_ORDER . " LIMIT 21 OFFSET $offset",
            [...webListingsParams($scope), $collection['id']])->fetchAll();
        return ['name' => $collection['name'], 'description' => $collection['description'],
            'rows' => array_slice($rows, 0, 20), 'next' => count($rows) > 20,
            'cover_url' => customerCollectionCover($collection, $token),
            'start_track' => customerCollectionStartTrack((int) $collection['id'], $token),
            'bookmark_token' => $bookmarkToken, 'bookmarked' => $bookmarked,
            'like_url' => customerCollectionPublicPath($token) . '/like']
            + publicCollectionLikeState((int) $collection['id'], $visitorId)
            + ($commentsPage === null ? [] : ['comments' => publicCollectionComments((int) $collection['id'], $commentsPage, $visitorId)]);
    });
}

function publishedCustomerCollection(string $token, bool $lock = false): array
{
    $collection = query('SELECT id, user_id, name, description, cover_image_id FROM customer_collections WHERE public_token = ?'
        . ($lock ? ' FOR SHARE' : ''), [$token])->fetch();
    if (!$collection) {
        throw new InputError('Collection not found.', 404);
    }
    return $collection;
}

function saveCustomerCollectionCover(int $userId, int $collectionId): void
{
    if (!array_key_exists('image_id', $_POST)) {
        throw new InputError('Choose a saved background or the default cover.');
    }
    $selection = input($_POST, 'image_id', 20);
    $imageId = $selection === '' ? null : positiveId($selection);
    transaction(static function () use ($userId, $collectionId, $imageId): void {
        if ($imageId !== null && !query("SELECT id FROM customer_images
            WHERE id = ? AND user_id = ? AND kind = 'background' FOR SHARE", [$imageId, $userId])->fetchColumn()) {
            throw new InputError('Choose a saved background from your account.');
        }
        customerCollection($userId, $collectionId, true);
        query('UPDATE customer_collections SET cover_image_id = ? WHERE id = ? AND user_id = ?',
            [$imageId, $collectionId, $userId]);
    });
}

function servePublishedCollectionCover(string $token, int $imageId, bool $head): never
{
    $cover = query("SELECT i.thumbnail_key AS object_key, i.thumbnail_size AS object_size
        FROM customer_collections c JOIN customer_images i ON i.id = c.cover_image_id AND i.user_id = c.user_id
        WHERE c.public_token = ? AND i.id = ? AND i.kind = 'background'", [$token, $imageId])->fetch();
    if (!$cover) {
        throw new InputError('Collection cover not found.', 404);
    }
    serveCustomerImageObject($cover, 'image/png', $head);
}

function customerCollectionTrackUrl(int $trackId, ?string $publicToken): string
{
    return $publicToken === null
        ? '/?action=customer-music-file&id=' . $trackId
        : customerCollectionPublicPath($publicToken) . '/track/' . $trackId;
}

function customerCollectionStartTrack(int $id, ?string $publicToken = null): ?string
{
    $track = query('SELECT ' . COLLECTION_FIRST_TRACK . ' FROM customer_collections c WHERE c.id = ?', [$id])->fetchColumn();
    return $track ? customerCollectionTrackUrl((int) $track, $publicToken) : null;
}

function customerCollectionPlayback(int $id, ?string $publicToken = null): array
{
    $settings = query('SELECT quote_seconds, autoplay, music_enabled FROM customer_collections WHERE id = ?', [$id])->fetch();
    $tracks = query('SELECT music.id, music.name
        FROM customer_collection_tracks saved
        JOIN customer_collections collection ON collection.id = saved.collection_id
        JOIN customer_music music ON music.id = saved.track_id AND music.user_id = collection.user_id
        WHERE saved.collection_id = ? ORDER BY saved.position', [$id])->fetchAll();
    return [
        'seconds' => (int) $settings['quote_seconds'],
        'autoplay' => (bool) $settings['autoplay'],
        'musicEnabled' => (bool) $settings['music_enabled'],
        'tracks' => array_map(static fn(array $track): array => [
            'id' => (string) $track['id'],
            'name' => $track['name'],
            'url' => customerCollectionTrackUrl((int) $track['id'], $publicToken),
        ], $tracks),
    ];
}

function customerCollectionPlaybackEditor(int $userId, int $id): array
{
    return transaction(static function () use ($userId, $id): array {
        customerCollection($userId, $id);
        $settings = customerCollectionPlayback($id);
        $settings['availableTracks'] = query('SELECT CAST(id AS CHAR) AS id, name
            FROM customer_music WHERE user_id = ? ORDER BY position, id', [$userId])->fetchAll();
        return $settings;
    });
}

function saveCustomerCollectionPlayback(int $userId, int $id): void
{
    $seconds = input($_POST, 'seconds', 3, true);
    $autoplay = input($_POST, 'autoplay', 1, true);
    $musicEnabled = input($_POST, 'music_enabled', 1, true);
    if (!ctype_digit($seconds) || (int) $seconds < 5 || (int) $seconds > 120
        || !in_array($autoplay, ['0', '1'], true) || !in_array($musicEnabled, ['0', '1'], true)) {
        throw new InputError('Choose a time from 5 to 120 seconds and valid playback options.');
    }
    $values = json_decode(input($_POST, 'track_ids', 4096, true));
    if (!is_array($values) || !array_is_list($values) || count($values) > 100) {
        throw new InputError('Choose up to 100 tracks for the collection.');
    }
    $trackIds = array_map('positiveId', $values);
    if (count(array_unique($trackIds)) !== count($trackIds)) {
        throw new InputError('Choose each track once.');
    }
    changeCustomerMedia($userId, static function () use ($userId, $id, $seconds, $autoplay, $musicEnabled, $trackIds): array {
        customerCollection($userId, $id, true);
        if ($trackIds) {
            $placeholders = implode(',', array_fill(0, count($trackIds), '?'));
            $owned = (int) query("SELECT COUNT(*) FROM customer_music WHERE user_id = ? AND id IN ($placeholders)",
                [$userId, ...$trackIds])->fetchColumn();
            if ($owned !== count($trackIds)) {
                throw new InputError('Some tracks are no longer available in your account. Reopen Playback settings and try again.', 409);
            }
        }
        query('UPDATE customer_collections SET quote_seconds = ?, autoplay = ?, music_enabled = ? WHERE id = ? AND user_id = ?',
            [(int) $seconds, (int) $autoplay, (int) $musicEnabled, $id, $userId]);
        query('DELETE FROM customer_collection_tracks WHERE collection_id = ?', [$id]);
        if ($trackIds) {
            $rows = implode(',', array_fill(0, count($trackIds), '(?, ?, ?)'));
            $params = [];
            foreach ($trackIds as $position => $trackId) {
                array_push($params, $id, $trackId, $position);
            }
            query("INSERT INTO customer_collection_tracks (collection_id, track_id, position) VALUES $rows", $params);
        }
        return [];
    });
}

function customerCollectionSlide(array $scope, int $id, int $slide): ?array
{
    $row = query(webListingsSql($scope) . ', collection_slides AS (
        SELECT q.id, ROW_NUMBER() OVER (ORDER BY ' . COLLECTION_QUOTE_ORDER . ') AS slide_number,
            COUNT(*) OVER () AS slide_count
        FROM customer_collection_quotes saved JOIN web_listed q ON q.id = saved.quote_id
        WHERE saved.collection_id = ?
    )
    SELECT id, slide_number, slide_count FROM collection_slides WHERE slide_number = MOD(?, slide_count) + 1',
        [...webListingsParams($scope), $id, $slide - 1])->fetch();
    return $row ?: null;
}

function customerCollectionQuotes(array $scope, int $id, int $page): array
{
    $offset = ($page - 1) * 20;
    return query(webListingsSql($scope) . " SELECT saved.quote_id AS id, q.exact_text, q.author
        FROM customer_collection_quotes saved LEFT JOIN web_listed q ON q.id = saved.quote_id
        WHERE saved.collection_id = ? ORDER BY " . COLLECTION_QUOTE_ORDER . " LIMIT 21 OFFSET $offset",
        [...webListingsParams($scope), $id])->fetchAll();
}

function searchCollectionQuotes(array $scope, int $id, string $search): array
{
    return query(webListingsSql($scope) . ' SELECT q.id, q.exact_text, q.author, (saved.quote_id IS NOT NULL) AS saved FROM web_listed q
        LEFT JOIN customer_collection_quotes saved ON saved.collection_id = ? AND saved.quote_id = q.id
        WHERE (CAST(q.id AS CHAR) = ? OR LOCATE(?, q.exact_text) > 0 OR LOCATE(?, q.author) > 0)
        ORDER BY (CAST(q.id AS CHAR) = ?) DESC, q.id LIMIT 21', [...webListingsParams($scope), $id, $search, $search, $search, $search])->fetchAll();
}

function quoteCollectionChoices(array $scope, int $userId, int $quoteId): array
{
    if (!webPublicQuotes($scope, 'quote', $quoteId)) {
        throw new InputError('This quote is unavailable.', 404);
    }
    return query('SELECT c.id, c.name, (saved.quote_id IS NOT NULL) AS saved
        FROM customer_collections c LEFT JOIN customer_collection_quotes saved
        ON saved.collection_id = c.id AND saved.quote_id = ?
        WHERE c.user_id = ? ORDER BY c.name, c.id', [$quoteId, $userId])->fetchAll();
}

function quoteCollectionCount(int $userId, int $quoteId): int
{
    return (int) query('SELECT COUNT(*) FROM customer_collection_quotes saved
        JOIN customer_collections c ON c.id = saved.collection_id
        WHERE c.user_id = ? AND saved.quote_id = ?', [$userId, $quoteId])->fetchColumn();
}

function setLibraryQuoteMembership(array $scope, int $userId, int $quoteId, ?int $id, bool $saved): array
{
    return transaction(function () use ($scope, $userId, $quoteId, $id, $saved): array {
        $collection = customerCollection($userId, $id ?? createCustomerCollection($userId), true);
        if ($saved) {
            saveCustomerCollectionQuote($scope, (int) $collection['id'], $quoteId);
        } else {
            query('DELETE FROM customer_collection_quotes WHERE collection_id = ? AND quote_id = ?', [$collection['id'], $quoteId]);
        }
        return ['id' => $collection['id'], 'name' => $collection['name'], 'saved' => $saved];
    });
}

function createCustomerCollection(int $userId): int
{
    changeCollectionName('INSERT INTO customer_collections (user_id, name) VALUES (?, ?)', [$userId, customerCollectionName()]);
    return (int) db()->lastInsertId();
}

function saveCustomerCollectionQuote(array $scope, int $id, int $quoteId): void
{
    if (!webPublicQuotes($scope, 'quote', $quoteId)) {
        throw new InputError('This quote is unavailable.', 404);
    }
    if (!query('SELECT 1 FROM customer_collection_quotes WHERE collection_id = ? AND quote_id = ?', [$id, $quoteId])->fetchColumn()) {
        query('INSERT INTO customer_collection_quotes (collection_id, quote_id) VALUES (?, ?)', [$id, $quoteId]);
    }
}

function moveCustomerCollectionQuote(int $userId, int $id): int
{
    $quoteId = positiveId($_POST['quote_id'] ?? null);
    $placement = input($_POST, 'placement', 10, true);
    if (!in_array($placement, ['before', 'after', 'up', 'down'], true)) {
        throw new InputError('Choose a valid position.');
    }
    $targetId = in_array($placement, ['before', 'after'], true) ? positiveId($_POST['target_id'] ?? null) : null;
    return transaction(function () use ($userId, $id, $quoteId, $placement, $targetId): int {
        customerCollection($userId, $id, true);
        $ids = array_map('intval', query('SELECT saved.quote_id FROM customer_collection_quotes saved
            WHERE saved.collection_id = ? ORDER BY ' . COLLECTION_QUOTE_ORDER, [$id])->fetchAll(PDO::FETCH_COLUMN));
        $from = array_search($quoteId, $ids, true);
        $target = $targetId === null ? $from : array_search($targetId, $ids, true);
        if ($from === false || $target === false) {
            throw new InputError('The collection changed. Reload it and try again.', 409);
        }
        $position = $from;
        if ($targetId !== $quoteId) {
            $position = match ($placement) {
                'up' => max(0, $from - 1),
                'down' => min(count($ids) - 1, $from + 1),
                'before' => $target - (int) ($from < $target),
                'after' => $target + (int) ($from > $target),
            };
        }
        if ($position !== $from) {
            array_splice($ids, $from, 1);
            array_splice($ids, $position, 0, [$quoteId]);
            query("UPDATE customer_collection_quotes saved
                JOIN JSON_TABLE(?, '$[*]' COLUMNS (
                    new_position FOR ORDINALITY, quote_id BIGINT UNSIGNED PATH '$'
                )) positions ON positions.quote_id = saved.quote_id
                SET saved.sort_position = positions.new_position WHERE saved.collection_id = ?",
                [jsonValue($ids), $id]);
        }
        return min(1000, intdiv($position, 20) + 1);
    });
}

function changeCustomerCollection(array $scope, int $userId, ?int $id, string $intent): ?int
{
    if ($intent === 'create' && $id === null) {
        return createCustomerCollection($userId);
    }
    if ($id === null || !in_array($intent, ['rename', 'description', 'add-quote', 'remove-quote', 'undo-remove', 'publish', 'revoke', 'delete'], true)) {
        throw new InputError('Choose a valid collection action.');
    }
    $removed = transaction(function () use ($scope, $userId, $id, $intent): ?array {
        $collection = customerCollection($userId, $id, true);
        if ($intent === 'delete') {
            if (input($_POST, 'confirm_name', 100, true) !== $collection['name']) {
                throw new InputError('The collection name has changed. Reload the collection before deleting it.', 409);
            }
            query('DELETE FROM customer_collections WHERE id = ? AND user_id = ?', [$id, $userId]);
            return null;
        }
        if ($intent === 'publish' || $intent === 'revoke') {
            $token = $intent === 'publish' ? ($collection['public_token'] ?? bin2hex(random_bytes(24))) : null;
            if ($token !== $collection['public_token']) {
                query('UPDATE customer_collections SET public_token = ?, published_at = IF(? IS NULL, NULL, UTC_TIMESTAMP(6))
                    WHERE id = ? AND user_id = ?', [$token, $token, $id, $userId]);
                if ($token === null) {
                    query('UPDATE public_member_profiles SET pinned_collection_id = NULL WHERE user_id = ? AND pinned_collection_id = ?', [$userId, $id]);
                }
            }
            return null;
        }
        if ($intent === 'description') {
            $description = input($_POST, 'description', 500);
            query('UPDATE customer_collections SET description = ? WHERE id = ? AND user_id = ?',
                [$description === '' ? null : $description, $id, $userId]);
            return null;
        }
        if ($intent === 'rename') {
            changeCollectionName('UPDATE customer_collections SET name = ? WHERE id = ? AND user_id = ?',
                [customerCollectionName(), $id, $userId]);
            return null;
        }
        if ($intent === 'undo-remove') {
            $saved = $_SESSION['collection_undo'][$id] ?? null;
            if ($saved === null) {
                throw new InputError('There is no removal to undo.', 409);
            }
            if (!query('SELECT 1 FROM customer_collection_quotes WHERE collection_id = ? AND quote_id = ?', [$id, $saved['quote_id']])->fetchColumn()) {
                query('INSERT INTO customer_collection_quotes (collection_id, quote_id, added_at, sort_position) VALUES (?, ?, ?, ?)',
                    [$id, $saved['quote_id'], $saved['added_at'], $saved['sort_position'] ?? null]);
            }
            return null;
        }
        $quoteId = positiveId($_POST['quote_id'] ?? null);
        if ($intent === 'remove-quote') {
            $saved = query('SELECT quote_id, added_at, sort_position FROM customer_collection_quotes WHERE collection_id = ? AND quote_id = ?', [$id, $quoteId])->fetch();
            query('DELETE FROM customer_collection_quotes WHERE collection_id = ? AND quote_id = ?', [$id, $quoteId]);
            return $saved ?: null;
        } else {
            saveCustomerCollectionQuote($scope, $id, $quoteId);
        }
        return null;
    });
    if ($removed !== null) {
        $_SESSION['collection_undo'][$id] = $removed;
    } elseif ($intent === 'undo-remove' || $intent === 'delete') {
        unset($_SESSION['collection_undo'][$id]);
    }
    return $intent === 'delete' ? null : $id;
}

function customerCollectionName(): string
{
    $name = input($_POST, 'name', 100, true);
    if (!preg_match('/[^\s\p{Z}]/u', $name)) {
        throw new InputError('Enter a collection name.');
    }
    return $name;
}

function changeCollectionName(string $sql, array $params): void
{
    try {
        query($sql, $params);
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
            throw new InputError('You already have a collection with that name.', 409);
        }
        throw $error;
    }
}
