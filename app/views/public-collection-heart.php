<?php
$likeCount = (int) $collectionLike['like_count'];
$canLike = ($visitor['role'] ?? null) === 'customer';
?>
<?php if ($canLike): ?>
    <button class="ui-button ui-button-borderless public-collection-heart" type="button" data-collection-like-button
        aria-pressed="<?= $collectionLike['liked'] ? 'true' : 'false' ?>">
        <span class="sr">Like <?= webE($collectionLike['title'] ?? $collectionLike['name']) ?>. </span>
<?php else: ?>
    <span class="public-collection-heart">
<?php endif ?>
    <svg aria-hidden="true" width="23" height="23" viewBox="0 0 24 24" fill="none"
        stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0l-1 1-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/>
    </svg>
    <span data-collection-like-count><?= webE(number_format($likeCount)) ?></span><span class="sr" data-collection-like-unit><?= $likeCount === 1 ? ' like' : ' likes' ?></span>
<?php if ($canLike): ?></button><?php else: ?></span><?php endif ?>
