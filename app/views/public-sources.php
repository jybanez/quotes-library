<?php
$sourceCategory = $sourcesPage['category'];
$sourceWork = $sourcesPage['work'];
$sourcePageTitle = $sourceWork['title'] ?? $sourceCategory['label'] ?? 'All Sources';
$sourceQuoteCount = static fn (int $count): string => number_format($count)
    . ($count === 1 ? ' published quote' : ' published quotes');
$isSourceCategoryPage = $sourceCategory !== null && $sourceWork === null;
$workArtwork = $sourceWork['artwork'] ?? null;
$renderArtwork = static function (array $artwork, bool $lazy = false): void {
    ?>
    <img class="sources-work-artwork" src="<?= webE($artwork['path']) ?>" alt="<?= webE($artwork['alt']) ?>"
        width="<?= (int) $artwork['width'] ?>" height="<?= (int) $artwork['height'] ?>"<?= $lazy ? ' loading="lazy"' : '' ?> decoding="async">
    <?php
};
$renderArtworkCredit = static function (array $artwork, bool $inPanel = false): void {
    ?>
    <?php if ($inPanel): ?><h3>Artwork credit</h3><?php endif ?>
    <p class="sources-artwork-credit">
        <?php if (!$inPanel): ?><span>Artwork credit</span><?php endif ?>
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
                <p><?= webE($sourceQuoteCount($sourceWork['quote_count'])) ?></p>
            </div>
            <?php if ($workArtwork): ?>
                <?php $renderArtwork($workArtwork); ?>
            <?php endif ?>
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
                    <?php $artwork = $item['artwork']; ?>
                    <li<?= $artwork ? ' class="sources-work-with-artwork"' : '' ?>>
                        <a class="sources-cover sources-tile<?= $artwork ? ' sources-tile-with-artwork' : '' ?>"
                            data-source-category="<?= webE($sourceCategory['slug']) ?>" href="<?= webE($item['path']) ?>">
                            <?php if ($artwork): ?>
                                <?php $renderArtwork($artwork, lazy: true); ?>
                            <?php endif ?>
                            <div class="sources-tile-copy">
                                <strong><?= webE($item['title']) ?></strong>
                                <span><?= webE($sourceQuoteCount($item['quote_count'])) ?></span>
                            </div>
                        </a>
                        <?php if ($artwork): ?>
                            <?php $renderArtworkCredit($artwork); ?>
                        <?php endif ?>
                    </li>
                <?php endforeach ?>
            </ul>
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
                        $renderArtworkCredit($workArtwork, inPanel: true);
                    }
                }); ?>
            <?php endif ?>
            <div class="list sources-quotes">
                <?php if (!$sourcesPage['quotes']): ?><p>No published quotes from this source yet.</p><?php endif ?>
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
    <?php endif ?>
</div>
