<?php
$sourceCategory = $sourcesPage['category'];
$sourceWork = $sourcesPage['work'];
$sourcePageTitle = $sourceWork['title'] ?? $sourceCategory['label'] ?? 'All Sources';
$sourceQuoteCount = static fn (int $count): string => number_format($count)
    . ($count === 1 ? ' published quote' : ' published quotes');
$isSourceCategoryPage = $sourceCategory !== null && $sourceWork === null;
$renderSourcesBreadcrumb = static function () use ($sourceCategory, $sourceWork, $sourcePageTitle): void {
    ?>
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
    <?php
};
?>
<?php if ($isSourceCategoryPage): ?>
    <header class="category-heading sources-category-banner" data-source-category="<?= webE($sourceCategory['slug']) ?>">
        <div class="scene-stage" aria-hidden="true"><div class="scene-layer"></div></div>
        <div class="wrap">
            <?php $renderSourcesBreadcrumb(); ?>
            <h1 class="page-title"><?= webE($sourcePageTitle) ?></h1>
            <p class="category-description"><?= webE($sourceQuoteCount($sourceCategory['quote_count'])) ?></p>
        </div>
    </header>
<?php endif ?>
<div class="wrap page sources-directory">
    <?php if ($sourceWork !== null): ?>
        <?php $renderSourcesBreadcrumb(); ?>
        <header class="sources-heading sources-cover" data-source-category="<?= webE($sourceCategory['slug']) ?>">
            <h1 class="page-title"><?= webE($sourcePageTitle) ?></h1>
            <p><?= webE($sourceQuoteCount($sourceWork['quote_count'])) ?></p>
        </header>
    <?php elseif ($sourceCategory === null): ?>
        <header class="sources-heading">
            <h1 class="page-title"><?= webE($sourcePageTitle) ?></h1>
            <p>Explore the sources behind published Modern Voices quotes.</p>
        </header>
    <?php endif ?>

    <?php if ($sourceCategory === null): ?>
        <div class="cards topic-card-grid sources-category-grid">
            <?php foreach ($sourcesPage['categories'] as $item): ?>
                <?php
                $sourceWorkCount = $item['work_count'];
                $sourceCardCounts = number_format($sourceWorkCount) . ($sourceWorkCount === 1 ? ' source' : ' sources')
                    . ' · ' . $sourceQuoteCount($item['quote_count']);
                webTopicCard($item['path'], $item['label'], $sourceCardCounts, sourceCategory: $item['slug']);
                ?>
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
