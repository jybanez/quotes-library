<?php if (isset($pricingSandbox) || isset($pricingLive)): ?>
    <?= isset($pricingLive) ? 'data-live-checkout' : 'data-sandbox-checkout' ?> data-client-token="<?= webE($pricingLive ?? $pricingSandbox) ?>"
    data-csrf="<?= webE($authToken) ?>" data-pricing-country="<?= webE($pricingCountry) ?>" data-checkout-on-pricing
<?php endif ?>
