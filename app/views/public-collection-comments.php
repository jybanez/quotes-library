<?php $canComment = ($visitor['role'] ?? null) === 'customer'; ?>
<section id="collection-comments" class="collection-comments" aria-labelledby="collection-comments-heading" tabindex="-1" data-collection-comments>
    <h2 id="collection-comments-heading">Comments</h2>
    <?php if ($canComment): ?>
        <form class="collection-comment-form" method="post" action="<?= webE($collectionPath . '/comments') ?>" data-collection-comment-form>
            <input type="hidden" name="csrf" value="<?= webE($authToken) ?>">
            <input type="hidden" name="page" value="<?= $page ?>">
            <label class="sr" for="collection-comment-body">Write a comment</label>
            <textarea class="ui-input" id="collection-comment-body" name="body" rows="3"
                placeholder="Write a comment" maxlength="<?= COLLECTION_COMMENT_LIMIT ?>" required></textarea>
            <button class="ui-button ui-button-primary" type="submit" name="intent" value="post">Post comment</button>
            <p class="status collection-comment-status" role="status"></p>
        </form>
    <?php elseif ($visitor === null): ?>
        <button class="ui-button" type="button" data-auth="sign-in" data-collection-comment-sign-in>Sign in to comment</button>
    <?php endif ?>
    <?php if (!$collectionComments['rows']): ?>
        <p class="collection-comments-empty">No comments yet.</p>
    <?php else: ?>
        <ol class="collection-comment-list">
            <?php foreach ($collectionComments['rows'] as $comment): ?>
                <?php $commentId = (int) $comment['id']; ?>
                <li id="collection-comment-<?= $commentId ?>" class="collection-comment" tabindex="-1">
                    <div class="collection-comment-meta">
                        <strong><?= webE(trim($comment['full_name'] ?? '') ?: 'Member') ?></strong>
                        <?php $commentDate = new DateTimeImmutable($comment['created_at'], new DateTimeZone('UTC')); ?>
                        <time datetime="<?= $commentDate->format(DATE_ATOM) ?>"><?= $commentDate->format('M j, Y') ?></time>
                        <?php if ($canComment && $comment['own']): ?>
                            <button class="ui-button ui-button-borderless collection-comment-menu" type="button"
                                aria-label="Comment actions" data-collection-comment-menu hidden></button>
                        <?php endif ?>
                    </div>
                    <p class="collection-comment-body"><?= webE($comment['body']) ?></p>
                    <?php if ($canComment): ?>
                        <form class="collection-comment-form" method="post" action="<?= webE($collectionPath . '/comments') ?>" data-collection-comment-form>
                            <input type="hidden" name="csrf" value="<?= webE($authToken) ?>">
                            <input type="hidden" name="page" value="<?= $page ?>">
                            <input type="hidden" name="comments_page" value="<?= $collectionComments['page'] ?>">
                            <input type="hidden" name="comment_id" value="<?= $commentId ?>">
                            <input type="hidden" name="revision" value="<?= (int) $comment['revision'] ?>">
                            <?php if ($comment['own']): ?>
                                <div class="collection-comment-action-panel" data-comment-action="edit" hidden>
                                    <label class="sr" for="collection-comment-body-<?= $commentId ?>">Edit comment</label>
                                    <textarea class="ui-input" id="collection-comment-body-<?= $commentId ?>" name="body" rows="3"
                                        maxlength="<?= COLLECTION_COMMENT_LIMIT ?>"><?= webE($comment['body']) ?></textarea>
                                    <button class="ui-button ui-button-primary" type="submit" name="intent" value="edit">Save comment</button>
                                    <button class="ui-button ui-button-borderless" type="button" data-comment-action-cancel>Cancel</button>
                                </div>
                                <div class="collection-comment-action-panel" data-comment-action="delete" hidden>
                                    <p>Delete this comment?</p>
                                    <button class="ui-button" type="submit" name="intent" value="delete">Delete comment</button>
                                    <button class="ui-button ui-button-borderless" type="button" data-comment-action-cancel>Cancel</button>
                                </div>
                            <?php else: ?>
                                <div class="collection-comment-actions">
                                    <button class="ui-button ui-button-borderless" type="submit" name="intent" value="report">Report</button>
                                </div>
                            <?php endif ?>
                            <p class="status collection-comment-status" role="status"></p>
                        </form>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ol>
        <?php if ($collectionComments['last_page'] > 1): ?>
            <nav class="collection-comment-pages" aria-label="Comment pages">
                <?php foreach ([-1 => 'Newer comments', 1 => 'Older comments'] as $increment => $label): ?>
                    <?php $commentPageLink = $collectionComments['page'] + $increment; ?>
                    <?php if ($commentPageLink >= 1 && $commentPageLink <= $collectionComments['last_page']): ?>
                        <a href="<?= webE($collectionPath . '?' . http_build_query(['page' => $page, 'comments_page' => $commentPageLink])) ?>#collection-comments"><?= webE($label) ?></a>
                    <?php endif ?>
                <?php endforeach ?>
            </nav>
        <?php endif ?>
    <?php endif ?>
</section>
