<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-media-disk.php';

const SAVED_QUOTE_CARD_PAGE_SIZE = 30;
const SAVED_QUOTE_CARD_MEDIA = [
    'backgroundId' => 'background', 'iconId' => 'icon', 'quoteFontId' => 'font', 'attributionFontId' => 'font',
];
const SAVED_QUOTE_CARD_SIZES = ['1080x1350', '1080x1080', '1080x1440', '1080x1920', '1200x628', '1920x1080', '1440x1080'];
const QUOTE_CARD_SOCIAL_SIZES = [
    'Facebook' => [
        'facebook-story' => ['Story', '1080x1920'],
        'facebook-reel' => ['Reel', '1080x1920'],
        'facebook-feed-portrait' => ['Feed Post (Portrait)', '1080x1350'],
        'facebook-feed-square' => ['Feed Post (Square)', '1080x1080'],
        'facebook-profile' => ['Page Profile Photo', '320x320'],
        'facebook-banner' => ['Page Cover', '851x315'],
        'facebook-link-preview' => ['Link Preview', '1200x630'],
    ],
    'YouTube' => [
        'youtube-profile' => ['Profile Photo', '800x800'],
        'youtube-banner' => ['Channel Banner', '2560x1440'],
        'youtube-thumbnail' => ['Video Thumbnail', '3840x2160'],
        'youtube-shorts-thumbnail' => ['Shorts Thumbnail', '2160x3840'],
        'youtube-shorts' => ['Shorts Canvas', '1080x1920'],
        'youtube-post' => ['Community Post', '1080x1080'],
    ],
    'X' => [
        'x-post-landscape' => ['Image Post (Landscape)', '1600x900'],
        'x-post-square' => ['Image Post (Square)', '1080x1080'],
        'x-profile' => ['Profile Photo', '400x400'],
        'x-banner' => ['Profile Banner', '1500x500'],
    ],
    'Instagram' => [
        'instagram-story' => ['Story', '1080x1920'],
        'instagram-reel' => ['Reel', '1080x1920'],
        'instagram-feed-tall' => ['Feed Post (Tall)', '1080x1440'],
        'instagram-feed-portrait' => ['Feed Post (Portrait)', '1080x1350'],
        'instagram-feed-square' => ['Feed Post (Square)', '1080x1080'],
        'instagram-feed-landscape' => ['Feed Post (Landscape)', '1080x566'],
        'instagram-profile' => ['Profile Photo', '320x320'],
    ],
    'TikTok' => [
        'tiktok-post' => ['Photo Post / Carousel', '1080x1920'],
        'tiktok-story' => ['Story', '1080x1920'],
        'tiktok-video' => ['Video Canvas', '1080x1920'],
        'tiktok-profile' => ['Profile Photo', '400x400'],
    ],
];

function savedQuoteCardId(mixed $value): string
{
    if (!is_int($value) && (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,18}\z/D', $value))) {
        throw new InputError('Choose a valid record.');
    }
    return (string) positiveId($value);
}

function savedQuoteCardChoice(array $design, string $key, array $choices): string
{
    $value = $design[$key] ?? null;
    if (!in_array($value, $choices, true)) {
        throw new InputError("Choose a valid $key.");
    }
    return $value;
}

function savedQuoteCardDesign(mixed $value): array
{
    if (!is_array($value) || ($value['schemaVersion'] ?? null) !== 1) {
        throw new InputError('Choose a supported quote card design.');
    }
    $design = ['schemaVersion' => 1];
    foreach (SAVED_QUOTE_CARD_MEDIA as $key => $kind) {
        if (!array_key_exists($key, $value)) {
            throw new InputError("Specify $key or use the default.");
        }
        $design[$key] = $value[$key] === null ? null : savedQuoteCardId($value[$key]);
    }
    $value += ['quoteFontPreset' => 'default', 'attributionFontPreset' => 'default'];
    $socialSizes = array_merge(...array_values(QUOTE_CARD_SOCIAL_SIZES));
    $choices = [
        'quoteFontPreset' => ['default', 'lora', 'inter'],
        'attributionFontPreset' => ['default', 'lora', 'inter'],
        'iconMode' => ['app', 'none', 'custom'],
        'size' => [...SAVED_QUOTE_CARD_SIZES, ...array_keys($socialSizes), 'custom'],
        'align' => ['left', 'center', 'right'],
        'position' => ['top', 'center', 'bottom'],
        'reserveSide' => ['none', 'top', 'bottom', 'left', 'right'],
        'effect' => ['none', 'shadow', 'outline'],
        'brandPosition' => ['top-left', 'top-center', 'top-right', 'bottom-left', 'bottom-center', 'bottom-right'],
    ];
    foreach ($choices as $key => $values) {
        $design[$key] = savedQuoteCardChoice($value, $key, $values);
    }
    if (array_key_exists('textColor', $value)) {
        $textColor = $value['textColor'];
        if ($textColor !== null && (!is_string($textColor) || !preg_match('/\A#[0-9a-f]{6}\z/i', $textColor))) {
            throw new InputError('Choose a valid text color.');
        }
        $design['textColor'] = $textColor === null ? null : strtolower($textColor);
    }
    $bounds = [
        'cropX' => [0, 100], 'cropY' => [0, 100], 'shade' => [0, 85], 'width' => [256, 4096],
        'height' => [256, 4096], 'reservePercent' => [10, 60],
    ];
    if (array_key_exists('logoScale', $value)) {
        $bounds['logoScale'] = [50, 1000];
    }
    foreach ($bounds as $key => [$min, $max]) {
        $number = $value[$key] ?? null;
        if (!is_int($number) || $number < $min || $number > $max) {
            throw new InputError("Enter a whole number from $min to $max for $key.");
        }
        $design[$key] = $number;
    }
    foreach (['showReserveGuide', 'author', 'translator', 'source', 'details'] as $key) {
        if (!is_bool($value[$key] ?? null)) {
            throw new InputError("Choose whether to enable $key.");
        }
        $design[$key] = $value[$key];
    }
    $design['brand'] = input($value, 'brand', 120);
    if (($design['iconMode'] === 'custom') !== ($design['iconId'] !== null)) {
        throw new InputError('Choose a saved icon when using custom branding.');
    }
    $presetDimensions = $socialSizes[$design['size']][1] ?? $design['size'];
    if ($design['size'] !== 'custom' && $presetDimensions !== $design['width'] . 'x' . $design['height']) {
        throw new InputError('The image dimensions do not match the size preset.');
    }
    if (array_diff_key($value, $design)) {
        throw new InputError('The design contains unsupported settings.');
    }
    return $design;
}

function savedQuoteCardRows(int $userId, ?string $quoteId, ?string $after): array
{
    $sql = 'SELECT * FROM customer_quote_cards WHERE user_id=?';
    $params = [$userId];
    if ($quoteId !== null) {
        $sql .= ' AND quote_id=?';
        $params[] = $quoteId;
    }
    if ($after !== null) {
        $sql .= ' AND id < ?';
        $params[] = $after;
    }
    return query($sql . ' ORDER BY id DESC LIMIT ' . (SAVED_QUOTE_CARD_PAGE_SIZE + 1), $params)->fetchAll();
}

function savedQuoteCardRow(int $userId, string $id, bool $lock = false): array
{
    $row = query('SELECT * FROM customer_quote_cards WHERE user_id=? AND id=?' . ($lock ? ' FOR UPDATE' : ''),
        [$userId, $id])->fetch();
    if (!$row) {
        throw new InputError('Saved quote card not found.', 404);
    }
    return $row;
}

function savedQuoteCardAssets(int $userId, array $designs): array
{
    $ids = ['image' => [], 'font' => []];
    foreach ($designs as $design) {
        foreach (SAVED_QUOTE_CARD_MEDIA as $key => $kind) {
            if ($design[$key] !== null) {
                $ids[$kind === 'font' ? 'font' : 'image'][$design[$key]] = true;
            }
        }
    }
    $assets = ['background' => [], 'icon' => [], 'font' => [], 'thumbnails' => []];
    if (!$ids['image'] && !$ids['font']) {
        return $assets;
    }
    $disk = customerMediaDisk();
    foreach ($ids as $type => $references) {
        if (!$references) {
            continue;
        }
        $parameters = implode(',', array_fill(0, count($references), '?'));
        $table = $type === 'font' ? 'customer_fonts' : 'customer_images';
        $fields = $type === 'font' ? "'font' AS kind" : 'kind, thumbnail_key, thumbnail_size';
        $rows = query("SELECT id, storage_key, byte_size, $fields FROM $table
            WHERE user_id=? AND id IN ($parameters)", [$userId, ...array_keys($references)])->fetchAll();
        foreach ($rows as $row) {
            if (savedQuoteCardObjectAvailable($disk, $row['storage_key'], (int) $row['byte_size'])) {
                $assets[$row['kind']][$row['id']] = true;
            }
            if ($row['kind'] === 'background' && $row['thumbnail_key'] !== null
                && savedQuoteCardObjectAvailable($disk, $row['thumbnail_key'], (int) $row['thumbnail_size'])) {
                $assets['thumbnails'][$row['id']] = true;
            }
        }
    }
    return $assets;
}

function savedQuoteCardObjectAvailable(array $disk, string $key, int $size): bool
{
    try {
        $stream = customerMediaOpen($disk, $key, $size);
        fclose($stream);
        return true;
    } catch (RuntimeException) {
        return false;
    }
}

function savedQuoteCardMissingAssets(array $design, array $assets): array
{
    $missing = [];
    foreach (SAVED_QUOTE_CARD_MEDIA as $key => $kind) {
        if ($design[$key] !== null && !isset($assets[$kind][$design[$key]])) {
            $missing[] = $key;
        }
    }
    return $missing;
}

function savedQuoteCardModel(array $row, array $design, array $assets, bool $includeDesign): array
{
    $background = $design['backgroundId'];
    $thumbnail = $background !== null && isset($assets['background'][$background], $assets['thumbnails'][$background])
        ? '/?action=customer-image-file&id=' . $background . '&thumbnail=1' : null;
    $card = [
        'id' => (string) $row['id'], 'quoteId' => (string) $row['quote_id'], 'name' => $row['name'],
        'version' => (int) $row['version'], 'updatedAt' => str_replace(' ', 'T', $row['updated_at']) . 'Z',
        'preview' => ['width' => $design['width'], 'height' => $design['height'], 'backgroundThumbnailUrl' => $thumbnail],
        'unavailableAssets' => savedQuoteCardMissingAssets($design, $assets),
    ];
    if ($includeDesign) {
        $card['design'] = $design;
    }
    return $card;
}

function savedQuoteCardList(int $userId, ?string $quoteId, ?string $after): array
{
    $rows = savedQuoteCardRows($userId, $quoteId, $after);
    $next = null;
    if (count($rows) > SAVED_QUOTE_CARD_PAGE_SIZE) {
        array_pop($rows);
        $next = (string) end($rows)['id'];
    }
    $designs = array_map(static fn(array $row): array => json_decode($row['design'], true, flags: JSON_THROW_ON_ERROR), $rows);
    $assets = savedQuoteCardAssets($userId, $designs);
    $cards = array_map(static fn(array $row, array $design): array => savedQuoteCardModel($row, $design, $assets, false),
        $rows, $designs);
    return ['cards' => $cards, 'next' => $next];
}

function savedQuoteCardRead(array $row): array
{
    $design = json_decode($row['design'], true, flags: JSON_THROW_ON_ERROR);
    $assets = savedQuoteCardAssets((int) $row['user_id'], [$design]);
    return ['card' => savedQuoteCardModel($row, $design, $assets, true)];
}

function savedQuoteCardWrite(int $userId, array $payload, callable $requireQuote): array
{
    $intent = input($payload, 'intent', 12, true);
    if (!in_array($intent, ['create', 'update', 'duplicate', 'delete'], true)) {
        throw new InputError('Choose a saved quote card action.');
    }
    return transaction(static function () use ($userId, $payload, $requireQuote, $intent): array {
        $id = $intent === 'create' ? null : savedQuoteCardId($payload['id'] ?? null);
        $original = $id === null ? null : savedQuoteCardRow($userId, $id, true);
        if (in_array($intent, ['update', 'delete'], true)) {
            $version = $payload['version'] ?? null;
            if (!is_int($version) || $version < 1) {
                throw new InputError('Specify the saved quote card version.');
            }
            if ($version !== (int) $original['version']) {
                throw new InputError('This design changed. Reload it before trying again.', 409);
            }
        }
        if ($intent === 'delete') {
            query('DELETE FROM customer_quote_cards WHERE id=? AND user_id=?', [$id, $userId]);
            return ['deleted' => true];
        }
        $quoteId = $original === null || ($intent === 'update' && array_key_exists('quoteId', $payload))
            ? savedQuoteCardId($payload['quoteId'] ?? null) : (string) $original['quote_id'];
        $requireQuote((int) $quoteId);
        $name = input($payload, 'name', 100, true);
        $previous = $original === null ? [] : json_decode($original['design'], true, flags: JSON_THROW_ON_ERROR);
        $design = $intent === 'duplicate' ? $previous : savedQuoteCardDesign($payload['design'] ?? null);
        $assets = savedQuoteCardAssets($userId, [$design]);
        foreach (savedQuoteCardMissingAssets($design, $assets) as $key) {
            if (($previous[$key] ?? null) !== $design[$key]) {
                throw new InputError("A selected asset is unavailable ($key). Choose another asset or clear it.");
            }
        }
        if ($intent === 'update') {
            query('UPDATE customer_quote_cards SET quote_id=?, name=?, design=?, version=version+1, updated_at=UTC_TIMESTAMP(6)
                WHERE id=? AND user_id=?', [$quoteId, $name, jsonValue($design), $id, $userId]);
        } else {
            query('INSERT INTO customer_quote_cards (user_id,quote_id,name,design) VALUES (?,?,?,?)',
                [$userId, $quoteId, $name, jsonValue($design)]);
            $id = db()->lastInsertId();
        }
        $row = savedQuoteCardRow($userId, $id);
        return ['card' => savedQuoteCardModel($row, $design, $assets, true)];
    });
}

function savedQuoteCardPayload(): array
{
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
    if ($type !== 'application/json') {
        throw new InputError('Send quote card settings as JSON.', 415);
    }
    $body = file_get_contents('php://input', false, null, 0, 16385);
    if ($body === false || strlen($body) > 16384) {
        throw new InputError('The quote card settings are too large.', 413);
    }
    try {
        $payload = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new InputError('Enter valid quote card settings.');
    }
    if (!is_array($payload) || array_is_list($payload)) {
        throw new InputError('Enter valid quote card settings.');
    }
    return $payload;
}

function customerQuoteCardsRequest(array $user, string $method): never
{
    if ($user['role'] !== 'customer' || !customerHasCapability((int) $user['id'], 'quote-images')) {
        throw new InputError('Saving quote cards requires the Pro plan.', 403);
    }
    header('Cache-Control: private, no-store');
    $userId = (int) $user['id'];
    $requireQuote = static function (int $quoteId): void {
        webQuoteImageEditor(customerActivityScope(), $quoteId);
    };
    session_write_close();
    if ($method === 'GET') {
        if (isset($_GET['id'])) {
            $row = savedQuoteCardRow($userId, savedQuoteCardId($_GET['id']));
            $requireQuote((int) $row['quote_id']);
            reply(savedQuoteCardRead($row));
        }
        $quoteId = isset($_GET['quote_id']) ? savedQuoteCardId($_GET['quote_id']) : null;
        if ($quoteId !== null) {
            $requireQuote((int) $quoteId);
        }
        reply(savedQuoteCardList($userId, $quoteId, isset($_GET['after']) ? savedQuoteCardId($_GET['after']) : null));
    }
    $payload = savedQuoteCardPayload();
    $result = savedQuoteCardWrite($userId, $payload, $requireQuote);
    reply($result, in_array($payload['intent'], ['create', 'duplicate'], true) ? 201 : 200);
}
