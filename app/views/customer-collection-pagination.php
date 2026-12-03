<?php if ($customerPage > 1 || count($rows) > 20): ?>
    <nav class="customer-pagination" aria-label="Collection pages">
        <?php if ($customerPage > 1): ?><a href="<?= e($searchPath . '&page=' . ($customerPage - 1)) ?>">Previous</a><?php endif ?>
        <?php if (count($rows) > 20 && $customerPage < 1000): ?><a href="<?= e($searchPath . '&page=' . ($customerPage + 1)) ?>">Next</a><?php endif ?>
    </nav>
<?php endif ?>
