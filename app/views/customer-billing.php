<?php
$selectedPlan = $_GET['plan'] ?? null;
$pricingCountry = commercePricingCountry($_GET['country'] ?? null);
$billingPlan = customerPlan($customerId);
$billingBasePlan = customerBasePlan($customerId);
$complimentaryAccess = complimentaryCurrentAccess($customerId);
$liveEntitlement = paddleLiveEntitlement($customerId);
$billingOffer = $liveEntitlement === null
    ? sandboxPlanOffer($billingPlan, customerSandboxPlanOfferId($customerId))
    : (paddleCommerceCatalog('live')['offers'][$liveEntitlement['plan_offer_id']] ?? null);
$billingCopy = commerceProductCopy($billingOffer ?? (currentProducts()[$billingPlan] ?? null));
$billingSummary = $billingCopy['summary'] !== '' ? $billingCopy['summary'] : $billingCopy['caption'];
$purchasePaths = customerSandboxPurchasePaths($billingBasePlan, $customerId);
$purchaseLabels = sandboxPlanLabels();
$livePurchasePlans = customerLivePurchasePlans($customerId);
$livePurchaseLabels = $livePurchasePlans ? array_column(paddleLivePlanOffers(), 'label', 'product_id') : [];
$billingActions = $sandboxBilling['actions'] ?? [];
$billingMode = billingCheckoutSettings(paddleSandboxConfiguration())['mode'];
$portalIntent = match ($billingMode) {
    'sandbox' => ($hasSandboxBillingPortal ?? false) ? 'manage' : null,
    'live' => ($hasLiveBillingPortal ?? false) ? 'live-portal' : null,
    default => null,
};
$sandboxPayments = $purchasePaths !== [] || $billingActions !== [] || ($hasSandboxBillingPortal ?? false);
$cancelLabel = $billingActions['cancel'] ?? null;
$keepLabel = $billingActions['keep'] ?? null;
$cancellationScheduled = !empty($sandboxBilling['cancellation_scheduled']);
unset($billingActions['cancel'], $billingActions['keep']);
unset($purchasePaths['@storage']);
$hasBillingHistory = $showBillingHistory ?? true;
$newCheckout = $billingCheckoutLive ?? $billingCheckoutSandbox ?? null;
?>
<?php if ($newCheckout !== null): ?><script defer src="/assets/paddle-sandbox.js?v=discount-campaigns-helper345"></script><?php endif ?>
<div class="customer-billing" data-customer-billing
    <?php if ($newCheckout !== null): ?>
        <?= isset($billingCheckoutLive) ? 'data-live-checkout' : 'data-sandbox-checkout' ?>
        data-client-token="<?= e($newCheckout['client_token']) ?>" data-csrf="<?= e(csrf()) ?>"
        data-pricing-country="<?= e($pricingCountry) ?>"
    <?php endif ?>
    <?php if (isset($billingPaddleToken)): ?>data-billing-paddle-token="<?= e($billingPaddleToken) ?>"<?php endif ?>>
    <div class="customer-billing-columns<?= $hasBillingHistory ? ' customer-billing-columns--history' : '' ?>">
    <section class="customer-card customer-billing-panel customer-billing-plan" aria-labelledby="billing-plan-label" tabindex="0">
        <h2 id="billing-plan-label">Current plan</h2>
        <p><strong><?= e(customerPlanLabel($billingPlan, $customerId)) ?></strong></p>
        <?php if ($billingSummary !== ''): ?>
            <p><?= e($billingSummary) ?></p>
        <?php endif ?>
        <?php if ($complimentaryAccess !== null): ?>
            <p>Complimentary access ends <strong><?= e(complimentaryAccessEndLabel($complimentaryAccess['ends_at'])) ?></strong>.</p>
        <?php else: ?>
            <p><a href="/pricing/?claim=1" data-complimentary-claim>Claim complimentary access</a></p>
        <?php endif ?>
        <?php if (!empty($sandboxBilling['catalog_reconciliation'])): ?>
            <p role="status">A subscription item needs catalog review. Storage includes verified items.</p>
        <?php endif ?>
        <?php if (commerceUsesDefaultPlan($billingBasePlan) && is_string($selectedPlan) && customerSignupPlan($selectedPlan)): ?>
            <p>Selected plan <strong><?= e($livePurchaseLabels[$selectedPlan] ?? $purchaseLabels[$selectedPlan] ?? currentProducts()[$selectedPlan]['label']) ?></strong></p>
        <?php endif ?>
        <?php if (!empty($sandboxBilling['period']) || !empty($sandboxBilling['date'])): ?>
            <dl class="customer-billing-dates">
                <?php if ($sandboxBilling['period'] !== null): ?>
                    <dt>Current billing period</dt><dd><?= e($sandboxBilling['period']) ?></dd>
                <?php endif ?>
                <?php if ($sandboxBilling['date'] !== null): ?>
                    <dt data-billing-request-label<?= !$cancellationScheduled ? ' hidden' : '' ?>>Cancellation requested</dt>
                    <dd data-billing-requested<?= !$cancellationScheduled ? ' hidden' : '' ?>><?= e($sandboxBilling['cancellation_requested'] ?? 'Unavailable') ?></dd>
                    <dt data-billing-end-label><?= e($sandboxBilling['date_label']) ?></dt>
                    <dd data-billing-end-date><?= e($sandboxBilling['date']) ?> UTC</dd>
                <?php endif ?>
            </dl>
        <?php endif ?>
        <p data-billing-scheduled<?= !$cancellationScheduled ? ' hidden' : '' ?>>
            Cancellation scheduled. Access continues until the date shown above.
        </p>
        <?php if ($portalIntent !== null): ?>
            <div class="customer-billing-actions">
                <button class="ui-button" type="button" data-billing-intent="<?= e($portalIntent) ?>">Manage billing</button>
            </div>
        <?php endif ?>
        <?php if (!$sandboxPayments && !$livePurchasePlans): ?>
            <p>Online checkout is pending.</p>
        <?php endif ?>
        <?php if ($livePurchasePlans || ($purchasePaths && isset($billingCheckoutSandbox))): ?>
            <label>Member discount code (optional) <input class="ui-input" data-member-discount maxlength="32" autocomplete="off"></label>
        <?php endif ?>
        <?php if ($livePurchasePlans): ?>
            <div class="customer-billing-actions">
                <?php foreach (array_keys($livePurchasePlans) as $choice): ?>
                    <div data-checkout-action>
                        <button class="ui-button" type="button" data-checkout-plan="<?= e((string) $choice) ?>">Subscribe to <?= e($livePurchaseLabels[$choice]) ?></button>
                        <p role="status" data-checkout-status></p>
                    </div>
                <?php endforeach ?>
            </div>
        <?php endif ?>
        <?php if ($purchasePaths): ?>
            <?php if (!commerceUsesDefaultPlan($billingBasePlan)): ?>
                <link rel="stylesheet" href="/assets/sandbox-upgrade.css?v=1">
                <script type="module" src="/assets/sandbox-upgrade.js?v=0.21.345-navbar"></script>
            <?php endif ?>
            <div class="customer-billing-actions">
                <?php foreach ($purchasePaths as $choice => $path): ?>
                    <?php if (!commerceUsesDefaultPlan($billingBasePlan)): ?>
                        <div>
                            <button class="ui-button" type="button" data-sandbox-upgrade="<?= e((string) $choice) ?>">Upgrade to <?= e($purchaseLabels[$choice]) ?></button>
                            <p role="status" data-sandbox-upgrade-status></p>
                            <button class="ui-button" type="button" data-sandbox-upgrade-refresh hidden>Refresh Billing</button>
                        </div>
                    <?php elseif (isset($billingCheckoutSandbox)): ?>
                        <div data-checkout-action>
                            <button class="ui-button" type="button" data-checkout-plan="<?= e((string) $choice) ?>">Subscribe to <?= e($purchaseLabels[$choice]) ?></button>
                            <p role="status" data-checkout-status></p>
                        </div>
                    <?php else: ?>
                        <a class="ui-button" href="<?= e($path . ($pricingCountry === '' ? '' : '&country=' . $pricingCountry)) ?>"><?= e('Subscribe to ' . $purchaseLabels[$choice]) ?></a>
                    <?php endif ?>
                <?php endforeach ?>
            </div>
        <?php endif ?>
        <?php if ($billingActions): ?>
            <div class="customer-billing-actions">
                <?php foreach ($billingActions as $intent => $label): ?>
                    <button type="button" class="ui-button" data-billing-intent="<?= e($intent) ?>"><?= e($label) ?></button>
                <?php endforeach ?>
            </div>
        <?php endif ?>
        <?php if ($cancelLabel !== null || $keepLabel !== null): ?>
            <div class="customer-billing-plan-footer">
                <button type="button" class="ui-button ui-button-danger" data-billing-intent="cancel"<?= $cancelLabel === null ? ' hidden' : '' ?>>Cancel subscription</button>
                <button type="button" class="ui-button ui-button-primary" data-billing-intent="keep"<?= $keepLabel === null ? ' hidden' : '' ?>>Keep subscription</button>
            </div>
        <?php endif ?>
    </section>
    <?php if ($hasBillingHistory): ?>
    <section class="customer-card customer-billing-panel" aria-labelledby="billing-history-label" tabindex="0">
        <h2 id="billing-history-label">Billing History</h2>
        <?php if (isset($billingNotice)): ?>
            <p role="alert"><?= e($billingNotice) ?></p>
        <?php elseif (!$sandboxBilling['payments']): ?>
            <p><?= $sandboxBilling['next'] || !empty($_GET['billing_after']) ? 'No payments on this page.' : 'No payments yet.' ?></p>
        <?php else: ?>
            <div class="customer-billing-table-scroll" role="region" aria-label="Subscription payments" tabindex="0">
                <table class="customer-billing-table">
                    <thead>
                        <tr><th scope="col">Plan</th><th scope="col">Billing period</th><th scope="col">Amount Due</th><th scope="col">Billing</th><th scope="col">Payment status</th><th scope="col">Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sandboxBilling['payments'] as $payment): ?>
                            <tr>
                                <th scope="row"><?= e($payment['plan']) ?></th>
                                <td><?= e($payment['period'] ?? '—') ?>
                                    <?php if ($payment['date'] !== null): ?><small>Charge date <?= e($payment['date']) ?> UTC</small><?php endif ?>
                                </td>
                                <td><?= e($payment['amount_due']) ?></td>
                                <td>
                                    <button type="button" class="ui-button ui-button-borderless ui-button-icon"
                                        aria-label="View billing statement" title="View billing statement"
                                        data-billing-intent="statement" data-transaction="<?= e($payment['id']) ?>" disabled></button>
                                </td>
                                <td><?= e($payment['status']) ?></td>
                                <td>
                                    <?php if ($payment['recoverable']): ?>
                                        <a class="ui-button ui-button-primary" href="/sandbox-billing/?recover=<?= e($payment['id']) ?>">Pay Now</a>
                                    <?php endif ?>
                                    <?php if ($payment['invoice']): ?>
                                        <button type="button" class="ui-button ui-button-borderless"
                                            data-billing-intent="invoice"
                                            data-transaction="<?= e($payment['id']) ?>">Show invoice</button>
                                    <?php elseif (!$payment['recoverable']): ?>—<?php endif ?>
                                </td>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
        <?php if (!empty($_GET['billing_after']) || !empty($sandboxBilling['next'])): ?>
            <nav class="customer-billing-actions" aria-label="Billing history pages">
                <?php if (!empty($_GET['billing_after'])): ?><a href="/dashboard/?section=billing">Latest payments</a><?php endif ?>
                <?php if (!empty($sandboxBilling['next'])): ?>
                    <a href="/dashboard/?section=billing&amp;billing_after=<?= e($sandboxBilling['next']) ?>">Older payments</a>
                <?php endif ?>
            </nav>
        <?php endif ?>
    </section>
    <?php endif ?>
    </div>
    <p class="customer-billing-feedback" role="status" data-billing-feedback></p>
</div>
