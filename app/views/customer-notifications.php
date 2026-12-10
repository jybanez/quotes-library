<?php
$feedPath = $current['path'] . ($unreadOnly ? '&filter=unread' : '');
$days = [];
foreach (array_slice($customerRows, 0, 20) as $notice) {
    $date = new DateTimeImmutable($notice['created_at'], new DateTimeZone('UTC'));
    $days[$date->format('Y-m-d')][] = [$notice, $date];
}
?>
<div class="customer-notification-toolbar">
    <nav aria-label="Filter notifications">
        <a href="<?= e($current['path']) ?>"<?= !$unreadOnly ? ' aria-current="page"' : '' ?>>All</a>
        <a href="<?= e($current['path'] . '&filter=unread') ?>"<?= $unreadOnly ? ' aria-current="page"' : '' ?>>Unread</a>
    </nav>
    <form method="post" action="<?= e($feedPath) ?>">
        <input type="hidden" name="intent" value="mark-read">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <button type="submit"<?= $unread ? '' : ' disabled' ?>>Mark all as read</button>
    </form>
</div>
<?php if (!$days): ?>
    <p class="customer-card"><?= $unreadOnly ? 'No unread notifications.' : 'You have no notifications yet.' ?></p>
<?php else: ?>
<div data-notification-timeline hidden></div>
<div data-notification-fallback>
<?php foreach ($days as $entries): ?>
    <section class="customer-notification-day">
        <h2><?= $entries[0][1]->format('M j, Y') ?></h2>
        <ul class="customer-notification-feed">
            <?php foreach ($entries as [$notice, $date]): ?>
                <?php
                $collectionLabel = $notice['own_collection'] ? 'your collection.' : 'a collection you follow.';
                $campaignNotice = $notice['campaign_id'] !== null;
                $claimNotice = $notice['kind'] === 'complimentary_campaign';
                [$action, $label, $icon] = match ($notice['kind']) {
                    'quote_reaction' => ['reacted to a quote you liked or reflected on.', 'View quote', 'actions.heart-filled'],
                    'reflection_like' => ['liked your reflection.', 'View reflection', 'actions.heart'],
                    'reflection_reply' => [$notice['own_reflection'] ? 'replied to your reflection.' : 'replied to a reflection.', 'View reply', 'comms.message'],
                    'collection_like' => ['liked ' . $collectionLabel, 'View collection', 'actions.heart'],
                    'collection_comment' => ['commented on ' . $collectionLabel, 'View comment', 'comms.message'],
                    'collection_quote_added' => ['added a quote to ' . $collectionLabel, 'View collection', 'actions.add'],
                    'complimentary_campaign' => ['You’re eligible for complimentary access.', 'Claim access', 'actions.add'],
                    'discount_campaign' => ['You’re eligible for a subscription discount.', 'View offer', 'actions.add'],
                };
                $isUnread = $notice['read_at'] === null;
                ?>
                <li class="customer-notification" data-notification-id="<?= e((string) $notice['notification_id']) ?>"<?= $isUnread ? ' data-unread' : '' ?>>
                    <span class="customer-notification-icon" data-notification-icon="<?= e($icon) ?>" aria-hidden="true"></span>
                    <div>
                        <p data-notification-title><?php if (!$campaignNotice): ?><strong><?= e(trim($notice['actor'] ?? '') ?: 'A reader') ?></strong> <?php endif ?><?= e($action) ?></p>
                        <p class="customer-notification-context">
                            <?php if ($campaignNotice): ?>
                                <?= e($notice['campaign_label']) ?><?php if ($claimNotice): ?> · <?= (int) $notice['campaign_months'] ?> <?= (int) $notice['campaign_months'] === 1 ? 'month' : 'months' ?><?php endif ?>
                            <?php elseif ($notice['collection_name'] !== null): ?>
                                <?= e($notice['collection_name']) ?>
                            <?php else: ?>
                                <?= webE(webQuoteDisplayText(mb_strimwidth($notice['exact_text'], 0, 145, '…'))) ?> · <?= webE($notice['author']) ?>
                            <?php endif ?>
                        </p>
                        <?php if ($claimNotice): ?>
                            <a class="customer-notification-destination" href="<?= e(customerNotificationTarget($notice)) ?>"
                                data-complimentary-claim data-claim-notification="<?= (int) $notice['notification_id'] ?>"><?= e($label) ?></a>
                        <?php elseif ($isUnread): ?>
                            <form method="post" action="<?= e($feedPath) ?>">
                                <input type="hidden" name="intent" value="open-notification">
                                <input type="hidden" name="notification_id" value="<?= e((string) $notice['notification_id']) ?>">
                                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                                <button type="submit" class="customer-notification-destination"><?= e($label) ?></button>
                            </form>
                        <?php else: ?>
                            <a class="customer-notification-destination" href="<?= e(customerNotificationTarget($notice)) ?>"><?= e($label) ?></a>
                        <?php endif ?>
                    </div>
                    <div class="customer-notification-when">
                        <?php if ($isUnread): ?><span class="customer-notification-dot" aria-hidden="true"></span><span class="customer-sr">Unread</span><?php endif ?>
                        <time datetime="<?= e($date->format(DATE_ATOM)) ?>"><?= $date->format('g:i A') ?> UTC</time>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
    </section>
<?php endforeach ?>
</div>
<?php endif ?>
