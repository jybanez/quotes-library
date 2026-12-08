<?php
$coverUrl = $card['cover_url'];
$count = (int) $card['count'];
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
            <?php $collectionLike = $card; require __DIR__ . '/public-collection-heart.php'; ?>
            <p class="status" role="status" data-collection-like-status></p>
        </div>
    </div>
</li>
