<?php
$quotePath = webQuotePath($row['id']);
$thread = 'my-reflection-replies-' . $row['reflection_id'];
$likes = (int) $row['like_count'];
$replies = (int) $row['reply_count'];
?>
<li class="customer-card customer-reflection-card" data-reflection-id="<?= e($row['reflection_id']) ?>"
    data-engagement-path="<?= e($quotePath . '/engagement') ?>" data-reflection-draft="<?= e($row['body']) ?>"
    data-reflection-version="<?= e(reflectionVersion($row['created_at'], $row['body'])) ?>">
    <div class="customer-reflection-meta">
        <time datetime="<?= $date->format('Y-m-d') ?>"><?= $date->format('M j, Y') ?></time>
        <span class="customer-count">Published</span>
        <?= webReflectionMenuButton() ?>
    </div>
    <div class="customer-reflection reflection-text"><?= webReflectionText($row['body']) ?></div>
    <div class="customer-reflection-context">
        <blockquote><?= webQuoteDisplayText(mb_strimwidth($row['exact_text'], 0, 210, '…')) ?></blockquote>
        <div class="customer-reflection-meta">
            <span><?= webE($row['author']) ?></span>
            <a href="<?= e($quotePath) ?>">View quote</a>
        </div>
    </div>
    <?php if ($likes || $replies): ?>
        <div class="customer-reflection-activity">
            <?php if ($likes): ?><span><?= number_format($likes) ?> <?= $likes === 1 ? 'like' : 'likes' ?></span><?php endif ?>
            <button type="button" class="button" data-reflection-thread data-count="<?= $replies ?>" data-show-empty-thread
                aria-expanded="false" aria-controls="<?= e($thread) ?>"><?= $replies ? number_format($replies) . ($replies === 1 ? ' reply' : ' replies') : 'View replies' ?></button>
        </div>
        <?= webReflectionThreadPanel($thread, true, replyInside: true) ?>
    <?php endif ?>
</li>
