<section class="home-playback-strip" aria-labelledby="home-playback-title" data-home-playback>
    <div class="wrap">
        <h2 id="home-playback-title">Quote slideshow</h2>
        <p>Keep a little inspiration nearby while you study, work, or do chores.</p>
        <div class="home-playback-actions">
            <button type="button" class="ui-button" data-home-playback-music aria-haspopup="dialog" disabled>
                <?php $playbackIcon = 'music'; require __DIR__ . '/quote-playback-icon.php'; ?>
                <span>Add background music</span>
            </button>
            <button type="button" class="ui-button" data-feature-pip hidden>
                <?php $playbackIcon = 'mini-player'; require __DIR__ . '/quote-playback-icon.php'; ?>
                <span data-mini-player-label>Open mini player</span>
            </button>
            <button type="button" class="ui-button" data-feature-fullscreen hidden>
                <?php $playbackIcon = 'fullscreen'; require __DIR__ . '/quote-playback-icon.php'; ?>
                <span>Watch fullscreen</span>
            </button>
            <?php if (isset($homePlanLabels['free'])): ?>
                <a class="ui-button" href="/pricing/free/">Explore <?= webE($homePlanLabels['free']) ?></a>
            <?php endif ?>
        </div>
    </div>
</section>
