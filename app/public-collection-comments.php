<?php
declare(strict_types=1);

const COLLECTION_COMMENT_LIMIT = 1000;
const COLLECTION_COMMENTS_PER_PAGE = 20;

function publicCollectionComments(int $collectionId, int $requestedPage, ?int $visitorId): array
{
    $count = (int) query('SELECT COUNT(*) FROM public_collection_comments WHERE collection_id = ?', [$collectionId])->fetchColumn();
    $lastPage = max(1, (int) ceil($count / COLLECTION_COMMENTS_PER_PAGE));
    $page = min($requestedPage, $lastPage);
    $offset = ($page - 1) * COLLECTION_COMMENTS_PER_PAGE;
    $limit = COLLECTION_COMMENTS_PER_PAGE;
    $rows = query("SELECT c.id, c.body, c.created_at, c.revision, u.full_name, c.user_id = ? AS own
        FROM public_collection_comments c LEFT JOIN users u ON u.id = c.user_id AND u.active = TRUE
        WHERE c.collection_id = ? ORDER BY c.id DESC LIMIT $limit OFFSET $offset",
        [$visitorId, $collectionId])->fetchAll();
    return ['rows' => $rows, 'count' => $count, 'page' => $page, 'last_page' => $lastPage];
}

function changePublicCollectionComment(string $token, int $userId, array $data): array
{
    $intent = input($data, 'intent', 8, true);
    if (!in_array($intent, ['post', 'edit', 'delete', 'report'], true)) {
        throw new InputError('Choose a comment action.');
    }

    return transaction(static function () use ($token, $userId, $data, $intent): array {
        $collectionId = (int) publishedCustomerCollection($token, lock: true)['id'];
        if ($intent === 'post') {
            $body = input($data, 'body', COLLECTION_COMMENT_LIMIT, true);
            query('INSERT INTO public_collection_comments (collection_id, user_id, body) VALUES (?, ?, ?)',
                [$collectionId, $userId, $body]);
            return ['intent' => $intent, 'id' => db()->lastInsertId()];
        }

        $id = positiveId($data['comment_id'] ?? null);
        $revision = positiveId($data['revision'] ?? null);
        $comment = query('SELECT user_id, revision, body FROM public_collection_comments
            WHERE id = ? AND collection_id = ? FOR UPDATE', [$id, $collectionId])->fetch();
        if (!$comment) {
            throw new InputError('This comment is no longer available.', 404);
        }
        $own = (int) $comment['user_id'] === $userId;
        if ($intent === 'report' ? $own : !$own) {
            throw new InputError('You cannot perform this action on this comment.', 403);
        }
        if ((int) $comment['revision'] !== $revision) {
            throw new InputError('This comment changed. Reload the page to continue.', 409);
        }

        if ($intent === 'edit') {
            $body = input($data, 'body', COLLECTION_COMMENT_LIMIT, true);
            if ($body !== $comment['body']) {
                query('UPDATE public_collection_comments SET body = ?, revision = revision + 1 WHERE id = ?', [$body, $id]);
            }
        } elseif ($intent === 'delete') {
            query('DELETE FROM public_collection_comments WHERE id = ?', [$id]);
        } else {
            try {
                query('INSERT INTO public_collection_comment_reports
                    (collection_id, comment_id, comment_revision, reporter_id, reported_body) VALUES (?, ?, ?, ?, ?)',
                    [$collectionId, $id, $revision, $userId, $comment['body']]);
            } catch (PDOException $error) {
                if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                    throw $error;
                }
            }
        }
        return ['intent' => $intent, 'id' => (string) $id];
    });
}

function pendingCollectionCommentReports(): array
{
    return ['reports' => query("SELECT r.id, r.reported_body, c.body AS current_body,
        c.revision AS version, collection.name AS collection_name, collection.public_token
        FROM public_collection_comment_reports r
        JOIN customer_collections collection ON collection.id = r.collection_id
        LEFT JOIN public_collection_comments c ON c.id = r.comment_id
        WHERE r.status = 'pending' ORDER BY r.id LIMIT 50")->fetchAll()];
}

function reviewCollectionCommentReport(int $reviewerId, array $data): void
{
    $id = positiveId($data['id'] ?? null);
    $decision = input($data, 'decision', 10, true);
    if (!in_array($decision, ['dismiss', 'remove'], true)) {
        throw new InputError('Choose a report decision.');
    }
    transaction(static function () use ($id, $decision, $data, $reviewerId): void {
        $target = query('SELECT comment_id FROM public_collection_comment_reports WHERE id = ?', [$id])->fetchColumn();
        if ($target === false) {
            throw new InputError('Report not found.', 404);
        }
        $revision = $decision === 'remove' ? query(
            'SELECT revision FROM public_collection_comments WHERE id = ? FOR UPDATE', [$target]
        )->fetchColumn() : null;
        $status = query('SELECT status FROM public_collection_comment_reports WHERE id = ? FOR UPDATE', [$id])->fetchColumn();
        if ($status !== 'pending') {
            throw new InputError('This report has already been reviewed. Refresh the queue.', 409);
        }
        if ($decision === 'dismiss') {
            query("UPDATE public_collection_comment_reports SET status = 'dismissed', reviewed_by = ?, reviewed_at = UTC_TIMESTAMP(6)
                WHERE id = ?", [$reviewerId, $id]);
            return;
        }
        if ($revision === false || (int) $revision !== positiveId($data['version'] ?? null)) {
            throw new InputError('The comment changed or was deleted. Refresh the queue before reviewing it.', 409);
        }
        query('DELETE FROM public_collection_comments WHERE id = ?', [$target]);
        query("UPDATE public_collection_comment_reports SET status = 'removed', reviewed_by = ?, reviewed_at = UTC_TIMESTAMP(6)
            WHERE comment_id = ? AND status = 'pending'", [$reviewerId, $target]);
    });
}
