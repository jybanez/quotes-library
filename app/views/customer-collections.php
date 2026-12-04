<?php
$collection = $collectionPage['collection'];
$rows = $collectionPage['rows'];
$path = customerCollectionPath($collection === null ? null : (int) $collection['id']);
$searchPath = $path;
require_once dirname(__DIR__) . '/drive-music-import.php';
$driveCover = $collection !== null && driveMusicImportConfigForUser($user ?? null) !== null;
?>
<section data-customer-collections data-collection-path="<?= e($path) ?>" data-page="<?= $customerPage ?>"<?= $driveCover ? ' data-drive-cover-import' : '' ?>>
    <?php if ($collectionPage['errorMessage'] !== ''): ?><p class="form-error" role="alert"><?= e($collectionPage['errorMessage']) ?></p><?php endif ?>
    <?php if ($collection): ?>
        <a class="customer-collections-back" href="<?= e(customerCollectionPath()) ?>">‹ All collections</a>
        <header class="customer-heading customer-collection-heading customer-collection-detail-heading collection-cover collection-cover-heading">
            <?php $coverUrl = $collection['cover_url'] ?? null; require __DIR__ . '/collection-cover.php'; ?>
            <div>
                <div class="customer-collection-title">
                    <h1 data-collection-title><?= e($collection['name']) ?></h1>
                    <div data-collection-rename></div>
                </div>
                <div class="customer-collection-meta">
                    <?php $visibility = $collection['visibility'] ?? 'private'; ?>
                    <span class="customer-count" data-collection-visibility="<?= e($visibility) ?>"><?= $visibility === 'public' ? 'Published' : 'Unpublished' ?></span>
                    <p class="customer-byline" data-collection-count aria-live="polite"><?= e(collectionQuoteCount((int) $collection['quote_count'])) ?></p>
                </div>
            </div>
            <div class="customer-collection-actions">
                <?php
                $playClass = 'ui-button';
                $playPath = customerCollectionPlayerPath((int) $collection['id']);
                $playTrack = customerCollectionStartTrack((int) $collection['id']);
                require __DIR__ . '/collection-play-link.php';
                ?>
                <button class="primary" type="button" data-collection-picker disabled>Add quotes</button>
                <?php if (isset($collection['visibility'])): ?>
                    <button class="customer-collection-quiet customer-collection-menu" type="button"
                        data-collection-menu data-visibility="<?= e($collection['visibility']) ?>"
                        data-public-url="<?= e($collection['public_url'] ?? '') ?>" aria-label="Collection actions" hidden></button>
                <?php endif ?>
            </div>
            <p class="form-error collection-play-feedback" role="status" data-collection-play-feedback></p>
        </header>
        <p class="customer-collection-description" data-collection-description<?= ($collection['description'] ?? '') === '' ? ' hidden' : '' ?>><?= e($collection['description'] ?? '') ?></p>
        <div class="customer-collection-feedback">
            <p role="status" data-collection-status></p>
            <button class="customer-collection-quiet" type="button" data-collection-undo hidden>Undo</button>
        </div>
        <section class="customer-collections-section" aria-label="Saved quotes">
            <div data-collection-saved><?php require __DIR__ . '/customer-collection-saved.php'; ?></div>
        </section>
    <?php else: ?>
        <header class="customer-heading customer-collection-heading">
            <h1>Collections</h1>
            <button class="primary" type="button" data-collection-create disabled>New collection</button>
        </header>
        <?php if (!empty($collectionPage['deletedNotice'])): ?>
            <p role="status" class="customer-byline">Collection deleted.</p>
        <?php endif ?>
        <?php if ($rows): ?>
            <ul class="customer-list">
                <?php foreach (array_slice($rows, 0, 20) as $row): ?>
                    <li class="customer-card customer-collection-list-card collection-cover">
                        <?php $coverUrl = customerCollectionCover($row); require __DIR__ . '/collection-cover.php'; ?>
                        <a class="customer-collection-link" href="<?= e(customerCollectionPath((int) $row['id'])) ?>">
                            <h2><?= e($row['name']) ?></h2>
                            <span class="customer-byline"><?= e(collectionQuoteCount((int) $row['quote_count'])) ?></span>
                        </a>
                        <?php
                        $playClass = 'ui-button ui-button-borderless';
                        $playPath = customerCollectionPlayerPath((int) $row['id']);
                        $playLabel = 'Play collection: ' . $row['name'];
                        $playTrack = $row['first_track'] === null ? null : customerCollectionTrackUrl((int) $row['first_track'], null);
                        require __DIR__ . '/collection-play-link.php';
                        ?>
                        <p class="form-error collection-play-feedback" role="status" data-collection-play-feedback></p>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php else: ?>
            <div data-collection-empty="list"></div>
        <?php endif ?>
        <?php require __DIR__ . '/customer-collection-pagination.php'; ?>
    <?php endif ?>
</section>
