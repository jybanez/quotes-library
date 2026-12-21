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
    $type = array_key_exists('cardType', $value)
        ? savedQuoteCardChoice($value, 'cardType', ['image', 'video', 'print']) : 'image';
    if (array_key_exists('cardType', $value)) {
        $design['cardType'] = $type;
    }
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
    if ($type === 'print') {
        $bounds['width'] = $bounds['height'] = [300, 4800];
    }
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
    $dimensions = $design['width'] . 'x' . $design['height'];
    if ($type === 'video') {
        $design['video'] = savedQuoteCardVideo($value['video'] ?? null);
        if ($design['video']['size'] !== $dimensions) {
            throw new InputError('The dimensions do not match the video size.');
        }
    } elseif ($type === 'print') {
        $design['print'] = savedQuoteCardPrint($value['print'] ?? null, $dimensions);
    } elseif ($design['size'] !== 'custom' && $presetDimensions !== $dimensions) {
        throw new InputError('The image dimensions do not match the size preset.');
    }
    if (array_diff_key($value, $design)) {
        throw new InputError('The design contains unsupported settings.');
    }
    return $design;
}

function savedQuoteCardSettingNumber(array $data, string $key, int|float $min, int|float $max, bool $whole = false): int|float
{
    $value = $data[$key] ?? null;
    if ((!is_int($value) && ($whole || !is_float($value))) || !is_finite($value) || $value < $min || $value > $max) {
        throw new InputError("Choose a valid $key.");
    }
    return $value;
}

function savedQuoteCardVideo(mixed $value): array
{
    if (!is_array($value) || !array_key_exists('clipId', $value) || !is_bool($value['showAudiograph'] ?? null)
        || !is_array($value['audioTracks'] ?? null) || !array_is_list($value['audioTracks'])) {
        throw new InputError('Choose valid video settings.');
    }
    $video = [
        'clipId' => $value['clipId'] === null ? null : savedQuoteCardId($value['clipId']),
        'showAudiograph' => $value['showAudiograph'],
        'audioTracks' => [],
    ];
    foreach ([
        'size' => ['1080x1920', '1080x1080', '1920x1080'],
        'duration' => ['auto', 'custom', '5', '10', '15', '30', '45', '60', '180'],
        'fit' => ['fit', 'fill'],
        'loopTransition' => ['cut', 'crossfade', 'background', 'black'],
        'audiographStyle' => ['tsunami', 'spectrum', 'classic-waveform', 'mirrored', 'vu', 'dots', 'neon',
            'particle', 'shockwave', 'plasma', 'burst', 'heartbeat'],
        'audiographLocation' => ['top', 'middle', 'bottom'],
        'audiographPosition' => ['left', 'center', 'right'],
    ] as $key => $choices) {
        $video[$key] = savedQuoteCardChoice($value, $key, $choices);
    }
    foreach (['x', 'y', 'volume'] as $key) {
        $video[$key] = savedQuoteCardSettingNumber($value, $key, 0, 100, true);
    }
    if ($video['duration'] === 'custom') {
        $video['customDuration'] = savedQuoteCardSettingNumber($value, 'customDuration', 1, 9007199254740991, true);
    }
    foreach ($value['audioTracks'] as $track) {
        if (!is_array($track) || array_diff_key($track, array_flip(['id', 'volume', 'startAt']))) {
            throw new InputError('Choose a valid audio track.');
        }
        $video['audioTracks'][] = [
            'id' => savedQuoteCardId($track['id'] ?? null),
            'volume' => savedQuoteCardSettingNumber($track, 'volume', 0, 100, true),
            'startAt' => savedQuoteCardSettingNumber($track, 'startAt', 0, PHP_FLOAT_MAX),
        ];
    }
    if (array_diff_key($value, $video)) {
        throw new InputError('The video design contains unsupported settings.');
    }
    return $video;
}

function savedQuoteCardPrint(mixed $value, string $dimensions): array
{
    if (!is_array($value)) {
        throw new InputError('Choose valid print settings.');
    }
    $sizes = [
        '4x6' => [4, 6], '5x7' => [5, 7], '210x297mm' => [210 / 25.4, 297 / 25.4],
        '148x210mm' => [148 / 25.4, 210 / 25.4], '8.5x11' => [8.5, 11], '8.5x14' => [8.5, 14],
        '8.5x13' => [8.5, 13],
    ];
    $print = [
        'size' => savedQuoteCardChoice($value, 'size', [...array_keys($sizes), 'custom']),
        'orientation' => savedQuoteCardChoice($value, 'orientation', ['portrait', 'landscape']),
    ];
    if ($print['size'] === 'custom') {
        $print['width'] = savedQuoteCardSettingNumber($value, 'width', 1, 16);
        $print['height'] = savedQuoteCardSettingNumber($value, 'height', 1, 16);
        $paper = [$print['width'], $print['height']];
    } else {
        $paper = $sizes[$print['size']];
        if ($print['orientation'] === 'landscape') {
            $paper = array_reverse($paper);
        }
    }
    if (array_diff_key($value, $print) || $dimensions !== implode('x', array_map(static fn($inches) => round($inches * 300), $paper))) {
        throw new InputError('The dimensions do not match the paper size.');
    }
    return $print;
}

function savedQuoteCardMediaReferences(array $design): array
{
    $references = [];
    foreach (SAVED_QUOTE_CARD_MEDIA as $key => $kind) {
        if (isset($design[$key])) {
            $references[$key] = [$kind, $design[$key]];
        }
    }
    if (isset($design['video']['clipId'])) {
        $references['videoId'] = ['video', $design['video']['clipId']];
    }
    foreach ($design['video']['audioTracks'] ?? [] as $track) {
        $references['audioTrack:' . $track['id']] = ['music', $track['id']];
    }
    return $references;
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
    $ids = ['image' => [], 'font' => [], 'music' => []];
    foreach ($designs as $design) {
        foreach (savedQuoteCardMediaReferences($design) as [$kind, $id]) {
            $ids[isset($ids[$kind]) ? $kind : 'image'][$id] = true;
        }
    }
    $assets = ['background' => [], 'icon' => [], 'font' => [], 'video' => [], 'music' => [], 'thumbnails' => []];
    if (!$ids['image'] && !$ids['font'] && !$ids['music']) {
        return $assets;
    }
    $disk = customerMediaDisk();
    foreach ($ids as $type => $references) {
        if (!$references) {
            continue;
        }
        $parameters = implode(',', array_fill(0, count($references), '?'));
        [$table, $fields] = match ($type) {
            'font' => ['customer_fonts', "'font' AS kind"],
            'music' => ['customer_music', "'music' AS kind"],
            default => ['customer_images', 'kind, thumbnail_key, thumbnail_size'],
        };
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
    foreach (savedQuoteCardMediaReferences($design) as $key => [$kind, $id]) {
        if (!isset($assets[$kind][$id])) {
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
        'id' => (string) $row['id'], 'quoteId' => $row['quote_id'] === null ? null : (string) $row['quote_id'], 'name' => $row['name'],
        'cardType' => $design['cardType'] ?? 'image',
        'version' => (int) $row['version'], 'updatedAt' => str_replace(' ', 'T', $row['updated_at']) . 'Z',
        'preview' => ['width' => $design['width'], 'height' => $design['height'], 'backgroundThumbnailUrl' => $thumbnail],
        'unavailableAssets' => savedQuoteCardMissingAssets($design, $assets),
    ];
    if ($includeDesign) {
        $card['design'] = $design;
    }
    return $card;
}

function savedCardPersonalQuote(array $row): ?array
{
    return $row['personal_quote'] === null ? null : json_decode($row['personal_quote'], true, flags: JSON_THROW_ON_ERROR);
}

function savedCardQuoteSource(int $userId, array $payload, ?array $original, string $intent): array
{
    if ($intent === 'duplicate' || (!array_key_exists('quoteId', $payload) && !isset($payload['personalQuoteId']) && $original !== null)) {
        return [$original['quote_id'], $original['personal_quote']];
    }
    if (!isset($payload['personalQuoteId'])) {
        return [savedQuoteCardId($payload['quoteId'] ?? null), null];
    }
    if (isset($payload['quoteId'])) {
        throw new InputError('Choose one quote for this card.');
    }
    $id = positiveId($payload['personalQuoteId']);
    $version = positiveId($payload['personalQuoteVersion'] ?? null);
    $source = isset($payload['snapshotCardId'])
        ? savedQuoteCardRow($userId, savedQuoteCardId($payload['snapshotCardId'])) : $original;
    $snapshot = $source === null ? null : savedCardPersonalQuote($source);
    if ($snapshot === null || $snapshot['id'] !== (string) $id || $snapshot['version'] !== $version) {
        $row = personalQuoteRow($userId, $id, true);
        if ((int) $row['version'] !== $version) {
            throw new InputError('This personal quote changed. Select it again before saving.', 409);
        }
        $snapshot = personalQuoteSnapshot($row);
    }
    return [null, jsonValue($snapshot)];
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
        [$quoteId, $personalQuote] = savedCardQuoteSource($userId, $payload, $original, $intent);
        if ($quoteId !== null) {
            $requireQuote((int) $quoteId);
        }
        $name = input($payload, 'name', 100, true);
        $previous = $original === null ? [] : json_decode($original['design'], true, flags: JSON_THROW_ON_ERROR);
        $design = $intent === 'duplicate' ? $previous : savedQuoteCardDesign($payload['design'] ?? null);
        $assets = savedQuoteCardAssets($userId, [$design]);
        $references = savedQuoteCardMediaReferences($design);
        $previousReferences = savedQuoteCardMediaReferences($previous);
        foreach (savedQuoteCardMissingAssets($design, $assets) as $key) {
            if (($previousReferences[$key] ?? null) !== $references[$key]) {
                throw new InputError("A selected asset is unavailable ($key). Choose another asset or clear it.");
            }
        }
        if ($intent === 'update') {
            query('UPDATE customer_quote_cards SET quote_id=?, personal_quote=?, name=?, design=?, version=version+1, updated_at=UTC_TIMESTAMP(6)
                WHERE id=? AND user_id=?', [$quoteId, $personalQuote, $name, jsonValue($design), $id, $userId]);
        } else {
            query('INSERT INTO customer_quote_cards (user_id,quote_id,personal_quote,name,design) VALUES (?,?,?,?,?)',
                [$userId, $quoteId, $personalQuote, $name, jsonValue($design)]);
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
            if ($row['quote_id'] !== null) {
                $requireQuote((int) $row['quote_id']);
            }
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
