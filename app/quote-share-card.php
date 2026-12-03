<?php
declare(strict_types=1);

const SHARE_CARD_WIDTH = 1200;
const SHARE_CARD_HEIGHT = 630;
const SHARE_CARD_DESIGN = '2';

function webQuoteShareCard(array $quote): array
{
    $topic = webTopicFor($quote, null);
    if (!in_array($topic, LIBRARY_TOPICS, true)) {
        throw new RuntimeException('The public quote has no supported primary category scene.');
    }

    $scene = dirname(__DIR__) . '/assets/library-scenes/' . $topic . '.webp';
    $sceneHash = is_readable($scene) ? hash_file('sha256', $scene) : false;
    if ($sceneHash === false) {
        throw new RuntimeException('Could not read the share card category scene.');
    }
    $text = webQuoteDisplayText($quote['exact_text']);
    $attribution = webQuoteImageAttribution($quote);
    $version = hash('sha256', jsonValue([SHARE_CARD_DESIGN, $topic, $sceneHash, $text, $attribution]));
    $path = webQuotePath($quote['id']) . '/share-card/' . $version . '.jpg';
    return compact('scene', 'text', 'attribution', 'version', 'path');
}

function shareCardTextWidth(string $text, string $font, int $size): int
{
    $box = imagettfbbox($size, 0, $font, $text);
    if ($box === false) {
        throw new RuntimeException('Could not measure share card text.');
    }
    $x = [$box[0], $box[2], $box[4], $box[6]];
    return max($x) - min($x);
}

function shareCardLines(string $text, string $font, int $size, int $width): array
{
    $lines = [];
    foreach (preg_split('/\R/u', $text) as $paragraph) {
        $line = '';
        $gap = '';
        preg_match_all('/ +|[^ ]+/u', str_replace("\t", '    ', $paragraph), $tokens);
        foreach ($tokens[0] as $word) {
            if ($word[0] === ' ') {
                $gap = $word;
                continue;
            }
            $next = $line . $gap . $word;
            $gap = '';
            if (shareCardTextWidth($next, $font, $size) <= $width) {
                $line = $next;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            $line = $word;
            if (shareCardTextWidth($word, $font, $size) > $width) {
                $line = '';
                preg_match_all('/\X/u', $word, $characters);
                foreach ($characters[0] as $character) {
                    if ($line !== '' && shareCardTextWidth($line . $character, $font, $size) > $width) {
                        $lines[] = $line;
                        $line = '';
                    }
                    $line .= $character;
                }
            }
        }
        $lines[] = $line;
    }
    return $lines;
}

function renderShareCard(array $card, string $destination): void
{
    $fontDirectory = (getenv('WINDIR') ?: 'C:/Windows') . '/Fonts/';
    $quoteFont = $fontDirectory . 'georgia.ttf';
    $creditFont = $fontDirectory . 'segoeuib.ttf';
    if (!function_exists('imagettfbbox') || !function_exists('imagecreatefromwebp')
        || !is_readable($quoteFont) || !is_readable($creditFont)) {
        throw new RuntimeException('Share card rendering requires GD with FreeType, WebP, and the system fonts.');
    }

    $margin = 82;
    $width = SHARE_CARD_WIDTH - 2 * $margin;
    $gap = 24;
    for ($quoteSize = 48; $quoteSize >= 6; $quoteSize -= 2) {
        $creditSize = min(24, max(12, (int) ceil($quoteSize * 0.58)));
        $lines = shareCardLines($card['text'], $quoteFont, $quoteSize, $width);
        $credit = shareCardLines('— ' . $card['attribution'], $creditFont, $creditSize, $width);
        $quoteStep = (int) ceil($quoteSize * 1.55);
        $creditStep = (int) ceil($creditSize * 1.55);
        $blockHeight = count($lines) * $quoteStep + $gap + count($credit) * $creditStep;
        if ($blockHeight <= SHARE_CARD_HEIGHT - 110) {
            break;
        }
    }
    if ($quoteSize < 6) {
        throw new RuntimeException('The full quote and attribution do not fit on the share card.');
    }

    $source = imagecreatefromwebp($card['scene']);
    $image = imagecreatetruecolor(SHARE_CARD_WIDTH, SHARE_CARD_HEIGHT);
    if ($source === false || $image === false) {
        throw new RuntimeException('Could not create the share card background.');
    }
    $scale = max(SHARE_CARD_WIDTH / imagesx($source), SHARE_CARD_HEIGHT / imagesy($source));
    $cropWidth = (int) round(SHARE_CARD_WIDTH / $scale);
    $cropHeight = (int) round(SHARE_CARD_HEIGHT / $scale);
    imagecopyresampled($image, $source, 0, 0, (int) ((imagesx($source) - $cropWidth) / 2),
        (int) ((imagesy($source) - $cropHeight) / 2), SHARE_CARD_WIDTH, SHARE_CARD_HEIGHT, $cropWidth, $cropHeight);
    for ($x = 0; $x < SHARE_CARD_WIDTH; $x++) {
        $alpha = (int) round(13 + 42 * ($x / SHARE_CARD_WIDTH) ** 2);
        imageline($image, $x, 0, $x, SHARE_CARD_HEIGHT - 1, imagecolorallocatealpha($image, 17, 22, 44, $alpha));
    }

    $y = (int) ((SHARE_CARD_HEIGHT - $blockHeight) / 2);
    $white = imagecolorallocate($image, 255, 255, 255);
    $lavender = imagecolorallocate($image, 238, 231, 254);
    foreach ($lines as $line) {
        if ($line !== '' && imagettftext($image, $quoteSize, 0, $margin, $y + $quoteSize, $white, $quoteFont, $line) === false) {
            throw new RuntimeException('Could not render share card quote text.');
        }
        $y += $quoteStep;
    }
    $y += $gap;
    foreach ($credit as $line) {
        if (imagettftext($image, $creditSize, 0, $margin, $y + $creditSize, $lavender, $creditFont, $line) === false) {
            throw new RuntimeException('Could not render share card attribution.');
        }
        $y += $creditStep;
    }
    if (!imagejpeg($image, $destination, 90) || !filesize($destination)) {
        throw new RuntimeException('Could not encode the share card JPEG.');
    }
}

function cachedShareCard(array $card): string
{
    $directory = dirname(__DIR__, 3) . '/private/quotes/website-share-cards';
    $path = $directory . '/' . $card['version'] . '.jpg';
    if (is_file($path)) {
        if (!is_readable($path) || !filesize($path)) {
            throw new RuntimeException('The cached share card is empty or unreadable.');
        }
        return $path;
    }
    if (!is_dir($directory) && !@mkdir($directory, 0750) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the private share card cache.');
    }
    $temporary = tempnam($directory, 'share-');
    if ($temporary === false) {
        throw new RuntimeException('Could not create a temporary share card.');
    }
    try {
        renderShareCard($card, $temporary);
        if (!@rename($temporary, $path) && !is_file($path)) {
            throw new RuntimeException('Could not save the share card in the private cache.');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
    return $path;
}
