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

const BATCH_34_HANDOFF_SHA256 = 'c38b7d1e95b149757954428d03e80ac138e7ec818a2a388a55d4f3883940f889';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 25) {
    fwrite(STDERR, "Usage: php bin/publish-batch-34.php --dry-run|--apply <pinned Batch 34 through Batch 12 JSON files, newest first>\n");
    exit(2);
}

$batch34 = readPinnedOwnerCheckpoint($argv[2], BATCH_34_HANDOFF_SHA256);
$batch33 = readPinnedOwnerCheckpoint($argv[3], 'f5dbfdb6a7592ec4dab453ee387c93338746a66b1a2d4d6b203dffb5f7f252e5');
$batch32 = readPinnedOwnerCheckpoint($argv[4], '337f3a02c437a4509b2a854f18b92b1246db516f955100b1bb593fba245a29b6');
$batch31 = readPinnedOwnerCheckpoint($argv[5], '317dbed8d07ecefbbfc2829b64de1793447ab07cadb84b5605e960f7ac6e5cf1');
$batch30 = readPinnedOwnerCheckpoint($argv[6], '3e4eadb5d520ba898cd2fd61db6a07359022ab230f0e058a7fc7d45bfb9da1cc');
$batch29 = readPinnedOwnerCheckpoint($argv[7], 'f43ddc6cc75fdb481d324ca1773e2a238c8596af58577f93ffcf867a207869c1');
$batch28 = readPinnedOwnerCheckpoint($argv[8], '71646c7c0ab3a866721e30930026d51b394d99ea8626d284287c9c3c2b7dc8c0');
$batch27 = readPinnedOwnerCheckpoint($argv[9], 'e990fe01ce1f2a589c398a6c5a985071eb1c9b76b192f2beb4f5c2042ae8ff79');
$batch26 = readPinnedOwnerCheckpoint($argv[10], '5134270351bbc0f2dac892f6e0edca6e7cb7b34f744aee11aa66e794bfa74358');
$batch25 = readPinnedOwnerCheckpoint($argv[11], '81c39d67e8fd834132df328ab13f4337b0a904ac0310c4bd17b21a98cc8a164d');
$batch24 = readPinnedOwnerCheckpoint($argv[12], '1f23f18f0d3275bf0bd4c1956b44e7fb06d2214514c296223768c88f0c7946a5');
$batch23 = readPinnedOwnerCheckpoint($argv[13], 'ef0424cc35aff87866759c7b374d206b25be5619e3466ce3dd50276a5eec3a0a');
$batch22 = readPinnedOwnerCheckpoint($argv[14], '542ba3d546e2834bcace829ae8600f4eb7c68485bab447a9c9beb1c6d992a4d5');
$batch21 = readPinnedOwnerCheckpoint($argv[15], '05fe7f93597ec9920ae65c61f2d62d7769a05fc6567b779266b60333fa895fcb');
$batch20 = readPinnedOwnerCheckpoint($argv[16], '5cc11a42917bf531de3eeffb13c1f20255e2b0d6b6ae9fb916c164bb4b564e30');
$batch19 = readPinnedOwnerCheckpoint($argv[17], '98c7e7e338c9af2fcc16d909d0bc49ae38162dceeb0579a41c4cd1e509dc7885');
$batch18 = readPinnedOwnerCheckpoint($argv[18], '42ae05431706f39160ede98fb87d66db990f8c906430f283c98a04609e541e78');
$batch17 = readPinnedOwnerCheckpoint($argv[19], 'e9d37b8ac9e16b8f360494dc85b974794cb23ec76581650212581c44da59d0cf');
$batch16 = readPinnedOwnerCheckpoint($argv[20], '5cedda583d0b1c7c702dff01d99d2ac36c78a427ae4ca4ba38e78c6d52317c84');
$batch15 = readPinnedOwnerCheckpoint($argv[21], '3194e0f0a3e182a75af573a5d41c61f2a5390cbf967a4292a7af573136d36060');
$batch14 = readPinnedOwnerCheckpoint($argv[22], 'dec0f4fe3359bd3331a0b544dff29ef47439d7d811b2cd85217cc60795ea656c');
$batch13 = readPinnedOwnerCheckpoint($argv[23], '462890703d7cff1981a44865f9f35ceae77c80f5930ab3b3b51433a3c99b7751');
$batch12 = readPinnedOwnerCheckpoint($argv[24], 'b955a1ae666a7d9d102af77a24303b2b7c53dae8b5ec5fa5a902f53d0717ad7c');

$baseline = ['approved' => [
    ...$batch12['approved'], ...$batch13['new_approvals'], ...$batch14['approved'], ...$batch15['approved'],
    ...$batch16['approved'], ...$batch17['approved'], ...$batch18['approved'], ...$batch19['approved'],
    ...$batch20['approved'], ...$batch21['approved'], ...$batch22['approved'], ...$batch23['approved'], ...$batch24['approved'], ...$batch25['approved'], ...$batch26['approved'], ...$batch27['approved'], ...$batch28['approved'], ...$batch29['approved'], ...$batch30['approved'], ...$batch31['approved'], ...$batch32['approved'], ...$batch33['approved'],
]];
$handoff = prepareOwnerCheckpoint($batch34);
foreach ($handoff['new_approvals'] as &$approval) {
    if (in_array($approval['candidate_id'], ['GRATITUDE-115', 'GRATITUDE-122'], true)) {
        $approval['audit_record']['public_citation'] = ['locator' => $approval['source']['locator']];
    }
    if ($approval['candidate_id'] === 'GRATITUDE-121') {
        $approval['audit_record']['public_citation'] = ['credit' => 'Rendered by ' . $approval['source']['translator']];
    }
}
unset($approval);
$report = runOwnerCheckpoint($mode, $handoff, $baseline, [
    'handoff_messages' => [15588],
    'sha256' => BATCH_34_HANDOFF_SHA256,
    'publication_message' => 15624,
]);
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
