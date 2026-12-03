<?php
declare(strict_types=1);
?>
<fieldset class="admin-pricing-regions">
    <legend>Country prices</legend>
    <p>Enter a country code or comma-separated codes with the same price.</p>
    <div data-price-overrides></div>
    <p data-empty-country-prices>No country prices. The default USD price applies.</p>
    <button class="ui-button" type="button" data-add-price-override>Add country price</button>
    <template data-price-override>
        <div class="admin-price-override" role="group">
            <label>Country codes<input data-override-field="countries" placeholder="GB" maxlength="800" required></label>
            <label>Currency<select data-override-field="currency">
                <?php foreach (PADDLE_DRAFT_CURRENCIES as $currency => [$digits]): ?>
                    <option value="<?= e($currency) ?>" data-decimals="<?= $digits ?>" <?= $currency === 'USD' ? 'selected' : '' ?>><?= e($currency) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>Amount<input data-override-field="amount" inputmode="decimal" maxlength="12" required></label>
            <button class="ui-button ui-button-borderless" type="button" data-remove-price-override>Remove</button>
        </div>
    </template>
</fieldset>
