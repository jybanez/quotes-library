<?php if (!$rows): ?><div data-collection-empty="saved"></div><?php endif ?>
<?php if ($rows): ?>
    <p class="customer-sr" id="collection-reorder-help">Drag the grip to reorder. Press Up or Down to move the focused quote, or open the grip menu.</p>
    <ul class="customer-list customer-collection-saved-list" data-collection-order>
        <?php foreach (array_slice($rows, 0, 20) as $index => $quote): ?>
            <li class="customer-collection-row" data-saved-quote="<?= e((string) $quote['id']) ?>">
                <button class="customer-collection-quiet customer-collection-grip" type="button" data-collection-grip
                    <?= $customerPage > 1 || $index > 0 ? 'data-can-move-up' : '' ?>
                    <?= isset($rows[$index + 1]) ? 'data-can-move-down' : '' ?>
                    aria-label="Reorder quote" aria-describedby="collection-reorder-help" title="Reorder quote" disabled></button>
                <div>
                    <?php if ($quote['exact_text'] !== null): ?>
                        <a class="customer-quote-link" href="<?= e(webQuotePath($quote['id'])) ?>"><?= webQuoteDisplayText(mb_strimwidth($quote['exact_text'], 0, 210, '…')) ?></a>
                        <p class="customer-byline"><?= webE($quote['author']) ?></p>
                    <?php else: ?><p>This saved quote is currently unavailable.</p><?php endif ?>
                </div>
                <button class="customer-collection-quiet" type="button" data-collection-remove="<?= e((string) $quote['id']) ?>"
                    aria-label="Remove quote" title="Remove quote" disabled></button>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
<?php require __DIR__ . '/customer-collection-pagination.php'; ?>
