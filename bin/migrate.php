<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
$configPath = $root . '/config/local.php';
$database = 'wizaya_quotes';
$serviceUser = 'wizaya_quotes_app';
$host = '127.0.0.1';
$admin = new PDO("mysql:host=$host;charset=utf8mb4", getenv('QUOTES_DB_ADMIN') ?: 'root',
    getenv('QUOTES_DB_ADMIN_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$admin->exec("CREATE DATABASE IF NOT EXISTS $database CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
$admin->exec("USE $database");
if ((int) $admin->query("SELECT GET_LOCK('wizaya_quotes_schema_migration', 10)")->fetchColumn() !== 1) {
    throw new RuntimeException('Another Quotes migration is running.');
}
$admin->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(160) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
$migrations = array_merge(glob($root . '/database/migrations/*.sql'), glob($root . '/database/migrations/*.php'));
sort($migrations, SORT_STRING);
foreach ($migrations as $path) {
    $name = basename($path);
    $check = $admin->prepare('SELECT name FROM schema_migrations WHERE name = ?');
    $check->execute([$name]);
    if ($check->fetchColumn()) {
        continue;
    }
    if (pathinfo($path, PATHINFO_EXTENSION) === 'php') {
        $migration = require $path;
        $migration($admin);
    } else {
        $admin->exec(file_get_contents($path));
    }
    $log = $admin->prepare('INSERT INTO schema_migrations (name) VALUES (?)');
    $log->execute([$name]);
    fwrite(STDOUT, "Applied $name\n");
}

require_once $root . '/app/review.php';
require_once $root . '/app/public-library.php';
$stageQuoteSources = require $root . '/database/backfill-quote-sources.php';
fwrite(STDOUT, 'Matched ' . $stageQuoteSources($admin) . " staged quote citations.\n");

$account = $admin->quote($serviceUser) . '@' . $admin->quote($host);
if (!is_file($configPath)) {
    $config = [
        'dsn' => "mysql:host=$host;dbname=$database;charset=utf8mb4",
        'user' => $serviceUser,
        'password' => bin2hex(random_bytes(32)),
    ];
    $secret = $admin->quote($config['password']);
    $admin->exec("CREATE USER $account IDENTIFIED BY $secret");
    $temporary = $configPath . '.tmp';
    $written = file_put_contents($temporary, '<?php return ' . var_export($config, true) . ';', LOCK_EX);
    if ($written === false || !rename($temporary, $configPath)) {
        $admin->exec("DROP USER $account");
        throw new RuntimeException('Could not save the application database configuration.');
    }
}
foreach (['users', 'categories', 'rights_reviewers', 'public_web_quotes', 'public_author_profiles',
    'research_author_profiles', 'research_quote_authors', 'sources', 'quote_sources', 'approved_quote_staging',
    'daily_rotation_exclusions', 'website_owner_approvals', 'website_owner_publication_events',
    'website_owner_approval_coauthor'] as $table) {
    $admin->exec("GRANT SELECT ON $database.$table TO $account");
}
foreach (['authors', 'works', 'import_batches', 'quote_categories', 'quote_review_events',
    'quote_editorial_decisions', 'quote_rights_decisions', 'catalog_releases', 'catalog_release_quotes',
    'catalog_revocations', 'api_key_events', 'website_publication_events'] as $table) {
    $admin->exec("GRANT SELECT, INSERT ON $database.$table TO $account");
}
$admin->exec("GRANT SELECT, INSERT, UPDATE ON $database.quotes TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (click_count) ON $database.quote_source_clicks TO $account");
$admin->exec("GRANT INSERT, UPDATE (source_review_version, approved_by, listed_at, source_url, withdrawn_at, withdrawal_notice, primary_category_id)
    ON $database.public_web_quotes TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (revoked_at) ON $database.api_keys TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE ON $database.api_key_windows TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON $database.login_attempts TO $account");
$admin->exec("GRANT SELECT, INSERT, DELETE ON $database.customer_remembered_logins TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.register_quotes_customer TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.update_quotes_account_name TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.change_quotes_account_password TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.update_quotes_account_profile TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.update_quotes_account_profile_with_file TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.import_quotes_google_avatar_with_file TO $account");
$admin->exec("GRANT SELECT, INSERT, DELETE ON $database.quote_reactions TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (body), DELETE ON $database.quote_reflections TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE ON $database.reflection_post_limits TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (status, reviewed_by, reviewed_at) ON $database.reflection_reports TO $account");
$admin->exec("GRANT SELECT, INSERT, DELETE ON $database.reflection_likes TO $account");
$admin->exec("GRANT SELECT, INSERT ON $database.reflection_replies TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (read_at) ON $database.customer_notifications TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (name, public_token, quote_seconds, autoplay, music_enabled, description, published_at), DELETE ON $database.customer_collections TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE ON $database.public_member_profiles TO $account");
$admin->exec("GRANT SELECT, INSERT, DELETE ON $database.public_collection_likes TO $account");
$admin->exec("GRANT SELECT, INSERT, DELETE ON $database.customer_collection_bookmarks TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (body, revision), DELETE ON $database.public_collection_comments TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (status, reviewed_by, reviewed_at) ON $database.public_collection_comment_reports TO $account");
$admin->exec("GRANT SELECT, INSERT, DELETE ON $database.customer_collection_tracks TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (sort_position), DELETE ON $database.customer_collection_quotes TO $account");
$admin->exec("GRANT SELECT, INSERT, DELETE ON $database.customer_images TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON $database.customer_quote_cards TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON $database.customer_personal_quotes TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON $database.customer_personal_authors TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (id, status, candidate_id) ON $database.personal_quote_submissions TO $account");
$admin->exec("GRANT SELECT, INSERT, DELETE, UPDATE (position) ON $database.customer_music TO $account");
$admin->exec("GRANT SELECT, INSERT ON $database.customer_google_identities TO $account");
$admin->exec("GRANT SELECT, INSERT, DELETE, UPDATE (status, google_subject, email, picture_url, google_display_name, mailbox_authoritative) ON $database.customer_google_flows TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON $database.pending_customer_registrations TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.import_quotes_google_avatar TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.disconnect_quotes_google_account TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.import_quotes_google_display_name TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_update_user TO $account");
$admin->exec("GRANT SELECT ON $database.admin_user_events TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_products TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_product_order TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_product_order_revisions TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_reorder_products TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_product_versions TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_product TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_product_pricing TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_addon_subtype TO $account");
foreach (['commerce_variants', 'commerce_offers', 'commerce_offer_country_prices', 'commerce_offer_mappings',
    'commerce_variant_fulfillment', 'commerce_addon_eligibility'] as $table) {
    $admin->exec("GRANT SELECT ON $database.$table TO $account");
}
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_publish_storage TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE ON $database.commerce_sandbox_sync TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_publish_sandbox_offer TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_publish_sandbox_country_prices TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_preserve_plan_publication_data TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_publish_free_plan TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_sandbox_catalog_fixtures TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_publish_sandbox_fixture TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_sandbox_display_plans TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_sandbox_display_plan TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_sandbox_fixture_visibility TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_plan_terms TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_plan_terms TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_product_status TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_product_copy TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_offer_presentation TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_product_copy TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_publish_product_copy TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_update_product_copy_field TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_feature_categories TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_feature_references TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_plan_feature_versions TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_plan_feature_references TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_plan_features TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_plan_addon_versions TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_plan_addon_retirement_versions TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_set_addon_plan TO $account");
$admin->exec("GRANT SELECT ON $database.commerce_plan_addon_rules TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE (min_quantity, max_quantity) ON $database.commerce_subscription_addon_history TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_plan_addons TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_feature_category TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_feature_reference TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_reorder_features TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_delete_feature_category TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_delete_feature_reference TO $account");
$legacyProofGrants = $admin->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.TABLE_PRIVILEGES
    WHERE GRANTEE=? AND TABLE_SCHEMA=? AND TABLE_NAME=?');
foreach (['commerce_sandbox_license_test_accounts', 'commerce_sandbox_license_orders'] as $table) {
    $legacyProofGrants->execute([$account, $database, $table]);
    $privileges = array_intersect(['SELECT', 'INSERT', 'UPDATE', 'DELETE'], $legacyProofGrants->fetchAll(PDO::FETCH_COLUMN));
    if ($privileges) {
        $admin->exec('REVOKE ' . implode(', ', $privileges) . " ON $database.$table FROM $account");
    }
}
$admin->exec("GRANT SELECT ON $database.system_settings TO $account");
$admin->exec("GRANT SELECT ON $database.system_settings_events TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_update_system_settings TO $account");
$admin->exec("GRANT SELECT ON $database.managed_server_configuration TO $account");
$admin->exec("GRANT SELECT ON $database.server_configuration_events TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_update_server_configuration TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_server_configuration TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_system_configuration TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE ON $database.paddle_sandbox_accounts TO $account");
$admin->exec("GRANT SELECT, INSERT ON $database.paddle_sandbox_events TO $account");
$admin->exec("GRANT INSERT ON $database.paddle_live_webhook_receipts TO $account");
$admin->exec("GRANT SELECT, INSERT ON $database.paddle_live_customer_bindings TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE ON $database.paddle_live_accounts TO $account");
$admin->exec("GRANT SELECT, INSERT ON $database.paddle_live_applied_events TO $account");
$admin->exec("GRANT SELECT, INSERT ON $database.paddle_payment_link_transactions TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.quotes_admin_save_system_configuration_v3 TO $account");
foreach (['discount_campaigns', 'discount_campaign_mappings', 'discount_campaign_redemptions'] as $table) {
    $admin->exec("GRANT SELECT, INSERT, UPDATE ON $database.$table TO $account");
}
$admin->exec("GRANT SELECT, INSERT, UPDATE (redeemed_at) ON $database.discount_campaign_claims TO $account");
$admin->exec("GRANT SELECT, INSERT ON $database.complimentary_access_claims TO $account");
$admin->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON $database.customer_password_resets TO $account");
$admin->exec("GRANT EXECUTE ON PROCEDURE $database.reset_quotes_customer_password TO $account");
fwrite(STDOUT, "Quotes intake schema and application grants are ready.\n");
