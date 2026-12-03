<?php if ($playbackIcon === 'music'): ?>
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M9 18V5l11-2v13M9 9l11-2"/>
        <ellipse cx="6" cy="18" rx="3" ry="2.5"/>
        <ellipse cx="17" cy="16" rx="3" ry="2.5"/>
    </svg>
<?php elseif ($playbackIcon === 'mini-player'): ?>
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="2.5" y="4.5" width="19" height="15" rx="2"/>
        <rect x="12" y="11" width="7" height="5.5" rx="1"/>
    </svg>
<?php elseif ($playbackIcon === 'fullscreen'): ?>
    <span class="feature-fullscreen-icon" aria-hidden="true"><span></span><span></span><span></span><span></span></span>
<?php endif ?>
