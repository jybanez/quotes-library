<a class="<?= webE($playClass) ?> collection-play-button" href="<?= webE($playPath) ?>" data-play-collection
    aria-label="<?= webE($playLabel ?? 'Play collection') ?>" title="<?= webE($playLabel ?? 'Play collection') ?>" aria-haspopup="dialog"
    <?php if ($playTrack !== null): ?>data-collection-start-track="<?= webE($playTrack) ?>"<?php endif ?>>
    <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="currentColor">
        <path d="M9 5.8a1 1 0 0 0-1.5.9v10.6a1 1 0 0 0 1.5.9l8.5-5.3a1 1 0 0 0 0-1.8z"/>
    </svg>
</a>
