<div class="pricing-plan-actions"<?= (isset($pricingSandbox, $purchasePaths[$plan]) || isset($pricingLive, $livePurchasePlans[$plan])) ? ' data-checkout-action' : '' ?>>
    <?php if (!$visitor && isset($prices[$plan])): ?>
        <button class="ui-button<?= ($pricingDetail === 'free') ? '' : ' ui-button-primary' ?> pricing-plan-action" type="button" data-auth="register"
            data-auth-price="<?= webE($prices[$plan] . $cadences[$plan]) ?>"<?php if ((string) $plan !== $freePlan): ?>
            data-auth-title="Sign up for <?= webE($label) ?>"
            data-pricing-billing="<?= webE($billingPath . '&plan=' . $plan . $countryQuery) ?>"<?php endif ?>>Sign up for <?= webE($label) ?></button>
    <?php elseif (isset($pricingLive, $livePurchasePlans[$plan])): ?>
        <button class="ui-button ui-button-primary pricing-plan-action" type="button" data-checkout-plan="<?= webE((string) $plan) ?>">Subscribe to <?= webE($label) ?></button>
        <p class="status" role="status" data-checkout-status></p>
    <?php elseif ($state !== null): ?>
        <div class="pricing-plan-state"><?= webE($state) ?></div>
    <?php elseif (isset($purchasePaths[$plan])): ?>
        <?php if (isset($pricingSandbox)): ?>
            <button class="ui-button ui-button-primary pricing-plan-action" type="button" data-checkout-plan="<?= webE((string) $plan) ?>">Subscribe to <?= webE($label) ?></button>
            <p class="status" role="status" data-checkout-status></p>
            <button class="ui-button" type="button" data-checkout-refresh hidden>Refresh Pricing</button>
        <?php elseif (!commerceUsesDefaultPlan($currentPlan)): ?>
            <button class="ui-button ui-button-primary pricing-plan-action" type="button" data-sandbox-upgrade="<?= webE((string) $plan) ?>">Upgrade to <?= webE($label) ?></button>
            <p class="status" role="status" data-sandbox-upgrade-status></p>
            <button class="ui-button" type="button" data-sandbox-upgrade-refresh hidden>Refresh Pricing</button>
        <?php else: ?>
            <a class="ui-button ui-button-primary pricing-plan-action" href="<?= webE($purchasePaths[$plan] . $countryQuery) ?>">Upgrade to <?= webE($label) ?></a>
        <?php endif ?>
    <?php endif ?>
</div>
