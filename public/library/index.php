<?php
declare(strict_types=1);

header(defined('QUOTES_TEAM_LIBRARY_PAGE') ? 'Cache-Control: private, no-store' : 'Cache-Control: no-store');
if (defined('QUOTES_TEAM_LIBRARY_PAGE')) {
    header('X-Robots-Tag: noindex, nofollow');
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$libraryPolicy = "default-src 'self'; style-src 'self'; img-src 'self' blob:; media-src 'self' blob:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'";
header('Content-Security-Policy: ' . $libraryPolicy . "; script-src 'self'");
ini_set('display_errors', '0');
$root = dirname(__DIR__, 2);
require $root . '/app/common.php';
require $root . '/app/review.php';
require $root . '/app/publisher.php';
require $root . '/app/public-library.php';
require $root . '/app/public-category-shuffle.php';
require $root . '/app/public-sources.php';
require $root . '/app/public-search.php';
require $root . '/app/http.php';
require $root . '/app/team-library.php';
require $root . '/app/research-library.php';
require $root . '/app/research-portraits.php';
require $root . '/app/website-publication.php';
require $root . '/app/quote-source-clicks.php';
require $root . '/app/quote-engagement.php';
require $root . '/app/reflection-interactions.php';
require $root . '/app/customer-notifications.php';
require $root . '/app/customer-area.php';
require $root . '/app/customer-billing.php';
require $root . '/app/customer-google.php';
require $root . '/app/reflection-reports.php';
require $root . '/app/quote-share-card.php';
require $root . '/app/customer-collections.php';
require $root . '/app/public-collections.php';
require $root . '/app/public-collection-comments.php';
require $root . '/app/customer-music.php';
require $root . '/app/admin-area.php';

try {
    [$path, $queryString] = array_pad(explode('?', $_SERVER['REQUEST_URI'] ?? '', 2), 2, '');
    if (isset($_GET['shuffle']) && preg_match('#\A/library/(?:index\.php/)?category/[a-z]{2,24}\z#D', $path)) {
        $seed = $_GET['shuffle'];
        header('X-Robots-Tag: noindex, nofollow');
        if (!is_string($seed) || !preg_match('/\A0{14}[0-9a-f]{2}\z/D', $seed)) {
            http_response_code(410);
            header('Content-Type: text/plain; charset=UTF-8');
            exit('This shuffle link has expired. Open the category and choose Shuffle again.');
        }
        // Keep the lock open until PHP finishes serving this request.
        $categoryShuffleSlot = webCategoryShuffleSlot();
        if ($categoryShuffleSlot === null) {
            http_response_code(429);
            header('Retry-After: 2');
            header('Content-Type: text/plain; charset=UTF-8');
            exit('Shuffle is busy. Try again in a moment.');
        }
    }
    $sitemapRequest = in_array($path, ['/sitemap.xml', '/sitemap.php'], true);
    $manualPage = defined('QUOTES_API_MANUAL_PAGE');
    $pricingPage = defined('QUOTES_PRICING_PAGE');
    $pricingDetail = defined('QUOTES_PRICING_DETAIL') ? QUOTES_PRICING_DETAIL : null;
    $aboutPage = defined('QUOTES_ABOUT_PAGE');
    $legalPage = defined('QUOTES_LEGAL_PAGE') ? QUOTES_LEGAL_PAGE : null;
    $staticPath = match (true) {
        $pricingDetail !== null => '/pricing/' . $pricingDetail . '/',
        $pricingPage => '/pricing/',
        $manualPage => '/api-manual/',
        $aboutPage => '/about/',
        $legalPage === 'privacy' => '/privacy/',
        $legalPage === 'terms' => '/terms/',
        $legalPage === 'refund' => '/refund-policy/',
        default => null,
    };
    $libraryPath = webLibraryPath();
    $legacyPath = $libraryPath . '/index.php';
    $searchRequest = $staticPath === null && $path === LIBRARY_PATH . '/search';
    $memberRequest = $staticPath === null && !defined('QUOTES_TEAM_LIBRARY_PAGE')
        && preg_match('#\A/@(' . MEMBER_HANDLE_PATTERN . ')(?:/avatar/([a-f0-9]{64})\.webp|/?)\z#D', $path, $memberMatch) === 1;
    $directoryRequest = $staticPath === null && !defined('QUOTES_TEAM_LIBRARY_PAGE')
        && in_array($path, ['/collections', '/collections/'], true);
    $communityRequest = $memberRequest || $directoryRequest;
    $communityJson = $communityRequest && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    $collectionLikeRequest = $staticPath === null && !defined('QUOTES_TEAM_LIBRARY_PAGE')
        && preg_match('#\A/library/collection/([a-f0-9]{48})/like\z#D', $path, $collectionLikeMatch) === 1;
    $collectionCommentRequest = $staticPath === null && !defined('QUOTES_TEAM_LIBRARY_PAGE')
        && preg_match('#\A/library/collection/([a-f0-9]{48})/comments\z#D', $path, $collectionCommentMatch) === 1;
    $sourceClick = preg_match('#\A' . $libraryPath . '/quote/([1-9][0-9]{0,18})/source-click\z#D', $path, $sourceMatch) === 1;
    $engagementRequest = preg_match('#\A' . $libraryPath . '/quote/([1-9][0-9]{0,18})/engagement\z#D', $path, $engagementMatch) === 1;
    $write = $sourceClick || $engagementRequest || $collectionLikeRequest || $collectionCommentRequest;
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $allowedMethods = $engagementRequest ? ['GET', 'HEAD', 'POST'] : ($write ? ['POST'] : ['GET', 'HEAD']);
    if (!in_array($method, $allowedMethods, true)) {
        header('Allow: ' . implode(', ', $allowedMethods));
        throw new InputError('Method not allowed.', 405);
    }
    if ($collectionCommentRequest) {
        header('Cache-Control: private, no-store');
        if (empty(publicWebScope(useResearchSession: false)['website'])) {
            throw new InputError('Collection not found.', 404);
        }
        startQuotesSession();
        $commenter = currentUser();
        $validToken = hash_equals(csrf(), input($_POST, 'csrf', 128));
        session_write_close();
        if (($commenter['role'] ?? null) !== 'customer') {
            throw new InputError('Sign in with a member account to comment.', 401);
        }
        if (!$validToken) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        $quotePage = min(1000, positiveId($_POST['page'] ?? 1));
        $commentPage = positiveId($_POST['comments_page'] ?? 1);
        $token = $collectionCommentMatch[1];
        $result = changePublicCollectionComment($token, (int) $commenter['id'], $_POST);
        $anchor = in_array($result['intent'], ['post', 'edit'], true) ? 'collection-comment-' . $result['id'] : 'collection-comments';
        $location = customerCollectionPublicPath($token) . '?' . http_build_query([
            'page' => $quotePage,
            'comments_page' => $result['intent'] === 'post' ? 1 : $commentPage,
        ]) . '#' . $anchor;
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            reply(['intent' => $result['intent'], 'location' => $location]);
        }
        header('Location: ' . $location, true, 303);
        exit;
    }
    if ($collectionLikeRequest) {
        header('Cache-Control: private, no-store');
        if (empty(publicWebScope(useResearchSession: false)['website'])) {
            throw new InputError('Collection not found.', 404);
        }
        startQuotesSession();
        $liker = currentUser();
        $validToken = hash_equals(csrf(), $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        session_write_close();
        if ($liker === null) {
            throw new InputError('Sign in to like a collection.', 401);
        }
        if (!$validToken) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        reply(changePublicCollectionLike($collectionLikeMatch[1], (int) $liker['id'], input($_POST, 'liked', 1, true)));
    }
    if ($sitemapRequest) {
        $scope = publicWebScope(useResearchSession: false);
        if (empty($scope['website'])) {
            throw new InputError('Sitemap not found.', 404);
        }
        $paths = webSitemapPaths($scope);
        header('Content-Type: application/xml; charset=UTF-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($paths as $urlPath) {
            echo '  <url><loc>' . htmlspecialchars($scope['origin'] . $urlPath, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc></url>\n";
        }
        echo "</urlset>\n";
        exit;
    }
    if ($path === $legacyPath || str_starts_with($path, $legacyPath . '/')) {
        $suffix = substr($path, strlen($legacyPath));
        header('Location: ' . $libraryPath . ($suffix !== '' ? $suffix : '/')
            . ($queryString !== '' ? '?' . $queryString : ''), true, 308);
        exit;
    }
    if ($staticPath !== null && $path === $staticPath . 'index.php') {
        header('Location: ' . $staticPath . ($queryString !== '' ? '?' . $queryString : ''), true, 308);
        exit;
    }
    if ($communityRequest) {
        $route = $path;
    } elseif ($staticPath !== null && $path === $staticPath) {
        $route = rtrim($staticPath, '/');
    } elseif (in_array($path, [webHomePath(), $libraryPath, $libraryPath . '/'], true)) {
        $route = '';
    } elseif (str_starts_with($path, $libraryPath . '/')) {
        $route = substr($path, strlen($libraryPath));
    } else {
        throw new InputError('Page not found.', 404);
    }

    if ($staticPath === null && !defined('QUOTES_TEAM_LIBRARY_PAGE') && preg_match(
        '#\A/collection/([a-f0-9]{48})/(track|cover)/([1-9][0-9]{0,18})\z#D', $route, $collectionMedia
    )) {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: private, no-store');
        if (empty(publicWebScope(useResearchSession: false)['website'])) {
            throw new InputError('Collection media not found.', 404);
        }
        $mediaId = positiveId($collectionMedia[3]);
        if ($collectionMedia[2] === 'cover') {
            servePublishedCollectionCover($collectionMedia[1], $mediaId, $method === 'HEAD');
        }
        serveCustomerTrack(null, $mediaId, $method === 'HEAD', $collectionMedia[1]);
    }
    if ($staticPath === null && !defined('QUOTES_TEAM_LIBRARY_PAGE') && preg_match(
        '#\A(?:/collection/(?<token>[a-f0-9]{48})(?<play>/play)?|/collection-player/(?<id>[1-9][0-9]{0,18}))\z#D',
        $route, $match, PREG_UNMATCHED_AS_NULL
    )) {
        header('X-Robots-Tag: noindex, nofollow');
        $scope = publicWebScope(useResearchSession: false);
        if (empty($scope['website'])) {
            throw new InputError('Collection not found.', 404);
        }
        startQuotesSession();
        $visitor = currentUser();
        $authToken = csrf();
        session_write_close();
        $collectionPlayback = null;
        if ($match['id'] !== null || $match['play'] !== null) {
            header('Vary: X-Quotes-Library-Fragment');
            $requestScope = $_SERVER['HTTP_X_QUOTES_LIBRARY_FRAGMENT'] ?? null;
            if ($requestScope !== null && $requestScope !== 'public') {
                throw new InputError('Library access changed. Reload the page to continue.', 409);
            }
            $collectionId = $match['id'] === null ? null : positiveId($match['id']);
            $customerId = null;
            if ($collectionId !== null) {
                header('Cache-Control: private, no-store');
                if (($visitor['role'] ?? null) !== 'customer') {
                    throw new InputError('Sign in to your customer account to play this collection.', 401);
                }
                $customerId = (int) $visitor['id'];
                requireCustomerFeature($customerId, 'collections');
                $collectionPath = customerCollectionPath($collectionId);
                $playerPath = customerCollectionPlayerPath($collectionId);
            } else {
                $collectionPath = customerCollectionPublicPath($match['token']);
                $playerPath = $collectionPath . '/play';
            }
            $page = 1;
            $slide = positiveId($_GET['slide'] ?? 1);
            db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            [$collection, $position, $rows, $profile, $playback] = transaction(function () use ($scope, $match, $slide, $customerId, $collectionId): array {
                $collection = $collectionId === null ? publishedCustomerCollection($match['token']) : customerCollection($customerId, $collectionId);
                $position = customerCollectionSlide($scope, (int) $collection['id'], $slide);
                $rows = $position === null ? [] : webPublicQuotes($scope, 'quote', (int) $position['id']);
                $authorId = $rows[0]['author_id'] ?? null;
                $profile = $authorId === null ? [] : webAuthorProfile($scope, (int) $authorId);
                return [$collection, $position, $rows, $profile, customerCollectionPlayback((int) $collection['id'], $match['token'])];
            });
            $collection['cover_url'] = customerCollectionCover($collection, $match['token']);
            $number = (int) ($position['slide_number'] ?? 0);
            $count = (int) ($position['slide_count'] ?? 0);
            $next = $count > 1;
            $collectionPlayback = [
                'back' => $collectionPath,
                'previous' => $playerPath . '?slide=' . ($number > 1 ? $number - 1 : $count),
                'next' => $playerPath . '?slide=' . ($number < $count ? $number + 1 : 1),
                'seconds' => $playback['seconds'],
                'autoplay' => $playback['autoplay'],
                'tracks' => $playback['musicEnabled'] ? $playback['tracks'] : [],
            ];
            $scene = $rows ? webTopicFor($rows[0], null) : 'peace';
            $quoteSource = $rows ? webQuoteSourceDetails($scope, $rows[0]) : null;
            $categories = array_column(categoryList(), 'label', 'id');
            if ($requestScope !== null) {
                header('X-Quotes-Library-Body: public');
            }
        } else {
            $page = min(1000, positiveId($_GET['page'] ?? 1));
            $collection = publicCustomerCollection($scope, $match['token'], $page,
                $visitor === null ? null : (int) $visitor['id'], ($visitor['role'] ?? null) === 'customer',
                positiveId($_GET['comments_page'] ?? 1));
            $collectionPath = customerCollectionPublicPath($match['token']);
        }
        header('Content-Type: text/html; charset=UTF-8');
        if ($method === 'GET') {
            require $root . '/app/views/public-collection.php';
        }
        exit;
    }

    if ($communityRequest) {
        header('Cache-Control: private, no-store');
        $scope = publicWebScope(useResearchSession: false);
        if (empty($scope['website'])) {
            throw new InputError('Page not found.', 404);
        }
        if ($memberRequest && isset($memberMatch[2])) {
            servePublicMemberAvatar(strtolower($memberMatch[1]), $memberMatch[2], $method === 'HEAD');
        }
        if ($directoryRequest && $path === '/collections') {
            header('Location: /collections/' . ($queryString === '' ? '' : '?' . $queryString), true, 308);
            exit;
        }
        startQuotesSession();
        $scope['visitor'] = currentUser();
        $scope['auth_token'] = csrf();
        session_write_close();
        header('Cache-Control: private, no-store');
    } elseif ($staticPath !== null) {
        startQuotesSession();
        $visitor = currentUser();
        $scope = ['origin' => 'https://quotes.wizaya.com', 'preview' => false, 'visitor' => $visitor, 'auth_token' => csrf(),
            'public_search' => !researchLibraryActive($visitor, researchLibraryGeneration())];
        session_write_close();
    } else {
        $scope = publicWebScope();
    }
    if (!empty($scope['research'])) {
        header('Cache-Control: private, no-store');
    }
    if ($scope['preview']) {
        header('X-Robots-Tag: noindex, nofollow');
    }
    if ($searchRequest) {
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow');
        if (!webSearchAvailable($scope)) {
            throw new InputError('Public search is unavailable in this view.', 404);
        }
        $term = input($_GET, 'q', 200, true);
        $cursor = input($_GET, 'after', 64);
        db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $quotesOnly = ($_GET['type'] ?? '') === 'quote';
        reply(transaction(static fn(): array => webSearch($scope, $term, $cursor, $quotesOnly)));
    }
    if (preg_match('#\A/scenes/([a-z]+)\.webp\z#D', $route, $match) && in_array($match[1], LIBRARY_TOPICS, true)) {
        $asset = $root . '/assets/library-scenes/' . $match[1] . '.webp';
        if (!is_file($asset)) {
            throw new InputError('Scene not found.', 404);
        }
        header('Content-Type: image/webp');
        readfile($asset);
        exit;
    }
    $fragmentScope = match (true) {
        !empty($scope['research']) => 'research',
        !empty($scope['team']) => 'team',
        $scope['preview'] => 'fixture',
        default => 'public',
    };
    $canReadCatalog = $scope['preview'] || !empty($scope['website']);
    if ($engagementRequest) {
        $quoteId = positiveId($engagementMatch[1]);
        reply($method === 'POST' ? changeQuoteEngagement($scope, $quoteId) : readReflectionReplies($scope, $quoteId));
    }
    if ($sourceClick) {
        $libraryDb = $scope['connection'] ?? db();
        $libraryDb->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ WRITE');
        $libraryDb->beginTransaction();
        recordQuoteSourceClick($scope, $fragmentScope, $canReadCatalog, positiveId($sourceMatch[1]));
        $libraryDb->commit();
        http_response_code(204);
        exit;
    }

    $shareCardRequest = preg_match('#\A/quote/[0-9]+/share-card/([a-f0-9]{64})\.jpg\z#D', $route, $shareCardMatch) === 1;
    $reflectionAvatarRequest = preg_match('#\A/quote/([1-9][0-9]{0,18})/(?:reflection-avatar/([a-f0-9]{32})|reply-avatar/([1-9][0-9]{0,18}))/([a-f0-9]{64})\z#D',
        $route, $avatarMatch, PREG_UNMATCHED_AS_NULL) === 1;
    $assetRequest = $shareCardRequest || $reflectionAvatarRequest
        || preg_match('#\A/(?:quote/[0-9]+/copy|author/[0-9]+/portrait)\z#D', $route) === 1;
    $fragment = !$assetRequest && isset($_SERVER['HTTP_X_QUOTES_LIBRARY_FRAGMENT']);
    if (!$assetRequest) {
        header('Vary: X-Quotes-Library-Fragment' . ($communityRequest ? ', Accept' : ''));
    }
    if ($fragment && $_SERVER['HTTP_X_QUOTES_LIBRARY_FRAGMENT'] !== $fragmentScope) {
        throw new InputError('Library access changed. Reload the page to continue.', 409);
    }
    $shell = $scope['preview'] && !$fragment && !$assetRequest;

    $section = 'home';
    $title = 'Quotes Library';
    $rows = [];
    $profile = [];
    $quoteSource = null;
    $quoteSourceWorkPath = null;
    $shareCard = null;
    $authorPortraits = [];
    $notice = null;
    $canonicalPath = webHomePath();
    $next = false;
    $page = 1;
    $shuffle = null;
    $category = null;
    $authorId = null;
    $scene = null;
    $counts = [];
    $reflections = [];
    $engagement = null;
    $categories = [];
    if ($staticPath === null && (!$shell || preg_match('#\A/(?:category|quote|author)/#D', $route))) {
        $libraryDb = $scope['connection'] ?? db();
        $libraryDb->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $libraryDb->beginTransaction();
    }

    if ($communityRequest) {
        $visitorId = $scope['visitor'] === null ? null : (int) $scope['visitor']['id'];
        $after = input($_GET, 'after', 48);
        if ($memberRequest) {
            $memberProfile = publicMemberProfile($scope, strtolower($memberMatch[1]), $after, $visitorId);
            $section = 'member-profile';
            $title = $memberProfile['display_name'];
            $canonicalPath = memberProfilePath($memberProfile['handle']);
            if ($path !== $canonicalPath) {
                header('Location: ' . $canonicalPath . ($queryString === '' ? '' : '?' . $queryString), true, 308);
                exit;
            }
            $communityData = array_diff_key($memberProfile, ['is_owner' => true]);
        } else {
            $topic = input($_GET, 'topic', 24);
            if ($topic !== '' && !in_array($topic, LIBRARY_TOPICS, true)) {
                throw new InputError('Collections topic not found.', 404);
            }
            $publicCollections = publicCollectionsDirectory($scope, $topic === '' ? null : $topic, $after, $visitorId);
            $section = 'public-collections';
            $title = 'Collections';
            $canonicalPath = '/collections/';
            $communityData = $publicCollections;
        }
        if ($communityJson) {
            $libraryDb->commit();
            reply($communityData);
        }
    } elseif ($pricingPage) {
        $section = $pricingDetail === null ? 'pricing' : 'pricing-detail';
        $pricingCatalog = customerPublicPricingCatalog();
        $detailPlans = commercePlanDetailProducts();
        $title = 'Pricing';
        if ($pricingDetail !== null) {
            $detailId = $detailPlans[$pricingDetail] ?? null;
            if (!isset($pricingCatalog['labels'][$detailId])) {
                throw new InputError('Plan not found.', 404);
            }
            $title = $pricingCatalog['labels'][$detailId];
        }
        $pricingSandbox = $pricingLive = null;
        if (!$fragment && ($scope['visitor']['role'] ?? null) === 'customer'
            && commerceUsesDefaultPlan(customerBasePlan((int) $scope['visitor']['id']))) {
            $settings = paddleSandboxNewCheckoutSettings();
            if ($settings !== null && paddleSandboxRequestOriginMatches($settings)) {
                $pricingSandbox = $settings['client_token'];
                header('Cache-Control: private, no-store');
                header('Content-Security-Policy: ' . $libraryPolicy . paddleSandboxOverlayPolicy());
            }
        }
        if (!$fragment && ($scope['visitor']['role'] ?? null) === 'customer'
            && customerLivePurchasePlans((int) $scope['visitor']['id'])) {
            $pricingLive = paddleLiveNewCheckoutSettings()['client_token'];
            header('Cache-Control: private, no-store');
            header('Content-Security-Policy: ' . $libraryPolicy . paddleLiveOverlayPolicy());
        }
        $canonicalPath = $staticPath;
        $monthlyPrices = customerApprovedMonthlyPrices();
        $visitor = $scope['visitor'] ?? null;
        $pricingOffer = null;
        $offerNotice = $_GET['offer'] ?? '';
        if ($pricingDetail === null && ($visitor['role'] ?? null) === 'customer'
            && is_string($offerNotice) && ctype_digit($offerNotice) && strlen($offerNotice) < 19) {
            $pricingOfferNotice = (int) $offerNotice;
            $customerId = (int) $visitor['id'];
            $campaignId = query("SELECT source_id FROM customer_notifications WHERE id=? AND recipient_id=?
                AND kind='discount_campaign'", [$pricingOfferNotice, $customerId])->fetchColumn();
            if ($campaignId) {
                $pricingOffer = customerCampaignOffers($customerId, (int) $campaignId)[0] ?? null;
            }
            header('Cache-Control: private, no-store');
        }
        require $root . '/app/views/pricing-data.php';
    } elseif ($manualPage) {
        require $root . '/app/customer-manual.php';
        $manualHtml = customerManual();
        $section = 'api-manual';
        $title = 'API User Manual';
        $canonicalPath = '/api-manual/';
    } elseif ($aboutPage) {
        $section = 'about';
        $title = 'About Us';
        $canonicalPath = $staticPath;
    } elseif ($legalPage !== null) {
        $section = $legalPage;
        $title = match ($legalPage) {
            'privacy' => 'Privacy Policy',
            'terms' => 'Terms of Service',
            'refund' => 'Refund Policy',
        };
        $canonicalPath = $staticPath;
    } elseif ($route === '' || $route === '/' || preg_match('#\A/discover/([a-z]+)\z#D', $route, $discovery)) {
        $category = $discovery[1] ?? null;
        if ($category !== null && !in_array($category, LIBRARY_TOPICS, true)) {
            throw new InputError('Category not found.', 404);
        }
        if ($category !== null) {
            $canonicalPath = $libraryPath . '/discover/' . $category;
        }
        $previous = $_GET['another'] ?? null;
        $previous = $previous === null ? 0 : positiveId($previous);
        $requested = $category === null && !empty($scope['website']) && isset($_GET['featured'])
            ? positiveId($_GET['featured']) : null;
        $featured = $canReadCatalog && !$shell
            ? webPublicQuotes($scope, $requested === null ? 'random' : 'featured', $requested ?? $previous, topic: $category) : [];
        if ($requested !== null && (int) ($featured[0]['id'] ?? 0) !== $requested) {
            throw new InputError('Featured quote not found.', 404);
        }
        $rows = array_slice($featured, 0, 1);
        $next = count($featured) > 1;
        if ($category === null && $rows) {
            $quoteSource = webQuoteSourceDetails($scope, $rows[0]);
            if ($rows[0]['author_id'] !== null) {
                $profile = webAuthorProfile($scope, (int) $rows[0]['author_id']);
            }
        }
        $scene = $rows ? webTopicFor($rows[0], $category) : ($category ?? ($scope['preview'] && !$shell ? null : 'peace'));
        $counts = $canReadCatalog && !$shell ? webCategoryCounts($scope) : [];
    } elseif (preg_match('#\A/category/([a-z]{2,24})\z#D', $route, $match)) {
        $section = 'category';
        $category = $match[1];
        $canonicalPath = $libraryPath . '/category/' . $category;
        $scene = $category;
        $title = webQuery($scope, 'SELECT label FROM categories WHERE id = ?', [$category])->fetchColumn();
        if ($title === false) {
            throw new InputError('Category not found.', 404);
        }
        $page = min(10000, positiveId($_GET['page'] ?? 1));
        $shuffle = $_GET['shuffle'] ?? null;
        if ($shuffle !== null && (!is_string($shuffle) || !preg_match('/\A[a-f0-9]{16}\z/D', $shuffle))) {
            throw new InputError('Choose a valid shuffle link.');
        }
        $rows = $canReadCatalog && !$shell ? webPublicQuotes($scope, 'category', $category, ($page - 1) * 12, shuffle: $shuffle) : [];
    } elseif ($reflectionAvatarRequest) {
        $id = positiveId($avatarMatch[1]);
        if (empty($scope['website']) || $scope['preview'] || !webPublicQuotes($scope, 'quote', $id)) {
            throw new InputError('Reflection photo not found.', 404);
        }
        $photo = $avatarMatch[2] !== null
            ? webQuoteReflectionAvatar($id, $avatarMatch[2], $avatarMatch[4])
            : webQuoteReplyAvatar($id, positiveId($avatarMatch[3]), $avatarMatch[4]);
        if ($photo === null) {
            throw new InputError('Reflection photo not found.', 404);
        }
        $libraryDb->commit();
        header('Cache-Control: private, no-store');
        header('Content-Type: image/webp');
        header('Content-Length: ' . strlen($photo));
        if ($method === 'GET') {
            echo $photo;
        }
        exit;
    } elseif ($canReadCatalog && preg_match('#\A/quote/([1-9][0-9]{0,18})(/copy|/share-card/[a-f0-9]{64}\.jpg)?\z#D', $route, $match)) {
        $id = positiveId($match[1]);
        $section = 'quote';
        $canonicalPath = webQuotePath($id);
        $rows = $shell ? [] : webPublicQuotes($scope, 'quote', $id);
        $credit = $shell ? webLibraryCredit($scope, $id, 'quote') : ($rows[0]['author'] ?? null);
        if ($shareCardRequest) {
            if (empty($scope['website']) || !$rows) {
                throw new InputError('Share card not found.', 404);
            }
            $card = webQuoteShareCard($rows[0]);
            if (!hash_equals($card['version'], $shareCardMatch[1])) {
                throw new InputError('Share card not found.', 404);
            }
            $libraryDb->commit();
            $image = cachedShareCard($card);
            $file = fopen($image, 'rb');
            if ($file === false) {
                throw new RuntimeException('Could not open the cached share card.');
            }
            $size = fstat($file)['size'] ?? 0;
            if (!$size) {
                fclose($file);
                throw new RuntimeException('Could not read the cached share card size.');
            }
            header('Content-Type: image/jpeg');
            header('Content-Length: ' . $size);
            fpassthru($file);
            fclose($file);
            exit;
        }
        if (isset($match[2])) {
            if (!$rows || !$rows[0]['can_copy']) {
                throw new InputError('Attributed copying is unavailable.', 404);
            }
            $libraryDb->commit();
            header('Content-Type: text/plain; charset=UTF-8');
            echo webAttributedText($rows[0]);
            exit;
        }
        if ($credit === null) {
            $notice = webWithdrawal($scope, $id);
            if ($notice === null) {
                throw new InputError('Quote not found.', 404);
            }
            http_response_code(410);
            $title = 'Quote withdrawn';
        } else {
            $title = 'Quote by ' . $credit;
        }
        if ($shell && $credit !== null) {
            $scene = 'peace';
        } elseif ($rows) {
            $topic = $_GET['topic'] ?? null;
            $scene = webTopicFor($rows[0], is_string($topic) ? $topic : null);
            $quoteSource = webQuoteSourceDetails($scope, $rows[0]);
            if (webQuoteSourceUrl($quoteSource) !== null) {
                $quoteSourceWorkPath = webQuoteSourceWorkPath($scope, $id);
            }
            if ($rows[0]['author_id'] !== null) {
                $profile = webAuthorProfile($scope, (int) $rows[0]['author_id']);
            }
            if (!empty($scope['website'])) {
                $engagement = webQuoteEngagement($id, $scope['visitor']);
                if (!$fragment) {
                    $shareCard = webQuoteShareCard($rows[0]);
                }
            }
            $fixturePath = $scope['reflections_path'] ?? ($root . '/config/library-reflections.php');
            if ($scope['preview'] && empty($scope['research']) && is_file($fixturePath)) {
                $reflections = (require $fixturePath)[$id] ?? [];
            }
        }
    } elseif ($canReadCatalog && preg_match('#\A/author/([1-9][0-9]{0,18})(?:(/portrait)|_[A-Za-z0-9_%\-]+)?\z#D', $route, $match)) {
        $authorId = positiveId($match[1]);
        $section = 'author';
        $page = isset($match[2]) ? 1 : min(10000, positiveId($_GET['page'] ?? 1));
        $researchPortraitRequest = isset($match[2]) && !empty($scope['research']);
        // The public portrait route checks author visibility through the credit lookup below.
        $publicPortraitRequest = isset($match[2]) && !empty($scope['website']);
        $rows = $shell || $researchPortraitRequest || $publicPortraitRequest
            ? [] : webPublicQuotes($scope, 'author', $authorId, ($page - 1) * 12);
        $credit = $rows[0]['author'] ?? null;
        if (!empty($scope['website']) && $rows !== []) {
            // The author quote list already confirmed this profile's public visibility.
            $name = webQuery($scope, 'SELECT name FROM authors WHERE id = ?', [$authorId])->fetchColumn();
            $credit = $name === false ? null : $name;
        } elseif ($shell || $researchPortraitRequest || !empty($scope['website']) || ($credit === null && $page > 1)) {
            $credit = webLibraryCredit($scope, $authorId, 'author');
        }
        if ($credit === null) {
            if (!isset($match[2]) && ($aliasQuote = webLegacyWorkAttributionQuote($scope, $authorId)) !== null) {
                $destination = webQuoteSourceWorkPath($scope, $aliasQuote) ?? webQuotePath($aliasQuote);
                $libraryDb->commit();
                header('Location: ' . $destination, true, 302);
                exit;
            }
            throw new InputError('Author not found.', 404);
        }
        $title = $credit;
        $publicAuthorPage = !empty($scope['website']) && !isset($match[2]);
        $canonicalPath = webAuthorPath($authorId, $publicAuthorPage ? $credit : null);
        if ($publicAuthorPage && $path !== $canonicalPath) {
            $libraryDb->commit();
            header('Location: ' . $canonicalPath . ($queryString !== '' ? '?' . $queryString : ''), true, 308);
            exit;
        }
        $profile = $shell ? [] : webAuthorProfile($scope, $authorId);
        if (isset($match[2])) {
            if (empty($profile['has_portrait'])) {
                throw new InputError('Portrait not available.', 404);
            }
            if (!empty($scope['research'])) {
                $size = $_GET['size'] ?? null;
                if ($size !== null && $size !== 'thumb') {
                    throw new InputError('Portrait not available.', 404);
                }
                $path = researchPortraitFile($authorId, $size === 'thumb');
                $file = @fopen($path, 'rb');
                if ($file === false) {
                    throw new InputError('Portrait not available.', 404);
                }
                $libraryDb->commit();
                header('Content-Type: image/webp');
                header('Content-Length: ' . fstat($file)['size']);
                fpassthru($file);
                fclose($file);
                exit;
            }
            $thumbnail = ($_GET['size'] ?? null) === 'thumb';
            $editorial = webPinnedPortraitCreditApproval($profile)['editorial_renditions'] ?? null;
            if ($editorial !== null) {
                $bytes = publicVerifiedEditorialPortrait($editorial, $thumbnail && ($_GET['format'] ?? null) !== 'original');
                if ($bytes === null) {
                    throw new InputError('Portrait not available.', 404);
                }
                $libraryDb->commit();
                header('Content-Type: image/webp');
                header('Content-Length: ' . strlen($bytes));
                if ($method === 'GET') {
                    echo $bytes;
                }
                exit;
            }

            $version = ($_GET['format'] ?? null) === 'original' ? null : ($profile['portrait_version'] ?? null);
            $variantPath = $version === null ? null : publicPortraitVariantPath($version, $thumbnail);
            $variant = $variantPath !== null && is_file($variantPath) ? @file_get_contents($variantPath) : false;
            $original = null;
            if (!$variant) {
                $image = !empty($scope['website']) ? profileImageColumns('portrait', 'portrait') : 'portrait AS image_blob';
                $row = webQuery($scope, "SELECT $image FROM public_author_profiles WHERE author_id = ? AND country_code = ?",
                    [$authorId, $scope['country']])->fetch();
                $original = profileImageRead($row);
                if ($original === null) {
                    throw new InputError('Portrait not available.', 404);
                }
            }
            $libraryDb->commit();
            if (!$variant && $variantPath !== null) {
                $variant = generatePublicPortraitVariant($variantPath, $original, $thumbnail);
            }
            $bytes = $variant ?: $original;
            header('Content-Type: ' . ($variant ? 'image/webp' : $profile['portrait_type']));
            header('Content-Length: ' . strlen($bytes));
            if ($method === 'GET') {
                echo $bytes;
            }
            exit;
        }
    } elseif (webSourcesAvailable($scope) && preg_match('#\A/sources/portrait/([1-9][0-9]{0,18})/?\z#D', $route, $portraitRoute)) {
        $authorId = positiveId($portraitRoute[1]);
        $portraitAuthor = webLibraryCredit($scope, $authorId, 'author');
        $profile = $portraitAuthor === null ? [] : webAuthorProfile($scope, $authorId);
        if (empty($profile['has_portrait']) || webSourceLink($profile['portrait_source_url'] ?? null) === null) {
            throw new InputError('Portrait source not found.', 404);
        }
        $canonicalPath = webPortraitSourcePath($authorId);
        if ($path !== $canonicalPath) {
            header('Location: ' . $canonicalPath, true, 308);
            exit;
        }
        $section = 'sources-portrait';
        $title = 'Portrait source for ' . $portraitAuthor;
    } elseif (preg_match('#\A/sources(?:/([a-z-]+)(?:/([a-f0-9]{24}))?)?/?\z#D', $route, $sourceRoute)) {
        $sourceCategory = $sourceRoute[1] ?? null;
        $sourceWork = $sourceRoute[2] ?? null;
        $sourcesPage = webSourcesPage($scope, $sourceCategory, $sourceWork);
        $canonicalPath = webSourcesPath($sourceCategory, $sourceWork);
        if ($path !== $canonicalPath) {
            header('Location: ' . $canonicalPath, true, 308);
            exit;
        }
        $section = $sourceWork !== null ? 'sources-work' : ($sourceCategory !== null ? 'sources-category' : 'sources');
        $title = $sourcesPage['work']['title'] ?? $sourcesPage['category']['label'] ?? 'All Sources';
    } elseif ($route === '/authors') {
        $section = 'authors';
        $canonicalPath = $libraryPath . '/authors';
        $title = 'Authors';
        $page = min(10000, positiveId($_GET['page'] ?? 1));
        $showAuthorLetters = !empty($scope['website']) && empty($scope['research']);
        $requestedLetter = $_GET['letter'] ?? null;
        $authorLetter = $showAuthorLetters && is_string($requestedLetter) && preg_match('/\A[A-Za-z]\z/', $requestedLetter)
            ? strtoupper($requestedLetter)
            : null;
        $rows = $canReadCatalog && !$shell ? webAuthors($scope, ($page - 1) * 12, $authorLetter) : [];
        $visibleAuthors = array_slice($rows, 0, 12);
        if (!empty($scope['research'])) {
            foreach ($visibleAuthors as $author) {
                $authorPortraits[$author['author_id']] = researchPortrait((int) $author['author_id']);
            }
        } elseif (!empty($scope['website'])) {
            $authorPortraits = webPublicAuthorProfiles($scope, array_column($visibleAuthors, 'author_id'));
        }
    } else {
        throw new InputError('Page not found.', 404);
    }
    if ($section === 'home' && $category === null && !empty($scope['website']) && !$scope['preview']) {
        $pricingLabels = customerPublicPricingCatalog()['labels'];
        $homePlanLabels = [];
        foreach (commercePlanDetailProducts() as $tier => $productId) {
            if (isset($pricingLabels[$productId])) $homePlanLabels[$tier] = $pricingLabels[$productId];
        }
    }
    if ($staticPath === null && !$shell) {
        $categories = array_column(categoryList($libraryDb), 'label', 'id');
    }
    if (isset($libraryDb)) {
        $libraryDb->commit();
    }
    if ($fragment) {
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Quotes-Library-Body: ' . $fragmentScope);
    }
    $visitor = $scope['visitor'] ?? null;
    $authToken = $scope['auth_token'] ?? null;
} catch (InputError $error) {
    if (isset($libraryDb) && $libraryDb->inTransaction()) {
        $libraryDb->rollBack();
    }
    if (($engagementRequest ?? false) || ($searchRequest ?? false)
        || ($collectionLikeRequest ?? false) || ($collectionCommentRequest ?? false) || ($communityJson ?? false)) {
        reply(['error' => $error->getMessage()], $error->status);
    }
    http_response_code($error->status);
    if (defined('QUOTES_TEAM_LIBRARY_PAGE') && !isset($_SERVER['HTTP_X_QUOTES_LIBRARY_FRAGMENT'])
        && in_array($error->status, [401, 403], true)) {
        require $root . '/app/views/team-library-denied.php';
        exit;
    }
    header('Content-Type: text/plain; charset=UTF-8');
    exit($error->getMessage());
} catch (Throwable $error) {
    if (isset($libraryDb) && $libraryDb->inTransaction()) {
        $libraryDb->rollBack();
    }
    $operation = match (true) {
        $collectionCommentRequest ?? false => 'Collection comments',
        ($communityRequest ?? false) || ($collectionLikeRequest ?? false) => 'Public member profiles and collections',
        $searchRequest ?? false => 'Quotes Library search',
        $sourceClick ?? false => 'Quotes source click',
        $engagementRequest ?? false => 'Quote engagement',
        $shareCardRequest ?? false => 'Quote share card',
        $sitemapRequest ?? false => 'Quotes sitemap',
        default => 'Quotes Library',
    };
    error_log($operation . ': ' . get_class($error) . ' [' . $error->getCode() . ']');
    if ($shareCardRequest ?? false) {
        error_log('Quote share card detail: ' . $error->getMessage());
        http_response_code(503);
        exit('The quote share card is temporarily unavailable.');
    }
    if ($engagementRequest ?? false) {
        reply(['error' => 'Quote engagement is temporarily unavailable.'], 503);
    }
    if ($searchRequest ?? false) {
        reply(['error' => 'Search is temporarily unavailable. Try again.'], 503);
    }
    if (($collectionLikeRequest ?? false) || ($collectionCommentRequest ?? false) || ($communityJson ?? false)) {
        reply(['error' => 'Collections are temporarily unavailable.'], 503);
    }
    http_response_code(503);
    exit(($sourceClick ?? false) ? 'Source click unavailable.' : 'The library is temporarily unavailable.');
}
require $root . '/app/views/public-library.php';
