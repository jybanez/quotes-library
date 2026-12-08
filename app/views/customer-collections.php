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
            <div class="customer-collection-heading-copy">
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
        <header class="customer-heading customer-collection-library-title"><h1>Collections</h1></header>
        <?php if (!empty($collectionPage['deletedNotice'])): ?>
            <p role="status" class="customer-byline">Collection deleted.</p>
        <?php endif ?>
        <section class="customer-collection-library-section" aria-labelledby="my-collections-heading">
            <header class="customer-collection-section-heading">
                <h2 id="my-collections-heading">My Collections</h2>
                <?php if ($canCreateCollections): ?>
                    <button class="ui-button ui-button-primary" type="button" data-collection-create disabled>New collection</button>
                <?php endif ?>
            </header>
            <?php if (!$canCreateCollections): ?>
                <div class="customer-card customer-collection-create-prompt">
                    <button type="button" class="ui-button" data-collection-create-upgrade disabled>New collection</button>
                    <span class="customer-count">Plus / Pro</span>
                </div>
            <?php elseif ($rows): ?>
            <ul class="customer-list customer-collection-grid">
                <?php foreach (array_slice($rows, 0, 20) as $row): ?>
                    <?php $rowPath = customerCollectionPath((int) $row['id']); $coverUrl = customerCollectionCover($row); ?>
                    <li class="customer-card customer-collection-library-card">
                        <div class="customer-collection-card-cover" aria-hidden="true">
                            <?php if ($coverUrl !== null): ?><img src="<?= e($coverUrl) ?>" alt="" loading="lazy" decoding="async"><?php endif ?>
                        </div>
                        <div class="customer-collection-card-body">
                            <div class="customer-collection-card-copy">
                                <h3><a class="customer-collection-card-link" href="<?= e($rowPath) ?>"><?= e($row['name']) ?></a></h3>
                                <p class="customer-byline"><span><?= $row['public_token'] === null ? 'Private' : 'Published' ?></span>
                                    <span><?= e(collectionQuoteCount((int) $row['quote_count'])) ?></span></p>
                            </div>
                            <div class="customer-collection-card-actions">
                                <?php if ((int) $row['quote_count'] > 0):
                                    $playClass = 'ui-button ui-button-primary';
                                    $playPath = customerCollectionPlayerPath((int) $row['id']);
                                    $playLabel = 'Play collection: ' . $row['name'];
                                    $playTrack = $row['first_track'] === null ? null : customerCollectionTrackUrl((int) $row['first_track'], null);
                                    require __DIR__ . '/collection-play-link.php';
                                endif ?>
                                <a class="ui-button customer-collection-edit" href="<?= e($rowPath . '#edit-collection') ?>"
                                    aria-label="<?= e('Edit collection: ' . $row['name']) ?>" title="Edit collection">
                                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="m16 4 4 4M4 20l4-.8L20 7.2 16.8 4 4.8 16z"/>
                                    </svg>
                                </a>
                            </div>
                        </div>
                        <p class="form-error collection-play-feedback" role="status" data-collection-play-feedback></p>
                    </li>
                <?php endforeach ?>
            </ul>
            <?php else: ?>
                <div data-collection-empty="list"></div>
            <?php endif ?>
            <?php if ($canCreateCollections) require __DIR__ . '/customer-collection-pagination.php'; ?>
        </section>
        <?php require __DIR__ . '/customer-collection-bookmarks.php'; ?>
    <?php endif ?>
</section>
