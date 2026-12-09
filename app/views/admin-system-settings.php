<?php
declare(strict_types=1);
['path' => $path, 'settings' => $settings, 'googleEnabled' => $googleEnabled, 'googleReady' => $googleReady,
    'notice' => $notice, 'error' => $error, 'server' => $server, 'history' => $history, 'edit' => $edit,
    'serverVersion' => $serverVersion, 'maintenance' => $maintenance,
    'integrations' => $integrations, 'smtp' => $smtp] = $adminPage;
$googleOverride = $settings['google_sign_in'] === null ? 'server' : ($settings['google_sign_in'] ? 'enabled' : 'disabled');
?>
<section class="intro"><h1>System Settings</h1></section>
<?php if ($notice): ?><template data-admin-settings-notice><?= e($notice) ?></template><?php endif ?>
<?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="admin-settings-columns">
    <section class="panel admin-settings-column" aria-labelledby="settings-configuration" tabindex="0">
        <div class="admin-settings-heading">
            <h2 id="settings-configuration">Configuration</h2>
            <a data-admin-open data-admin-settings-edit href="<?= e($path . '&edit=server') ?>"
                class="ui-button ui-button-icon ui-button-borderless" aria-label="Edit system settings" title="Edit system settings"></a>
        </div>
        <dl class="admin-settings-list">
            <dt>Google sign-in</dt><dd><?= $googleEnabled ? 'On' : 'Off' ?><?= $googleOverride === 'server' ? ' · Server default' : '' ?></dd>
            <dt>Account image upload limit</dt><dd><?= (int) $settings['image_limit_mb'] ?> MB per file</dd>
            <dt>Account MP3 upload limit</dt><dd><?= (int) $settings['mp3_limit_mb'] ?> MB per file</dd>
            <?php foreach ($server as $label => $value): ?>
                <dt><?= e($label) ?></dt><dd><?= e($value) ?></dd>
            <?php endforeach ?>
        </dl>
    </section>
    <section class="panel admin-settings-column" aria-labelledby="settings-history" tabindex="0">
        <h2 id="settings-history">System settings change log</h2>
        <?php if ($history): ?>
        <div class="report-scroll admin-settings-history">
            <table class="admin-table">
                <thead><tr><th scope="col">Date (UTC)</th><th scope="col">Changed by</th><th scope="col">Changes</th></tr></thead>
                <tbody>
                    <?php foreach ($history as $event): ?>
                        <tr>
                            <td><?= e($event['created_at']) ?></td>
                            <td><?= e($event['actor_email']) ?></td>
                            <td><ul class="admin-settings-changes">
                                <?php foreach ($event['changes'] as $change): ?>
                                    <li><?= e($change) ?></li>
                                <?php endforeach ?>
                            </ul></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <p>No settings changes yet.</p>
        <?php endif ?>
    </section>
</div>
<?php if (in_array($edit, ['server', '1'], true)): ?>
    <template data-admin-editor data-title="Edit system settings">
        <form method="post" enctype="multipart/form-data" class="office-form" action="<?= e($path . '&edit=server') ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="version" value="<?= $serverVersion ?>">
            <input type="hidden" name="runtime_version" value="<?= (int) $settings['version'] ?>">
            <div class="admin-server-tabs" data-admin-editor-tabs>
                <div class="admin-server-fields" data-admin-tab="General">
                    <label>Back-office and API maintenance<select name="maintenance">
                        <option value="0" <?= !$maintenance ? 'selected' : '' ?>>Off</option>
                        <option value="1" <?= $maintenance ? 'selected' : '' ?>>On</option>
                    </select></label>
                    <p>Administrators can still access System Settings during maintenance.</p>
                    <label>Account image upload limit (MB)<input inputmode="numeric" name="image_limit_mb" maxlength="2"
                        value="<?= (int) $settings['image_limit_mb'] ?>" aria-describedby="admin-upload-limits"></label>
                    <label>Account MP3 upload limit (MB)<input inputmode="numeric" name="mp3_limit_mb" maxlength="2"
                        value="<?= (int) $settings['mp3_limit_mb'] ?>" aria-describedby="admin-upload-limits"></label>
                    <p id="admin-upload-limits">Images can be 1–<?= SYSTEM_IMAGE_LIMIT_MB ?> MB per file. MP3s can be 1–<?= SYSTEM_MP3_LIMIT_MB ?> MB per file.</p>
                </div>
                <div class="admin-server-fields" data-admin-tab="Authentication">
                    <label><span id="admin-google-sign-in-label">Google sign-in</span><select name="google_sign_in" aria-labelledby="admin-google-sign-in-label">
                        <option value="server" <?= $googleOverride === 'server' ? 'selected' : '' ?>>Use server default</option>
                        <option value="enabled" <?= $googleOverride === 'enabled' ? 'selected' : '' ?>>On</option>
                        <option value="disabled" <?= $googleOverride === 'disabled' ? 'selected' : '' ?>>Off</option>
                    </select></label>
                    <label>Google OAuth client ID<input name="google_client_id" maxlength="256"
                        value="<?= e($integrations['google_client_id']) ?>"></label>
                    <label>Authorized redirect URI<input value="<?= e(QUOTES_GOOGLE_CALLBACK) ?>" readonly></label>
                    <div data-admin-secret="google_client_secret" data-label="Google client secret"
                        <?= $googleReady ? 'data-saved' : '' ?>></div>
                </div>
                <div class="admin-server-fields" data-admin-tab="Billing">
                    <?php $checkout = $integrations['checkout']; ?>
                    <div class="admin-checkout-settings">
                        <label>Gateway<select name="checkout_gateway"><option value="paddle">Paddle</option></select></label>
                        <label>Mode<select name="checkout_mode">
                            <option value="sandbox" <?= $checkout['mode'] === 'sandbox' ? 'selected' : '' ?>>Sandbox</option>
                            <option value="live" <?= $checkout['mode'] === 'live' ? 'selected' : '' ?>>Live</option>
                        </select></label>
                        <label>Checkout<select name="checkout_enabled">
                            <option value="0" <?= !$checkout['enabled'] ? 'selected' : '' ?>>Off</option>
                            <option value="1" <?= $checkout['enabled'] ? 'selected' : '' ?>>On</option>
                        </select></label>
                    </div>
                    <p>These settings apply to new checkouts.</p>
                    <fieldset class="admin-paddle-fieldset">
                        <legend>Paddle</legend>
                        <div class="admin-paddle-environments">
                            <?php foreach (['paddle_' => 'Sandbox', 'paddle_live_' => 'Live'] as $prefix => $environment): ?>
                                <section class="admin-paddle-column" aria-labelledby="admin-billing-<?= e($environment) ?>">
                                    <h3 id="admin-billing-<?= e($environment) ?>"><?= e($environment) ?></h3>
                                    <?php foreach (['api_key' => 'API key', 'client_token' => 'Client token', 'webhook_secret' => 'Webhook secret'] as $key => $label): ?>
                                        <div data-admin-secret="<?= e($prefix . $key) ?>" data-label="<?= e($label) ?>"
                                            <?= $integrations[$prefix . $key . '_saved'] ? 'data-saved' : '' ?>></div>
                                    <?php endforeach ?>
                                </section>
                            <?php endforeach ?>
                        </div>
                    </fieldset>
                </div>
                <div class="admin-server-fields" data-admin-tab="Mail">
                    <h3>SMTP connection</h3>
                    <div class="admin-mail-grid">
                        <label>SMTP host<input name="smtp_host" maxlength="253" placeholder="smtp.example.com"
                            value="<?= e($smtp['host']) ?>"></label>
                        <label>SMTP port<input inputmode="numeric" name="smtp_port" maxlength="5" value="<?= (int) $smtp['port'] ?>"></label>
                        <label>Encryption<select name="smtp_encryption">
                            <option value="starttls" <?= $smtp['encryption'] === 'starttls' ? 'selected' : '' ?>>STARTTLS (usually port 587)</option>
                            <option value="tls" <?= $smtp['encryption'] === 'tls' ? 'selected' : '' ?>>SSL/TLS (usually port 465)</option>
                        </select></label>
                        <label>Connection timeout (seconds)<input inputmode="numeric" name="smtp_timeout" maxlength="3"
                            value="<?= (int) $smtp['timeout'] ?>"></label>
                        <label>SMTP username<input name="smtp_username" maxlength="254" value="<?= e($smtp['username']) ?>"></label>
                        <div data-admin-secret="smtp_password" data-label="SMTP password"
                            <?= $integrations['smtp_password_saved'] ? 'data-saved' : '' ?>></div>
                    </div>
                    <div data-smtp-remove <?= !$integrations['smtp_password_saved'] ? 'hidden' : '' ?>>
                        <label class="admin-check"><input type="checkbox" name="smtp_remove_password" value="1"> Remove saved SMTP password</label>
                    </div>
                    <h3>Sender identity</h3>
                    <div class="admin-mail-grid">
                        <label>Sender email address<input inputmode="email" name="billing_sender_email" maxlength="254"
                            value="<?= e($integrations['billing_sender_email']) ?>"></label>
                        <label>Sender name (optional)<input name="billing_sender_name" maxlength="100"
                            value="<?= e($integrations['billing_sender_name']) ?>"></label>
                        <label>Reply-to address (optional)<input inputmode="email" name="smtp_reply_to" maxlength="254"
                            value="<?= e($smtp['reply_to']) ?>"></label>
                    </div>
                    <div><button type="button" class="ui-button" data-admin-test-mail>Send Test Mail</button></div>
                </div>
                <div class="admin-server-fields" data-admin-tab="Signing">
                    <label>Catalog signing key<input type="file" name="catalog_file" accept=".pem"></label>
                    <p>Choose a PEM file to import or replace the current key.</p>
                </div>
            </div>
        </form>
        <template data-admin-mail-form>
            <form class="office-form">
                <p>Uses the saved Mail settings. Save any changes before testing them.</p>
                <label>Recipient email address<input type="email" name="recipient" maxlength="254" required></label>
                <label>Subject<input name="subject" maxlength="150" value="Quotes Library SMTP test" required></label>
                <label>Body<textarea name="body" rows="5" maxlength="10000" required>This is a test email from Quotes Library.</textarea></label>
                <button type="submit" hidden></button>
            </form>
        </template>
    </template>
<?php endif ?>
