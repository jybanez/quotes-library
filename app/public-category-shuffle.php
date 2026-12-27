<?php
declare(strict_types=1);

function webNextCategoryShuffle(?string $current): string
{
    $seed = ($current === null ? random_int(0, 255) : (hexdec(substr($current, -2)) + random_int(1, 255)) % 256);
    return sprintf('%016x', $seed);
}

function webCategoryShuffleSlot()
{
    // Reserve a small share of the database capacity for the optional shuffled views.
    for ($slot = 0; $slot < 16; $slot++) {
        $file = @fopen(sys_get_temp_dir() . '/wizaya-quotes-category-shuffle-' . $slot . '.lock', 'c');
        if ($file === false) {
            error_log('Quotes Library: unable to open a category shuffle lock.');
            break;
        }
        if (flock($file, LOCK_EX | LOCK_NB)) {
            return $file;
        }
        fclose($file);
    }
    return null;
}
