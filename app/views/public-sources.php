<?php
$sourceCategory = $sourcesPage['category'];
$sourceWork = $sourcesPage['work'];
$sourcePageTitle = $sourceWork['title'] ?? $sourceCategory['label'] ?? 'All Sources';
$sourceQuoteCount = static fn (int $count): string => number_format($count)
    . ($count === 1 ? ' published quote' : ' published quotes');
?>
<div class="wrap page sources-directory">
    <?php if ($sourceCategory !== null): ?>
        <nav class="crumb sources-breadcrumb" aria-label="Sources breadcrumb">
            <a href="<?= webE(webSourcesPath()) ?>">All Sources</a>
            <?php if ($sourceWork !== null): ?>
                <span class="sources-breadcrumb-step">
                    <span aria-hidden="true">/</span>
                    <a href="<?= webE($sourceCategory['path']) ?>"><?= webE($sourceCategory['label']) ?></a>
                </span>
            <?php endif ?>
            <span class="sources-breadcrumb-step">
                <span aria-hidden="true">/</span>
                <span aria-current="page"><?= webE($sourcePageTitle) ?></span>
            </span>
        </nav>
    <?php endif ?>
    <header class="sources-heading<?= $sourceCategory !== null ? ' sources-cover' : '' ?>"
        <?php if ($sourceCategory !== null): ?>data-source-category="<?= webE($sourceCategory['slug']) ?>"<?php endif ?>>
        <h1 class="page-title"><?= webE($sourcePageTitle) ?></h1>
        <?php if ($sourceCategory === null): ?>
            <p>Explore the sources behind published Modern Voices quotes.</p>
        <?php else: ?>
            <p><?= webE($sourceQuoteCount($sourceWork['quote_count'] ?? $sourceCategory['quote_count'])) ?></p>
        <?php endif ?>
    </header>

    <?php if ($sourceCategory === null): ?>
        <div class="cards topic-card-grid sources-category-grid">
            <?php foreach ($sourcesPage['categories'] as $item): ?>
                <?php webTopicCard($item['path'], $item['label'], $sourceQuoteCount($item['quote_count']),
                    sourceCategory: $item['slug']); ?>
            <?php endforeach ?>
        </div>
    <?php elseif ($sourceWork === null): ?>
        <?php if ($sourcesPage['works']): ?>
            <ul class="sources-grid">
                <?php foreach ($sourcesPage['works'] as $item): ?>
                    <li>
                        <a class="sources-cover sources-tile" data-source-category="<?= webE($sourceCategory['slug']) ?>"
                            href="<?= webE($item['path']) ?>">
                            <strong><?= webE($item['title']) ?></strong>
                            <span><?= webE($sourceQuoteCount($item['quote_count'])) ?></span>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php else: ?>
            <p>No published sources in this category yet.</p>
        <?php endif ?>
    <?php else: ?>
        <?php if ($sourcesPage['quotes']): ?>
            <?php
            require_once dirname(__DIR__) . '/source-credits.php';
            [$workCredits, $excerptCredits] = webSplitSourceCredits(array_column($sourcesPage['quotes'], 'source'));
            $showExcerptAttribution = !webSourceAttributionAlreadyShared(
                array_column($sourcesPage['quotes'], 'attribution'), $workCredits
            );
            ?>
            <div class="sources-work-details<?= $workCredits ? ' has-credits' : '' ?>">
                <?php if ($workCredits): ?>
                    <?php webSourceCreditsPanel(static fn () => webQuoteSource($workCredits, null, allowDetailsOnly: true)); ?>
                <?php endif ?>
                <div class="list sources-quotes">
                    <?php foreach ($sourcesPage['quotes'] as $index => $item): ?>
                        <article class="result quote-card <?= webQuoteStanzaClass($item['text']) ?>">
                            <blockquote><a href="<?= webE($item['path']) ?>"><?= webE(webQuoteDisplayText($item['text'])) ?></a></blockquote>
                            <?php if ($showExcerptAttribution): ?>
                                <p class="attribution"><?= webE($item['attribution']) ?></p>
                            <?php endif ?>
                            <?php webQuoteSource($excerptCredits[$index], (int) $item['id'], allowDetailsOnly: true); ?>
                        </article>
                    <?php endforeach ?>
                </div>
            </div>
        <?php else: ?>
            <p>No published quotes from this source yet.</p>
        <?php endif ?>
    <?php endif ?>
</div>
