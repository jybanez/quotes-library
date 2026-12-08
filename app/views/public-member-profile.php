<?php
$memberName = $memberProfile['display_name'];
$collectionCardProfileUrl = memberProfilePath($memberProfile['handle']);
$avatarUrl = $memberProfile['avatar_url'];
$memberCollections = $memberProfile['collections'];
$pinnedCollection = $memberProfile['pinned_collection'];
if ($pinnedCollection !== null) {
    $memberCollections = array_filter($memberCollections, static fn($card) => $card['url'] !== $pinnedCollection['url']);
}
?>
<div class="wrap page public-member-page">
    <header class="public-member-heading">
        <div class="public-member-avatar">
            <?php if ($avatarUrl !== null && $avatarUrl !== ''): ?>
                <img src="<?= webE($avatarUrl) ?>" width="96" height="96" alt="" decoding="async">
            <?php else: ?>
                <span aria-hidden="true"><?= webE(webInitials($memberName)) ?></span>
            <?php endif ?>
        </div>
        <div>
            <h1 class="page-title"><?= webE($memberName) ?></h1>
            <p class="public-member-handle">@<?= webE($memberProfile['handle']) ?></p>
        </div>
        <?php if ($memberProfile['is_owner'] && ($visitor['role'] ?? null) === 'customer'): ?>
            <button class="ui-button public-member-edit" type="button" data-edit-member-profile>Edit profile</button>
        <?php endif ?>
    </header>
    <?php if (($memberProfile['bio'] ?? '') !== ''): ?>
        <p class="public-member-bio"><?= webE($memberProfile['bio']) ?></p>
    <?php endif ?>
    <?php if ($pinnedCollection !== null): ?>
        <section class="public-collection-section" aria-labelledby="pinned-collection-title">
            <h2 id="pinned-collection-title">Pinned collection</h2>
            <ul class="public-directory-cards">
                <?php $card = $pinnedCollection; require __DIR__ . '/public-directory-card.php'; ?>
            </ul>
        </section>
    <?php endif ?>
    <?php if ($memberCollections !== [] || $pinnedCollection === null || $memberProfile['next'] !== null): ?>
    <section class="public-collection-section" aria-labelledby="member-collections-title">
        <h2 id="member-collections-title">Published collections</h2>
        <?php if ($memberCollections !== []): ?>
            <ul class="public-directory-cards">
                <?php foreach ($memberCollections as $card): require __DIR__ . '/public-directory-card.php'; endforeach ?>
            </ul>
        <?php else: ?>
            <p>No published collections yet.</p>
        <?php endif ?>
        <?php if ($memberProfile['next'] !== null): ?>
            <nav class="actions" aria-label="Published collection pages">
                <a class="ui-button" href="<?= webE($memberProfile['next']) ?>">More published collections</a>
            </nav>
        <?php endif ?>
    </section>
    <?php endif ?>
</div>
