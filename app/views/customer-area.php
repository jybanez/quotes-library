<?php
$current = $customerNavigation[$customerSection] ?? $customerMenu[$customerSection];
$unread = (int) $customerCounts['unread'];
?>
<div class="customer-area">
    <div class="customer-content<?= in_array($customerSection, ['billing', 'media-storage'], true) ? ' customer-content--fixed-heading' : '' ?>">
        <?php if ($customerPageLocked || !in_array($customerSection, ['collections', 'personal-quotes'], true)): ?>
        <header class="customer-heading">
            <h1><?= e($collectionPage['collection']['name'] ?? ($customerSection === 'reflections' ? 'My reflections' : $current['label'])) ?></h1>
            <?php if ($customerSection === 'notifications'): ?><span class="customer-notification-total"><?= number_format($unread) ?> unread</span><?php endif ?>
            <?php if ($customerSection === 'api-keys' && !$customerPageLocked): ?><a href="/api-manual/">API User Manual</a><?php endif ?>
        </header>
        <?php endif ?>
        <?php if ($customerPageLocked): ?>
            <section class="customer-card">
                <p><?= e($current['notice']) ?></p>
                <?php if ($current['plan_path']): ?><a href="<?= e($current['plan_path']) ?>">View <?= e($current['plan']) ?></a><?php endif ?>
            </section>
        <?php elseif ($customerSection === 'dashboard'): ?>
            <div class="customer-summary">
                <?php foreach (['reacted' => 'reacted', 'reflections' => 'reflections', 'notifications' => 'unread'] as $section => $metric): ?>
                    <a class="customer-card customer-shortcut" href="<?= e($customerMenu[$section]['path']) ?>">
                        <strong><?= number_format((int) $customerCounts[$metric]) ?></strong>
                        <span><?= e($metric === 'unread' ? 'Unread notifications' : $customerMenu[$section]['label']) ?></span>
                    </a>
                <?php endforeach ?>
            </div>
            <?php if (isset($customerNavigation['billing']) && commerceUsesDefaultPlan($accountPlan)): ?>
                <p><a href="<?= e($customerNavigation['billing']['path']) ?>">Payment history</a></p>
            <?php endif ?>
        <?php elseif ($customerSection === 'billing'): ?>
            <?php require __DIR__ . '/customer-billing.php'; ?>
        <?php elseif ($customerSection === 'collections'): ?>
            <?php require __DIR__ . '/customer-collections.php'; ?>
        <?php elseif ($customerSection === 'personal-quotes'): ?>
            <section class="personal-quotes-page" data-personal-quotes aria-labelledby="personal-quotes-heading">
                <header class="customer-heading personal-quotes-heading">
                    <h1 id="personal-quotes-heading">Personal Quotes</h1>
                    <p class="customer-byline">Saved quotes are private. You can submit a copy to Wizaya Quotes for review.</p>
                    <button type="button" class="ui-button ui-button-primary" data-personal-quote-add>Add personal quote</button>
                </header>
                <div class="personal-quotes-toolbar">
                    <form data-personal-quote-search role="search">
                        <input class="ui-input" name="q" type="search" maxlength="160"
                            aria-label="Search personal quotes" placeholder="Search personal quotes">
                        <button type="submit" class="ui-button">Search</button>
                    </form>
                    <button type="button" class="ui-button ui-button-borderless" data-personal-author-manage>Manage authors</button>
                </div>
                <p role="status" data-personal-quote-status></p>
                <div class="customer-card personal-quotes-empty" data-personal-quote-empty role="status" hidden>
                    <h2></h2>
                    <p>Save a quote, its attribution, and any private notes you want to keep.</p>
                    <button type="button" class="ui-button ui-button-borderless" data-personal-quote-clear hidden>Clear search</button>
                </div>
                <div class="saved-card-list" data-personal-quote-list></div>
                <button type="button" class="ui-button" data-personal-quote-more hidden>Load more</button>
            </section>
        <?php elseif ($customerSection === 'quote-cards'): ?>
            <section data-saved-quote-cards aria-label="Saved Quote Cards">
                <p class="customer-byline">Your saved designs are private.</p>
                <p role="status" data-quote-image-status></p>
                <p class="customer-card" data-saved-card-empty hidden>No saved designs yet. <a href="/library">Find a quote to make a card</a>.</p>
                <div class="saved-card-list" data-saved-card-list></div>
                <button type="button" class="ui-button" data-saved-card-more hidden>Load more</button>
            </section>
        <?php elseif ($customerSection === 'media-storage'): ?>
            <div class="customer-media-layout" data-customer-media>
            <section class="customer-card customer-media" aria-label="Media storage usage" data-media-summary>
                <p class="customer-byline"><?= e(customerPlanLabel($accountPlan, $customerId)) ?> plan</p>
                <p><strong data-media-value="total" role="status"><?= e($mediaStorage['labels']['total']) ?></strong></p>
                <?php if ($mediaStorage['limitBytes'] > 0): ?>
                    <progress aria-label="Media storage used" max="<?= $mediaStorage['limitBytes'] ?>"
                        value="<?= min($mediaStorage['usedBytes'], $mediaStorage['limitBytes']) ?>"></progress>
                <?php endif ?>
                <button type="button" class="ui-button ui-button-borderless customer-media-filter" data-media-filter="" aria-pressed="true">All files</button>
                <dl>
                    <?php foreach (['backgrounds' => ['Background Images', 'background'], 'videos' => ['Background videos', 'video'], 'icons' => ['Brand icons', 'icon'],
                        'music' => ['Background music', 'music'], 'fonts' => ['Quote Card fonts', 'font']] as $key => [$label, $kind]): ?>
                        <dt><button type="button" class="ui-button ui-button-borderless customer-media-filter"
                            data-media-filter="<?= e($kind) ?>" aria-pressed="false"><?= e($label) ?></button></dt>
                        <dd data-media-value="<?= e($key) ?>"><?= e($mediaStorage['labels'][$key]) ?></dd>
                    <?php endforeach ?>
                </dl>
                <?php if (isset(customerSandboxPurchasePaths($accountPlan, $customerId)['@storage'])): ?>
                    <button class="ui-button ui-button-primary" type="button" data-media-buy-storage
                        data-plan="<?= e($accountPlan) ?>" data-storage-offers="<?= e(jsonValue(array_values(array_map(
                            static fn(array $offer): array => array_intersect_key($offer, array_flip(['id', 'gb', 'price', 'maximum'])),
                            sandboxStorageOffers($accountPlan, customerSandboxPlanOfferId($customerId)))))) ?>">Add More Storage</button>
                    <p role="status" data-media-purchase-status></p>
                <?php endif ?>
            </section>
            <section class="customer-card customer-media-files" aria-labelledby="customer-media-files-title" data-media-files>
                <h2 id="customer-media-files-title">Stored files</h2>
                <div data-media-grid></div>
                <p role="status" data-media-feedback>Loading stored files…</p>
                <button type="button" class="ui-button" data-media-retry hidden>Retry loading files</button>
                <div data-media-more aria-hidden="true"></div>
            </section>
            </div>
        <?php elseif ($customerSection === 'api-keys'): ?>
            <section class="panel customer-card customer-key-panel">
                <form id="key-create" class="office-form">
                    <label>Key label<input name="label" required maxlength="100" autocomplete="off"></label>
                    <label>Expiry date (optional, UTC)<input name="expires_on" type="date"></label>
                    <p class="form-error" role="alert"></p>
                    <button class="primary" disabled>Create API key</button>
                </form>
                <h2>Your keys</h2>
                <p id="key-feedback" aria-live="polite"></p>
                <div id="key-list" class="report-scroll"></div>
            </section>
        <?php else: ?>
            <?php if ($customerSection === 'notifications'): ?>
                <?php require __DIR__ . '/customer-notifications.php'; ?>
            <?php elseif ($customerRows): ?>
                <?php if ($customerSection === 'reflections'): ?>
                    <p class="customer-reflection-feedback" data-reflection-feedback role="status" tabindex="-1"></p>
                    <?php $inlineReflectionEditor = true; require __DIR__ . '/reflection-editor.php'; ?>
                    <p class="customer-card" data-empty-reflections hidden>Your reflections will appear here.</p>
                <?php endif ?>
                <ul class="customer-list"<?= $customerSection === 'reflections' ? ' data-my-reflections' : '' ?>>
                    <?php foreach (array_slice($customerRows, 0, 20) as $row): ?>
                        <?php $date = $row['created_at'] === null ? null : new DateTimeImmutable($row['created_at'], new DateTimeZone('UTC')); ?>
                        <?php if ($customerSection === 'reflections'): ?>
                            <?php require __DIR__ . '/customer-reflection.php'; ?>
                            <?php continue; ?>
                        <?php endif ?>
                        <li class="customer-card">
                            <?php $target = webQuotePath($row['id']); ?>
                            <a class="customer-quote-link" href="<?= e($target) ?>"><?= e(mb_strimwidth($row['exact_text'], 0, 210, '…')) ?></a>
                            <div class="customer-byline"><?= webE($row['author']) ?>
                                <?php if ($date): ?><span aria-hidden="true">·</span> <time datetime="<?= $date->format('Y-m-d') ?>"><?= $date->format('M j, Y') ?></time><?php endif ?>
                            </div>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php else: ?>
                <p class="customer-card"><?= match ($customerSection) {
                    'reacted' => 'Quotes you react to will appear here.',
                    'reflections' => 'Your reflections will appear here.',
                } ?></p>
            <?php endif ?>
            <?php if ($customerPage > 1 || count($customerRows) > 20): ?>
                <?php $paginationPath = $current['path'] . ($unreadOnly ? '&filter=unread' : ''); ?>
                <nav class="customer-pagination" aria-label="Activity pages">
                    <?php if ($customerPage > 1): ?><a href="<?= e($paginationPath . '&page=' . ($customerPage - 1)) ?>">Previous</a><?php endif ?>
                    <?php if (count($customerRows) > 20 && $customerPage < 1000): ?><a href="<?= e($paginationPath . '&page=' . ($customerPage + 1)) ?>">Next</a><?php endif ?>
                </nav>
            <?php endif ?>
        <?php endif ?>
    </div>
</div>
