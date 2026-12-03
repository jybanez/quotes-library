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
require __DIR__ . '/rotation-exclusion-sync.php';


const BATCH_40_HANDOFF_SHA256 = 'a003bd9406d2ddf95d7c5c74183f0ae32acf2b89118504f111763ca3a9b4c73b';

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--dry-run', '--apply'], true) || count($argv) !== 101) {
    fwrite(STDERR, "Usage: php bin/publish-batch-110.php --dry-run|--apply <pinned Batch 86 through Batch 12 JSON files, newest first> <accepted Batch 87 and 88 checkpoint JSON> <corrected Batch 89 JSON> <Miller p. 93 image> <accepted Batch 90 JSON> <accepted Batch 91 JSON> <accepted Batch 92 JSON> <accepted Batch 93 JSON> <accepted Batch 94 JSON> <accepted Batch 95 JSON> <accepted Batch 96 JSON> <accepted Batch 97 JSON> <accepted Batch 98 JSON> <revised Batch 99 JSON> <revised Batch 100 JSON> <accepted Batch 101 JSON> <accepted Batch 102 JSON> <accepted Batch 103 JSON> <accepted Batch 104 JSON> <accepted Batch 105 JSON> <accepted Batch 106 JSON> <accepted Batch 107 JSON> <accepted Batch 108 JSON> <accepted Batch 109 JSON> <accepted Batch 110 JSON>\n");
    exit(2);
}

const BATCH_41_HANDOFF_SHA256 = '7ddee74437c64b3648f97953ced3969bc6fd0995d2f3a6459ec1cf89862d31b5';
const BATCH_42_HANDOFF_SHA256 = '252c1b7c8780d6b1c5e71a37b493cf05c6be08e5f6ad4d066e93eed559622ffa';
const BATCH_43_HANDOFF_SHA256 = '8bfd0e959e6ae59f969adf32142339c66197f4e0fc79c5a907363ffb5e8f927a';
const BATCH_44_HANDOFF_SHA256 = '42edb75847bfaa660f19960828e51262d6b321e5283a9c97bf83918f56fe928a';
const BATCH_45_HANDOFF_SHA256 = 'd501bf3f917f97ee4ce4379e1bda56cd752f4507b1d47c0e5f6e61b24c1b1f05';
const BATCH_46_HANDOFF_SHA256 = '11278bf48f15275d5dfb8da2612fa271446c6db608cbd2083391a561d291a48f';
const BATCH_47_HANDOFF_SHA256 = 'c524d3898547c846d51ff03f506dee68e4fea255cd7997069a7fc7b691dca2ff';
const BATCH_48_HANDOFF_SHA256 = '978baec14f9d8b1f54fb9ed312d4198c5439d59d8674ffe0c670923dd5fd9200';
const BATCH_49_HANDOFF_SHA256 = '690b8e7ba370f01fe4bc601fde3c2e1d20b63dc198946ea5ecccabcdf3813b23';
const BATCH_50_HANDOFF_SHA256 = '33697553d66663ff2176b5917e79acc6a7bdbd74696f1eed3932ba6c935b19df';
const BATCH_51_HANDOFF_SHA256 = 'e3af794df994ba267b68e461b4c3b835fb4813c574fce06fde3773cc8d129dd7';
const BATCH_52_HANDOFF_SHA256 = '7a32e27bddf02f1cf7a2e9c00c4a9438d6bec2f673289490f5ffa282ec37e0ef';
const BATCH_53_HANDOFF_SHA256 = 'a4ff08644deaee8fb04e9aece50e4ff028570b743e83446bd596eb4eadda95db';
const BATCH_54_HANDOFF_SHA256 = '61b04c98716c47f135afa23bb5b1040f1808978807b847faf654ecfa7147941f';
const BATCH_55_HANDOFF_SHA256 = '317b9768521b45bd912489df51722ac94dd20d85c29cd9351bf96a22f81b8449';
const BATCH_56_HANDOFF_SHA256 = 'df22e70f9476ef6cfa5684057c7f345bf09e5a5d347f80b573271729849dabd1';
const BATCH_57_HANDOFF_SHA256 = '40664ba88f57b57b79671069f30692f8aa4388d98fbe6dc7859804694b73ea33';
const BATCH_58_HANDOFF_SHA256 = '5efef20e7fc19dcea7a41e87b96e0961040c152f76716d129530ea0347ae0bd2';
const BATCH_59_HANDOFF_SHA256 = '3b8ce5773dfcd0e2793136e51e4c55b15b8ed4d3996b984f64fec098f102e203';
const BATCH_60_HANDOFF_SHA256 = 'd965c78207d7f0c387841326f8555530f17b5eaac12098ee0a0cc1fafe2f9847';
const BATCH_61_HANDOFF_SHA256 = '2a0df89daaf707b7a0256cb74ecca72bd0ba90893fb63b4223b3df8597c87006';
const BATCH_62_HANDOFF_SHA256 = 'c556a513fe9d4ae2ae378afe52ce00ffe3e38abdbc9494c292a537e805253025';
const BATCH_63_HANDOFF_SHA256 = 'eadeb87c1cf088bdd2e79ab379406d2f6846890291888489ca5ccc8ddfded12a';
const BATCH_64_HANDOFF_SHA256 = 'f16b14cd9f612d26981a9c21340ab5240329e33c774fd71045e0f9a210909b15';
const BATCH_65_HANDOFF_SHA256 = 'b5f9834dfb50b64f0fcc0c1c2d9d85e8955a9d26b9f6a253349825ae799c8649';
const BATCH_66_HANDOFF_SHA256 = '146aa849d3300d0f45913f4461c31e71761b158b0f1f84de5279ff74fb9f19bd';
const BATCH_67_HANDOFF_SHA256 = 'e7e4e6963c2c93f541c7cd8fa63faf2d0cf402804cb2c85904004e7214c582cd';
const BATCH_68_HANDOFF_SHA256 = 'fb70f00e54e506bdd904c325bfdbbc832b79079d8824b51e6ac138c8aaf3038f';
const BATCH_69_HANDOFF_SHA256 = '9b4c1300ec4b4757fa97f52bfde97eef8d33808b2f1906e2c8cb615d8cef412b';
const BATCH_70_HANDOFF_SHA256 = 'f68baac19b1fcfee8f75a159cc75b81ca65c79319683d39f18e1c7c602ca0879';
const BATCH_71_HANDOFF_SHA256 = '3c9e2c80b5d2f5778ab3cf95d7794cc6964b39360f1d55616064bbf624afba11';
const BATCH_72_HANDOFF_SHA256 = '8a653b29b99723d3ee46719535cb23e8a6c0d58b20f41c83f5541193a32e592e';
const BATCH_73_HANDOFF_SHA256 = 'f1fc92fe279da0dcb42e8456d9c41ad63c6c8c01a4cf4bf4fe960192ebf705c3';
const BATCH_74_HANDOFF_SHA256 = '0e1f2ee2b1ca88742ea40a69ba6a24f50e2fbfcb28e10a5a27fb489acb8875b4';
const BATCH_75_HANDOFF_SHA256 = 'f955112ef07df2fa64720871643f7e74adb4ed30f162fa5f05105f17637bba60';
const BATCH_76_HANDOFF_SHA256 = 'bdeacf1bc9f16314e6beb350d8299ef7bc8432907d489de3aeb1e3a75cec4156';
const BATCH_77_HANDOFF_SHA256 = '0559e1020bd268b65d63c5aa700e35e6d0b6ce60ad040ac9ce8a761352544348';
const BATCH_78_HANDOFF_SHA256 = '3c70733643d83dafd0d7c48a2ab152c75600fda3c53a6ab699649b128dc1e7d4';
const BATCH_79_HANDOFF_SHA256 = '6c0bd59e936689697e156d877d628a2c1715600a55b34884ec95bdb88840d447';
const BATCH_80_HANDOFF_SHA256 = '8273eb0db225c8efa7a9aa5db4010ada291a160aa44102d7f90bbbd9aeb16f4b';
const BATCH_81_HANDOFF_SHA256 = 'bd42aac9c7f217964b91dca914c0e11f1a7f34973cdcff75c908635eee97ffb8';
const BATCH_82_HANDOFF_SHA256 = '8eb452b7718b14f463d5a5a8812f7699ef030be231303cf89c5f69d3189637e1';
const BATCH_83_HANDOFF_SHA256 = '690e2a65f0bb929cb6143acca51b29bfca601ccbb0303d2086f299e4ea4b3412';
const BATCH_84_HANDOFF_SHA256 = 'af1d5ceba8a701796859e6bfe4ea7d201782d800d0e43ef4df7bdcc3bd01beb5';
const BATCH_85_HANDOFF_SHA256 = 'cd393492b2bf543569b63fe98eac99b769333fd0a6dc4800b4bb575fc19e426a';
const BATCH_86_HANDOFF_SHA256 = 'be7a349d1e34375b76e8812eb0bbc5b3a1761db4b5bd6273b46043b5c5ea2c0b';
$batch86 = readPinnedOwnerCheckpoint($argv[2], BATCH_86_HANDOFF_SHA256);
$batch85 = readPinnedOwnerCheckpoint($argv[3], BATCH_85_HANDOFF_SHA256);
$batch84 = readPinnedOwnerCheckpoint($argv[4], BATCH_84_HANDOFF_SHA256);
$batch83 = readPinnedOwnerCheckpoint($argv[5], BATCH_83_HANDOFF_SHA256);
$batch82 = readPinnedOwnerCheckpoint($argv[6], BATCH_82_HANDOFF_SHA256);
$batch81 = readPinnedOwnerCheckpoint($argv[7], BATCH_81_HANDOFF_SHA256);
$batch80 = readPinnedOwnerCheckpoint($argv[8], BATCH_80_HANDOFF_SHA256);
$batch79 = readPinnedOwnerCheckpoint($argv[9], BATCH_79_HANDOFF_SHA256);
$batch78 = readPinnedOwnerCheckpoint($argv[10], BATCH_78_HANDOFF_SHA256);
$batch77 = readPinnedOwnerCheckpoint($argv[11], BATCH_77_HANDOFF_SHA256);
$batch76 = readPinnedOwnerCheckpoint($argv[12], BATCH_76_HANDOFF_SHA256);
$batch75 = readPinnedOwnerCheckpoint($argv[13], BATCH_75_HANDOFF_SHA256);
$batch74 = readPinnedOwnerCheckpoint($argv[14], BATCH_74_HANDOFF_SHA256);
$batch73 = readPinnedOwnerCheckpoint($argv[15], BATCH_73_HANDOFF_SHA256);
$batch72 = readPinnedOwnerCheckpoint($argv[16], BATCH_72_HANDOFF_SHA256);
$batch71 = readPinnedOwnerCheckpoint($argv[17], BATCH_71_HANDOFF_SHA256);
$batch70 = readPinnedOwnerCheckpoint($argv[18], BATCH_70_HANDOFF_SHA256);
$batch69 = readPinnedOwnerCheckpoint($argv[19], BATCH_69_HANDOFF_SHA256);
$batch68 = readPinnedOwnerCheckpoint($argv[20], BATCH_68_HANDOFF_SHA256);
$batch67 = readPinnedOwnerCheckpoint($argv[21], BATCH_67_HANDOFF_SHA256);
$batch66 = readPinnedOwnerCheckpoint($argv[22], BATCH_66_HANDOFF_SHA256);
$batch65 = readPinnedOwnerCheckpoint($argv[23], BATCH_65_HANDOFF_SHA256);
$batch64 = readPinnedOwnerCheckpoint($argv[24], BATCH_64_HANDOFF_SHA256);
$batch63 = readPinnedOwnerCheckpoint($argv[25], BATCH_63_HANDOFF_SHA256);
$batch62 = readPinnedOwnerCheckpoint($argv[26], BATCH_62_HANDOFF_SHA256);
$batch61 = readPinnedOwnerCheckpoint($argv[27], BATCH_61_HANDOFF_SHA256);
$batch60 = readPinnedOwnerCheckpoint($argv[28], BATCH_60_HANDOFF_SHA256);
$batch59 = readPinnedOwnerCheckpoint($argv[29], BATCH_59_HANDOFF_SHA256);
$batch58 = readPinnedOwnerCheckpoint($argv[30], BATCH_58_HANDOFF_SHA256);
$batch57 = readPinnedOwnerCheckpoint($argv[31], BATCH_57_HANDOFF_SHA256);
$batch56 = readPinnedOwnerCheckpoint($argv[32], BATCH_56_HANDOFF_SHA256);
$batch55 = readPinnedOwnerCheckpoint($argv[33], BATCH_55_HANDOFF_SHA256);
$batch54 = readPinnedOwnerCheckpoint($argv[34], BATCH_54_HANDOFF_SHA256);
$batch53 = readPinnedOwnerCheckpoint($argv[35], BATCH_53_HANDOFF_SHA256);
$batch52 = readPinnedOwnerCheckpoint($argv[36], BATCH_52_HANDOFF_SHA256);
$batch51 = readPinnedOwnerCheckpoint($argv[37], BATCH_51_HANDOFF_SHA256);
$batch50 = readPinnedOwnerCheckpoint($argv[38], BATCH_50_HANDOFF_SHA256);
$batch49 = readPinnedOwnerCheckpoint($argv[39], BATCH_49_HANDOFF_SHA256);
$batch48 = readPinnedOwnerCheckpoint($argv[40], BATCH_48_HANDOFF_SHA256);
$batch47 = readPinnedOwnerCheckpoint($argv[41], BATCH_47_HANDOFF_SHA256);
$batch46 = readPinnedOwnerCheckpoint($argv[42], BATCH_46_HANDOFF_SHA256);
$batch45 = readPinnedOwnerCheckpoint($argv[43], BATCH_45_HANDOFF_SHA256);
$batch44 = readPinnedOwnerCheckpoint($argv[44], BATCH_44_HANDOFF_SHA256);
$batch43 = readPinnedOwnerCheckpoint($argv[45], BATCH_43_HANDOFF_SHA256);
$batch42 = readPinnedOwnerCheckpoint($argv[46], BATCH_42_HANDOFF_SHA256);
$batch41 = readPinnedOwnerCheckpoint($argv[47], BATCH_41_HANDOFF_SHA256);
$batch40 = readPinnedOwnerCheckpoint($argv[48], BATCH_40_HANDOFF_SHA256);
$batch39 = readPinnedOwnerCheckpoint($argv[49], '6ea3af47628609e67d41bee8fdc74a31e1831e8bd86c86f9cf74fd6092cd86f7');
$batch38 = readPinnedOwnerCheckpoint($argv[50], '1388f9aee755a42918384843572cd0dcaaa22498ff69a1fd65f6203834fe612a');
$batch37 = readPinnedOwnerCheckpoint($argv[51], 'cd4ba477fb746b3fac8b6409ff7436b47af3bb9885934cfd1b8fe7593c230555');
$batch36 = readPinnedOwnerCheckpoint($argv[52], '9fb3ebc6840ce0a3cd1bbcdeb92d40f702ceddb980ff4a0009e413c33cb43165');
$batch35 = readPinnedOwnerCheckpoint($argv[53], 'dfa896c9e4bb53896d4b452302f5d80a51ef3d5359e934312a4fe18b03ef4447');
$batch34 = readPinnedOwnerCheckpoint($argv[54], 'c38b7d1e95b149757954428d03e80ac138e7ec818a2a388a55d4f3883940f889');
$batch33 = readPinnedOwnerCheckpoint($argv[55], 'f5dbfdb6a7592ec4dab453ee387c93338746a66b1a2d4d6b203dffb5f7f252e5');
$batch32 = readPinnedOwnerCheckpoint($argv[56], '337f3a02c437a4509b2a854f18b92b1246db516f955100b1bb593fba245a29b6');
$batch31 = readPinnedOwnerCheckpoint($argv[57], '317dbed8d07ecefbbfc2829b64de1793447ab07cadb84b5605e960f7ac6e5cf1');
$batch30 = readPinnedOwnerCheckpoint($argv[58], '3e4eadb5d520ba898cd2fd61db6a07359022ab230f0e058a7fc7d45bfb9da1cc');
$batch29 = readPinnedOwnerCheckpoint($argv[59], 'f43ddc6cc75fdb481d324ca1773e2a238c8596af58577f93ffcf867a207869c1');
$batch28 = readPinnedOwnerCheckpoint($argv[60], '71646c7c0ab3a866721e30930026d51b394d99ea8626d284287c9c3c2b7dc8c0');
$batch27 = readPinnedOwnerCheckpoint($argv[61], 'e990fe01ce1f2a589c398a6c5a985071eb1c9b76b192f2beb4f5c2042ae8ff79');
$batch26 = readPinnedOwnerCheckpoint($argv[62], '5134270351bbc0f2dac892f6e0edca6e7cb7b34f744aee11aa66e794bfa74358');
$batch25 = readPinnedOwnerCheckpoint($argv[63], '81c39d67e8fd834132df328ab13f4337b0a904ac0310c4bd17b21a98cc8a164d');
$batch24 = readPinnedOwnerCheckpoint($argv[64], '1f23f18f0d3275bf0bd4c1956b44e7fb06d2214514c296223768c88f0c7946a5');
$batch23 = readPinnedOwnerCheckpoint($argv[65], 'ef0424cc35aff87866759c7b374d206b25be5619e3466ce3dd50276a5eec3a0a');
$batch22 = readPinnedOwnerCheckpoint($argv[66], '542ba3d546e2834bcace829ae8600f4eb7c68485bab447a9c9beb1c6d992a4d5');
$batch21 = readPinnedOwnerCheckpoint($argv[67], '05fe7f93597ec9920ae65c61f2d62d7769a05fc6567b779266b60333fa895fcb');
$batch20 = readPinnedOwnerCheckpoint($argv[68], '5cc11a42917bf531de3eeffb13c1f20255e2b0d6b6ae9fb916c164bb4b564e30');
$batch19 = readPinnedOwnerCheckpoint($argv[69], '98c7e7e338c9af2fcc16d909d0bc49ae38162dceeb0579a41c4cd1e509dc7885');
$batch18 = readPinnedOwnerCheckpoint($argv[70], '42ae05431706f39160ede98fb87d66db990f8c906430f283c98a04609e541e78');
$batch17 = readPinnedOwnerCheckpoint($argv[71], 'e9d37b8ac9e16b8f360494dc85b974794cb23ec76581650212581c44da59d0cf');
$batch16 = readPinnedOwnerCheckpoint($argv[72], '5cedda583d0b1c7c702dff01d99d2ac36c78a427ae4ca4ba38e78c6d52317c84');
$batch15 = readPinnedOwnerCheckpoint($argv[73], '3194e0f0a3e182a75af573a5d41c61f2a5390cbf967a4292a7af573136d36060');
$batch14 = readPinnedOwnerCheckpoint($argv[74], 'dec0f4fe3359bd3331a0b544dff29ef47439d7d811b2cd85217cc60795ea656c');
$batch13 = readPinnedOwnerCheckpoint($argv[75], '462890703d7cff1981a44865f9f35ceae77c80f5930ab3b3b51433a3c99b7751');
$batch12 = readPinnedOwnerCheckpoint($argv[76], 'b955a1ae666a7d9d102af77a24303b2b7c53dae8b5ec5fa5a902f53d0717ad7c');

$baseline = ['approved' => [
    ...$batch12['approved'], ...$batch13['new_approvals'], ...$batch14['approved'], ...$batch15['approved'],
    ...$batch16['approved'], ...$batch17['approved'], ...$batch18['approved'], ...$batch19['approved'],
    ...$batch20['approved'], ...$batch21['approved'], ...$batch22['approved'], ...$batch23['approved'], ...$batch24['approved'], ...$batch25['approved'], ...$batch26['approved'], ...$batch27['approved'], ...$batch28['approved'], ...$batch29['approved'], ...$batch30['approved'], ...$batch31['approved'], ...$batch32['approved'], ...$batch33['approved'], ...$batch34['approved'], ...$batch35['approved'], ...$batch36['approved'], ...$batch37['approved'], ...$batch38['approved'], ...$batch39['approved'], ...$batch40['approved'], ...$batch41['approved'], ...$batch42['approved'], ...$batch43['approved'], ...$batch44['approved'], ...$batch45['approved'], ...$batch46['approved'], ...$batch47['approved'], ...$batch48['approved'], ...$batch49['approved'], ...$batch50['approved'], ...$batch51['approved'], ...$batch52['approved'], ...$batch53['approved'], ...$batch54['approved'], ...$batch55['approved'], ...$batch56['approved'], ...$batch57['approved'], ...$batch58['approved'], ...$batch59['approved'], ...$batch60['approved'], ...$batch61['approved'], ...$batch62['approved'], ...$batch63['approved'], ...$batch64['approved'], ...$batch65['approved'], ...$batch66['approved'], ...$batch67['approved'], ...$batch68['approved'], ...$batch69['approved'], ...$batch70['approved'], ...$batch71['approved'], ...$batch72['approved'], ...$batch73['approved'], ...$batch74['approved'], ...$batch75['approved'], ...$batch76['approved'], ...$batch77['approved'], ...$batch78['approved'], ...$batch79['approved'], ...$batch80['approved'], ...$batch81['approved'], ...$batch82['approved'], ...$batch83['approved'], ...$batch84['approved'], ...$batch85['approved'], ...$batch86['approved'],
]];
const BATCH_88_CHECKPOINT_SHA256 = '6dd2c910d378aa6aa20c6caa09e6405472bca020b1301862bcf31c852b2181df';
$checkpoint = readPinnedOwnerCheckpoint($argv[77], BATCH_88_CHECKPOINT_SHA256);
$batch87 = $checkpoint['batch_87_verifier_baseline'];
$approved = $batch87['records']['approved'];
$held = $batch87['records']['hold'];
if (count($baseline['approved']) !== 521 || $batch87['message_id'] !== 16491
    || $batch87['cumulative_approvals'] !== 522 || $batch87['owner_deferred'] !== 20
    || $approved['catalog_quote_id'] !== 2574 || $approved['candidate_id'] !== 'WISDOM-008'
    || $approved['decision'] !== 'approved_in_batch_87' || $approved['canonical_author_id'] !== 118
    || $held['catalog_quote_id'] !== 2613 || $held['release_eligible'] !== false) {
    throw new RuntimeException('The separate Batch 87 release differs from the accepted checkpoint.');
}

const BATCH_89_CHECKPOINT_SHA256 = '3a007716e8da2230c2e4bc3ef726c383deba23e568ed6a1dca9bfa1ba0cdada8';
$baseline['approved'] = [...$baseline['approved'], $approved, ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[78], BATCH_89_CHECKPOINT_SHA256);
$correction = $checkpoint['correction'];
$cicero = array_column($checkpoint['approved'], null, 'catalog_quote_id')[722];
if ($correction['verified_page_image_sha256'] !== hash_file('sha256', $argv[79])
    || $cicero['classification'] !== 'A' || $cicero['approved_display_text'] !== $correction['corrected_text']
    || $cicero['approved_display_text'] !== $cicero['original_catalog_text']
    || $cicero['source']['url'] !== $correction['corrected_source']) {
    throw new RuntimeException('The corrected Cicero approval differs from the verified page image or checkpoint.');
}
const BATCH_90_CHECKPOINT_SHA256 = '688d977adabad6176395d404cd817c77dfc5633b5a6dc8b139101f0d81060c57';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[80], BATCH_90_CHECKPOINT_SHA256);
const BATCH_91_CHECKPOINT_SHA256 = '9ccfbb0061e40e3e3d0220bdf09d32c2b80a548c4d1199981b4c91c2bcbe5403';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[81], BATCH_91_CHECKPOINT_SHA256);
const BATCH_92_CHECKPOINT_SHA256 = '4600ffabb7caf42b62574c75bc4ea02fb5e27bc6a653e95333eefcb4a053496e';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[82], BATCH_92_CHECKPOINT_SHA256);
const BATCH_93_CHECKPOINT_SHA256 = '9b980865114094bff3de2fb5119c56daf9a23a42b699b4e811fb290e5e601035';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[83], BATCH_93_CHECKPOINT_SHA256);
const BATCH_94_CHECKPOINT_SHA256 = '18bbf25065fdbb351d0ff2cbb1ebee856286e692d75aad7820d1ca858a9c6bdb';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[84], BATCH_94_CHECKPOINT_SHA256);
const BATCH_95_CHECKPOINT_SHA256 = 'ae4574e27e4ad53589984bcdfc1b16fdc1e716356f373983729b5906999a3126';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[85], BATCH_95_CHECKPOINT_SHA256);
const BATCH_96_CHECKPOINT_SHA256 = 'a105fca2a18ac2d77fa0f847a42b8701d62166ce8ef362e2f9f6727afb25fb18';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[86], BATCH_96_CHECKPOINT_SHA256);
const BATCH_97_CHECKPOINT_SHA256 = 'fc0d5f41a9e9f16b2a5b502715d5d288c36095f0a5183b72876081033b6f051f';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[87], BATCH_97_CHECKPOINT_SHA256);
const BATCH_98_CHECKPOINT_SHA256 = 'abc0c85c294f1f784e98bc15896fa164fa70fa224e02c4ac2aed309afcac6021';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[88], BATCH_98_CHECKPOINT_SHA256);
const BATCH_99_CHECKPOINT_SHA256 = 'a1427133b0f28a8ea1717f15c7d41ed5419baf14b526d3dcba0aeabf69cebb2d';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[89], BATCH_99_CHECKPOINT_SHA256);
const BATCH_100_CHECKPOINT_SHA256 = '4ce12652830bd50ea5a673f86bc672fec74b3a37256d89b4f837a0bc325f871c';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[90], BATCH_100_CHECKPOINT_SHA256);
const BATCH_101_CHECKPOINT_SHA256 = 'deaa4cd2dd9d14290f5b5e32b34fde6a8b21ea5be78e77111a07139dece9324f';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[91], BATCH_101_CHECKPOINT_SHA256);
const BATCH_102_CHECKPOINT_SHA256 = '6289ec4b1855b91bd0ba48db34fdf0eb46a69984718e37696d108cc22ce2bb19';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[92], BATCH_102_CHECKPOINT_SHA256);
const BATCH_103_CHECKPOINT_SHA256 = '698ae31f2a152f78d1ba6903fa760dd9b12c2cc28e89462f427ad88497d7a69f';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[93], BATCH_103_CHECKPOINT_SHA256);
const BATCH_104_CHECKPOINT_SHA256 = 'e1213b2eb4cb9e8bf3bbed94f2d119acb33b72b7fee4d3c4a855e9ccef4b0d80';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[94], BATCH_104_CHECKPOINT_SHA256);
const BATCH_105_CHECKPOINT_SHA256 = '03448c490cbc1319e58db89f5fb00237259cb8485ba92d8774a84339ef86147e';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[95], BATCH_105_CHECKPOINT_SHA256);
const BATCH_106_CHECKPOINT_SHA256 = 'ce8715f60b7ee0b0d6cfb0490acc6e190d21da41c46b4cc342be627ea9f0bc6f';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[96], BATCH_106_CHECKPOINT_SHA256);
const BATCH_107_CHECKPOINT_SHA256 = '230a816fd2dd298a3486e739fecfb2b8ae6a8e1dbc95b78deab076f30e2cf34d';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[97], BATCH_107_CHECKPOINT_SHA256);
const BATCH_108_CHECKPOINT_SHA256 = 'd1a6dd780a3661e2bbfc9dbe26d38354ccc9fe6b9f6af69c6dd0c1090545218b';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[98], BATCH_108_CHECKPOINT_SHA256);
const BATCH_109_CHECKPOINT_SHA256 = '5708851c4a5e0ea9d933a518bf4370a8b5feb93f1be16e6da55ee5845b6ebb30';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[99], BATCH_109_CHECKPOINT_SHA256);
const BATCH_110_CHECKPOINT_SHA256 = '38cb36c7f0a5aed14d9931e75b28b6599fb04baea1409420132a50716a877c1d';
$baseline['approved'] = [...$baseline['approved'], ...$checkpoint['approved']];
$checkpoint = readPinnedOwnerCheckpoint($argv[100], BATCH_110_CHECKPOINT_SHA256);
$deferred = array_values(array_unique([...$checkpoint['owner_deferred_ids'], 'GRATITUDE-337', 'GRATITUDE-338']));
$batchApprovals = array_column($checkpoint['approved'], 'catalog_quote_id');
$batchHolds = array_column($checkpoint['new_source_holds'], 'catalog_quote_id');
sort($batchHolds);
if (count($baseline['approved']) !== 672 || $batchApprovals !== [894]
    || $batchHolds !== [891, 895, 896, 897] || count($deferred) !== 22
    || $checkpoint['subsequent_owner_decision_reference']['amendment_message_id'] !== 17178) {
    throw new RuntimeException('The Batch 110 publication or hold scope differs from the accepted checkpoint.');
}
$holds = array_column($checkpoint['new_exceptions'], null, 'catalog_quote_id');
$register = $checkpoint['subsequent_owner_decision_reference']['exceptions_register'];
$intake = [
    890 => ['50106', 'GROWTH-154', $holds[890]['proposed_text']],
    892 => ['28239', 'GROWTH-156', 'It is, in fact, nothing short of a miracle that the modern methods of instruction have not yet entirely strangled the holy curiosity of inquiry'],
    893 => ['28044', 'GROWTH-157', 'The important thing is not to stop questioning. Curiosity has its own reason for existing.'],
];
$rotationDecisions = [];
foreach ($intake as $id => [$recordId, $candidate, $text]) {
    $hold = $holds[$id];
    $owner = $hold['subsequent_owner_decision'];
    if ($hold['candidate_id'] !== $candidate || $hold['classification'] !== 'C'
        || $hold['release_eligible'] !== false || $hold['decision_request_message_id'] !== 17030
        || $owner['decision'] !== 'deferred' || $owner['approval_message_id'] !== 17158
        || $owner['rotation_eligible'] !== false) {
        throw new RuntimeException("The pinned Class C decision differs for $candidate.");
    }
    $rotationDecisions[] = [
        'candidate_id' => $candidate,
        'catalog_quote_id' => $id,
        'intake_record_id' => $recordId,
        'intake_text' => $text,
        'intake_attribution' => $hold['catalog_attribution'],
        'classification' => 'C',
        'scope' => 'daily rotation',
        'owner_approved_scope' => ['website publication', 'daily rotation'],
        'decision' => 'excluded',
        'website_disposition' => 'temporary deferral',
        'decision_date' => '2026-11-25',
        'owner_approval_timestamp' => '2026-11-25 02:05:08',
        'approval_request_message_id' => 17030,
        'owner_approval_event_message_id' => 17158,
        'verifier_amendment_message_id' => 17175,
        'cumulative_amendment_message_id' => 17178,
        'planner_message_id' => 17413,
        'reconsideration' => $owner['basis'],
        'source' => ['url' => $hold['source_url'], 'match_evidence' => $hold['evidence']],
        'proposed_text' => $hold['proposed_text'],
        'proposed_byline' => $hold['proposed_byline'],
    ];
}
$handoff = prepareOwnerCheckpoint([
    'approved' => $checkpoint['approved'],
    'provenance' => $checkpoint['provenance'],
    'exclusion_ids' => ['CREATIVITY-239', 'CREATIVITY-240', 'GRATITUDE-002', 'GRATITUDE-322',
        'GRATITUDE-337', 'GRATITUDE-338', 'PEACE-016', 'WISDOM-002', 'GROWTH-100', 'GROWTH-103'],
]);
foreach ($handoff['new_approvals'] as &$approval) {
    $source = $approval['source'];
    $approval['audit_record']['public_citation'] = [
        'credit' => $source['credit'],
        'locator' => $source['locator'],
        'context' => implode(' ', array_filter([$source['edition'], $source['context'] ?? null])),
    ];
}
unset($approval);
$release = [
    'handoff_messages' => [17230, 17237, 17030, 17158, 17175, 17178],
    'sha256' => BATCH_110_CHECKPOINT_SHA256,
    'publication_message' => 17413,
];
$report = runOwnerPublicationTransaction($mode, static function (PDO $db) use ($handoff, $baseline, $release, $deferred, $rotationDecisions, $register): array {
    foreach ([139 => 350] as $registryId => $canonicalId) {
        $authors = ownerCatalogRows($db, 'SELECT id FROM authors WHERE research_author_id = ? FOR UPDATE', [$registryId]);
        if (array_map('intval', array_column($authors, 'id')) !== [$canonicalId]) {
            throw new RuntimeException('An existing canonical author differs from the approved checkpoint.');
        }
    }
    $holdReviews = ownerCatalogRows($db, 'SELECT id, review_version FROM quotes WHERE id IN (890, 891, 892, 893, 895, 896, 897) ORDER BY id');
    if (array_map('intval', array_column($holdReviews, 'review_version')) !== [0, 0, 0, 0, 0, 0, 0]) {
        throw new RuntimeException('A Batch 110 hold no longer has its source verification restriction.');
    }
    $rotation = ownerCatalogRows($db, 'SELECT candidate_id, decision_date FROM daily_rotation_exclusions');
    $rotationCount = count(array_unique(array_column($rotation, 'candidate_id')));
    if ($rotationCount < 61) {
        throw new RuntimeException('The accepted daily-rotation baseline differs from the accepted rotation reconciliation.');
    }
    $dated = array_unique(array_column(array_filter($rotation,
        static fn(array $row): bool => $row['decision_date'] === '2026-11-24'), 'candidate_id'));
    if (array_diff($deferred, $dated)) {
        throw new RuntimeException('A dated rotation exclusion is missing from the accepted baseline.');
    }
    // Version-zero quotes fail the source verification gate in every rotation territory.
    $deferredQuotes = ownerCatalogRows($db, 'SELECT candidate_id, id, review_version FROM quotes WHERE candidate_id IN ('
        . implode(',', array_fill(0, count($deferred), '?')) . ')', $deferred);
    if (count($deferredQuotes) !== count($deferred)) {
        throw new RuntimeException('A deferred candidate is missing from the catalog.');
    }
    foreach ($deferredQuotes as $quote) {
        if (!in_array($quote['candidate_id'], $dated, true) && (int) $quote['review_version'] !== 0) {
            throw new RuntimeException('A deferred candidate no longer has an effective rotation hold.');
        }
    }
    $rotationTargets = array_column($rotationDecisions, 'candidate_id');
    $expected = $rotationCount + count(array_diff($rotationTargets, array_column($rotation, 'candidate_id')));
    $rotationResult = syncRotationExclusions($db, $rotationDecisions, $register, $expected, 17178, BATCH_110_CHECKPOINT_SHA256);
    return reconcileOwnerCheckpoint($db, $handoff, $baseline, $release) + [
        'rotation_exclusions' => $rotationResult['total_exclusions'],
        'rotation_reconciliation' => $rotationResult,
        'dated_deferrals' => count($deferred),
        'dedicated_dated_rows' => count(array_intersect($deferred, $dated)),
        'deferred_quote_ids' => array_map('intval', array_column($deferredQuotes, 'id')),
    ];
});
fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL);
