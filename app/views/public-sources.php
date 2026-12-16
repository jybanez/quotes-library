<?php
$sourceCategory = $sourcesPage['category'];
$sourceWork = $sourcesPage['work'];
$sourcePageTitle = $sourceWork['title'] ?? $sourceCategory['label'] ?? 'All Sources';
$sourceQuoteCount = static fn (int $count): string => number_format($count)
    . ($count === 1 ? ' published quote' : ' published quotes');
$isSourceCategoryPage = $sourceCategory !== null && $sourceWork === null;
$workArtwork = $sourceWork['artwork'] ?? null;
$renderArtworkCredit = static function (array $artwork): void {
    ?>
    <h3>Artwork credit</h3>
    <p class="sources-artwork-credit">
        <?= webE($artwork['credit']) ?> · <a href="<?= webE($artwork['credit_url']) ?>"><?= webE($artwork['credit_host']) ?></a>
        · <a href="<?= webE($artwork['source_url']) ?>">Still source</a>
        · <a href="<?= webE($artwork['license_url']) ?>"><?= webE($artwork['license']) ?></a>
        · Original file, scaled to fit without cropping
    </p>
    <?php
};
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
        <header class="sources-heading sources-cover<?= $workArtwork ? ' sources-heading-with-artwork' : '' ?>"
            data-source-category="<?= webE($sourceCategory['slug']) ?>">
            <div>
                <h1 class="page-title"><?= webE($sourcePageTitle) ?></h1>
                <?php if (isset($sourceWork['attribution'])): ?>
                    <p class="attribution">Work by <?php webWorkByline($sourceWork['attribution']); ?></p>
                <?php endif ?>
                <p><?= webE($sourceQuoteCount($sourceWork['quote_count'])) ?></p>
            </div>
            <?php if ($workArtwork): ?>
                <img class="sources-work-artwork" src="<?= webE($workArtwork['path']) ?>" alt="<?= webE($workArtwork['alt']) ?>"
                    width="<?= (int) $workArtwork['width'] ?>" height="<?= (int) $workArtwork['height'] ?>" decoding="async">
            <?php endif ?>
        </header>
    <?php elseif ($sourceCategory === null): ?>
        <header class="sources-heading">
            <h1 class="page-title"><?= webE($sourcePageTitle) ?></h1>
            <p>Explore the sources behind published Modern Voices quotes.</p>
        </header>
    <?php endif ?>

    <?php if ($sourceWork === null): ?>
        <?php $sourceCards = $isSourceCategoryPage ? $sourcesPage['works'] : $sourcesPage['categories']; ?>
        <?php if ($sourceCards || !$isSourceCategoryPage): ?>
            <div class="cards topic-card-grid sources-card-grid">
                <?php foreach ($sourceCards as $item): ?>
                    <?php
                    $count = $sourceQuoteCount($item['quote_count']);
                    if (!$isSourceCategoryPage) {
                        $sourceWorkCount = $item['work_count'];
                        $count = number_format($sourceWorkCount) . ($sourceWorkCount === 1 ? ' source' : ' sources')
                            . ' · ' . $count;
                    }
                    webTopicCard(
                        $item['path'],
                        $item['title'] ?? $item['label'],
                        $count,
                        sourceCategory: $sourceCategory['slug'] ?? $item['slug'],
                        artwork: $item['artwork'] ?? null,
                    );
                    ?>
                <?php endforeach ?>
            </div>
        <?php else: ?>
            <p>No published sources in this category yet.</p>
        <?php endif ?>
    <?php else: ?>
        <?php
        require_once dirname(__DIR__) . '/source-credits.php';
        [$workCredits, $excerptCredits] = webSplitSourceCredits(array_column($sourcesPage['quotes'], 'source'));
        $showExcerptAttribution = !webSourceAttributionAlreadyShared(
            array_column($sourcesPage['quotes'], 'attribution'), $workCredits
        );
        $hasSourceCredits = $workCredits || $workArtwork;
        ?>
        <div class="sources-work-details<?= $hasSourceCredits ? ' has-credits' : '' ?>">
            <?php if ($hasSourceCredits): ?>
                <?php webSourceCreditsPanel(static function () use ($workCredits, $workArtwork, $renderArtworkCredit): void {
                    webQuoteSource($workCredits, null, allowDetailsOnly: true);
                    if ($workArtwork) {
                        $renderArtworkCredit($workArtwork);
                    }
                }); ?>
            <?php endif ?>
            <div class="list sources-quotes">
                <?php if (!$sourcesPage['quotes']): ?><p>No published quotes from this source yet.</p><?php endif ?>
                <?php foreach ($sourcesPage['quotes'] as $index => $item): ?>
                    <article class="result quote-card <?= webQuoteStanzaClass($item['text']) ?>">
                        <blockquote><a href="<?= webE($item['path']) ?>"><?= webE(webQuoteDisplayText($item['text'])) ?></a></blockquote>
                        <?php if ($showExcerptAttribution && $item['attribution'] !== ''): ?>
                            <p class="attribution"><?= webE($item['attribution']) ?></p>
                        <?php endif ?>
                        <?php webQuoteSource($excerptCredits[$index], (int) $item['id'], allowDetailsOnly: true); ?>
                    </article>
                <?php endforeach ?>
            </div>
        </div>
    <?php endif ?>
</div>
