<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/common.php';
require_once dirname(__DIR__) . '/app/review.php';
require_once dirname(__DIR__) . '/app/publisher.php';
require_once dirname(__DIR__) . '/app/public-library.php';
require_once dirname(__DIR__) . '/app/public-sources.php';
require_once dirname(__DIR__) . '/app/source-credits.php';
require_once dirname(__DIR__) . '/app/website-publication.php';

function assertSources(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

$creatorCredit = [
    'portrait_creator_name' => 'Sandro Halank',
    'portrait_creator_url' => 'https://commons.wikimedia.org/wiki/User:Sandro_Halank',
    'portrait_source_url' => 'https://commons.wikimedia.org/wiki/File:Emily_Sweeney_(USA)_2019.jpg',
    'portrait_license_label' => 'CC BY-SA 4.0',
    'portrait_license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/',
];
foreach ([
    'Emily Sweeney (USA) 2019. Sandro Halank, Wikimedia Commons, CC BY-SA 4.0. Previously cropped by Leonprimer. Cropped to square, resized and converted to WebP.',
    'A & B by Sandro Halank, CC BY-SA 4.0. Cropped and resized.',
    'A & B by Sandro Halank, Wikimedia Commons, CC BY-SA 4.0. Cropped and resized.',
] as $approvedCredit) {
    $rendered = webLinkedPortraitCredit($creatorCredit + ['portrait_credit' => $approvedCredit]);
    assertSources($rendered !== null && html_entity_decode(strip_tags($rendered), ENT_QUOTES, 'UTF-8') === $approvedCredit,
        'Portrait credit must preserve the exact approved text.');
    foreach (['portrait_source_url', 'portrait_creator_url', 'portrait_license_url'] as $destination) {
        assertSources(substr_count($rendered, 'href="' . $creatorCredit[$destination] . '"') === 1,
            'Expected one link to ' . $destination);
    }
    assertSources(str_contains($rendered, '>Sandro Halank</a>'), 'Expected the creator name to be linked.');
}
assertSources(webLinkedPortraitCredit(array_replace($creatorCredit, [
    'portrait_creator_url' => 'http://example.test/creator',
    'portrait_credit' => 'A & B by Sandro Halank, CC BY-SA 4.0. Cropped.',
])) === null, 'Unapproved creator URLs must retain the fallback.');
assertSources(webLinkedPortraitCredit($creatorCredit + [
    'portrait_credit' => 'A & B by Another Creator, CC BY-SA 4.0. Cropped.',
]) === null, 'A mismatched creator name must retain the fallback.');


$elisCredit = 'Elicefa at Balai Wikimedia Malaysia - 13.jpg, photo by Ahmad Ali Karim for Wikimedia Malaysia, via Wikimedia Commons, CC0 1.0. Cropped, resized and converted to WebP.';
$elisSource = 'https://commons.wikimedia.org/wiki/File:Elicefa_at_Balai_Wikimedia_Malaysia_-_13.jpg';
$elisPhotographer = 'https://commons.wikimedia.org/wiki/User:EmpAhmadK';
$elisLicense = 'https://creativecommons.org/publicdomain/zero/1.0/';
$elisLinked = webLinkedPortraitCredit([
    'portrait_credit' => $elisCredit,
    'portrait_creator_name' => 'Ahmad Ali Karim',
    'portrait_creator_url' => $elisPhotographer,
    'portrait_source_url' => $elisSource,
    'portrait_license_label' => 'CC0 1.0',
    'portrait_license_url' => $elisLicense,
]);
assertSources($elisLinked !== null && strip_tags($elisLinked) === $elisCredit,
    'Elis alternate credit must preserve its exact wording.');
foreach ([$elisSource, $elisPhotographer, $elisLicense] as $destination) {
    assertSources(substr_count($elisLinked, 'href="' . $destination . '"') === 1,
        'Expected one Elis alternate link to ' . $destination);
}
assertSources(str_contains($elisLinked, '>Ahmad Ali Karim</a> for Wikimedia Malaysia'),
    'Only the photographer name should be linked.');


$elizabethCredit = 'USDA photo by Bob Nichols, 20161006-OSEC-RBN-7327. Public domain. Cropped, resized and converted to WebP.';
$elizabethSpans = [
    ['role' => 'creator', 'text' => 'USDA photo by Bob Nichols'],
    ['role' => 'source', 'text' => '20161006-OSEC-RBN-7327'],
    ['role' => 'license', 'text' => 'Public domain'],
];
$elizabeth = [
    'portrait_credit' => $elizabethCredit,
    'portrait_creator_url' => 'https://www.flickr.com/photos/usdagov/29594476534/',
    'portrait_source_url' => 'https://commons.wikimedia.org/wiki/File:20161006-OSEC-RBN-7327_%2829594476534%29.jpg',
    'portrait_license_url' => 'https://creativecommons.org/publicdomain/mark/1.0/',
    'portrait_license_label' => 'Public domain',
    'portrait_credit_links_required' => true,
    'portrait_credit_links' => json_encode($elizabethSpans),
    'portrait_approved_credit_links' => json_encode([
        $elizabethSpans[0] + ['url' => 'https://www.flickr.com/photos/usdagov/29594476534/'],
        $elizabethSpans[1] + ['url' => 'https://commons.wikimedia.org/wiki/File:20161006-OSEC-RBN-7327_%2829594476534%29.jpg'],
        $elizabethSpans[2] + ['url' => 'https://creativecommons.org/publicdomain/mark/1.0/'],
    ]),
];
$html = webLinkedPortraitCredit($elizabeth);
assertSources($html !== null && strip_tags($html) === $elizabethCredit, 'Verified spans must preserve the approved credit.');
preg_match_all('/href="([^"]+)"/', $html, $destinations);
assertSources($destinations[1] === [$elizabeth['portrait_creator_url'], $elizabeth['portrait_source_url'],
    $elizabeth['portrait_license_url']], 'Verified destinations must appear in approved order.');
assertSources(substr_count($html, 'id="portrait-license"') === 1, 'Rights status must have one internal fragment.');
assertSources(webPublicPortraitCreditEligible($elizabeth), 'Approved explicit credit must be eligible for placement.');
foreach ([
    'missing spans' => ['portrait_credit_links' => null],
    'missing approved pairs' => ['portrait_approved_credit_links' => null],
    'malformed JSON' => ['portrait_credit_links' => '[{'],
    'numeric-key JSON object' => ['portrait_credit_links' => json_encode((object) $elizabethSpans)],
    'duplicate roles' => ['portrait_credit_links' => json_encode([$elizabethSpans[0], $elizabethSpans[0], $elizabethSpans[2]])],
    'reversed order' => ['portrait_credit_links' => json_encode(array_reverse($elizabethSpans))],
    'swapped roles' => ['portrait_credit_links' => json_encode([
        ['role' => 'source', 'text' => $elizabethSpans[0]['text']],
        ['role' => 'creator', 'text' => $elizabethSpans[1]['text']],
        $elizabethSpans[2],
    ])],
    'swapped destinations' => [
        'portrait_creator_url' => $elizabeth['portrait_source_url'],
        'portrait_source_url' => $elizabeth['portrait_creator_url'],
    ],
    'partial label' => ['portrait_credit_links' => json_encode([
        ['role' => 'creator', 'text' => 'Bob Nichols'], $elizabethSpans[1], $elizabethSpans[2],
    ])],
    'ambiguous label' => ['portrait_credit' => $elizabethCredit . ' Public domain.'],
    'non-HTTPS destination' => ['portrait_creator_url' => 'http://example.test/creator'],
] as $case => $invalid) {
    $record = array_replace($elizabeth, $invalid);
    assertSources(!webPublicPortraitCreditEligible($record) && webLinkedPortraitCredit($record) === null,
        'Required explicit credit must fail placement for ' . $case);
}
$pinnedElizabeth = $elizabeth + [
    'author_id' => 1367,
    'portrait_version' => 'e6ff80998e7968725fb64abe75d1bda7329769489f4dc371e9a2d2a27ba334bb',
];
foreach ([
    'missing marker' => [],
    'false marker' => ['portrait_credit_links_required' => false],
    'non-Boolean marker' => ['portrait_credit_links_required' => 'false'],
] as $case => $marker) {
    $record = $pinnedElizabeth;
    unset($record['portrait_credit_links_required']);
    $record += $marker;
    assertSources(webPublicPortraitCreditEligible($record) && webLinkedPortraitCredit($record) === $html,
        'Pinned portrait must use the exact approved links with a ' . $case);
    unset($record['portrait_credit_links']);
    assertSources(!webPublicPortraitCreditEligible($record) && webLinkedPortraitCredit($record) === null,
        'Pinned portrait must fail placement for missing spans with a ' . $case);
}
$record = $pinnedElizabeth;
unset($record['portrait_credit_links_required'], $record['portrait_credit_links'], $record['portrait_approved_credit_links']);
assertSources(!webPublicPortraitCreditEligible($record) && webLinkedPortraitCredit($record) === null,
    'Pinned portrait must fail placement when all credit evidence fields are absent.');
$substituted = json_decode($pinnedElizabeth['portrait_approved_credit_links'], true, flags: JSON_THROW_ON_ERROR);
$substituted[0]['url'] = 'https://example.test/replacement';
assertSources(!webPublicPortraitCreditEligible(array_replace($pinnedElizabeth, [
    'portrait_creator_url' => $substituted[0]['url'],
    'portrait_approved_credit_links' => json_encode($substituted),
])), 'Pinned portrait must reject replacement approved-pair evidence.');


$legacy = $creatorCredit + ['portrait_credit' => 'A & B by Sandro Halank, CC BY-SA 4.0. Cropped.'];
assertSources(webPublicPortraitCreditEligible($legacy)
    && webLinkedPortraitCredit($legacy + ['portrait_credit_links' => 'invalid']) === webLinkedPortraitCredit($legacy),
    'Legacy profiles must retain the existing renderer.');


$ilhamCredit = 'Photo by Zahirulnukman, via Wikimedia Commons, CC BY-SA 4.0. Cropped, resized and converted to WebP.';
$ilhamSource = 'https://commons.wikimedia.org/w/index.php?title=File:ESEAPKK24_Day_2_-_Banjar_Wikimedian_presents_about_WikiBanua.jpg&oldid=1131822273';
$ilhamLicense = 'https://creativecommons.org/licenses/by-sa/4.0/';
$ilhamSpans = [
    ['role' => 'source', 'text' => 'Wikimedia Commons'],
    ['role' => 'license', 'text' => 'CC BY-SA 4.0'],
];
$ilhamApproved = [$ilhamSpans[0] + ['url' => $ilhamSource], $ilhamSpans[1] + ['url' => $ilhamLicense]];
$ilham = [
    'portrait_credit' => $ilhamCredit,
    'portrait_creator_name' => 'Zahirulnukman',
    'portrait_source_url' => $ilhamSource,
    'portrait_license_url' => $ilhamLicense,
    'portrait_license_label' => 'CC BY-SA 4.0',
    'portrait_credit_links_required' => true,
    'portrait_credit_links' => json_encode($ilhamSpans),
    'portrait_approved_credit_links' => json_encode($ilhamApproved),
];
$ilhamLinked = webLinkedPortraitCredit($ilham);
assertSources(webPublicPortraitCreditEligible($ilham) && $ilhamLinked !== null
    && html_entity_decode(strip_tags($ilhamLinked), ENT_QUOTES, 'UTF-8') === $ilhamCredit,
    'Two approved linked spans must preserve plain photographer attribution and the complete credit.');
preg_match_all('/href="([^"]+)"/', $ilhamLinked, $ilhamDestinations);
assertSources(array_map('html_entity_decode', $ilhamDestinations[1]) === [$ilhamSource, $ilhamLicense]
    && str_contains($ilhamLinked, '>Wikimedia Commons</a>')
    && str_contains($ilhamLinked, 'id="portrait-license"'),
    'The pinned Commons source and inline license must link in approved order.');
foreach ([
    'missing approval' => ['portrait_approved_credit_links' => null],
    'malformed JSON' => ['portrait_credit_links' => '[{'],
    'numeric-key JSON object' => ['portrait_credit_links' => json_encode((object) $ilhamSpans)],
    'missing license' => ['portrait_credit_links' => json_encode([$ilhamSpans[0]]),
        'portrait_approved_credit_links' => json_encode([$ilhamApproved[0]])],
    'duplicate source' => ['portrait_credit_links' => json_encode([$ilhamSpans[0], $ilhamSpans[0]]),
        'portrait_approved_credit_links' => json_encode([$ilhamApproved[0], $ilhamApproved[0]])],
    'reversed pairs' => ['portrait_credit_links' => json_encode(array_reverse($ilhamSpans)),
        'portrait_approved_credit_links' => json_encode(array_reverse($ilhamApproved))],
    'shortened span' => ['portrait_credit_links' => json_encode([
        ['role' => 'source', 'text' => 'Commons'], $ilhamSpans[1],
    ])],
    'changed revision' => ['portrait_source_url' => str_replace('1131822273', '1131822274', $ilhamSource)],
] as $case => $invalid) {
    $profile = array_replace($ilham, $invalid);
    assertSources(!webPublicPortraitCreditEligible($profile) && webLinkedPortraitCredit($profile) === null,
        'Two-link placement must fail closed for ' . $case);
}


$pinnedIlham = $ilham + [
    'author_id' => 1507,
    'portrait_version' => '71c3ea0e28702e2a2ae38728e68cf68c3f6725bcd5e20fb81db69c83f29cbd3f',
];
assertSources(webPublicPortraitCreditEligible($pinnedIlham)
    && webLinkedPortraitCredit($pinnedIlham) === $ilhamLinked,
    'Pinned Ilham portrait must retain the approved two-link credit.');
foreach ([
    'missing full credit' => ['portrait_credit' => null],
    'missing edit disclosure' => ['portrait_credit' => 'Photo by Zahirulnukman, via Wikimedia Commons, CC BY-SA 4.0.'],
    'missing photographer attribution' => ['portrait_credit' => 'Wikimedia Commons, CC BY-SA 4.0. Cropped, resized and converted to WebP.'],
    'altered photographer' => ['portrait_credit' => str_replace('Zahirulnukman', 'Another photographer', $ilhamCredit)],
    'missing marker and lists' => ['portrait_credit_links_required' => null,
        'portrait_credit_links' => null, 'portrait_approved_credit_links' => null],
    'changed revision and approval' => [
        'portrait_source_url' => str_replace('1131822273', '1131822274', $ilhamSource),
        'portrait_approved_credit_links' => json_encode([
            $ilhamSpans[0] + ['url' => str_replace('1131822273', '1131822274', $ilhamSource)], $ilhamApproved[1],
        ]),
    ],
    'substituted three-role evidence' => [
        'portrait_creator_url' => 'https://commons.wikimedia.org/wiki/User:Zahirulnukman',
        'portrait_credit_links' => json_encode([['role' => 'creator', 'text' => 'Zahirulnukman'], ...$ilhamSpans]),
        'portrait_approved_credit_links' => json_encode([
            ['role' => 'creator', 'text' => 'Zahirulnukman', 'url' => 'https://commons.wikimedia.org/wiki/User:Zahirulnukman'],
            ...$ilhamApproved,
        ]),
    ],
] as $case => $invalid) {
    $profile = array_replace($pinnedIlham, $invalid);
    assertSources(!webPublicPortraitCreditEligible($profile) && webLinkedPortraitCredit($profile) === null,
        'Pinned Ilham portrait must fail placement for ' . $case);
}


$jadenCaption = 'Mark Knopp / NASA Langley Research Center';
$jadenCredit = 'Photo by ' . $jadenCaption . '. Cropped, resized and converted to WebP.';
$jadenApproved = [
    ['role' => 'creator', 'text' => $jadenCaption,
        'url' => 'https://www.nasa.gov/general/from-the-corps-to-the-cosmos-featuring-jaden-caradine/#:~:text=NASA%20Pathways%20intern%20Jaden%20Caradine'],
    ['role' => 'source', 'text' => 'Original NASA JPEG',
        'url' => 'https://www.nasa.gov/wp-content/uploads/2026/02/caradine-jaden.jpg'],
    ['role' => 'license', 'text' => 'NASA media-use guidelines',
        'url' => 'https://www.nasa.gov/nasa-brand-center/images-and-media/'],
];
$jadenSpans = array_map(static fn(array $link): array => ['role' => $link['role'], 'text' => $link['text']], $jadenApproved);
$jaden = [
    'author_id' => 1512,
    'portrait_version' => 'd855cf0e31f91febbc319870808c20107c79a40eb0ae044b3c621c4ac447fcd7',
    'portrait_profile_sha256' => 'd855cf0e31f91febbc319870808c20107c79a40eb0ae044b3c621c4ac447fcd7',
    'portrait_thumbnail_sha256' => '1d3759be848ba8ae0d6ea015d82655fee4069ae0ecdc1ad1bb5ae80355f31f04',
    'promotion_excluded_portrait_sha256' => 'd855cf0e31f91febbc319870808c20107c79a40eb0ae044b3c621c4ac447fcd7',
    'suppress_social_portrait' => true,
    'portrait_credit' => $jadenCredit,
    'portrait_creator_url' => $jadenApproved[0]['url'],
    'portrait_source_url' => $jadenApproved[1]['url'],
    'portrait_license_url' => $jadenApproved[2]['url'],
    'portrait_license_label' => $jadenApproved[2]['text'],
    'portrait_credit_links' => json_encode($jadenSpans),
    'portrait_approved_credit_links' => json_encode($jadenApproved),
];
$jadenLinked = webLinkedPortraitCredit($jaden);
assertSources(webPublicPortraitCreditEligible($jaden) && $jadenLinked !== null,
    'Pinned Jaden credit must render even without the editable requirement marker.');
preg_match_all('/href="([^"]+)"/', $jadenLinked, $jadenDestinations);
assertSources(array_map('html_entity_decode', $jadenDestinations[1]) === array_column($jadenApproved, 'url')
    && str_contains($jadenLinked, '>' . $jadenCaption . '</a>. Cropped, resized and converted to WebP.<br>')
    && str_contains($jadenLinked, '>Original NASA JPEG</a> · ')
    && str_contains($jadenLinked, 'id="portrait-license" rel="noreferrer">NASA media-use guidelines</a>'),
    'Jaden credit must keep the caption inline and have the exact separately labeled NASA links.');

$jadenSubstituted = $jadenApproved;
$jadenSubstituted[0]['url'] = 'https://www.nasa.gov/people/jaden-caradine/';
foreach ([
    'missing credit' => ['portrait_credit' => null],
    'changed byline' => ['portrait_credit' => str_replace('Mark Knopp', 'NASA', $jadenCredit)],
    'missing edits' => ['portrait_credit' => 'Photo by ' . $jadenCaption . '.'],
    'missing lists' => ['portrait_credit_links' => null, 'portrait_approved_credit_links' => null],
    'missing policy evidence' => ['portrait_license_url' => null],
    'missing rendition evidence' => ['portrait_profile_sha256' => null, 'portrait_thumbnail_sha256' => null],
    'changed thumbnail evidence' => ['portrait_thumbnail_sha256' => $jaden['portrait_version']],
    'changed profile digest' => ['portrait_version' => $jaden['portrait_thumbnail_sha256']],
    'missing share exclusion' => ['suppress_social_portrait' => null],
    'missing promotion exclusion' => ['promotion_excluded_portrait_sha256' => null],
    'changed promotion exclusion' => ['promotion_excluded_portrait_sha256' => $jaden['portrait_thumbnail_sha256']],
    'changed JPEG' => ['portrait_source_url' => 'https://www.nasa.gov/people/jaden-caradine/'],
    'changed caption and evidence' => ['portrait_creator_url' => $jadenSubstituted[0]['url'],
        'portrait_approved_credit_links' => json_encode($jadenSubstituted)],
    'reordered evidence' => ['portrait_credit_links' => json_encode(array_reverse($jadenSpans)),
        'portrait_approved_credit_links' => json_encode(array_reverse($jadenApproved))],
] as $case => $invalid) {
    $profile = array_replace($jaden, $invalid);
    assertSources(!webPublicPortraitCreditEligible($profile) && webLinkedPortraitCredit($profile) === null,
        'Pinned Jaden portrait must fail placement for ' . $case);
}

$jayCredit = 'Photo by NASA/W. Hrybyk. Cropped, resized and converted to WebP.';
$jayProfile = '885027ce13dbbe9bea246cd8d0d39f6289fa24d76a721ec3567f51bdc9c7d1ac';
$jaySquare = '59d95643b31e33145c558688f15399032bf5361079d0f66ce140f6f312451ee2';
$jayApproved = [
    ['role' => 'creator', 'text' => 'NASA/W. Hrybyk',
        'url' => 'https://www.nasa.gov/people-of-nasa/jay-pittman-future-focused/#:~:text=Credits%3A%20NASA%2FW.%20Hrybyk'],
    ['role' => 'source', 'text' => 'Original NASA JPEG',
        'url' => 'https://www.nasa.gov/wp-content/uploads/2015/11/1021cd6_1.jpg'],
    ['role' => 'license', 'text' => 'NASA media-use guidelines',
        'url' => 'https://www.nasa.gov/nasa-brand-center/images-and-media/'],
];
$jaySpans = array_map(static fn(array $link): array => ['role' => $link['role'], 'text' => $link['text']], $jayApproved);
$jay = [
    'author_id' => 1521,
    'portrait_version' => $jayProfile,
    'portrait_profile_sha256' => $jayProfile,
    'portrait_thumbnail_sha256' => $jaySquare,
    'promotion_excluded_portrait_sha256' => $jayProfile,
    'suppress_social_portrait' => true,
    'portrait_credit' => $jayCredit,
    'portrait_creator_url' => $jayApproved[0]['url'],
    'portrait_source_url' => $jayApproved[1]['url'],
    'portrait_license_url' => $jayApproved[2]['url'],
    'portrait_license_label' => $jayApproved[2]['text'],
    'portrait_credit_links' => json_encode($jaySpans),
    'portrait_approved_credit_links' => json_encode($jayApproved),
];
$jayLinked = webLinkedPortraitCredit($jay);
assertSources(webPublicPortraitCreditEligible($jay) && $jayLinked !== null,
    'Jay must keep the trusted requirement and render the approved record without an editable marker.');
preg_match_all('/href="([^"]+)"/', $jayLinked, $jayDestinations);
assertSources(array_map('html_entity_decode', $jayDestinations[1]) === array_column($jayApproved, 'url')
    && str_contains($jayLinked, '>NASA/W. Hrybyk</a>. Cropped, resized and converted to WebP.<br>')
    && str_contains($jayLinked, '>Original NASA JPEG</a> · ')
    && str_contains($jayLinked, 'id="portrait-license" rel="noreferrer">NASA media-use guidelines</a>'),
    'Jay must render the exact inline caption and two separate NASA destinations in order.');

$jaySubstituted = $jayApproved;
$jaySubstituted[0]['url'] = 'https://www.nasa.gov/people-of-nasa/jay-pittman-future-focused/';
foreach ([
    'missing profile digest' => ['portrait_version' => null],
    'changed profile digest' => ['portrait_version' => $jaySquare],
    'missing profile evidence' => ['portrait_profile_sha256' => null],
    'changed square evidence' => ['portrait_thumbnail_sha256' => $jayProfile],
    'missing share exclusion' => ['suppress_social_portrait' => null],
    'changed promotion exclusion' => ['promotion_excluded_portrait_sha256' => $jaySquare],
    'missing credit' => ['portrait_credit' => null],
    'missing edits' => ['portrait_credit' => 'Photo by NASA/W. Hrybyk.'],
    'missing link lists' => ['portrait_credit_links' => null, 'portrait_approved_credit_links' => null],
    'missing JPEG' => ['portrait_source_url' => null],
    'missing guidelines' => ['portrait_license_url' => null],
    'substituted caption and evidence' => ['portrait_creator_url' => $jaySubstituted[0]['url'],
        'portrait_approved_credit_links' => json_encode($jaySubstituted)],
    'reordered links' => ['portrait_credit_links' => json_encode(array_reverse($jaySpans)),
        'portrait_approved_credit_links' => json_encode(array_reverse($jayApproved))],
] as $case => $change) {
    $profile = array_replace($jay, $change);
    assertSources(webPortraitRequiresVerifiedCredit($profile)
        && !webPublicPortraitCreditEligible($profile) && webLinkedPortraitCredit($profile) === null,
        'Jay must retain the trusted requirement and fail eligibility for ' . $case);
}

$jeromiCredit = 'Photo by Kevin Payravi, via Wikimedia Commons, CC BY-SA 4.0. Cropped, resized and converted to WebP.';
$jeromiSource = 'https://commons.wikimedia.org/w/index.php?title=File:Jeromi_Mikhael_at_Wikimania_2025.jpg&oldid=1221969303';
$jeromiProfile = 'bb267bb2df9cf5806f71ab851348040e9e3fbbee59fbd35240f10d67edceac84';
$jeromiSquare = 'ec9c2f76072c4ecd55025de7a4b336a9454543575e7301e5a807800f8c85b43f';
$jeromiApproved = [$ilhamSpans[0] + ['url' => $jeromiSource], $ilhamSpans[1] + ['url' => $ilhamLicense]];
$jeromi = [
    'author_id' => 1491,
    'portrait_version' => $jeromiProfile,
    'portrait_profile_sha256' => $jeromiProfile,
    'portrait_thumbnail_sha256' => $jeromiSquare,
    'promotion_excluded_portrait_sha256' => $jeromiProfile,
    'suppress_social_portrait' => true,
    'portrait_credit' => $jeromiCredit,
    'portrait_source_url' => $jeromiSource,
    'portrait_license_url' => $ilhamLicense,
    'portrait_license_label' => 'CC BY-SA 4.0',
    'portrait_credit_links' => json_encode($ilhamSpans),
    'portrait_approved_credit_links' => json_encode($jeromiApproved),
];
$jeromiLinked = webLinkedPortraitCredit($jeromi);
assertSources(webPublicPortraitCreditEligible($jeromi) && $jeromiLinked !== null
    && html_entity_decode(strip_tags($jeromiLinked), ENT_QUOTES, 'UTF-8') === $jeromiCredit
    && str_contains($jeromiLinked, 'Photo by Kevin Payravi, via <a'),
    'Jeromi must have the full approved inline credit and plain photographer text.');
preg_match_all('/href="([^"]+)"/', $jeromiLinked, $jeromiDestinations);
assertSources(array_map('html_entity_decode', $jeromiDestinations[1]) === [$jeromiSource, $ilhamLicense],
    'Jeromi must link the approved Commons revision, then the exact license.');

$jeromiSubstituted = str_replace('1221969303', '1221969304', $jeromiSource);
foreach ([
    'missing profile digest' => ['portrait_version' => null],
    'changed profile digest' => ['portrait_version' => $jeromiSquare],
    'missing rendition evidence' => ['portrait_profile_sha256' => null, 'portrait_thumbnail_sha256' => null],
    'changed square evidence' => ['portrait_thumbnail_sha256' => $jeromiProfile],
    'missing social suppression' => ['suppress_social_portrait' => null],
    'missing promotion exclusion' => ['promotion_excluded_portrait_sha256' => null],
    'changed promotion exclusion' => ['promotion_excluded_portrait_sha256' => $jeromiSquare],
    'missing credit' => ['portrait_credit' => null],
    'changed photographer' => ['portrait_credit' => str_replace('Kevin Payravi', 'Another photographer', $jeromiCredit)],
    'missing edit disclosure' => ['portrait_credit' => 'Photo by Kevin Payravi, via Wikimedia Commons, CC BY-SA 4.0.'],
    'missing linked evidence' => ['portrait_credit_links' => null, 'portrait_approved_credit_links' => null],
    'substituted Commons evidence' => ['portrait_source_url' => $jeromiSubstituted,
        'portrait_approved_credit_links' => json_encode([$ilhamSpans[0] + ['url' => $jeromiSubstituted], $jeromiApproved[1]])],
    'reordered links' => ['portrait_credit_links' => json_encode(array_reverse($ilhamSpans)),
        'portrait_approved_credit_links' => json_encode(array_reverse($jeromiApproved))],
] as $case => $change) {
    $profile = array_replace($jeromi, $change);
    assertSources(webPortraitRequiresVerifiedCredit($profile)
        && !webPublicPortraitCreditEligible($profile) && webLinkedPortraitCredit($profile) === null,
        'Jeromi must retain the trusted requirement and fail eligibility for ' . $case);
}

$janobCredit = 'Photo by Panpanchik, via Wikimedia Commons, CC BY-SA 4.0. Cropped, resized and converted to WebP.';
$janobSource = 'https://commons.wikimedia.org/w/index.php?title=File:CEE_Meeting_2026_Participants_006.jpg&oldid=1290246912';
$janobProfile = '4a2b1fb4be7dc36fb02a9f26a77c0963c2f4e322a91eb8bbed03258734580fb3';
$janobSquare = '5934707da29d6e180226bfee6c61aba1af6f414f2fb7e89296f1f0692e1387ac';
$janobApproved = [$ilhamSpans[0] + ['url' => $janobSource], $ilhamSpans[1] + ['url' => $ilhamLicense]];
$janob = [
    'author_id' => 1382,
    'portrait_version' => $janobProfile,
    'portrait_profile_sha256' => $janobProfile,
    'portrait_thumbnail_sha256' => $janobSquare,
    'promotion_excluded_portrait_sha256' => $janobProfile,
    'suppress_social_portrait' => true,
    'portrait_credit' => $janobCredit,
    'portrait_source_url' => $janobSource,
    'portrait_license_url' => $ilhamLicense,
    'portrait_license_label' => 'CC BY-SA 4.0',
    'portrait_credit_links' => json_encode($ilhamSpans),
    'portrait_approved_credit_links' => json_encode($janobApproved),
];
$janobLinked = webLinkedPortraitCredit($janob);
assertSources(webPublicPortraitCreditEligible($janob) && $janobLinked !== null
    && html_entity_decode(strip_tags($janobLinked), ENT_QUOTES, 'UTF-8') === $janobCredit
    && str_contains($janobLinked, 'Photo by Panpanchik, via <a'),
    'Janob must have the full approved inline credit and plain photographer text.');
preg_match_all('/href="([^"]+)"/', $janobLinked, $janobDestinations);
assertSources(array_map('html_entity_decode', $janobDestinations[1]) === [$janobSource, $ilhamLicense],
    'Janob must link the approved Commons revision, then the exact license.');

$janobSubstituted = str_replace('1290246912', '1290246913', $janobSource);
foreach ([
    'missing profile digest' => ['portrait_version' => null],
    'changed profile digest' => ['portrait_version' => $janobSquare],
    'missing rendition evidence' => ['portrait_profile_sha256' => null, 'portrait_thumbnail_sha256' => null],
    'changed square evidence' => ['portrait_thumbnail_sha256' => $janobProfile],
    'missing social suppression' => ['suppress_social_portrait' => null],
    'missing promotion exclusion' => ['promotion_excluded_portrait_sha256' => null],
    'changed promotion exclusion' => ['promotion_excluded_portrait_sha256' => $janobSquare],
    'missing credit' => ['portrait_credit' => null],
    'changed photographer' => ['portrait_credit' => str_replace('Panpanchik', 'Another photographer', $janobCredit)],
    'missing edit disclosure' => ['portrait_credit' => 'Photo by Panpanchik, via Wikimedia Commons, CC BY-SA 4.0.'],
    'missing linked evidence' => ['portrait_credit_links' => null, 'portrait_approved_credit_links' => null],
    'substituted Commons evidence' => ['portrait_source_url' => $janobSubstituted,
        'portrait_approved_credit_links' => json_encode([$ilhamSpans[0] + ['url' => $janobSubstituted], $janobApproved[1]])],
    'reordered links' => ['portrait_credit_links' => json_encode(array_reverse($ilhamSpans)),
        'portrait_approved_credit_links' => json_encode(array_reverse($janobApproved))],
] as $case => $change) {
    $profile = array_replace($janob, $change);
    assertSources(webPortraitRequiresVerifiedCredit($profile)
        && !webPublicPortraitCreditEligible($profile) && webLinkedPortraitCredit($profile) === null,
        'Janob must retain the trusted requirement and fail eligibility for ' . $case);
}

$ceciliaTitle = 'Cecilia Suyat Marshall, 1965 swearing-in';
$ceciliaRights = 'No known copyright restrictions';
$ceciliaCredit = $ceciliaTitle . ' — Marion S. Trikosko, Library of Congress, Prints & Photographs Division, U.S. News & World Report Magazine Collection, LC-DIG-ppmsca-49972. '
    . $ceciliaRights . '. Cropped, resized and converted to WebP.';
$ceciliaSource = 'https://tile.loc.gov/storage-services/service/pnp/ppmsca/49900/49972v.jpg';
$ceciliaLicense = 'https://wwws.loc.gov/rr/print/res/078_usnw.html';
$ceciliaSpans = [
    ['role' => 'source', 'text' => $ceciliaTitle],
    ['role' => 'license', 'text' => $ceciliaRights],
];
$ceciliaApproved = [$ceciliaSpans[0] + ['url' => $ceciliaSource], $ceciliaSpans[1] + ['url' => $ceciliaLicense]];
$cecilia = [
    'author_id' => 1294,
    'portrait_credit' => $ceciliaCredit,
    'portrait_source_url' => $ceciliaSource,
    'portrait_license_url' => $ceciliaLicense,
    'portrait_license_label' => $ceciliaRights,
    'portrait_credit_links_required' => true,
    'portrait_credit_links' => json_encode($ceciliaSpans),
    'portrait_approved_credit_links' => json_encode($ceciliaApproved),
];
$ceciliaLinked = webLinkedPortraitCredit($cecilia);
assertSources(webPublicPortraitCreditEligible($cecilia) && $ceciliaLinked !== null
    && html_entity_decode(strip_tags($ceciliaLinked), ENT_QUOTES, 'UTF-8') === $ceciliaCredit
    && str_contains($ceciliaLinked, 'href="' . $ceciliaSource . '" rel="noreferrer">' . $ceciliaTitle . '</a> — Marion S. Trikosko')
    && str_contains($ceciliaLinked, 'href="' . $ceciliaLicense . '" id="portrait-license" rel="license noreferrer">' . $ceciliaRights . '</a>.'),
    'Cecilia archive credit must preserve the approved wording and link the title and rights inline.');
$insecureCeciliaLicense = str_replace('https://', 'http://', $ceciliaLicense);
foreach ([
    'missing title span' => ['portrait_credit_links' => json_encode([$ceciliaSpans[1]])],
    'mismatched title span' => ['portrait_credit_links' => json_encode([
        array_replace($ceciliaSpans[0], ['text' => 'Mismatched title']), $ceciliaSpans[1],
    ])],
    'missing title in the credit' => ['portrait_credit' => str_replace($ceciliaTitle, 'Mismatched title', $ceciliaCredit)],
    'non-HTTPS rights URL' => [
        'portrait_license_url' => $insecureCeciliaLicense,
        'portrait_approved_credit_links' => json_encode([
            $ceciliaApproved[0], array_replace($ceciliaApproved[1], ['url' => $insecureCeciliaLicense]),
        ]),
    ],
] as $case => $change) {
    $profile = array_replace($cecilia, $change);
    assertSources(!webPublicPortraitCreditEligible($profile) && webLinkedPortraitCredit($profile) === null,
        'Required Cecilia archive credit must fail placement for ' . $case);
}

$hisyamCredit = 'Photo by Valerio Bozzolan, via Wikimedia Commons, CC BY-SA 4.0. Cropped, resized and converted to WebP.';
$hisyamSource = 'https://commons.wikimedia.org/w/index.php?title=File:Speaker_-_2_-_GLAM_Wiki_2025,_Lisbon,_Portugal.jpg&oldid=1116724267';
$hisyamApproved = [$ilhamSpans[0] + ['url' => $hisyamSource], $ilhamSpans[1] + ['url' => $ilhamLicense]];
$hisyam = array_replace($ilham, [
    'author_id' => 1334,
    'portrait_version' => '9fff68974ebf35d65a32e7ffb1fab47a4c2a9c311eff86c084d149992b94ded8',
    'portrait_credit' => $hisyamCredit,
    'portrait_source_url' => $hisyamSource,
    'portrait_approved_credit_links' => json_encode($hisyamApproved),
]);
unset($hisyam['portrait_credit_links_required']);
$hisyamLinked = webLinkedPortraitCredit($hisyam);
assertSources(webPublicPortraitCreditEligible($hisyam) && $hisyamLinked !== null
    && html_entity_decode(strip_tags($hisyamLinked), ENT_QUOTES, 'UTF-8') === $hisyamCredit
    && str_contains($hisyamLinked, 'Photo by Valerio Bozzolan, via <a'),
    'Pinned Hisyam must render the approved full credit and plain photographer without the editable marker.');
preg_match_all('/href="([^"]+)"/', $hisyamLinked, $hisyamDestinations);
assertSources(array_map('html_entity_decode', $hisyamDestinations[1]) === [$hisyamSource, $ilhamLicense],
    'Pinned Hisyam must link the approved Commons revision, then the exact license.');

$differentHisyamSource = str_replace('1116724267', '1116724268', $hisyamSource);
$differentHisyamLicense = 'https://creativecommons.org/licenses/by/4.0/';
foreach ([
    'missing rendition digest' => ['portrait_version' => null],
    'changed rendition digest' => ['portrait_version' => str_repeat('a', 64)],
    'changed digest with no editable credit evidence' => [
        'portrait_version' => str_repeat('a', 64),
        'portrait_credit_links' => null, 'portrait_approved_credit_links' => null,
    ],
    'missing credit' => ['portrait_credit' => null],
    'changed photographer' => ['portrait_credit' => str_replace('Valerio Bozzolan', 'Other photographer', $hisyamCredit)],
    'missing edit disclosure' => ['portrait_credit' => 'Photo by Valerio Bozzolan, via Wikimedia Commons, CC BY-SA 4.0.'],
    'missing link evidence' => ['portrait_credit_links' => null, 'portrait_approved_credit_links' => null],
    'substituted Commons approval' => ['portrait_source_url' => $differentHisyamSource,
        'portrait_approved_credit_links' => json_encode([$ilhamSpans[0] + ['url' => $differentHisyamSource], $hisyamApproved[1]])],
    'substituted license approval' => ['portrait_license_url' => $differentHisyamLicense,
        'portrait_approved_credit_links' => json_encode([$hisyamApproved[0], $ilhamSpans[1] + ['url' => $differentHisyamLicense]])],
    'reordered pairs' => ['portrait_credit_links' => json_encode(array_reverse($ilhamSpans)),
        'portrait_approved_credit_links' => json_encode(array_reverse($hisyamApproved))],
] as $case => $change) {
    $profile = array_replace($hisyam, $change);
    assertSources(webPortraitRequiresVerifiedCredit($profile)
        && !webPublicPortraitCreditEligible($profile) && webLinkedPortraitCredit($profile) === null,
        'Pinned Hisyam portrait must fail placement for ' . $case);
}

foreach ([
    1297 => [
        '29a95a1adf7b2b14a008a5638f9438fd9abbd6b13db93ac8a3e8ea109ad8200d',
        'https://up.edu.ph/a-conversation-with-mr-c-national-artist/',
        'University of the Philippines profile',
    ],
    1300 => [
        'b72f9bde80567a297ff83641071195491ce6288a8bae8e83e74810a35ccab2ff',
        'https://commons.wikimedia.org/wiki/User:Ocoudis',
        'Ocoudis photographer profile',
    ],
    1620 => [
        '066b3d33289333ed39e1c158714def8cbbacfb6611f722edc5b0f4463d6b820d',
        'https://members.parliament.uk/member/163/portrait',
        'UK Parliament official portrait',
    ],
] as $authorId => [$digest, $parentUrl, $parentLabel]) {
    $profile = [
        'author_id' => $authorId,
        'portrait_version' => $digest,
        'portrait_parent_url' => $parentUrl,
        'portrait_parent_label' => $parentLabel,
    ];
    assertSources(webPortraitParentLinkLabel($profile) === $parentLabel,
        'A reviewed portrait must use its stored supplementary link label.');
    foreach ([
        'another author' => ['author_id' => 1283],
        'a different portrait' => ['portrait_version' => str_repeat('0', 64)],
        'a different destination' => ['portrait_parent_url' => 'https://example.test/other'],
        'no projected label' => ['portrait_parent_label' => null],
        'a blank label' => ['portrait_parent_label' => '  '],
    ] as $case => $change) {
        assertSources(webPortraitParentLinkLabel(array_replace($profile, $change)) === 'Parent reproduction',
            'Supplementary portrait links must retain the fallback for ' . $case);
    }
}

$portraitSummaries = [
    [
        'Official portrait of Bridget Phillipson by Chris McAndrew / UK Parliament. Official 3:2 crop, further site crop and WebP conversion.',
        'CC BY 3.0',
        'Official portrait of Bridget Phillipson by Chris McAndrew / UK Parliament. Official 3:2 crop.',
    ],
    [
        'Kakenya Ntaiya at the United State of Women Summit, Washington, DC, 14 June 2016. Photo by U.S. Department of Labor, via Wikimedia Commons. Prior extraction from the group photograph, site crop and WebP conversion.',
        'CC BY 2.0',
        'Kakenya Ntaiya at the United State of Women Summit, Washington, DC, 14 June 2016. Photo by U.S. Department of Labor. Prior extraction from the group photograph.',
    ],
    [
        'Jessica Hagedorn at the 2008 Tribeca Film Festival by David Shankbone. Prior Commons crop by Mayröcker, site crop and WebP conversion.',
        'CC BY 3.0',
        'Jessica Hagedorn at the 2008 Tribeca Film Festival by David Shankbone. Prior Commons crop by Mayröcker.',
    ],
    [
        'Coco Jones in the Sidewalks Entertainment interview “Interview: Cassandra Freeman and Coco Jones (Bel-Air)”. Prior Commons frame crop, site crop and WebP conversion.',
        'CC BY-SA 3.0',
        'Coco Jones in the Sidewalks Entertainment interview “Interview: Cassandra Freeman and Coco Jones (Bel-Air)”. Prior Commons frame crop.',
    ],
    [
        'Pico Iyer at the Los Angeles Times Festival of Books, 26 April 2025, by Bea Phi, via WikiPortraits and Wikimedia Commons. Previous Commons crop, site crop and WebP conversion.',
        'CC BY-SA 4.0',
        'Pico Iyer at the Los Angeles Times Festival of Books, 26 April 2025, by Bea Phi. Previous Commons crop.',
    ],
    [
        'Gregory Alan Isakov at the Fillmore in San Francisco, 14 February 2019, by Trevor Bolliger. Prior Commons crop, site crop and WebP conversion.',
        'CC BY-SA 4.0',
        'Gregory Alan Isakov at the Fillmore in San Francisco, 14 February 2019, by Trevor Bolliger. Prior Commons crop.',
    ],
    [
        'Julie Taymor by jbach, via Wikimedia Commons and Flickr. Site crop and WebP conversion.',
        'CC BY-SA 2.0',
        'Julie Taymor by jbach.',
    ],
    [
        'Maor and Affandy at Wikimania 2025, 9 August 2025. Maor X, via Wikimedia Commons, CC BY 4.0 International. Cropped, resized and converted to WebP.',
        'CC BY 4.0 International',
        'Maor and Affandy at Wikimania 2025, 9 August 2025. Maor X.',
    ],
    [
        '“Aimee Mullins portrait 2009” by David Shankbone, via Wikimedia Commons. Site crop and WebP conversion.',
        'CC BY 3.0',
        '“Aimee Mullins portrait 2009” by David Shankbone.',
    ],
    [
        'Awo-Ndubuisi.jpg. Awo-Ndubuisi Esther, via Wikimedia Commons, CC BY-SA 4.0 International. Cropped, resized and converted to WebP.',
        'CC BY-SA 4.0 International',
        'Awo-Ndubuisi.jpg. Awo-Ndubuisi Esther.',
    ],
    [
        'Portrait of Baluku Brian 02.jpg, 2 March 2026. B722N, via Wikimedia Commons, CC BY-SA 4.0 International. Cropped, resized and converted to WebP.',
        'CC BY-SA 4.0 International',
        'Portrait of Baluku Brian 02.jpg, 2 March 2026. B722N.',
    ],
    [
        'U.S. Army photo by Robert Shields. Courtesy War.gov via DVIDS. Cropped, resized and converted to WebP. U.S. public domain. The appearance of U.S. Department of War (DoW) visual information does not imply or constitute DoW endorsement.',
        null,
        'U.S. Army photo by Robert Shields. Courtesy War.gov via DVIDS. U.S. public domain. The appearance of U.S. Department of War (DoW) visual information does not imply or constitute DoW endorsement.',
    ],
    [
        'Photo by Geraldo Magela / Agência Senado, via Flickr and Wikimedia Commons. © Senado Federal do Brasil. CC BY 2.0 Generic. Cropped, resized and converted to WebP.',
        'CC BY 2.0 Generic',
        'Photo by Geraldo Magela / Agência Senado. © Senado Federal do Brasil.',
    ],
    [
        'Official portrait. Photographer, CC BY 4.0. Editorial use only.',
        null,
        'Official portrait. Photographer, CC BY 4.0. Editorial use only.',
    ],
    [
        'Official portrait. Photographer. CC BY-SA 4.0 International applies to both adaptations. Source previously cropped by the uploader. Cropped again, resized and converted to WebP.',
        'CC BY-SA 4.0 International',
        'Official portrait. Photographer. Source previously cropped by the uploader.',
    ],
];
foreach ($portraitSummaries as [$credit, $license, $expected]) {
    assertSources(webPortraitCreditSummary($credit, $license) === $expected, 'Unexpected author summary: ' . $credit);
}

$portrait = [
    'portrait_credit' => 'Portrait.jpg by Creator, CC BY-SA 4.0. Cropped & resized.',
    'portrait_creator_name' => 'Creator',
    'portrait_creator_url' => 'https://example.com/creator',
    'portrait_source_url' => 'https://example.com/portrait',
    'portrait_license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/',
    'portrait_license_label' => 'CC BY-SA 4.0',
];
$linkedPortrait = webLinkedPortraitCredit($portrait);
assertSources($linkedPortrait !== null
    && html_entity_decode(strip_tags($linkedPortrait), ENT_QUOTES, 'UTF-8') === $portrait['portrait_credit']
    && str_contains($linkedPortrait, 'href="https://example.com/portrait" rel="noreferrer">Portrait.jpg</a>')
    && str_contains($linkedPortrait, 'href="https://example.com/creator" rel="noreferrer">Creator</a>')
    && str_contains($linkedPortrait, 'rel="license noreferrer">CC BY-SA 4.0</a>'),
    'Optional creator attribution must link the source, creator, and license without changing the credit.');
assertSources(webLinkedPortraitCredit(array_diff_key($portrait, ['portrait_creator_url' => true])) === null
    && webLinkedPortraitCredit(array_replace($portrait, ['portrait_creator_url' => 'http://example.com/creator'])) === null
    && webLinkedPortraitCredit(array_replace($portrait, ['portrait_credit' => 'An existing credit line.'])) === null,
    'Missing or unsupported creator attribution must retain the existing credit path.');

$talk = 'https://www.ted.com/talks/example';
$book = 'https://example.com/edition-one';
$secondBook = 'https://example.com/edition-two';
[$categories, $works] = webSourceIndex([
    ['id' => 1, 'source_title' => 'A TED talk', 'source_url' => "$talk?view=transcript", 'source_type' => 'TED/TEDx'],
    ['id' => 2, 'source_title' => 'A TED talk', 'source_url' => "$talk?language=en&view=transcript", 'source_type' => 'TED/TEDx'],
    ['id' => 3, 'source_title' => 'A shared title', 'source_url' => $book, 'source_type' => 'Books and memoirs'],
    ['id' => 4, 'source_title' => 'A shared title', 'source_url' => $secondBook, 'source_type' => 'Books and memoirs'],
    ['id' => 5, 'source_title' => 'Missing public credit', 'source_url' => 'javascript:invalid', 'source_type' => 'Books and memoirs'],
]);
assertSources(count($categories) === 9 && $categories['ted-tedx']['work_count'] === 1
    && $categories['ted-tedx']['quote_count'] === 2, 'English TED transcript variants must represent one work and two quotes.');
assertSources($categories['books-memoirs']['work_count'] === 2
    && array_keys($works['books-memoirs']) === [webSourceWorkId($book), webSourceWorkId($secondBook)],
    'Separate editions with the same title must remain independently addressable.');
assertSources($works['books-memoirs'][webSourceWorkId($book)]['artwork'] === null,
    'A work without approved artwork must allow the category fallback.');

$licence = 'https://creativecommons.org/licenses/by-sa/4.0/';
$citation = static fn (string $locator, string $licenceUrl) => [
    'locator' => $locator, 'credit_links' => ['CC BY-SA 4.0' => $licenceUrl],
];
[$shared, $excerpts] = webSplitSourceCredits([
    ['title' => 'Example work', 'url' => $book, 'edition' => 'First edition',
        'credit' => 'Writer A · Example publisher · CC BY-SA 4.0', 'citation' => $citation('p. 5', $licence . 'legalcode.en')],
    ['title' => 'Example work', 'url' => $book, 'edition' => 'Revised edition',
        'credit' => 'Writer B · Example publisher · CC BY-SA 4.0', 'citation' => $citation('p. 9', $licence)],
]);
assertSources($shared['url'] === $book && $shared['credit'] === 'Example publisher · CC BY-SA 4.0'
    && $shared['citation']['credit_links']['CC BY-SA 4.0'] === $licence
    && $shared['extra_credit_links'] === [['Legal code', $licence . 'legalcode.en']],
    'Shared credits must retain both recorded licence links.');
assertSources(array_column($excerpts, 'credit') === ['Writer A', 'Writer B']
    && array_column($excerpts, 'edition') === ['First edition', 'Revised edition']
    && array_column(array_column($excerpts, 'citation'), 'locator') === ['p. 5', 'p. 9'],
    'Each excerpt must keep its exact credit, edition, and locator.');
$workCredits = ['credit' => 'Writer A · Writer B · Example publisher'];
assertSources(webSourceAttributionAlreadyShared(['Writer A', 'Writer A'], $workCredits),
    'An identical attribution in the work credits must appear only once.');
assertSources(!webSourceAttributionAlreadyShared(['Writer A', 'Writer B'], $workCredits)
    && !webSourceAttributionAlreadyShared(['Writer C', 'Writer C'], $workCredits)
    && !webSourceAttributionAlreadyShared(['Writer A', 'Writer A'], ['credit' => 'Writer A, interviewer']),
    'Distinct or unrepresented attributions must stay on the excerpt cards.');
[$shared, $excerpts] = webSplitSourceCredits([
    ['title' => 'Different links', 'url' => "$talk?view=transcript",
        'credit' => 'Credit', 'citation' => ['credit_links' => ['Credit' => $book]]],
    ['title' => 'Different links', 'url' => "$talk?language=en&view=transcript",
        'credit' => 'Credit', 'citation' => ['credit_links' => ['Credit' => $secondBook]]],
]);
assertSources(!$shared && array_column($excerpts, 'url') === ["$talk?view=transcript", "$talk?language=en&view=transcript"]
    && $excerpts[0]['citation']['credit_links']['Credit'] === $book
    && $excerpts[1]['citation']['credit_links']['Credit'] === $secondBook,
    'Distinct source and credit links must stay with their respective excerpts.');

if (($argv[1] ?? '') !== '--verify-published') {
    fwrite(STDOUT, "Source identity and credit fixtures passed.\n");
    exit;
}

$scope = ['website' => true, 'preview' => false, 'country' => 'PH', 'language' => 'en',
    'now' => (string)query('SELECT UTC_TIMESTAMP(6)')->fetchColumn()];
db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
db()->beginTransaction();
try {
    $landing = webSourcesPage($scope, null, null);
    assertSources(count($landing['categories']) === 9, 'Expected nine public categories.');
    $published = query('SELECT COUNT(*) FROM (' . websiteOwnerListingsSql('UTC_TIMESTAMP(6)', "'en'") .
        ") owner JOIN quotes q ON q.id=owner.id WHERE q.source_dataset='Modern Voices'")->fetchColumn();
    assertSources((int)$published === array_sum(array_column($landing['categories'], 'quote_count')),
        'Directory totals do not cover exactly the published Modern Voices rows.');
    foreach ($landing['categories'] as $category) {
        $page = webSourcesPage($scope, $category['slug'], null);
        assertSources(count($page['works']) === $category['work_count']
            && array_sum(array_column($page['works'], 'quote_count')) === $category['quote_count'],
            'Work counts differ from the category.');
    }

    $releasedArtwork = [
        'f89a3f16120f61267142f71e' => ['CC BY 2.5', '36e3e5f12bb22b0b3c7181cfd6c63ad05d04cbc776a9383011030fae269cdec5'],
        '5daa1cc5e089e5a2d6fdda86' => ['CC BY-SA 3.0 US', 'e8f29d63929c6b0fa32db90c6ec5128ef753ce292817884cc5a741f5bb5f9eff'],
    ];
    $releasedWorks = [];
    foreach ($landing['categories'] as $category) {
        $page = webSourcesPage($scope, $category['slug'], null);
        foreach ($page['works'] as $work) {
            if ($work['artwork'] !== null) {
                $releasedWorks[$work['id']] = $work['artwork'];
            }
        }
    }
    assertSources(count($releasedWorks) === count($releasedArtwork), 'Only the two approved stills may appear.');
    foreach ($releasedArtwork as $id => [$license, $hash]) {
        $artwork = $releasedWorks[$id] ?? null;
        assertSources($artwork !== null && $artwork['license'] === $license
            && hash_file('sha256', dirname(__DIR__) . '/public' . $artwork['path']) === $hash,
            'Published artwork must match the reviewed original and licence.');
        $work = webSourcesPage($scope, 'film-television', $id)['work'];
        assertSources($work['artwork'] === $artwork, 'Artwork differs between category and work.');
    }

    $tedId = webSourceWorkId('https://www.ted.com/talks/sharmeen_obaid_chinoy_how_film_transforms_the_way_we_see_the_world');
    $detail = webSourcesPage($scope, 'ted-tedx', $tedId);
    assertSources(count($detail['quotes']) === 2 && $detail['work']['quote_count'] === 2,
        'Expected both signed-off excerpts from the same Sharmeen Obaid-Chinoy talk.');
    foreach ($detail['quotes'] as $quote) {
        $public = webPublicQuotes($scope, 'quote', $quote['id'])[0] ?? null;
        $credits = $public === null ? null : webQuoteSourceDetails($scope, $public);
        assertSources($public !== null && $quote['path'] === webQuotePath($quote['id'])
            && $quote['attribution'] === $public['author'] && $quote['source']['citation'] === $credits['citation']
            && $quote['source']['url'] === $credits['url']
            && webQuoteSourceWorkPath($scope, $quote['id']) === webSourcesPath('ted-tedx', $tedId),
            'Source detail differs from the published quote and credit.');
    }
    $journey = '2c223def795a377e4de3099c';
    $keller = 'f0199499b68534593de9c2f4';
    assertSources(webQuoteSourceWorkPath($scope, 3779) === webSourcesPath('books-memoirs', $journey)
        && webQuoteSourceWorkPath($scope, 3857) === webSourcesPath('books-memoirs', $journey)
        && webQuoteSourceWorkPath($scope, 3773) === webSourcesPath('books-memoirs', $keller),
        'Known mapped quotes must link to their public canonical title.');
    $pdfSource = webSourcesPage($scope, 'books-memoirs', $keller)['quotes'][0]['source'];
    assertSources(str_ends_with($pdfSource['url'], '#page=35'), 'The original PDF fragment must be preserved.');
    assertSources(webQuoteSourceWorkPath($scope, 1629) === null
        && webQuoteSourceWorkPath($scope + ['research' => true], 3779) === null
        && webQuoteSourceWorkPath(array_replace($scope, ['preview' => true]), 3779) === null,
        'Unmapped, research, and preview quotes must retain their existing source links.');
    foreach ([
        [$scope, 'missing', null],
        [$scope, 'film-television', $tedId],
        [$scope, 'interviews', webSourceWorkId('https://diff.wikimedia.org/2026/08/30/the-people-made-me-stay-meet-mari-avetisyan-the-wikimedian-of-the-year/')],
        [$scope + ['research' => true], null, null],
    ] as [$requestedScope, $slug, $workId]) {
        try {
            webSourcesPage($requestedScope, $slug, $workId);
            throw new RuntimeException('Missing, held, cross-category or research route was accepted.');
        } catch (InputError $error) {
            assertSources($error->status === 404, 'Unavailable directory requests must return 404.');
        }
    }

    fwrite(STDOUT, sprintf("%d categories, %d works, %d published quotes, date/credit parity and 404 cases passed.\n",
        count($landing['categories']), array_sum(array_column($landing['categories'], 'work_count')), $published));
} finally {
    db()->rollBack();
}
