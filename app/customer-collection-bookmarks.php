<?php
declare(strict_types=1);

require_once __DIR__ . '/public-collections.php';

const COLLECTION_BOOKMARK_PAGE_SIZE = 12;

function customerCollectionBookmarks(array $scope, int $userId, ?int $after): array
{
    $params = [$userId];
    $cursor = '';
    if ($after !== null) {
        $cursor = ' AND id < ?';
        $params[] = $after;
    }
    $limit = COLLECTION_BOOKMARK_PAGE_SIZE + 1;
    $links = query("SELECT id, collection_id FROM customer_collection_bookmarks
        WHERE user_id = ?$cursor ORDER BY id DESC LIMIT $limit", $params)->fetchAll();
    $next = null;
    if (count($links) === $limit) {
        array_pop($links);
        $next = (string) end($links)['id'];
    }

    $published = $links ? array_column(publicCollectionCards($scope, null,
        limit: COLLECTION_BOOKMARK_PAGE_SIZE, collectionIds: array_column($links, 'collection_id')), null, 'id') : [];
    $bookmarks = [];
    foreach ($links as $link) {
        $row = $published[$link['collection_id']] ?? null;
        $bookmark = ['id' => (string) $link['id'], 'available' => $row !== null];
        if ($row !== null) {
            $card = publicCollectionCard($row);
            $bookmark += array_intersect_key($card, array_flip([
                'title', 'description', 'count', 'cover_url', 'url', 'start_track', 'owner_name', 'owner_url',
            ]));
        }
        $bookmarks[] = $bookmark;
    }
    return ['bookmarks' => $bookmarks, 'next' => $next];
}

function collectionBookmarkToken(array $payload): string
{
    $token = input($payload, 'token', 48, true);
    if (!preg_match('/\A[a-f0-9]{48}\z/D', $token)) {
        throw new InputError('Choose a valid published collection.');
    }
    return $token;
}

function addCustomerCollectionBookmark(int $userId, string $token): string
{
    return transaction(static function () use ($userId, $token): string {
        $collectionId = query('SELECT id FROM customer_collections
            WHERE public_token = ? AND user_id <> ? FOR UPDATE', [$token, $userId])->fetchColumn();
        if ($collectionId === false) {
            throw new InputError('Published collection not found.', 404);
        }
        $existing = query('SELECT id FROM customer_collection_bookmarks WHERE user_id = ? AND collection_id = ?',
            [$userId, $collectionId])->fetchColumn();
        if ($existing !== false) {
            return (string) $existing;
        }
        query('INSERT INTO customer_collection_bookmarks (user_id, collection_id) VALUES (?, ?)',
            [$userId, $collectionId]);
        return db()->lastInsertId();
    });
}

function removeCustomerCollectionBookmark(int $userId, array $payload): void
{
    if (array_key_exists('id', $payload)) {
        query('DELETE FROM customer_collection_bookmarks WHERE user_id = ? AND id = ?',
            [$userId, positiveId($payload['id'])]);
        return;
    }
    query('DELETE FROM customer_collection_bookmarks
        WHERE user_id = ? AND collection_id = (SELECT id FROM customer_collections WHERE public_token = ?)',
        [$userId, collectionBookmarkToken($payload)]);
}

function customerCollectionBookmarksRequest(array $user, string $method): never
{
    header('Cache-Control: private, no-store');
    if ($user['role'] !== 'customer') {
        throw new InputError('Collection bookmarks require a customer account.', 403);
    }
    $userId = (int) $user['id'];
    session_write_close();
    if ($method === 'GET') {
        $after = isset($_GET['after']) ? positiveId($_GET['after']) : null;
        reply(customerCollectionBookmarks(customerActivityScope(), $userId, $after));
    }
    $intent = input($_POST, 'intent', 20, true);
    if ($intent === 'add') {
        $id = addCustomerCollectionBookmark($userId, collectionBookmarkToken($_POST));
        reply(['bookmarked' => true, 'id' => $id]);
    }
    if ($intent === 'remove') {
        removeCustomerCollectionBookmark($userId, $_POST);
        reply(['bookmarked' => false, 'id' => null]);
    }
    throw new InputError('Choose a valid bookmark action.');
}
