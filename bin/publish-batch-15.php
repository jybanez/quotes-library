<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
require $root . '/app/common.php';
require $root . '/app/review.php';
require $root . '/app/public-library.php';
require $root . '/app/website-publication.php';
require __DIR__ . '/owner-publication-catalog.php';
require __DIR__ . '/owner-publication-checkpoint.php';

const BATCH_15_HANDOFF_SHA256 = '3194e0f0a3e182a75af573a5d41c61f2a5390cbf967a4292a7af573136d36060';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 6) {
    fwrite(STDERR, "Usage: php bin/publish-batch-15.php --dry-run|--apply <Batch 15 JSON> <Batch 14 JSON> <Batch 13 JSON> <Batch 12 JSON>\n");
    exit(2);
}

$batch15 = readPinnedOwnerCheckpoint($argv[2], BATCH_15_HANDOFF_SHA256);
$batch14 = readPinnedOwnerCheckpoint($argv[3], 'dec0f4fe3359bd3331a0b544dff29ef47439d7d811b2cd85217cc60795ea656c');
$batch13 = readPinnedOwnerCheckpoint($argv[4], '462890703d7cff1981a44865f9f35ceae77c80f5930ab3b3b51433a3c99b7751');
$batch12 = readPinnedOwnerCheckpoint($argv[5], 'b955a1ae666a7d9d102af77a24303b2b7c53dae8b5ec5fa5a902f53d0717ad7c');

$baseline = ['approved' => [...$batch12['approved'], ...$batch13['new_approvals'], ...$batch14['approved']]];
$report = runOwnerCheckpoint($mode, prepareOwnerCheckpoint($batch15), $baseline, [
    'handoff_messages' => [15219],
    'sha256' => BATCH_15_HANDOFF_SHA256,
    'publication_message' => 15224,
]);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
