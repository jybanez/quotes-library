<?php if (isset($collectionLike['like_url'])): ?>
    <div class="public-collection-like" data-collection-like="<?= webE($collectionLike['like_url']) ?>">
        <?php if (!empty($collectionDetailActions)): ?>
            <?php require __DIR__ . '/public-collection-heart.php'; ?>
            <button class="ui-button ui-button-borderless" type="button" data-share-kind="collection"
                data-share-url="<?= webE($scope['origin'] . $collectionPath) ?>">Share</button>
            <a class="ui-button ui-button-borderless collection-comments-link" href="#collection-comments">
                Comments <span><?= webE(number_format($collectionLike['comments']['count'])) ?></span>
            </a>
            <p class="status share-status" role="alert"></p>
            <?php if (!empty($collectionLike['bookmark_token'])): ?>
                <button class="ui-button ui-button-borderless" type="button"
                    data-collection-bookmark="<?= webE($collectionLike['bookmark_token']) ?>"
                    aria-pressed="<?= $collectionLike['bookmarked'] ? 'true' : 'false' ?>">
                    <?php require __DIR__ . '/collection-bookmark-icon.php'; ?> Bookmark
                </button>
                <p class="status" role="status" data-collection-bookmark-status></p>
            <?php elseif ($visitor === null): ?>
                <button class="ui-button ui-button-borderless" type="button" data-auth="sign-in" data-bookmark-sign-in>
                    <?php require __DIR__ . '/collection-bookmark-icon.php'; ?> Bookmark
                </button>
            <?php endif ?>
        <?php else: ?>
            <?php if (($visitor['role'] ?? null) === 'customer'): ?>
                <button class="ui-button ui-button-borderless" type="button" data-collection-like-button
                    aria-pressed="<?= $collectionLike['liked'] ? 'true' : 'false' ?>">Like collection</button>
            <?php endif ?>
            <span data-collection-like-count><?= webE(number_format((int) $collectionLike['like_count'])) ?> <?= (int) $collectionLike['like_count'] === 1 ? 'like' : 'likes' ?></span>
        <?php endif ?>
        <span class="status" role="status" data-collection-like-status></span>
    </div>
<?php endif ?>
