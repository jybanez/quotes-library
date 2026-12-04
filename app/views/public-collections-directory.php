<?php
$activeTopic = $publicCollections['topic'];
?>
<div class="wrap page public-collections-page">
    <header>
        <h1 class="page-title">Collections</h1>
        <p>Explore published quote collections from Quotes Library members.</p>
    </header>
    <?php if ($publicCollections['topics'] !== []): ?>
        <nav class="public-collection-section" aria-labelledby="browse-collection-topics">
            <h2 id="browse-collection-topics">Browse by topic</h2>
            <ul class="public-collection-topics">
                <li><a class="ui-button" href="/collections/"<?= $activeTopic === null ? ' aria-current="page"' : '' ?>>All topics</a></li>
                <?php foreach ($publicCollections['topics'] as $topic): ?>
                    <li><a class="ui-button" href="<?= webE($topic['url']) ?>"<?= $activeTopic === $topic['id'] ? ' aria-current="page"' : '' ?>><?= webE($topic['label']) ?></a></li>
                <?php endforeach ?>
            </ul>
        </nav>
    <?php endif ?>
    <?php foreach (['popular' => 'Popular this week', 'recent' => 'Recently published'] as $group => $heading): ?>
        <section class="public-collection-section" aria-labelledby="<?= webE($group) ?>-collections-title">
            <h2 id="<?= webE($group) ?>-collections-title"><?= webE($heading) ?></h2>
            <?php if ($publicCollections[$group] !== []): ?>
                <ul class="public-collection-cards">
                    <?php foreach ($publicCollections[$group] as $card): require __DIR__ . '/public-collection-card.php'; endforeach ?>
                </ul>
            <?php else: ?>
                <p><?= $group === 'popular' ? 'No trending collections this week.' : 'No published collections found.' ?></p>
            <?php endif ?>
        </section>
    <?php endforeach ?>
    <?php if ($publicCollections['next'] !== null): ?>
        <nav class="actions" aria-label="Collection directory pages">
            <a class="ui-button" href="<?= webE($publicCollections['next']) ?>">More collections</a>
        </nav>
    <?php endif ?>
</div>
