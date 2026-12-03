<?php
declare(strict_types=1);

const ADMIN_PRODUCT_COPY_LIMITS = ['summary' => 360, 'details' => 4000];

function adminCopyRevision(int $version, array $copy): string
{
    return hash('sha256', jsonValue([$version, $copy]));
}

function adminProductCopyRequest(array $actor, string $code, string $method, bool $sandboxEnabled, array $fixtureCodes): never
{
    if ($method !== 'POST') {
        header('Allow: POST');
        throw new InputError('Method not allowed.', 405);
    }
    header('Cache-Control: no-store');
    adminVerifyForm();
    if (!$sandboxEnabled && in_array($code, $fixtureCodes, true)) {
        throw new InputError('Product not found.', 404);
    }
    $field = input($_POST, 'field', 8, true);
    if (!isset(ADMIN_PRODUCT_COPY_LIMITS[$field]) || !array_key_exists('value', $_POST)) {
        throw new InputError('Choose Summary or Details and include its value.');
    }
    $value = input($_POST, 'value', ADMIN_PRODUCT_COPY_LIMITS[$field]);
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $revision = input($_POST, 'revision', 64);
    $state = adminWithCatalogLock(static function () use ($actor, $code, $sandboxEnabled, $field, $value, $revision): array {
        $latest = query('SELECT v.id,p.kind,p.sub_kind FROM commerce_products p JOIN commerce_product_versions v ON v.product_id=p.id
            WHERE p.id=CAST(CAST(? AS CHAR) AS UNSIGNED) ORDER BY v.id DESC LIMIT 1', [$code])->fetch();
        if (!$latest || !in_array($latest['kind'], ['subscription', 'addon'], true)) {
            throw new InputError('Product not found.', 404);
        }
        if ($latest['sub_kind'] === 'license') {
            throw new InputError('This License is available for history only.', 409);
        }
        [$current] = adminProductCurrentEntries($sandboxEnabled);
        $listing = $current[$code] ?? [];
        $version = (int) ($listing['presentation_version'] ?? $listing['source_version'] ?? $latest['id']);
        $record = adminProductEditorVersionRecord($code, $version);
        $saved = commerceProductCopy($record)[$field];
        if ($record === null || !hash_equals(adminCopyRevision($version, [$field => $saved]), $revision)) {
            throw new InputError('This field changed. Reload Product Details before editing it again.', 409);
        }
        transaction(static function () use ($actor, $code, $version, $field, $value): void {
            $write = query('CALL quotes_admin_update_product_copy_field(?,?,?,?,?,?)',
                [(int) $actor['id'], (int) $actor['access_version'], $code, $version, $field, $value]);
            $result = $write->fetchColumn();
            $write->closeCursor();
            if ($result !== 'saved') {
                throw new InputError($result === 'forbidden' ? 'Administrator access is required.'
                    : 'Product copy changed. Reload Product Details.', $result === 'forbidden' ? 403 : 409);
            }
        });
        return ['value' => $value, 'revision' => adminCopyRevision($version, [$field => $value])];
    });
    reply($state);
}
