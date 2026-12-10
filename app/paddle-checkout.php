<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-area.php';

function paddleIssueCheckout(int $userId, string $productId, string $expectedMode, string $country = '',
    ?callable $request = null, string $discountCode = ''): array
{
    $checkout = billingCheckoutSettings(paddleSandboxConfiguration());
    $mode = $checkout['mode'];
    if (!$checkout['enabled']) {
        throw new InputError('New checkout is currently unavailable.', 404);
    }
    if ($expectedMode !== $mode) {
        throw new InputError('Checkout mode changed. Reload the page and try again.', 409);
    }
    if ($discountCode !== '' && query("SELECT 1 FROM discount_campaigns WHERE code=? AND campaign_type='complimentary'",
        [strtoupper(trim($discountCode))])->fetchColumn()) {
        throw new InputError('Claim complimentary access in Quotes before opening checkout.');
    }
    if ($mode === 'live') {
        return paddleLiveIssueCheckout($userId, $productId, $request, $discountCode);
    }
    $settings = paddleSandboxNewCheckoutSettings();
    if ($settings === null || !paddleSandboxRequestOriginMatches($settings)) {
        throw new InputError('New checkout is currently unavailable.', 404);
    }
    if (!commerceUsesDefaultPlan(customerBasePlan($userId))) {
        throw new InputError('Your plan already includes a subscription. Use Billing to manage it.', 409);
    }
    if (!isset(sandboxPlanOffers()[$productId])) {
        throw new InputError('Choose an available subscription plan.');
    }
    $subscription = query('SELECT subscription_id, subscription_status FROM paddle_sandbox_accounts WHERE user_id = ?',
        [$userId])->fetch();
    if (($subscription['subscription_id'] ?? null) !== null && $subscription['subscription_status'] !== 'canceled') {
        throw new InputError('Cancel the existing Sandbox subscription before starting another checkout.', 409);
    }
    $request ??= 'paddleCommerceRequest';
    $customer = paddleResolveCustomer($userId, $mode, $settings, create: true, request: $request);
    $discount = null;
    if ($discountCode !== '') {
        $offer = sandboxPlanOffer($productId);
        $currency = commerceOfferUnitPrice($offer, $country)['currency_code'];
        $discount = discountCampaignReserve($mode,$userId,strtoupper($discountCode),(string) $offer['offer_id'],
            $offer['provider_price'],$currency,$customer,$settings,$request);
    }
    $draftRequest = static fn($path, $settings, $body, $timeout, $method = 'POST') =>
        $request($mode, $path, $settings, $body, $timeout, $body === null ? 'GET' : $method, 3000);
    return paddleSandboxCheckout($userId, $productId, $draftRequest, $country, $discount);
}
