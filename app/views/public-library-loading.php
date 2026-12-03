<?php
$variants = match ($section) {
    'home' => ['lines', 'card', 'grid'],
    'quote', 'author' => ['lines', 'card'],
    'category', 'authors' => ['lines', 'grid'],
};
?>
<div class="wrap library-placeholder library-placeholder--<?= webE($section) ?>" data-library-placeholder>
    <p aria-hidden="true">Loading library content…</p>
    <div aria-hidden="true">
        <?php foreach ($variants as $variant): ?>
            <div class="library-skeleton library-skeleton--<?= webE($variant) ?>" data-library-skeleton="<?= webE($variant) ?>"></div>
        <?php endforeach ?>
    </div>
</div>
<div class="wrap page" data-library-error hidden>
    <section class="empty">
        <h1 class="page-title">Library content could not load</h1>
        <p class="lead" role="alert" data-library-error-message></p>
        <div class="actions">
            <button type="button" class="button primary" data-library-retry>Try again</button>
        </div>
    </section>
</div>

