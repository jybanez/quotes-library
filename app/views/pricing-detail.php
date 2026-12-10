<?php
$story = match ($pricingDetail) {
    'free' => [
        'headline' => 'A few words to get you through the day.',
        'intro' => 'Keep the quote slideshow beside your notes as you study or work. Add background music when you want it, or open the mini player in a supported browser.',
        'image' => 'free-study',
        'alt' => 'A student writing at a lamp-lit desk with an open laptop.',
        'features' => [
            'Read at your own pace' => 'Let the slideshow rotate, pause on a quote, or open its details to see the source.',
            'Choose sound or a mini player' => 'Music starts when you play a track. Keep the slideshow nearby with the mini player where supported.',
            'Pass a line along' => 'Open a quote and copy or share its link with a friend.',
        ],
    ],
    'plus' => [
        'headline' => 'For the days you don’t quite know what to say.',
        'intro' => 'A friend’s had a hard week. Gather a few lines they can return to, play the collection with music, and share its published link in a note of your own.',
        'image' => 'plus-friend',
        'alt' => 'A person at a kitchen table looking at their phone beside a mug and notebook.',
        'features' => [
            'Gather a few lines' => 'Save quotes to a collection and arrange them in the order you want them to be read.',
            'Play it with music' => 'Play your collection as a slideshow with its own selection of tracks.',
            'Send it with a note' => 'Publish the collection, copy its public link, and add it to a personal message.',
        ],
    ],
    'pro' => [
        'headline' => 'Make something worth keeping.',
        'intro' => 'Design a branded quote card in Create Quote Card, download it as a PNG, then print it at home or through a print shop.',
        'image' => 'pro-printed-cards',
        'alt' => 'A printed Studio North quote card beside a kraft envelope and a stack of matching cards.',
    ],
};
$plan = $detailId;
$label = $title;
$state = $pricingPlanState($plan === null ? null : (string) $plan);
$comparePath = '/pricing/' . ($pricingCountry === '' ? '' : '?country=' . rawurlencode($pricingCountry));
$isPro = $pricingDetail === 'pro';
?>
<div class="plan-detail" data-pricing-page <?php require __DIR__ . '/pricing-checkout-attributes.php'; ?>>
    <div class="wrap plan-detail-nav">
        <a href="<?= webE($comparePath) ?>">Compare plans</a>
    </div>
    <section class="plan-detail-hero" aria-labelledby="plan-title">
        <div class="wrap plan-detail-layout<?= $isPro ? ' plan-detail-layout--pro' : '' ?>">
            <div class="plan-detail-intro">
                <p class="plan-detail-name"><?= webE($label) ?></p>
                <h1 id="plan-title"><?= webE($story['headline']) ?></h1>
                <p class="plan-detail-lead"><?= webE($story['intro']) ?></p>
                <div class="plan-detail-actions">
                    <?php if (isset($prices[$plan])): ?>
                        <p class="pricing-price"><?= webE($prices[$plan]) ?><?php if ($cadences[$plan] !== ''): ?><span><?= webE($cadences[$plan]) ?></span><?php endif ?></p>
                    <?php endif ?>
                    <?php if ($sandboxPricing): ?><p class="plan-detail-test">Test mode. Prices are for Paddle Sandbox.</p><?php endif ?>
                    <?php if ($pricingDetail === 'free'): ?>
                        <a class="ui-button ui-button-primary" href="/#main">Try the free slideshow</a>
                    <?php endif ?>
                    <?php if (isset($purchasePaths[$plan]) && $pricingCustomerId !== null && !commerceUsesDefaultPlan($currentPlan)): ?>
                        <link rel="stylesheet" href="/assets/sandbox-upgrade.css?v=1">
                        <script type="module" src="/assets/sandbox-upgrade.js?v=0.21.343-navbar"></script>
                    <?php endif ?>
                    <?php if ($pricingDetail !== 'free' && (isset($pricingSandbox) || isset($pricingLive))): ?>
                        <label>Member discount code (optional) <input class="ui-input" data-member-discount maxlength="32" autocomplete="off"></label>
                    <?php endif ?>
                    <?php require __DIR__ . '/pricing-plan-actions.php'; ?>
                    <?php if ($pricingCustomerId !== null && $pricingDetail !== 'free' && !isset($purchasePaths[$plan])): ?>
                        <a class="ui-button" href="<?= webE($billingPath) ?>">View billing</a>
                    <?php endif ?>
                </div>
            </div>
            <div class="plan-detail-media">
                <figure class="plan-detail-photo">
                    <picture>
                        <source media="(max-width: 690px)" srcset="/assets/plan-details/<?= webE($story['image']) ?>-mobile.webp"
                            width="<?= $isPro ? 960 : 900 ?>" height="<?= $isPro ? 672 : 720 ?>">
                        <img src="/assets/plan-details/<?= webE($story['image']) ?>-desktop.webp"
                            width="<?= $isPro ? 1320 : 1440 ?>" height="<?= $isPro ? 990 : 960 ?>"
                            alt="<?= webE($story['alt']) ?>" fetchpriority="high" decoding="async">
                    </picture>
                    <?php if ($pricingDetail === 'free'): ?>
                        <figcaption class="plan-detail-example plan-detail-example--mini">
                            <span>Mini player example</span>
                            <blockquote>“A small practice makes room for a larger change.”</blockquote>
                            <small>Mara Vale · Illustrative quote</small>
                        </figcaption>
                    <?php elseif ($pricingDetail === 'plus'): ?>
                        <figcaption class="plan-detail-example">
                            <strong>For the hard days</strong>
                            <small>Example collection · 3 quotes · Play with music</small>
                            <p>“I thought these might help a little. I’m here.”</p>
                        </figcaption>
                    <?php else: ?>
                        <figcaption>Illustrative print using the downloaded card artwork.</figcaption>
                    <?php endif ?>
                </figure>
                <?php if ($isPro): ?>
                    <figure class="plan-detail-editor">
                        <img src="/assets/plan-details/pro-create-quote-card-editor.webp" width="1200" height="866"
                            alt="Create Quote Card editor showing Studio North branding, the matching quote card, and the download button."
                            decoding="async">
                        <figcaption>Design and download the card in Create Quote Card.</figcaption>
                    </figure>
                <?php endif ?>
            </div>
        </div>
    </section>
    <?php if ($isPro): ?>
        <section class="wrap plan-detail-journal" aria-labelledby="plan-journal-title">
            <div>
                <h2 id="plan-journal-title">Give an offline journal a writing prompt</h2>
                <p>In this illustrative integration, a journaling app uses the Quotes Library API to download a published offline diary pack for the exact supported country, language, and use. Readers can then see a quote and its attribution as a writing prompt while offline.</p>
                <a class="ui-button" href="/api-manual/">Explore the API</a>
            </div>
            <ol>
                <li>The app’s server verifies the signed release manifest and downloads the published pack for that scope.</li>
                <li>The journal keeps the verified pack on the device and shows a quote with its source alongside the reader’s reflection.</li>
                <li>When connected, the app refreshes and applies signed catalog notices for the same scope.</li>
            </ol>
        </section>
    <?php else: ?>
        <section class="wrap plan-detail-features" aria-label="Ways to use <?= webE($label) ?>">
            <?php foreach ($story['features'] as $heading => $description): ?>
                <article>
                    <h2><?= webE($heading) ?></h2>
                    <p><?= webE($description) ?></p>
                </article>
            <?php endforeach ?>
        </section>
    <?php endif ?>
</div>
