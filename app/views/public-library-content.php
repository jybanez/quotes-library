<?php if ($section === 'collection'): ?>
    <div class="wrap page">
        <header class="collection-playback-heading collection-cover collection-cover-heading public-collection-title-card">
            <?php $coverUrl = $collection['cover_url']; require __DIR__ . '/collection-cover.php'; ?>
            <h1 class="page-title collection-title"><?= webE($title) ?></h1>
            <?php
            $playClass = 'button primary';
            $playPath = $collectionPath . '/play';
            $playTrack = $collection['start_track'];
            require __DIR__ . '/collection-play-link.php';
            ?>
            <p class="status collection-play-feedback" role="status" data-collection-play-feedback></p>
            <?php $collectionLike = $collection; $collectionDetailActions = true; require __DIR__ . '/public-collection-like.php'; ?>
            <?php if (($collection['description'] ?? '') !== ''): ?>
                <p class="public-collection-description"><?= webE($collection['description']) ?></p>
            <?php endif ?>
        </header>
        <div class="public-collection-content">
            <div class="public-collection-quotes">
                <?php if ($collection['rows']): ?>
                    <div class="list">
                        <?php foreach ($collection['rows'] as $quote): ?>
                            <article class="result quote-card <?= webQuoteStanzaClass($quote['exact_text']) ?>">
                                <blockquote><a href="<?= webE(webQuotePath($quote['id'])) ?>"><?= webE(webQuoteDisplayText($quote['exact_text'])) ?></a></blockquote>
                                <p class="attribution"><?= webE($quote['author']) ?></p>
                            </article>
                        <?php endforeach ?>
                    </div>
                <?php else: ?>
                    <p>No public quotes to show.</p>
                <?php endif ?>
                <?php if ($page > 1 || $collection['next']): ?>
                    <nav class="actions" aria-label="Results pages">
                        <?php if ($page > 1): ?><a class="button" href="<?= webE($collectionPath) ?>?page=<?= $page - 1 ?>">Previous page</a><?php endif ?>
                        <?php if ($collection['next'] && $page < 1000): ?><a class="button" href="<?= webE($collectionPath) ?>?page=<?= $page + 1 ?>">Next page</a><?php endif ?>
                    </nav>
                <?php endif ?>
            </div>
            <?php $collectionComments = $collection['comments']; require __DIR__ . '/public-collection-comments.php'; ?>
        </div>
    </div>
<?php elseif ($section === 'member-profile'): ?>
    <?php require __DIR__ . '/public-member-profile.php'; ?>
<?php elseif ($section === 'public-collections'): ?>
    <?php require __DIR__ . '/public-collections-directory.php'; ?>
<?php elseif ($section === 'sources-portrait'): ?>
    <div class="wrap page sources-directory">
        <nav class="crumb sources-breadcrumb" aria-label="Sources breadcrumb">
            <a href="<?= webE(webSourcesPath()) ?>">All Sources</a><span aria-hidden="true">/</span>
            <span aria-current="page">Portrait source</span>
        </nav>
        <header class="sources-heading">
            <h1 class="page-title"><?= webE($title) ?></h1>
            <p><a class="text-link" href="<?= webE(webAuthorPath($authorId, $portraitAuthor)) ?>"><?= webE($portraitAuthor) ?>’s author profile</a></p>
        </header>
        <?php webSourceCreditsPanel(static function () use ($profile): void { webPortraitCredit($profile, false); }); ?>
    </div>
<?php elseif (in_array($section, ['sources', 'sources-category', 'sources-work'], true)): ?>
    <?php require __DIR__ . '/public-sources.php'; ?>
<?php elseif ($section === 'pricing'): ?>
    <?php require __DIR__ . '/customer-pricing.php'; ?>
<?php elseif ($section === 'pricing-detail'): ?>
    <?php require __DIR__ . '/pricing-detail.php'; ?>
<?php elseif ($section === 'about'): ?>
    <div class="wrap page">
        <header class="api-manual-heading">
            <h1 class="page-title"><?= webE($title) ?></h1>
        </header>
        <article class="manual-content" aria-label="About Quotes Library">
            <p>I started Quotes Library, part of <strong>The Lyken Initiative</strong>, with someone in mind who is alone with their thoughts. Maybe something they counted on has fallen through, or they’re worried they’ve let someone down. I wanted them to have a place to read or listen to a few words that might help them get through that moment.</p>

            <h2>Remembering Lyken</h2>
            <div class="about-remembrance">
                <figure class="about-portrait">
                    <div class="about-portrait-frame">
                        <img src="/assets/lyken-adam.png" width="1254" height="1254" alt="Lyken Adam smiling" decoding="async">
                    </div>
                    <figcaption>Lyken Adam, age 19</figcaption>
                </figure>
                <div>
                    <p>My son Lyken was 19 when we lost him. He was cheerful, did well in school, and took on leadership roles. He came alive around other people and made time to help his classmates, his friends, and his family. I want people to know that about him.</p>
                    <p>His journal gave us a glimpse of what he carried when he was alone. He expected a great deal of himself and worried about disappointing or hurting the people he loved. When he felt he had fallen short, he was hard on himself. Reading about those private struggles made me think about how much can go unseen, even by people who love you.</p>
                    <p>Losing a child is a grief I wish no parent had to know. It’s why I wanted to create something for the moments when a person is struggling and has no idea where to turn.</p>
                </div>
            </div>

            <h2>What I hope you find here</h2>
            <p>I hope you find words that help you be a little kinder to yourself. Sometimes things go differently from what you planned. It’s okay to get something wrong and learn from it. One disappointment doesn’t decide your worth or what comes next. And when your thoughts feel too heavy to carry alone, it’s okay to tell someone you trust and ask for help.</p>
            <p>You can read a quote at your own pace, play a slideshow with music, or share something that helped you with someone you care about. We include attribution and source information so you can follow the words back to the works they came from.</p>

            <h2>The Lyken Initiative</h2>
            <p>Through The Lyken Initiative, our family is also exploring how schools can notice when young people are struggling and help them reach trusted adults and trained professionals sooner. Quotes Library is one part of that effort, created in memory of Lyken.</p>
            <p><a href="/">Explore Quotes Library</a></p>
        </article>
    </div>
<?php elseif (in_array($section, ['privacy', 'terms', 'refund'], true)): ?>
    <div class="wrap page">
        <header class="api-manual-heading">
            <h1 class="page-title"><?= webE($title) ?></h1>
            <?php if ($section !== 'refund'): ?>
                <p>Effective November 30, 2026</p>
            <?php endif ?>
        </header>
        <article class="manual-content" aria-label="<?= webE($title) ?>">
            <?php require __DIR__ . '/' . match ($section) {
                'privacy' => 'privacy-policy.php',
                'terms' => 'terms-of-service.php',
                'refund' => 'refund-policy.php',
            }; ?>
        </article>
    </div>
<?php elseif ($section === 'api-manual'): ?>
    <?php $canGetApiKey = !$visitor || ($visitor['role'] === 'customer' && customerHasCapability((int) $visitor['id'], 'api-keys')); ?>
    <div class="wrap page">
        <header class="api-manual-heading">
            <h1 class="page-title">API User Manual</h1>
            <a class="button primary" href="<?= $canGetApiKey ? '/dashboard/?section=api-keys' : '/pricing/pro/' ?>"
                data-api-key-link<?= $visitor ? '' : ' data-auth="sign-in"' ?>><?= $canGetApiKey ? 'Get an API key' : 'View Pro plan' ?></a>
        </header>
        <article class="manual-content">
            <nav class="manual-contents" aria-label="Manual sections">
                <a class="text-link" href="#key-lifecycle">Key lifecycle</a>
                <a class="text-link" href="#routes">Routes and limits</a>
                <a class="text-link" href="#examples">Examples</a>
                <a class="text-link" href="#verify-signed-downloads">Verify signed downloads</a>
            </nav>
            <?= $manualHtml ?>
        </article>
    </div>
<?php elseif ($section === 'home' || $section === 'collection-player'): ?>
    <?php
    $collectionPlayback ??= null;
    $compactHome = $collectionPlayback !== null || ($category === null && !empty($scope['website']));
    $discoverBanner = $compactHome && $collectionPlayback === null && !$scope['preview'];
    ?>
    <?php if ($collectionPlayback !== null): ?>
        <header class="wrap collection-player-heading collection-cover collection-cover-heading">
            <?php $coverUrl = $collection['cover_url']; require __DIR__ . '/collection-cover.php'; ?>
            <a class="text-link" href="<?= webE($collectionPlayback['back']) ?>">Back to collection</a>
            <h1><?= webE($title) ?></h1>
        </header>
    <?php endif ?>
    <?php
    $customerMusic = ($visitor['role'] ?? null) === 'customer';
    require_once dirname(__DIR__) . '/drive-music-import.php';
    $driveMusic = $collectionPlayback === null && driveMusicImportConfigForUser($visitor ?? null) !== null;
    ?>
    <div class="discovery-scene<?= $compactHome ? ' discovery-home' : '' ?>"<?= $customerMusic ? ' data-customer-music' : '' ?><?= $driveMusic ? ' data-drive-music-import' : '' ?>
        <?php if ($discoverBanner): ?>data-discover-banner<?php endif ?>
        <?php if ($collectionPlayback !== null): ?>data-collection-settings="<?= webE(jsonValue($collectionPlayback)) ?>"<?php endif ?>>
        <?php webScene($scene); ?>
        <div class="wrap">
            <?php if ($compactHome && $collectionPlayback === null): ?>
                <h1 class="sr">Quotes Library</h1>
            <?php elseif (!$compactHome): ?>
                <section class="home-intro">
                    <h1>Find a quote that stays with you.</h1>
                    <p><?= $research ? 'Browse the research catalog by topic and explore draft author profiles.' : 'Browse by topic, meet the authors and trace each quote to its source.' ?></p>
                </section>
            <?php endif ?>
            <section class="features<?= $category === null ? ' features-home' : '' ?>" aria-label="<?= $collectionPlayback === null ? 'Quote discovery' : 'Collection slideshow' ?>">
                <div class="feature-copy quote-card" data-feature data-topic="<?= webE($scene) ?>"<?= $compactHome && $rows ? ' data-feature-id="' . webE($rows[0]['id']) . '"' : '' ?>
                    <?= $collectionPlayback === null ? '' : 'data-collection-playback' ?>>
                    <?php if ($rows):
                        $quote = $rows[0];
                        $stanzaClass = webQuoteStanzaClass($quote['exact_text']);
                        $shortQuote = $discoverBanner && $stanzaClass === '' && mb_strlen(trim($quote['exact_text'])) <= 100;
                    ?>
                        <div class="feature-quotation">
                            <a class="quote-topic" href="<?= webLibraryPath() ?>/category/<?= webE($scene) ?>"><?= webE($categories[$scene] ?? '') ?></a>
                            <?php if ($discoverBanner): ?><div class="feature-quote-text"><?php endif ?>
                            <blockquote class="<?= $stanzaClass ?>"<?= $shortQuote ? ' data-short-quote' : '' ?>><?= webQuoteDisplayText($quote['exact_text'], webQuoteText($quote)) ?></blockquote>
                            <?php if ($discoverBanner): ?></div><?php endif ?>
                            <?php if ($category === null): ?>
                                <div class="featured-byline">
                                    <?php
                                    $promotionExcluded = !empty($profile['portrait_version'])
                                        && ($profile['promotion_excluded_portrait_sha256'] ?? null) === $profile['portrait_version'];
                                    if (!empty($profile['has_portrait']) && !$promotionExcluded) {
                                        webPortrait($profile, $quote['author_id'], $quote['author'], 'featured-portrait',
                                            thumbnail: $research, linkCredit: true, research: $research,
                                            canonicalName: $quote['canonical_author_name'] ?? null);
                                    } ?>
                                    <div>
                                        <?php webAttribution($quote, showContext: false); ?>
                                        <?php if (!$discoverBanner) { webQuoteSource($quoteSource, (int) $quote['id']); } ?>
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php webAttribution($quote); ?>
                            <?php endif ?>
                        </div>
                        <div class="actions">
                            <a class="button primary" href="<?= webE(webContextPath($quote, $category)) ?>"><?= $compactHome ? 'Quote details' : 'Read quote' ?></a>
                            <?php if ($next && !$compactHome): ?>
                                <a class="button" data-rotate href="<?= $category ? webLibraryPath() . '/discover/' . webE($category) : webHomePath() ?>?another=<?= webE($quote['id']) ?>">Show another</a>
                            <?php endif ?>
                            <?php webQuoteActions($quote, $scope['origin']); ?>
                            <?php if ($compactHome): ?>
                                <div class="feature-navigation" role="group" aria-label="<?= $collectionPlayback === null ? 'Featured quotes' : 'Quote playback' ?>">
                                    <?php if ($next): ?>
                                    <button type="button" class="button" data-feature-back aria-label="Previous quote"
                                        title="Previous quote" aria-disabled="true" hidden
                                        <?php if ($collectionPlayback !== null): ?>data-feature-back-url="<?= webE($collectionPlayback['previous']) ?>"<?php endif ?>>
                                        <span class="feature-chevron" aria-hidden="true"></span>
                                    </button>
                                    <button type="button" class="button feature-playback" data-feature-play
                                        aria-label="Play quote rotation" title="Play quote rotation (<?= $collectionPlayback['seconds'] ?? 15 ?> seconds per quote)" hidden>
                                        <span class="feature-progress" aria-hidden="true"><span class="feature-play-icon"></span></span>
                                    </button>
                                    <a class="button" data-rotate href="<?= webE($collectionPlayback['next'] ?? webHomePath() . '?another=' . $quote['id']) ?>"
                                        aria-label="Next quote" title="Next quote">
                                        <span class="feature-chevron" aria-hidden="true"></span>
                                    </a>
                                    <?php endif ?>
                                    <?php if ($collectionPlayback === null || $collectionPlayback['tracks']): ?>
                                    <button type="button" class="button" data-feature-music aria-label="Background music" title="Background music" aria-haspopup="dialog"
                                        <?= $collectionPlayback === null ? 'id="background-music"' : '' ?>>
                                        <?php $playbackIcon = 'music'; require __DIR__ . '/quote-playback-icon.php'; ?>
                                    </button>
                                    <?php endif ?>
                                    <button type="button" class="button" data-feature-pip aria-label="Open picture-in-picture" title="Open picture-in-picture" hidden>
                                        <?php $playbackIcon = 'mini-player'; require __DIR__ . '/quote-playback-icon.php'; ?>
                                    </button>
                                    <button type="button" class="button" data-feature-fullscreen aria-label="Enter fullscreen"
                                        title="Enter fullscreen" hidden>
                                        <?php $playbackIcon = 'fullscreen'; require __DIR__ . '/quote-playback-icon.php'; ?>
                                    </button>
                                </div>
                            <?php endif ?>
                        </div>
                    <?php else: ?><p><?= $collectionPlayback !== null ? 'No viewable quotes in this collection.' : 'Verified quotes will appear here as they’re published.' ?></p><?php endif ?>
                </div>
            </section>
            <p class="sr" role="status" id="feature-status"></p>
        </div>
        <?php if ($compactHome): ?>
            <div class="feature-music-graph" data-feature-music-graph aria-hidden="true" hidden></div>
            <div class="feature-fullscreen-brand">
                <img src="/assets/quotation/quotation-icon.svg" width="32" height="32" alt="">
                <span><?= webE(parse_url($scope['origin'], PHP_URL_HOST)) ?></span>
            </div>
        <?php endif ?>
    </div>
    <?php if ($collectionPlayback === null): ?>
    <?php if ($compactHome && !$scope['preview'] && $rows): ?>
        <?php require __DIR__ . '/home-playback-strip.php'; ?>
    <?php endif ?>
    <section class="wrap topic-section" id="topics">
        <div class="section-head"><h2>Explore by topic</h2></div>
        <div class="cards topic-card-grid">
            <?php foreach (LIBRARY_TOPICS as $topic): $count = (int) ($counts[$topic] ?? 0); ?>
                <?php webTopicCard(webLibraryPath() . '/category/' . $topic, $categories[$topic],
                    $count . ($count === 1 ? ' quote' : ' quotes'), scene: $topic); ?>
            <?php endforeach ?>
        </div>
    </section>
    <?php if ($compactHome && !$scope['preview'] && (isset($homePlanLabels['plus']) || isset($homePlanLabels['pro']))): ?>
        <?php require __DIR__ . '/home-make-it-yours.php'; ?>
    <?php endif ?>
    <?php endif ?>
<?php elseif ($section === 'quote' && $rows): $quote = $rows[0]; ?>
    <?php
    $hasPortrait = !empty($profile['has_portrait']) && $quote['author_id'] !== null;
    $bannerQuote = $quote;
    if (!empty($quote['coauthor_id'])) {
        $bannerQuote['primary_credit'] = ($quote['canonical_author_name'] ?? '') ?: $quote['primary_credit'];
        $bannerQuote['coauthor_credit'] = ($quote['canonical_coauthor_name'] ?? '') ?: $quote['coauthor_credit'];
        $hasDetailedAttribution = $bannerQuote['primary_credit'] !== $quote['primary_credit']
            || $bannerQuote['coauthor_credit'] !== $quote['coauthor_credit'];
    } else {
        if ($quote['author_id'] !== null) {
            $bannerQuote['author'] = ($quote['canonical_author_name'] ?? '') ?: $quote['author'];
        }
        $hasDetailedAttribution = $bannerQuote['author'] !== $quote['author'];
    }
    $hasSource = trim($quoteSource['title'] ?? '') !== '' || validQuoteSourceDate($quoteSource['date'] ?? '');
    if ($hasSource && empty($quoteSource['credit']) && !empty($quote['translator'])) {
        $quoteSource['credit'] = 'Translated by ' . $quote['translator'];
    }
    $hasPortraitCredit = $hasPortrait && !empty($profile['portrait_credit']);
    $hasCredits = $hasSource || $hasDetailedAttribution || $hasPortraitCredit;
    $quoteClass = webQuoteStanzaClass($quote['exact_text']);
    if ($quoteClass === '') {
        $quoteLength = mb_strlen($quote['exact_text']);
        $quoteClass = match (true) {
            $quoteLength > 400 => 'quote-extra-long',
            $quoteLength > 200 => 'quote-long',
            default => '',
        };
    }
    ?>
    <div class="scene-page scene-quote">
        <?php webScene($scene); ?>
        <div class="wrap page">
            <nav class="crumb" aria-label="Breadcrumb">
                <a href="<?= webHomePath() ?>">Discover</a><span aria-hidden="true">/</span>
                <a href="<?= webLibraryPath() ?>/category/<?= webE($scene) ?>"><?= webE($categories[$scene] ?? '') ?></a><span aria-hidden="true">/</span>
                <span aria-current="page">Quote</span>
            </nav>
            <article class="quote-hero quote-card<?= $hasPortrait ? ' has-portrait' : '' ?>">
                <h1 class="<?= $quoteClass ?>"><?= webQuoteDisplayText($quote['exact_text'], webQuoteText($quote)) ?></h1>
                <div class="quote-byline">
                    <?php webAttribution($bannerQuote, dash: true, showContext: false); ?>
                </div>
                <div class="quote-controls">
                    <div class="actions">
                        <?php webQuoteActions($quote, $scope['origin'], true); ?>
                        <?php if ($engagement !== null): ?>
                            <button type="button" class="button quote-reaction" data-quote-reaction
                                <?php if ($scope['visitor']): ?>
                                    aria-label="This resonated with me" title="This resonated with me" aria-pressed="<?= $engagement['reacted'] ? 'true' : 'false' ?>"
                                <?php else: ?>
                                    data-auth="sign-in" aria-haspopup="dialog" aria-label="Sign in to react" title="Sign in to react"
                                <?php endif ?>
                                aria-describedby="quote-reaction-count" disabled>
                                <span class="quote-reaction-icon" data-reaction-icon aria-hidden="true"></span>
                                <span data-reaction-count aria-hidden="true" <?= $engagement['count'] === 0 ? 'hidden' : '' ?>><?= number_format($engagement['count']) ?></span>
                            </button>
                            <span id="quote-reaction-count" class="sr"><?= number_format($engagement['count']) ?> <?= $engagement['count'] === 1 ? 'reaction' : 'reactions' ?></span>
                        <?php endif ?>
                        <?php if (!empty($scope['website']) && ($visitor === null || $visitor['role'] === 'customer')): ?>
                            <?php
                            $collectionsLocked = $visitor !== null && customerAreaMenu((int) $visitor['id'])['collections']['locked'];
                            $collectionCount = $visitor !== null && !$collectionsLocked ? quoteCollectionCount((int) $visitor['id'], (int) $quote['id']) : null;
                            ?>
                            <button type="button" class="button quote-save" data-quote-save="<?= webE($quote['id']) ?>"
                                aria-label="Save to collection" title="Save to collection" aria-haspopup="dialog"
                                <?php if ($collectionCount !== null): ?>aria-describedby="quote-collection-count"<?php endif ?>
                                <?= $visitor === null ? 'data-auth="sign-in"' : ($collectionsLocked ? 'data-collections-locked' : '') ?>>
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M6 5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16l-6-4-6 4z"/>
                                </svg>
                                <?php if ($collectionCount !== null): ?>
                                    <span data-quote-collection-count aria-hidden="true" <?= $collectionCount === 0 ? 'hidden' : '' ?>><?= number_format($collectionCount) ?></span>
                                <?php endif ?>
                            </button>
                            <button type="button" class="button quote-card-create" data-quote-image="<?= webE($quote['id']) ?>"
                                aria-label="Create Quote Card" title="Create Quote Card" aria-haspopup="dialog"
                                <?= $visitor === null ? 'data-auth="sign-in"' : '' ?> hidden>
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M11 20H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v3M3 15l4-4 4 4"/>
                                    <circle cx="15" cy="8" r="1"/>
                                    <path d="m14 17 5-5 3 3-5 5-3 1 1-4Z"/>
                                </svg>
                            </button>
                            <?php if ($collectionCount !== null): ?>
                                <span id="quote-collection-count" class="sr">Saved in <?= number_format($collectionCount) ?> <?= $collectionCount === 1 ? 'collection' : 'collections' ?></span>
                            <?php endif ?>
                        <?php endif ?>
                    </div>
                    <p class="status copy-status" role="status"></p>
                    <?php if ($engagement !== null): ?><p class="status" role="status" data-reaction-status></p><?php endif ?>
                    <p class="status" role="status" data-quote-save-status></p>
                    <p class="status" role="status" data-quote-image-status></p>
                </div>
                <?php if ($hasPortrait) {
                    webPortrait($profile, $quote['author_id'], $bannerQuote['author'], 'quote-portrait', linkCredit: true,
                        canonicalName: $quote['canonical_author_name'] ?? null);
                } ?>
            </article>
        </div>
    </div>
    <div class="reflections-section">
        <div class="wrap quote-detail-grid<?= $hasCredits ? ' has-credits' : '' ?>">
            <?php if ($hasCredits): ?>
                <?php webSourceCreditsPanel(static function () use (
                    $hasDetailedAttribution, $quote, $quoteSource, $quoteSourceWorkPath, $hasPortraitCredit, $profile, $research
                ): void {
                    if ($hasDetailedAttribution && $quote['author'] !== ($quoteSource['credit'] ?? null)) {
                        webAttribution($quote, showContext: false);
                    }
                    webQuoteSource($quoteSource, (int) $quote['id'], workPath: $quoteSourceWorkPath);
                    if ($hasPortraitCredit) {
                        echo '<h3>Portrait credit</h3>';
                        webPortraitCredit($profile, $research);
                    }
                }); ?>
            <?php endif ?>
            <?php if ($engagement !== null): ?>
                <?php require __DIR__ . '/quote-reflections.php'; ?>
            <?php elseif ($research || !$scope['preview']): ?>
                <section class="quote-reflections" aria-labelledby="reflections-heading">
                    <h2 id="reflections-heading">Reader reflections</h2>
                    <p><?= $research ? 'Reflections and submissions are unavailable for research quotes.' : 'Reflections and submissions are unavailable for this quote.' ?></p>
                </section>
            <?php else: ?>
                <?php require __DIR__ . '/public-reflections.php'; ?>
            <?php endif ?>
        </div>
    </div>
<?php elseif ($section === 'category'): ?>
    <?php $description = LIBRARY_TOPIC_DESCRIPTIONS[$category] ?? ''; ?>
    <header class="category-heading">
        <?php webScene($scene); ?>
        <div class="wrap">
            <nav class="crumb" aria-label="Breadcrumb"><a href="<?= webHomePath() ?>#topics">Topics</a><span aria-hidden="true">/</span><span aria-current="page"><?= webE($title) ?></span></nav>
            <h1 class="page-title"><?= webE($title) ?></h1>
            <?php if ($description !== ''): ?>
                <p class="category-description"><?= webE($description) ?></p>
            <?php endif ?>
        </div>
    </header>
    <div class="wrap page category-results" data-category-view>
        <p class="status sr" role="status" data-category-status></p>
        <div class="category-retry" data-category-retry hidden><button type="button" class="button">Try again</button></div>
        <div data-category-results role="region" aria-label="Quotes" tabindex="-1">
            <?php if ($shuffle !== null || ($rows && ($page > 1 || count($rows) > 1))): ?>
                <nav class="actions category-order" aria-label="Quote order" data-category-navigation="order">
                    <form method="get" action="<?= webE($canonicalPath) ?>">
                        <input type="hidden" name="shuffle" value="<?= webE(webNextCategoryShuffle($shuffle)) ?>">
                        <button type="submit" class="button"><?= $shuffle === null ? 'Shuffle' : 'Shuffle again' ?></button>
                    </form>
                    <?php if ($shuffle !== null): ?><a class="text-link" href="<?= webE($canonicalPath) ?>">Default order</a><?php endif ?>
                </nav>
            <?php endif ?>
            <div class="list">
                <?php if (!$rows): ?><div class="empty"><h2>No quotes in this topic yet</h2></div><?php endif ?>
                <?php foreach (array_slice($rows, 0, 12) as $quote) { webResult($quote, $scope['origin'], $category); } ?>
            </div>
            <?php require __DIR__ . '/public-pagination.php'; ?>
        </div>
    </div>
<?php elseif ($section === 'author' || $section === 'authors'): ?>
    <div class="wrap page">
        <nav class="crumb" aria-label="Breadcrumb"><a href="<?= webHomePath() ?>">Discover</a><span aria-hidden="true">/</span>
            <?php if ($section === 'author'): ?><a href="<?= webLibraryPath() ?>/authors">Authors</a><span aria-hidden="true">/</span><?php endif ?>
            <span aria-current="page"><?= webE($title) ?></span>
        </nav>
        <?php if ($section === 'author'): ?>
            <section class="author-top">
                <?php if (empty($scope['website']) || !empty($profile['has_portrait'])): ?>
                    <?php webPortrait($profile, $authorId, $title,
                        empty($scope['website']) ? 'avatar' : 'avatar author-profile-portrait'); ?>
                <?php endif ?>
                <div><span class="tag"><?= $research ? 'Research profile · Pending review' : 'Author' ?></span><h1><?= webE($title) ?></h1>
                    <?php if (!empty($profile['biography'])): ?><p class="lead"><?= webE($profile['biography']) ?></p>
                    <?php elseif ($research && !empty($profile['short_description'])): ?><p class="lead"><?= webE($profile['short_description']) ?></p>
                    <?php elseif ($research): ?><p>Biography pending research.</p><?php endif ?>
                    <?php if ($research && ($reference = webSourceLink($profile['reference_url'] ?? null))): ?>
                        <a class="text-link" href="<?= webE($reference) ?>" rel="noreferrer">Author research reference</a>
                    <?php endif ?>
                    <?php webPortraitCredit($profile, $research, webSourcesAvailable($scope)
                        && webSourceLink($profile['portrait_source_url'] ?? null) !== null ? webPortraitSourcePath($authorId) : null); ?>
                </div>
            </section>
            <h2 class="subhead">Quotes by work</h2>
            <div class="works">
                <?php $work = false; foreach (array_slice($rows, 0, 12) as $quote): ?>
                    <?php if ($work !== $quote['work_id']): ?>
                        <?php if ($work !== false): ?></section><?php endif ?>
                        <section class="work"><h3><?= $quote['work'] === null ? 'Source work pending verification' : '<cite>' . webE($quote['work']) . '</cite>' ?></h3>
                        <?php $work = $quote['work_id']; ?>
                    <?php endif ?>
                    <?php webResult($quote, $scope['origin'], authorPage: true,
                        source: $research ? webQuoteSourceDetails($scope, $quote) : null,
                        publicAuthorPage: !empty($scope['website']), categoryLabels: $categories); ?>
                <?php endforeach ?>
                <?php if ($work !== false): ?></section><?php else: ?><p>No quotes are available on this page.</p><?php endif ?>
            </div>
        <?php else: ?>
            <h1 class="page-title">Authors</h1>
            <?php if ($showAuthorLetters): ?>
                <nav class="author-letter-filter" aria-label="Browse by first letter">
                    <div class="author-letter-desktop">
                        <p>Browse by first letter</p>
                        <div class="author-letter-links">
                            <?php foreach ([null, ...range('A', 'Z')] as $letter): ?>
                                <?php $selected = $authorLetter === $letter; ?>
                                <a class="button<?= $selected ? ' primary' : '' ?>"
                                    href="<?= webE($canonicalPath . ($letter === null ? '' : '?letter=' . $letter)) ?>"
                                    <?= $selected ? 'aria-current="page"' : '' ?>><?= webE($letter ?? 'All') ?></a>
                            <?php endforeach ?>
                        </div>
                    </div>
                    <div class="author-letter-mobile">
                        <a class="button author-letter-all<?= $authorLetter === null ? ' primary' : '' ?>"
                            href="<?= webE($canonicalPath) ?>" <?= $authorLetter === null ? 'aria-current="page"' : '' ?>>
                            All<?php if ($authorLetter === null): ?><span aria-hidden="true">✓</span><?php endif ?>
                        </a>
                        <details>
                            <summary class="button"><?= $authorLetter === null ? 'Choose a letter' : 'Letter: ' . webE($authorLetter) ?></summary>
                            <div class="author-letter-links">
                                <?php foreach (range('A', 'Z') as $letter): ?>
                                    <?php $selected = $authorLetter === $letter; ?>
                                    <a class="button<?= $selected ? ' primary' : '' ?>" href="<?= webE($canonicalPath . '?letter=' . $letter) ?>"
                                        <?= $selected ? 'aria-current="page"' : '' ?>><?= webE($letter) ?><?php if ($selected): ?><span aria-hidden="true">✓</span><?php endif ?></a>
                                <?php endforeach ?>
                            </div>
                        </details>
                    </div>
                </nav>
                <?php if ($authorLetter !== null): ?>
                    <h2 class="subhead">Authors starting with <?= webE($authorLetter) ?></h2>
                <?php endif ?>
            <?php endif ?>
            <div class="list">
                <?php if (!$rows): ?>
                    <p><?= $authorLetter === null || $page > 1
                        ? 'No authors are available on this page.'
                        : 'No authors starting with ' . webE($authorLetter) . ' are available.' ?></p>
                <?php endif ?>
                <?php foreach ($visibleAuthors as $author):
                    $portrait = $authorPortraits[$author['author_id']] ?? [];
                    $showThumbnail = $research || !empty($portrait['has_portrait']);
                    $rowClass = !empty($scope['website']) ? ' public-author-result' : ($research ? ' author-result' : '');
                    ?>
                    <a class="result<?= $rowClass ?>" href="<?= webE(webAuthorPath($author['author_id'], !empty($scope['website']) ? $author['author'] : null)) ?>">
                        <?php if ($showThumbnail): ?>
                            <?php webPortrait($portrait, (int) $author['author_id'], $author['author'], 'author-thumbnail',
                                thumbnail: true, research: $research); ?>
                        <?php endif ?>
                        <span><?= webE($author['author']) ?></span>
                    </a>
                <?php endforeach ?>
            </div>
        <?php endif ?>
        <?php require __DIR__ . '/public-pagination.php'; ?>
    </div>
<?php else: ?>
    <div class="wrap page"><section class="empty"><h1 class="page-title"><?= webE($title) ?></h1>
        <p class="lead"><?= webE($notice) ?></p><div class="actions"><a class="button primary" href="<?= webHomePath() ?>">Browse quotes</a></div>
    </section></div>
<?php endif ?>
