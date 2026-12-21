<?php
declare(strict_types=1);

require_once __DIR__ . '/paddle-sandbox.php';
require_once __DIR__ . '/product-catalog.php';
require_once __DIR__ . '/paddle-sandbox-changes.php';
require_once __DIR__ . '/paddle-live-checkout.php';
require_once __DIR__ . '/complimentary-access.php';
require_once __DIR__ . '/campaign-notifications.php';

function customerSandboxPurchasePaths(?string $current, ?int $userId = null): array
{
    $settings = paddleSandboxSettings();
    if ($settings === null || !paddleSandboxRequestOriginMatches($settings)) {
        return [];
    }
    if (commerceUsesDefaultPlan($current)) {
        if (paddleSandboxNewCheckoutSettings() === null) {
            return [];
        }
        $paths = [];
        foreach (array_keys(sandboxPlanOffers()) as $plan) {
            $paths[$plan] = '/sandbox-billing/?plan=' . rawurlencode((string) $plan);
        }
        return $paths;
    }
    // Manage only an existing Sandbox subscription, regardless of the new-checkout mode.
    $sandboxPlan = $userId === null ? null : paddleSandboxPlan($userId);
    if ($sandboxPlan !== null) {
        $current = $sandboxPlan;
    } elseif ($userId !== null && paddleLiveEntitlement($userId) !== null) {
        return [];
    }
    $parent = $userId === null ? null : customerSandboxPlanOfferId($userId);
    $paths = [];
    if ($userId !== null) {
        foreach (array_keys(customerSandboxUpgradeOffers($userId, $settings)) as $target) {
            $paths[$target] = '/sandbox-billing/?change=upgrade&plan=' . rawurlencode((string) $target);
        }
    }
    if (sandboxStorageOffers($current, $parent)) {
        $paths['@storage'] = '/sandbox-billing/?change=storage';
    }
    return $paths;
}

function customerSandboxUpgradeOffers(int $userId, array $settings): array
{
    static $offers = [];
    if (!array_key_exists($userId, $offers)) {
        try {
            $account = paddleSandboxChangeAccount($userId, $settings);
            $current = paddleSandboxRead('subscriptions', $account['subscription_id'], $settings);
            $offers[$userId] = paddleSandboxUpgradeOffers($account, paddleSandboxCurrentChange($account, $current));
        } catch (RuntimeException) {
            $offers[$userId] = [];
        }
    }
    return $offers[$userId];
}

function customerSignupPlan(string $plan): bool
{
    if (!commerceProductId($plan) || commerceUsesDefaultPlan($plan)) {
        return false;
    }
    if (billingCheckoutSettings(paddleSandboxConfiguration())['mode'] === 'live') {
        return isset(paddleLivePlanOffers()[$plan]);
    }
    $settings = paddleSandboxSettings();
    if ($settings !== null && paddleSandboxRequestOriginMatches($settings)) {
        return isset(sandboxPlanOffers()[$plan]);
    }
    return (currentProducts()[$plan]['product_status'] ?? null) === 'active'
        && (currentProducts()[$plan]['kind'] ?? null) === 'subscription';
}

function customerSandboxPlanOfferId(int $userId): ?int
{
    $id = paddleSandboxEntitlement($userId)['plan_offer_id'] ?? null;
    return $id === null ? null : (int) $id;
}

function customerConfiguredPlan(int $userId): ?string
{
    $plan = databaseConfig()['customer_area']['account_plans'][$userId] ?? null;
    if (is_string($plan) && commerceProductId($plan)
        && (sandboxPlanOffer($plan) !== null || (currentProducts()[$plan]['kind'] ?? null) === 'subscription')) {
        return $plan;
    }
    return commerceDefaultPlanId();
}

function customerPlan(int $userId): ?string
{
    $base = customerBasePlan($userId);
    if (!commerceUsesDefaultPlan($base)) {
        return $base;
    }
    return complimentaryCurrentAccess($userId)['plan_id'] ?? $base;
}

function customerBasePlan(int $userId): ?string
{
    $live = paddleLiveEntitlement($userId);
    if ($live !== null) {
        return $live['plan_product_id'];
    }
    $entitlement = paddleSandboxEntitlement($userId);
    return $entitlement === null ? customerConfiguredPlan($userId)
        : ($entitlement['plan_product_id'] ?? commerceDefaultPlanId());
}

function customerPlanActions(int $userId): array
{
    $base = customerBasePlan($userId);
    $choices = customerLivePurchasePlans($userId) + array_diff_key(customerSandboxPurchasePaths($base, $userId), ['@storage' => true]);
    return ['canUpgrade' => $choices !== [], 'canManageSubscription' => !commerceUsesDefaultPlan($base)];
}

function customerPlanLabel(?string $plan, int $userId): string
{
    $live = paddleLiveEntitlement($userId);
    if ($live !== null) {
        return paddleCommerceCatalog('live')['offers'][$live['plan_offer_id']]['label'] ?? 'Live subscription';
    }
    if (commerceUsesDefaultPlan(customerBasePlan($userId)) && $plan === (complimentaryCurrentAccess($userId)['plan_id'] ?? null)
        && isset(complimentaryPlans()[$plan])) {
        return complimentaryPlans()[$plan]['label'];
    }
    if (paddleSandboxSettings() !== null) {
        return sandboxPlanOffer($plan, customerSandboxPlanOfferId($userId))['label'] ?? currentProducts()[$plan]['label'] ?? 'Free';
    }
    return currentProducts()[$plan]['label'] ?? 'Free';
}

function customerLocalCapabilities(?string $plan): array
{
    $offer = sandboxPlanOffer($plan);
    if ($offer !== null) {
        return commercePlanCapabilities($offer);
    }
    static $terms;
    $terms ??= query("SELECT v.product_id, t.capabilities FROM commerce_product_versions v
        JOIN commerce_plan_terms t ON t.source_version=v.id
        WHERE v.state='current' ORDER BY v.id")->fetchAll(PDO::FETCH_KEY_PAIR);
    return commercePlanCapabilities(['capabilities' => $terms[$plan] ?? '[]']);
}

function customerHasCapability(int $userId, string $capability): bool
{
    $live = paddleLiveEntitlement($userId);
    if ($live !== null) {
        $offer = paddleCommerceCatalog('live')['offers'][$live['plan_offer_id']] ?? null;
        return in_array($capability, commercePlanCapabilities($offer), true);
    }
    $entitlement = paddleSandboxEntitlement($userId);
    $grant = complimentaryCurrentAccess($userId);
    if ($grant !== null && commerceUsesDefaultPlan(customerBasePlan($userId))) {
        return in_array($capability, commercePlanCapabilities(complimentaryPlans()[$grant['plan_id']] ?? null), true);
    }
    $offerId = $entitlement['plan_offer_id'] ?? null;
    $capabilities = $entitlement === null
        ? customerLocalCapabilities(customerBasePlan($userId))
        : commercePlanCapabilities(sandboxPlanOffer($entitlement['plan_product_id'], $offerId === null ? null : (int) $offerId));
    return in_array($capability, $capabilities, true);
}

function customerMediaQuotaBytes(int $userId): int
{
    $live = paddleLiveEntitlement($userId);
    if ($live !== null) {
        return 1_000_000_000 * ((int) $live['base_storage_gb'] + (int) $live['additional_storage_gb']);
    }
    $entitlement = paddleSandboxEntitlement($userId);
    $grant = complimentaryCurrentAccess($userId);
    if ($grant !== null && commerceUsesDefaultPlan(customerBasePlan($userId))) {
        return commercePlanIncludedStorage($grant['plan_id'], complimentaryPlans()[$grant['plan_id']] ?? null) * 1_000_000_000;
    }
    if ($entitlement === null) {
        $plan = customerConfiguredPlan($userId);
        return customerPlanQuotaBytes($plan);
    }
    $plan = $entitlement['plan_product_id'];
    if (commerceUsesDefaultPlan($plan)) return customerPlanQuotaBytes(commerceDefaultPlanId());
    $historicOffer = $entitlement['plan_offer_id'] === null ? null : sandboxPlanOffer($plan, (int) $entitlement['plan_offer_id']);
    $base = 1_000_000_000 * (int) ($entitlement['base_storage_gb'] ?? $historicOffer['capacity_gb']
        ?? currentProducts()[$plan]['storage_gb'] ?? 0);
    return $base + 1_000_000_000 * (int) $entitlement['storage_gb'];
}

function customerPlanQuotaBytes(?string $plan): int
{
    return commercePlanIncludedStorage($plan, sandboxPlanOffer($plan)) * 1_000_000_000;
}

function customerPublicPricingCatalog(): array
{
    $settings = paddleSandboxSettings();
    if (billingCheckoutSettings($settings)['mode'] === 'live') {
        $offers = paddleLivePlanOffers();
        $labels = array_column($offers, 'label', 'product_id');
        $free = commerceDefaultPlanId();
        if ($free !== null && isset(currentProducts()[$free])) {
            $labels[$free] = currentProducts()[$free]['label'];
        }
        if ($offers !== []) {
            return ['sandbox' => false, 'offers' => $offers, 'labels' => $labels];
        }
        $settings = null;
    }
    $sandbox = $settings !== null && paddleSandboxRequestOriginMatches($settings);
    $offers = $sandbox ? sandboxPublishedBillingOffers(visibleOnly: true) : [];
    $labels = $sandbox
        ? array_intersect_key(sandboxPlanLabels(), $offers)
        : array_map(static fn(array $product): string => $product['label'],
            array_filter(currentProducts(), static fn(array $product): bool => $product['product_status'] === 'active'
                && $product['kind'] === 'subscription'));
    return ['sandbox' => $sandbox, 'offers' => $offers, 'labels' => $labels];
}

function customerApprovedMonthlyPrices(): array
{
    $products = currentProducts();
    $prices = [];
    foreach ($products as $item => $product) {
        $cents = $product['monthly_usd_cents'] ?? null;
        if ($cents !== null && (int) $cents > 0) {
            $prices[$item] = 'US$' . number_format((int) $cents / 100, 2);
        }
    }
    return $prices;
}

function customerAreaMenu(int $userId): array
{
    $config = databaseConfig()['customer_area'] ?? [];
    $nav = [
        'dashboard' => ['Dashboard', 'Activity', '/dashboard/'],
        'notifications' => ['Notifications', 'Activity', '/dashboard/?section=notifications'],
        'reacted' => ['Reacted Quotes', 'My Library', '/dashboard/?section=reacted'],
        'reflections' => ['Reflections', 'My Library', '/dashboard/?section=reflections'],
        'favorites' => ['Favorites', 'My Library', null],
        'collections' => ['Collections', 'My Library', '/dashboard/?section=collections', 'collections'],
        'personal-quotes' => ['Personal Quotes', 'My Library', '/dashboard/?section=personal-quotes'],
        'quote-cards' => ['Quote Cards', 'My Library', '/dashboard/?section=quote-cards', 'quote-images'],
        'api-keys' => ['API Keys', 'Developer', '/dashboard/?section=api-keys', 'api-keys'],
        'billing' => ['Billing', 'Account', '/dashboard/?section=billing'],
        'manage-account' => ['Manage Account', 'Account', null],
        'media-storage' => ['Media Storage', 'Account', '/dashboard/?section=media-storage'],
    ];
    $entries = [];
    foreach ($nav as $id => [$label, $group, $defaultPath]) {
        $feature = $config['features'][$id] ?? [];
        $path = $defaultPath ?? customerLocalPath($feature['path'] ?? null);
        if ($path === null && $id !== 'manage-account') {
            continue;
        }
        $capability = $nav[$id][3] ?? null;
        $locked = $capability !== null && !customerHasCapability($userId, $capability);
        $planName = 'Paid plan';
        $notice = "$label requires a plan that includes $label.";
        $planPath = customerLocalPath($config['feature_plan_paths'][$id] ?? null);
        if ($locked && $id === 'collections' && paddleSandboxSettings() !== null) {
            $planName = 'Paid plan';
            $notice = 'Collections requires a plan that includes Collections.';
            $planPath = null;
        }
        $entries[$id] = ['label' => $label, 'group' => $group, 'path' => $path, 'locked' => $locked,
            'plan' => $planName, 'notice' => $notice,
            'plan_path' => $planPath];
    }
    return $entries;
}

function customerAreaNavigation(array $menu, ?string $plan, bool $hasBillingHistory, bool $hasBillingPortal): array
{
    $menu['collections']['locked'] = false;
    if (commerceUsesDefaultPlan($plan)) {
        unset($menu['media-storage']);
        if ($hasBillingHistory && !$hasBillingPortal) {
            $menu['billing']['label'] = 'Payment history';
        } elseif (!$hasBillingHistory && !$hasBillingPortal) {
            unset($menu['billing']);
        }
    }
    return $menu;
}

function requireCustomerFeature(int $userId, string $id): void
{
    $entry = customerAreaMenu($userId)[$id] ?? null;
    if (!$entry) {
        throw new InputError('This feature is not available.', 404);
    }
    if ($entry['locked']) {
        throw new InputError($entry['notice'], 403);
    }
}

function customerLocalPath(mixed $path): ?string
{
    return is_string($path) && preg_match('#\A/(?!/)[a-zA-Z0-9/_?=&.%-]*\z#D', $path) ? $path : null;
}

function customerActivityScope(): array
{
    return ['website' => true, 'country' => websiteVisitorCountry(), 'language' => WEBSITE_LANGUAGE,
        'now' => (string) query('SELECT UTC_TIMESTAMP(6)')->fetchColumn()];
}

function customerActivityCounts(array $scope, int $userId): array
{
    syncCustomerCampaignNotifications($userId);
    return query(webListingsSql($scope) . ' SELECT
        (SELECT COUNT(*) FROM quote_reactions r JOIN web_listed q ON q.id = r.quote_id WHERE r.user_id = ?) AS reacted,
        (SELECT COUNT(*) FROM quote_reflections r JOIN web_listed q ON q.id = r.quote_id WHERE r.user_id = ?) AS reflections,
        (SELECT COUNT(*) FROM customer_notifications n
            LEFT JOIN web_listed q ON q.id = n.quote_id
            LEFT JOIN customer_collections c ON c.id = n.collection_id
            WHERE n.recipient_id = ? AND n.read_at IS NULL
                AND (q.id IS NOT NULL OR c.public_token IS NOT NULL OR n.kind IN (\'complimentary_campaign\', \'discount_campaign\'))) AS unread',
        [...webListingsParams($scope), $userId, $userId, $userId])->fetch();
}

function customerActivityRows(array $scope, int $userId, string $section, int $page): array
{
    [$fields, $join, $owner, $order] = match ($section) {
        'reacted' => ['activity.created_at', 'quote_reactions activity', 'activity.user_id', 'activity.created_at DESC, q.id DESC'],
        'reflections' => ['activity.body, activity.created_at, LOWER(HEX(activity.public_id)) AS reflection_id,
            (SELECT COUNT(*) FROM reflection_likes l WHERE l.reflection_id = activity.public_id) AS like_count,
            (SELECT COUNT(*) FROM reflection_replies r WHERE r.reflection_id = activity.public_id) AS reply_count',
            'quote_reflections activity', 'activity.user_id', 'activity.created_at DESC, q.id DESC'],
    };
    $offset = ($page - 1) * 20;
    return query(webListingsSql($scope) . " SELECT q.id, q.exact_text, q.author, $fields
        FROM $join JOIN web_listed q ON q.id = activity.quote_id
        WHERE $owner = ? ORDER BY $order LIMIT 21 OFFSET $offset", [...webListingsParams($scope), $userId])->fetchAll();
}

function customerNotificationRows(array $scope, int $userId, int $page = 1, bool $unreadOnly = false, ?int $id = null): array
{
    $params = [...webListingsParams($scope), $userId];
    $filter = $unreadOnly ? ' AND n.read_at IS NULL' : '';
    if ($id !== null) {
        $filter .= ' AND n.id = ?';
        $params[] = $id;
    }
    $offset = ($page - 1) * 20;
    $commentsPerPage = COLLECTION_COMMENTS_PER_PAGE;
    return query(webListingsSql($scope) . " SELECT q.id, q.exact_text, q.author, n.id AS notification_id,
        n.kind, n.read_at, n.created_at, n.reply_id, c.name AS collection_name, c.public_token,
        campaign.id AS campaign_id, campaign.label AS campaign_label, campaign.access_months AS campaign_months,
        c.user_id = n.recipient_id AS own_collection, n.collection_comment_id,
        CASE WHEN n.collection_comment_id IS NOT NULL THEN 1 + (SELECT COUNT(*) FROM public_collection_comments comment
            WHERE comment.collection_id = n.collection_id AND comment.id > n.collection_comment_id) DIV $commentsPerPage END AS comment_page,
        CASE WHEN n.collection_id IS NULL THEN actor.full_name ELSE COALESCE(CONCAT('@', profile.handle),
            CASE WHEN LOWER(TRIM(actor.full_name)) <> LOWER(actor.email) THEN actor.full_name END) END AS actor,
        LOWER(HEX(COALESCE(n.reflection_id, reply.reflection_id))) AS reflection_id,
        parent.user_id = n.recipient_id AS own_reflection
        FROM customer_notifications n
        LEFT JOIN web_listed q ON q.id = n.quote_id
        LEFT JOIN customer_collections c ON c.id = n.collection_id
        LEFT JOIN discount_campaigns campaign ON campaign.id=n.source_id
            AND n.kind IN ('complimentary_campaign', 'discount_campaign')
        LEFT JOIN users actor ON actor.id = n.actor_id AND actor.active = TRUE
        LEFT JOIN public_member_profiles profile ON profile.user_id = actor.id AND profile.profile_enabled AND n.collection_id IS NOT NULL
        LEFT JOIN reflection_replies reply ON reply.id = n.reply_id
        LEFT JOIN quote_reflections parent ON parent.public_id = reply.reflection_id
        WHERE n.recipient_id = ? AND (q.id IS NOT NULL OR c.public_token IS NOT NULL OR campaign.id IS NOT NULL)
        $filter ORDER BY n.created_at DESC, n.id DESC LIMIT 21 OFFSET $offset", $params)->fetchAll();
}

function customerNotificationTarget(array $row): string
{
    if ($row['kind'] === 'discount_campaign') {
        return '/pricing/?offer=' . $row['notification_id'];
    }
    if ($row['kind'] === 'complimentary_campaign') {
        return '/dashboard/?section=notifications&claim=' . $row['notification_id'];
    }
    if ($row['public_token'] !== null) {
        $path = customerCollectionPublicPath($row['public_token']);
        if ($row['collection_comment_id'] !== null) {
            $path .= '?comments_page=' . $row['comment_page'] . '#collection-comment-' . $row['collection_comment_id'];
        }
        return $path;
    }
    $path = webQuotePath($row['id']);
    if ($row['reflection_id'] !== null) {
        $path .= '#reflection-' . $row['reflection_id'];
        if ($row['reply_id'] !== null) {
            $path .= '-reply-' . $row['reply_id'];
        }
    }
    return $path;
}

function markCustomerNotificationsRead(int $userId, ?int $id = null): void
{
    $sql = 'UPDATE customer_notifications SET read_at = UTC_TIMESTAMP(6) WHERE recipient_id = ? AND read_at IS NULL';
    query($id === null ? $sql : $sql . ' AND id = ?', $id === null ? [$userId] : [$userId, $id]);
}
