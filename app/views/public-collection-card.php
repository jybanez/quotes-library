<?php
$coverUrl = $card['cover_url'];
$playClass = 'ui-button ui-button-borderless';
$playPath = $card['url'] . '/play';
$playLabel = 'Play collection: ' . $card['title'];
$playTrack = $card['start_track'];
?>
<li class="public-collection-card">
    <div class="collection-cover public-collection-card-cover">
        <?php require __DIR__ . '/collection-cover.php'; ?>
    </div>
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
    <?php if ($card['count'] > 0): ?>
        <?php require __DIR__ . '/collection-play-link.php'; ?>
        <p class="status collection-play-feedback" role="status" data-collection-play-feedback></p>
    <?php endif ?>
</li>
