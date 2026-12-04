<?php if (isset($collectionLike['like_url'])): ?>
    <div class="public-collection-like" data-collection-like="<?= webE($collectionLike['like_url']) ?>">
        <?php if (($visitor['role'] ?? null) === 'customer'): ?>
            <button class="ui-button ui-button-borderless" type="button" data-collection-like-button
                aria-pressed="<?= $collectionLike['liked'] ? 'true' : 'false' ?>">Like collection</button>
        <?php endif ?>
        <span data-collection-like-count><?= webE(number_format((int) $collectionLike['like_count'])) ?> <?= (int) $collectionLike['like_count'] === 1 ? 'like' : 'likes' ?></span>
        <span class="status" role="status" data-collection-like-status></span>
    </div>
<?php endif ?>
