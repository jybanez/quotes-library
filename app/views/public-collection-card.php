<?php $coverUrl = $card['cover_url']; ?>
<li class="public-collection-card<?= $coverUrl !== null ? ' has-cover' : '' ?>">
    <?php if ($coverUrl !== null): ?>
        <img class="public-collection-card-background" src="<?= webE($coverUrl) ?>" alt="" loading="lazy" decoding="async">
    <?php endif ?>
    <div class="public-collection-card-copy">
        <h3><a href="<?= webE($card['url']) ?>"><?= webE($card['title']) ?></a></h3>
        <p class="public-collection-count"><?= webE(collectionQuoteCount((int) $card['count'])) ?></p>
        <?php if (($card['owner_url'] ?? null) !== null && $section === 'public-collections'): ?>
            <a class="public-collection-owner" href="<?= webE($card['owner_url']) ?>"><?= webE(ltrim($card['owner_url'], '/')) ?></a>
        <?php endif ?>
        <?php if (($card['description'] ?? '') !== ''): ?>
            <p class="public-collection-card-description"><?= webE(mb_strimwidth($card['description'], 0, 220, '…', 'UTF-8')) ?></p>
        <?php endif ?>
        <?php $collectionLike = $card; require __DIR__ . '/public-collection-like.php'; ?>
    </div>
</li>
