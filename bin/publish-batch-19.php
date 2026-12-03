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

const BATCH_19_HANDOFF_SHA256 = '98c7e7e338c9af2fcc16d909d0bc49ae38162dceeb0579a41c4cd1e509dc7885';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 10) {
    fwrite(STDERR, "Usage: php bin/publish-batch-19.php --dry-run|--apply <pinned Batch 19 through Batch 12 JSON files, newest first>\n");
    exit(2);
}

$batch19 = readPinnedOwnerCheckpoint($argv[2], BATCH_19_HANDOFF_SHA256);
$batch18 = readPinnedOwnerCheckpoint($argv[3], '42ae05431706f39160ede98fb87d66db990f8c906430f283c98a04609e541e78');
$batch17 = readPinnedOwnerCheckpoint($argv[4], 'e9d37b8ac9e16b8f360494dc85b974794cb23ec76581650212581c44da59d0cf');
$batch16 = readPinnedOwnerCheckpoint($argv[5], '5cedda583d0b1c7c702dff01d99d2ac36c78a427ae4ca4ba38e78c6d52317c84');
$batch15 = readPinnedOwnerCheckpoint($argv[6], '3194e0f0a3e182a75af573a5d41c61f2a5390cbf967a4292a7af573136d36060');
$batch14 = readPinnedOwnerCheckpoint($argv[7], 'dec0f4fe3359bd3331a0b544dff29ef47439d7d811b2cd85217cc60795ea656c');
$batch13 = readPinnedOwnerCheckpoint($argv[8], '462890703d7cff1981a44865f9f35ceae77c80f5930ab3b3b51433a3c99b7751');
$batch12 = readPinnedOwnerCheckpoint($argv[9], 'b955a1ae666a7d9d102af77a24303b2b7c53dae8b5ec5fa5a902f53d0717ad7c');

$handoff = prepareOwnerCheckpoint($batch19);
foreach ($handoff['new_approvals'] as &$approval) {
    if ($approval['candidate_id'] === 'GRATITUDE-024') {
        $approval['source']['title'] .= ' · Chapter XLVIII, Pudd’nhead Wilson’s New Calendar epigraph';
    }
}
unset($approval);

$baseline = ['approved' => [
    ...$batch12['approved'], ...$batch13['new_approvals'], ...$batch14['approved'], ...$batch15['approved'],
    ...$batch16['approved'], ...$batch17['approved'], ...$batch18['approved'],
]];
$report = runOwnerCheckpoint($mode, $handoff, $baseline, [
    'handoff_messages' => [15282],
    'sha256' => BATCH_19_HANDOFF_SHA256,
    'publication_message' => 15291,
]);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
