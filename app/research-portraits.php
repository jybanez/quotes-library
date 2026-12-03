<?php
declare(strict_types=1);

function researchPortraitDirectory(): string
{
    return dirname(__DIR__, 3) . '/private/quotes/research-portraits';
}

function researchPortraitFile(int $authorId, bool $thumbnail): string
{
    return researchPortraitDirectory() . '/' . $authorId . ($thumbnail ? '-thumb' : '') . '.webp';
}

function researchPortrait(int $authorId): array
{
    static $manifest;
    if ($manifest === null) {
        $path = researchPortraitDirectory() . '/manifest.json';
        $manifest = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    $portrait = $manifest[$authorId] ?? null;
    if (!is_array($portrait) || !is_file(researchPortraitFile($authorId, false))
        || !is_file(researchPortraitFile($authorId, true))) {
        return [];
    }
    return ['has_portrait' => true, 'portrait_credit' => $portrait['credit'], 'portrait_source' => $portrait['source'],
        'portrait_kind' => $portrait['kind'], 'portrait_rights' => $portrait['rights'], 'portrait_license' => $portrait['license']];
}
