<?php
$coverUrl = $card['cover_url'];
$count = (int) $card['count'];
$likeCount = (int) $card['like_count'];
$canLike = ($visitor['role'] ?? null) === 'customer';
?>
<li class="public-directory-card<?= $coverUrl !== null ? ' has-cover' : '' ?>">
    <?php if ($coverUrl !== null): ?>
        <img class="public-directory-cover" src="<?= webE($coverUrl) ?>" alt="" loading="lazy" decoding="async">
    <?php endif ?>
    <div class="public-directory-card-copy">
        <h3><a class="public-directory-card-link" href="<?= webE($card['url']) ?>"><?= webE($card['title']) ?></a></h3>
        <div class="public-directory-card-meta">
            <?php if ($card['owner_url'] !== null): ?>
                <a class="public-directory-owner" href="<?= webE($card['owner_url']) ?>"><?= webE(ltrim($card['owner_url'], '/')) ?></a>
            <?php endif ?>
            <span><?= webE(number_format($count)) ?> <?= $count === 1 ? 'quote' : 'quotes' ?></span>
        </div>
        <div class="public-directory-likes" data-collection-like="<?= webE($card['like_url']) ?>">
            <?php if ($canLike): ?>
                <button class="ui-button ui-button-borderless public-directory-heart" type="button" data-collection-like-button
                    aria-pressed="<?= $card['liked'] ? 'true' : 'false' ?>">
                    <span class="sr">Like <?= webE($card['title']) ?>. </span>
            <?php else: ?>
                <span class="public-directory-heart">
            <?php endif ?>
                <svg aria-hidden="true" width="23" height="23" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0l-1 1-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/>
                </svg>
                <span data-collection-like-count><?= webE(number_format($likeCount)) ?></span><span class="sr" data-collection-like-unit><?= $likeCount === 1 ? ' like' : ' likes' ?></span>
            <?php if ($canLike): ?></button><?php else: ?></span><?php endif ?>
            <p class="status" role="status" data-collection-like-status></p>
        </div>
    </div>
</li>
