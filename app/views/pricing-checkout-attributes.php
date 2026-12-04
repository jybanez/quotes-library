<?php if (isset($pricingSandbox)): ?>
    data-sandbox-checkout data-client-token="<?= webE($pricingSandbox) ?>"
    data-csrf="<?= webE($authToken) ?>" data-pricing-country="<?= webE($pricingCountry) ?>" data-checkout-on-pricing
<?php endif ?>
