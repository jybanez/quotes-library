<section class="customer-collection-library-section" data-customer-collection-bookmarks aria-labelledby="bookmarked-collections-heading">
    <h2 id="bookmarked-collections-heading" tabindex="-1">Bookmarked Collections</h2>
    <p data-bookmark-list-status role="status">Loading bookmarked collections…</p>
    <p class="customer-card" data-bookmark-empty hidden>No bookmarked collections yet. <a href="/collections/">Browse published collections</a>.</p>
    <ul class="customer-list customer-collection-grid" data-bookmark-list></ul>
    <button class="ui-button" type="button" data-bookmark-more hidden>Load more</button>
    <template data-bookmark-template>
        <li class="customer-card customer-collection-library-card">
            <div class="customer-collection-card-cover" aria-hidden="true"><img alt="" loading="lazy" decoding="async" hidden></div>
            <div class="customer-collection-card-body">
                <div class="customer-collection-card-copy">
                    <h3><a class="customer-collection-card-link"></a></h3>
                    <p class="customer-byline" data-bookmark-meta><span data-bookmark-owner></span><span data-bookmark-count></span></p>
                </div>
                <div class="customer-collection-card-actions">
                    <?php $playClass = 'ui-button ui-button-primary'; $playPath = ''; $playTrack = null;
                        require __DIR__ . '/collection-play-link.php'; ?>
                    <button class="ui-button ui-button-primary" type="button" data-bookmark-remove>
                        <?php require __DIR__ . '/collection-bookmark-icon.php'; ?>
                    </button>
                </div>
            </div>
            <p class="form-error collection-play-feedback" role="status" data-collection-play-feedback></p>
        </li>
    </template>
</section>
