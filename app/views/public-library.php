<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/public-sources.php';

function webContextPath(array $quote, ?string $topic): string
{
    return webQuotePath($quote['id']) . ($topic === null ? '' : '?topic=' . rawurlencode($topic));
}

function webQuoteStanzaClass(string $text): string
{
    if (!str_contains($text, "\n")) {
        return '';
    }
    return preg_match('/\n[ \t]/', $text) ? 'quote-stanza quote-stanza-indented' : 'quote-stanza';
}

function webQuoteText(array $quote): string
{
    $text = $quote['exact_text'];
    $emphasis = json_decode($quote['public_emphasis'] ?? 'null', true);
    if (!is_array($emphasis) || !array_is_list($emphasis)) {
        return webE($text);
    }
    $html = '';
    $cursor = 0;
    foreach ($emphasis as $span) {
        $start = $span['byte_offset'] ?? null;
        $phrase = $span['text'] ?? null;
        if (!is_int($start) || $start < $cursor || !is_string($phrase) || $phrase === ''
            || substr($text, $start, strlen($phrase)) !== $phrase) {
            return webE($text);
        }
        $html .= webE(substr($text, $cursor, $start - $cursor)) . '<em>' . webE($phrase) . '</em>';
        $cursor = $start + strlen($phrase);
    }
    return $html . webE(substr($text, $cursor));
}

function webWorkByline(array $attribution, string $separator = ', '): void
{
    $links = [];
    foreach ($attribution['contributors'] as $contributor) {
        $links[] = '<a href="' . webE($contributor['path']) . '">' . webE($contributor['name']) . '</a>';
    }
    echo implode(webE($separator), $links);
}

function webAttribution(array $quote, bool $dash = false, bool $showContext = true): void
{
    $workAttribution = $quote['work_attribution'] ?? null;
    $names = array_column($workAttribution['contributors'] ?? [], 'name');
    $linkedPairCredit = !empty($quote['retired_work_author']) && count($names) === 2
        && implode(' and ', $names) === $quote['author'];
    ?>
    <p class="attribution">
        <?php if ($dash): ?>— <?php endif ?>
        <?php if ($linkedPairCredit): ?>
            Work by <?php webWorkByline($workAttribution, ' and '); ?>
        <?php elseif (!empty($quote['coauthor_id'])): ?>
            <a href="<?= webE(webAuthorPath($quote['author_id'], $quote['canonical_author_name'] ?? null)) ?>" aria-label="View author profile for <?= webE($quote['primary_credit']) ?>"><?= webE($quote['primary_credit']) ?></a> and <a href="<?= webE(webAuthorPath($quote['coauthor_id'], $quote['canonical_coauthor_name'] ?? null)) ?>" aria-label="View author profile for <?= webE($quote['coauthor_credit']) ?>"><?= webE($quote['coauthor_credit']) ?></a>
        <?php elseif ($quote['author_id'] !== null): ?>
            <a href="<?= webE(webAuthorPath($quote['author_id'], $quote['canonical_author_name'] ?? null)) ?>" aria-label="View author profile for <?= webE($quote['author']) ?>"><?= webE($quote['author']) ?></a>
        <?php else: ?><?= webE($quote['author']) ?><?php endif ?>
        <?php if ($showContext && $quote['work'] !== null): ?><span aria-hidden="true"> · </span><cite><?= webE($quote['work']) ?></cite><?php endif ?>
        <?php if ($showContext && !empty($quote['research'])): ?><small> · Attribution pending review</small><?php endif ?>
    </p>
    <?php if (!$linkedPairCredit && $workAttribution !== null): ?>
        <p class="attribution">Work by <?php webWorkByline($workAttribution); ?></p>
    <?php endif ?>
    <?php
}

function webQuoteSource(?array $source, ?int $quoteId, bool $allowDetailsOnly = false, ?string $workPath = null): void
{
    $title = trim($source['title'] ?? '');
    $date = $source['date'] ?? '';
    $hasDate = validQuoteSourceDate($date);
    if ($title === '' && !$hasDate && !$allowDetailsOnly) {
        return;
    }

    $parts = [];
    $link = webQuoteSourceUrl($source);
    if ($workPath !== null && $title !== '') {
        $parts[] = '<a class="text-link" href="' . webE($workPath) . '">' . webE($title) . '</a>';
    } elseif ($link !== null) {
        $tracking = $quoteId === null ? '' : ' data-source-click="' . webE(webQuotePath($quoteId) . '/source-click')
            . '" data-source-key="' . webE(hash('sha256', $link)) . '"';
        $descriptionId = 'quote-source-new-tab-' . ($quoteId ?? 'work');
        $parts[] = '<a class="text-link" href="' . webE($link) . '" target="_blank" rel="noopener noreferrer"'
            . ' title="Opens in a new tab" aria-describedby="' . $descriptionId . '"' . $tracking
            . '>' . webE($title) . '</a><span id="' . $descriptionId . '" hidden>Opens in a new tab</span>';
    } elseif ($title !== '') {
        $parts[] = webE($title);
    }
    if (($record = trim($source['record_id'] ?? '')) !== '') {
        $parts[] = 'Record ' . webE($record);
    }
    if ($hasDate) {
        $displayDate = strlen($date) === 4 ? $date : (new DateTimeImmutable($date))->format('F j, Y');
        $parts[] = '<time datetime="' . webE($date) . '">' . webE($displayDate) . '</time>'
            . (empty($source['date_label']) ? '' : ' (' . webE($source['date_label']) . ')');
    }
    $publishedDate = $source['published_date'] ?? '';
    if ($publishedDate !== $date && validQuoteSourceDate($publishedDate)) {
        $displayDate = strlen($publishedDate) === 4 ? $publishedDate : (new DateTimeImmutable($publishedDate))->format('F j, Y');
        $parts[] = '<time datetime="' . webE($publishedDate) . '">' . webE($displayDate) . '</time> (published)';
    }

    $creditLinks = [];
    foreach ($source['citation']['credit_links'] ?? [] as $label => $url) {
        if (is_string($label) && $label !== '' && is_string($url) && webSourceLink($url) !== null) {
            $escapedLabel = webE($label);
            $creditLinks[$escapedLabel] = '<a class="text-link" href="' . webE($url) . '">' . $escapedLabel . '</a>';
        }
    }
    if (($credit = webE($source['credit'] ?? '')) !== '') {
        $parts[] = strtr($credit, $creditLinks);
    }
    foreach ($source['extra_credit_links'] ?? [] as [$label, $url]) {
        if (webSourceLink($url) !== null) {
            $parts[] = '<a class="text-link" href="' . webE($url) . '">' . webE($label) . '</a>';
        }
    }
    foreach ([$source['edition'] ?? null, $source['citation']['locator'] ?? null, $source['citation']['context'] ?? null] as $detail) {
        if (!empty($detail)) {
            $parts[] = webE($detail);
        }
    }
    if ($parts) {
        echo '<p class="quote-source">' . implode(' · ', $parts) . '</p>';
    }
}

function webSourceCreditsPanel(callable $renderContents): void
{
    ?>
    <aside class="quote-credits-card" aria-labelledby="quote-credits-heading">
        <h2 id="quote-credits-heading">Source &amp; credits</h2>
        <?php $renderContents(); ?>
    </aside>
    <?php
}

function webTopicCard(
    string $path,
    string $title,
    string $count,
    ?string $scene = null,
    ?string $sourceCategory = null,
    ?array $artwork = null,
): void {
    ?>
    <a class="topic-card" href="<?= webE($path) ?>"
        <?php if ($scene !== null): ?>data-scene="<?= webE($scene) ?>"<?php endif ?>
        <?php if ($sourceCategory !== null): ?>data-source-category="<?= webE($sourceCategory) ?>"<?php endif ?>>
        <?php if ($artwork !== null): ?>
            <span class="topic-photo">
                <img src="<?= webE($artwork['path']) ?>" alt="<?= webE($artwork['alt']) ?>"
                    width="<?= (int) $artwork['width'] ?>" height="<?= (int) $artwork['height'] ?>"
                    loading="lazy" decoding="async">
            </span>
        <?php else: ?>
            <span class="topic-photo" aria-hidden="true"></span>
        <?php endif ?>
        <span class="topic-copy"><b><?= webE($title) ?></b><small><?= webE($count) ?></small></span>
    </a>
    <?php
}

function webQuoteActions(array $quote, string $origin, bool $detail = false): void
{
    $href = webQuotePath($quote['id']);
    ?>
    <button type="button" class="button<?= $detail ? ' primary' : '' ?>" data-share-url="<?= webE($origin . $href) ?>"><?= $detail ? 'Share' : 'Share quote' ?></button>
    <?php if ($detail): ?>
        <button type="button" class="button quote-copy" aria-label="Copy quote with attribution"
            <?php if ($quote['can_copy']): ?>data-copy-path="<?= webE($href . '/copy') ?>"
            <?php else: ?>aria-disabled="true" aria-describedby="quote-copy-help" title="Copying is unavailable for this quote."
            <?php endif ?>>
            <svg aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <rect x="8" y="8" width="12" height="12" rx="2"/>
                <path d="M16 5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2"/>
            </svg>
        </button>
        <?php if (!$quote['can_copy']): ?><span id="quote-copy-help" class="sr">Copying is unavailable for this quote.</span><?php endif ?>
    <?php endif ?>
    <p class="status share-status" role="alert"></p>
    <?php
}

function webResult(array $quote, string $origin, ?string $topic = null, bool $authorPage = false, ?array $source = null,
    bool $publicAuthorPage = false, array $categoryLabels = []): void
{
    ?>
    <article class="result quote-card <?= webQuoteStanzaClass($quote['exact_text']) ?>">
        <blockquote><a href="<?= webE(webContextPath($quote, $topic)) ?>"><?= webQuoteDisplayText($quote['exact_text'], webQuoteText($quote)) ?></a></blockquote>
        <?php if ($publicAuthorPage): ?>
            <?php $primaryTopic = webTopicFor($quote, null); ?>
            <?php if ($primaryTopic !== null && isset($categoryLabels[$primaryTopic])): ?>
                <p><a class="text-link" href="<?= webE(webLibraryPath() . '/category/' . rawurlencode($primaryTopic)) ?>"><?= webE($categoryLabels[$primaryTopic]) ?></a></p>
            <?php endif ?>
        <?php else: ?>
            <?php webAttribution($quote); ?>
        <?php endif ?>
        <?php webQuoteSource($source, (int) $quote['id']); ?>
        <div class="actions result-actions">
            <?php if ($authorPage): ?>
                <a class="button" href="<?= webE(webQuotePath($quote['id'])) ?>"><?= $publicAuthorPage ? 'Quote Details' : 'Read quote' ?></a>
            <?php endif ?>
            <?php webQuoteActions($quote, $origin); ?>
        </div>
    </article>
    <?php
}

function webScene(?string $scene): void
{
    ?>
    <div class="scene-stage" aria-hidden="true"><div class="scene-layer" data-scene="<?= webE($scene) ?>"></div></div>
    <?php
}

function webPortrait(
    array $profile, ?int $authorId, string $name, string $class, bool $thumbnail = false, bool $linkCredit = false,
    bool $research = false, ?string $canonicalName = null, bool $deferImage = false
): void
{
    ?>
    <div class="<?= webE($class) ?>">
        <?php if (!empty($profile['has_portrait']) && $authorId !== null): ?>
            <?php if ($linkCredit): ?>
                <a class="portrait-credit-link" href="<?= webE(webAuthorPath($authorId, $canonicalName) . '#portrait-credit') ?>"
                    aria-label="Portrait credit for <?= webE($name) ?>" title="Portrait credit">
            <?php endif ?>
            <img src="<?= webE($research && $thumbnail ? webAuthorPath($authorId) . '/portrait?size=thumb'
                : webPublicPortraitUrl($authorId, $profile, $thumbnail || $linkCredit)) ?>"
                alt="<?= webE($thumbnail || $linkCredit ? '' : ($profile['portrait_alt'] ?? '')) ?>"
                width="<?= $thumbnail ? 52 : 656 ?>" height="<?= $thumbnail ? 52 : 656 ?>"<?= $thumbnail || $deferImage ? ' loading="lazy"' : '' ?>>
            <?php if ($linkCredit): ?></a><?php endif ?>
        <?php else: ?><span aria-hidden="true"><?= webE(webInitials($name)) ?></span><?php endif ?>
    </div>
    <?php
}

function webPortraitCredit(array $profile, bool $research, ?string $sourcePath = null): void
{
    if (empty($profile['has_portrait']) || (!$research && !webPublicPortraitCreditEligible($profile))) {
        return;
    }
    $linkedCredit = $research || $sourcePath !== null ? null : webLinkedPortraitCredit($profile);
    $licenseLabel = $profile['portrait_license_label'] ?? null;
    $creditLicense = $licenseLabel && webSourceLink($profile['portrait_license_url'] ?? null) !== null
        ? $licenseLabel : null;
    $credit = $sourcePath === null ? $profile['portrait_credit'] : webPortraitCreditSummary($profile['portrait_credit'], $creditLicense);
    ?>
    <p class="author-credit" id="portrait-credit">
        <?php if ($research): ?><strong><?= webE($profile['portrait_kind']) ?></strong><br><?php endif ?>
        <?php if (!$research && !empty($profile['portrait_posthumous'])): ?><strong>Posthumous depiction</strong><br><?php endif ?>
        <?= $linkedCredit ?? webE($credit) ?>
        <?php if ($sourcePath !== null): ?>
            <br><a class="text-link" href="<?= webE($sourcePath) ?>">Portrait source &amp; credits</a>
            <?php if ($creditLicense !== null): ?>
                · <a class="text-link" href="<?= webE($sourcePath . '#portrait-license') ?>"><?= webE($creditLicense) ?></a>
            <?php endif ?>
        <?php elseif ($research && ($source = webSourceLink($profile['portrait_source']))): ?>
            <br><a class="text-link" href="<?= webE($source) ?>" rel="noreferrer">Portrait source</a> ·
            <?php if ($license = webSourceLink($profile['portrait_license'])): ?>
                <a class="text-link" href="<?= webE($license) ?>" rel="noreferrer"><?= webE($profile['portrait_rights']) ?></a>
            <?php else: ?><?= webE($profile['portrait_rights']) ?><?php endif ?>
        <?php elseif (!$research && ($source = webSourceLink($profile['portrait_source_url'] ?? null))): ?>
            <?php if ($linkedCredit === null): ?>
                <br><a class="text-link" href="<?= webE($source) ?>" rel="noreferrer">Portrait source</a>
            <?php endif ?>
            <?php if ($parent = webSourceLink($profile['portrait_parent_url'] ?? null)): ?>
                · <a class="text-link" href="<?= webE($parent) ?>" rel="noreferrer"><?= webE(webPortraitParentLinkLabel($profile)) ?></a>
            <?php endif ?>
            <?php if ($linkedCredit === null && ($license = webSourceLink($profile['portrait_license_url'] ?? null))): ?>
                · <a id="portrait-license" class="text-link" href="<?= webE($license) ?>" rel="license noreferrer"><?= webE($profile['portrait_license_label']) ?></a>
            <?php endif ?>
        <?php endif ?>
    </p>
    <?php
}

$research = !empty($scope['research']);
$topicLabel = $categories[$category ?? ''] ?? '';
$pageTitle = $section === 'home' && $topicLabel !== '' ? 'Discover ' . $topicLabel : $title;
if ($page > 1) {
    $pageTitle .= ' – Page ' . $page;
}
if ($pageTitle !== 'Quotes Library') {
    $pageTitle .= ' | Quotes Library';
}
$collectionPage = in_array($section, ['collection', 'collection-player'], true);
$canonicalQuery = $page > 1 ? ['page' => $page] : [];
if (isset($authorLetter)) {
    $canonicalQuery = ['letter' => $authorLetter] + $canonicalQuery;
}
$canonical = !$scope['preview'] && $notice === null && !$collectionPage
    ? $scope['origin'] . $canonicalPath . ($canonicalQuery ? '?' . http_build_query($canonicalQuery) : '')
    : null;
$robots = $scope['preview'] || $collectionPage ? 'noindex, nofollow' : ($shuffle !== null ? 'noindex, follow' : null);
if ($fragment): ?>
    <template data-library-fragment data-scene="<?= webE($scene) ?>"
        <?php if ($section === 'category'): ?>data-title="<?= webE($pageTitle) ?>" data-canonical="<?= webE($canonical) ?>" data-robots="<?= webE($robots) ?>"<?php endif ?>>
        <?php require __DIR__ . '/public-library-content.php'; ?>
    </template>
    <?php return;
endif;
$navbarConfig = [
    'home' => webHomePath(),
    'authors' => webLibraryPath() . '/authors',
    'collections' => webSearchAvailable($scope) && empty($scope['preview']) ? '/collections/' : null,
    'sources' => webSearchAvailable($scope) && webSourcesAvailable($scope) ? webSourcesPath() : null,
    'search' => webSearchAvailable($scope),
    'section' => $section,
    'account' => $visitor ? 'signed-in' : ($authToken !== null ? 'guest' : 'fixture'),
];
if ($visitor) {
    $accountPlan = customerPlan((int) $visitor['id']);
    $navbarConfig['adminMenu'] = adminNavigation($visitor);
    $navbarConfig['profile'] = ['name' => $visitor['full_name'] ?? '', 'email' => $visitor['email'],
        'dashboard' => '/dashboard/', 'avatarVersion' => $visitor['avatar_version'] ?? null,
        'plan' => customerPlanLabel($accountPlan, (int) $visitor['id'])];
    if ($visitor['role'] === 'customer') {
        $customerId = (int) $visitor['id'];
        $navbarConfig['profile']['googleConnection'] = quotesGoogleConnection($visitor);
        $navbarConfig['profile']['memberProfilePath'] = enabledMemberProfilePath($customerId);
        $navbarConfig['profile'] += customerPlanActions($customerId);
        if (!commerceUsesDefaultPlan($accountPlan)) {
            $navbarConfig['profile']['mediaQuotaBytes'] = customerMediaQuotaBytes($customerId);
        }
        $hasBillingHistory = !commerceUsesDefaultPlan($accountPlan) || customerSandboxBillingBinding($customerId) !== null;
        $navbarConfig['customerMenu'] = customerAreaNavigation(
            customerAreaMenu($customerId), $accountPlan, $hasBillingHistory,
            customerLiveBillingCustomer($customerId) !== null || customerSandboxPortalBinding($customerId) !== null
        );
        $navbarConfig['unread'] = (int) customerActivityCounts(customerActivityScope(), $customerId)['unread'];
    }
} elseif ($navbarConfig['account'] === 'fixture') {
    $navbarConfig['signIn'] = 'https://quotes.wizaya.com/?auth=sign-in';
}
if ($research) {
    $navbarConfig['researchExit'] = '/research-mode/';
}
if (!empty($scope['team'])) {
    $navbarConfig['teamExit'] = '/';
}
if ($canonical !== null) {
    $topicDescription = LIBRARY_TOPIC_DESCRIPTIONS[$category ?? ''] ?? null;
    $description = match ($section) {
        'home' => $topicDescription ?? 'Explore a curated library of quotes by topic and author, with attributions and links to original sources.',
        'category' => $topicDescription ?? 'Browse quotes on ' . $title . ' in the Quotes Library.',
        'quote' => 'Read a quote by ' . $rows[0]['author']
            . (!empty($rows[0]['work']) ? ' from ' . $rows[0]['work'] : ' in the Quotes Library') . '.',
        'author' => 'Browse quotes by ' . $title . ', organized by source work.',
        'authors' => 'Browse the authors in the Quotes Library and explore their quotes by source work.',
        'member-profile' => $memberProfile['bio'] ?? 'Browse published quote collections by ' . $title . '.',
        'public-collections' => 'Browse popular and recently published quote collections from Quotes Library members.',
        'sources' => 'Explore the sources behind published Modern Voices quotes.',
        'sources-category' => 'Browse published Modern Voices sources in ' . $title . '.',
        'sources-work' => 'Read published Modern Voices quotes and source credits for ' . $title . '.',
        'sources-portrait' => 'View the original portrait source and attribution for ' . $portraitAuthor . '.',
        'api-manual' => 'Learn how to create API keys and use the Quotes Library API to retrieve and verify catalog releases.',
        'pricing' => 'Compare Free, Plus, and Pro plans for Quotes Library.',
        'pricing-detail' => 'Explore what comes with ' . $title . ' on Quotes Library.',
        'about' => 'Learn about Quotes Library and its place in The Lyken Initiative.',
        'privacy' => 'Learn how Quotes Library handles account information, Google sign-in data, and privacy requests.',
        'terms' => 'Read the terms for using Quotes Library, including accounts, published content and quote reuse.',
        'refund' => 'Learn how to request a refund for a Quotes Library subscription or add-on purchased through Paddle.',
    };
    $description = mb_strimwidth($description, 0, 160, '…', 'UTF-8');
    $socialTopic = $section === 'quote' ? webTopicFor($rows[0], null) : $category;
    $socialTopic = in_array($socialTopic, LIBRARY_TOPICS, true) ? $socialTopic : 'peace';
    $hasAuthorPreview = $section === 'author' && !empty($profile['has_portrait'])
        && empty($profile['suppress_social_portrait']);
    $socialImage = $scope['origin'] . ($hasAuthorPreview ? webPublicPortraitUrl($authorId, $profile, original: true)
        : ($shareCard['path'] ?? LIBRARY_PATH . '/scenes/' . $socialTopic . '.webp'));
    $socialImageType = $hasAuthorPreview ? $profile['portrait_type'] : ($shareCard === null ? 'image/webp' : 'image/jpeg');
    $socialImageAlt = match (true) {
        $hasAuthorPreview => (trim($profile['portrait_alt'] ?? '') ?: 'Portrait of ' . $title),
        $shareCard !== null => mb_strimwidth($shareCard['text'] . ' — ' . $shareCard['attribution'], 0, 420, '…', 'UTF-8'),
        default => 'Quotes Library artwork for ' . ($categories[$socialTopic] ?? ucfirst($socialTopic)),
    };
}
?>
<!doctype html>
<html lang="en" class="quotes-theme" data-theme="light"<?= $canonical !== null ? ' prefix="og: https://ogp.me/ns#"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($authToken !== null): ?><meta name="csrf-token" content="<?= webE($authToken) ?>"><?php endif ?>
    <?php if ($robots !== null): ?>
        <meta name="robots" content="<?= webE($robots) ?>">
    <?php endif ?>
    <title><?= webE($pageTitle) ?></title>
    <?php if ($canonical !== null): ?>
        <link rel="canonical" href="<?= webE($canonical) ?>">
        <meta name="description" content="<?= webE($description) ?>">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="Quotes Library">
        <meta property="og:title" content="<?= webE($pageTitle) ?>">
        <meta property="og:description" content="<?= webE($description) ?>">
        <meta property="og:url" content="<?= webE($canonical) ?>">
        <meta property="og:image" content="<?= webE($socialImage) ?>">
        <meta property="og:image:type" content="<?= webE($socialImageType) ?>">
        <?php if ($shareCard !== null): ?>
            <meta property="og:image:width" content="<?= SHARE_CARD_WIDTH ?>">
            <meta property="og:image:height" content="<?= SHARE_CARD_HEIGHT ?>">
        <?php endif ?>
        <?php if ($shareCard !== null || $hasAuthorPreview): ?>
            <meta name="twitter:image" content="<?= webE($socialImage) ?>">
        <?php endif ?>
        <meta property="og:image:alt" content="<?= webE($socialImageAlt) ?>">
        <meta name="twitter:card" content="<?= $hasAuthorPreview ? 'summary' : 'summary_large_image' ?>">
        <meta name="twitter:image:alt" content="<?= webE($socialImageAlt) ?>">
    <?php endif ?>
    <?php if ($section === 'home' && $category === null && !empty($scope['website'])
        && !$scope['preview'] && !$shell && in_array($scene, LIBRARY_TOPICS, true)): ?>
        <link rel="preload" as="image" href="<?= webE(LIBRARY_PATH . '/scenes/' . $scene . '.webp') ?>"
            media="(max-width: 690px)" fetchpriority="high">
    <?php endif ?>
    <link rel="modulepreload" href="/assets/helpers/helpers.ui.bundle.min.js?v=0.21.349">
    <link rel="stylesheet" href="/assets/helpers/helpers.ui.bundle.min.css?v=0.21.349" data-ui-bundle="ui">
    <link rel="stylesheet" href="/assets/public-library.css?v=authors-mobile-picker">
    <link rel="stylesheet" href="/assets/quote-player.css?v=16-discover-type">
    <?php if (in_array($section, ['pricing', 'pricing-detail'], true)): ?><link rel="stylesheet" href="/assets/plan-details.css?v=1"><?php endif ?>
    <?php require __DIR__ . '/quotation-head.php'; ?>
    <?php if (in_array($section, ['collection', 'collection-player', 'member-profile', 'public-collections'], true)): ?>
        <link rel="stylesheet" href="/assets/collection-cover.css?v=1">
        <link rel="stylesheet" href="/assets/public-collections.css?v=collection-comment-menu">
    <?php endif ?>
    <?php if (in_array($section, ['sources', 'sources-category', 'sources-work', 'sources-portrait'], true)): ?>
        <link rel="stylesheet" href="/assets/public-sources.css?v=shared-sources-grid">
    <?php endif ?>
    <script type="module" src="/assets/library-navbar-start.js?v=mov-upload"></script>
    <script type="module" src="/assets/public-library.js?v=bounded-shuffle"></script>
    <?php if ($section === 'collection'): ?><script type="module" src="/assets/public-collection-comments.js?v=2-helper347"></script><?php endif ?>
    <?php if ($section === 'pricing'): ?><script type="module" src="/assets/complimentary-claim.js?v=1-helper347"></script><?php endif ?>
    <?php if (isset($pricingSandbox) || isset($pricingLive)): ?><script defer src="/assets/paddle-sandbox.js?v=campaign-notifications-helper347"></script><?php endif ?>
    <?php if (in_array($section, ['collection', 'member-profile', 'public-collections'], true)): ?>
        <script type="module" src="/assets/collection-slideshow.js?v=0.21.349-navbar"></script>
        <script type="module" src="/assets/public-collection-like.js?v=2"></script>
        <script type="module" src="/assets/collection-bookmarks.js?v=1"></script>
    <?php endif ?>
</head>
<body<?= $scene !== null || $section === 'sources-category' ? ' class="has-scene"' : '' ?><?= $research ? ' data-research-preview' : '' ?>>
<a class="skip" href="#main">Skip to content</a>
<header class="site-header" data-library-navbar="<?= webE(jsonValue($navbarConfig)) ?>"></header>
<?php if ($scope['preview']): ?>
    <div class="review"><?= $research ? 'Staff research preview · Pending review' : (!empty($scope['team']) ? 'Team test catalog · Fictional sample content' : 'Review preview · Fictional sample content') ?></div>
<?php endif ?>
<p id="auth-feedback" class="wrap status" role="alert" hidden></p>
<?php if ($shell): ?>
    <noscript><p class="wrap status" role="alert">JavaScript is required to load the library interface.</p></noscript>
    <p class="sr" data-library-status role="status">Loading library content.</p>
<?php endif ?>
<main id="main" tabindex="-1" data-library-scope="<?= webE($fragmentScope) ?>"<?= $shell ? ' data-library-load aria-busy="true"' : '' ?>>
    <?php require __DIR__ . ($shell ? '/public-library-loading.php' : '/public-library-content.php'); ?>
</main>
<?php
$footerSignedIn = $visitor !== null;
$footerResearch = $research;
$footerPreview = $scope['preview'];
$footerTeam = $scope['team'] ?? false;
require __DIR__ . '/quotation-footer.php';
?>
</body>
</html>
