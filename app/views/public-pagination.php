<?php if ($page > 1 || count($rows) > 12): ?>
<?php
$paginationFilters = $shuffle === null ? [] : ['shuffle' => $shuffle];
if (isset($authorLetter)) {
    $paginationFilters['letter'] = $authorLetter;
}
$paginationSuffix = $paginationFilters ? '&' . http_build_query($paginationFilters) : '';
?>
<nav class="actions" aria-label="Results pages"<?= $section === 'category' ? ' data-category-navigation="page"' : '' ?>>
    <?php if ($page > 1): ?><a class="button" href="?page=<?= $page - 1 ?><?= webE($paginationSuffix) ?>"<?= $shuffle !== null ? ' rel="nofollow"' : '' ?>>Previous page</a><?php endif ?>
    <?php if (count($rows) > 12): ?><a class="button" href="?page=<?= $page + 1 ?><?= webE($paginationSuffix) ?>"<?= $shuffle !== null ? ' rel="nofollow"' : '' ?>>Next page</a><?php endif ?>
</nav>
<?php endif ?>
