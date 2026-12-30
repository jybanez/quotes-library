<?php
declare(strict_types=1);

require_once __DIR__ . '/profile-images.php';
require_once __DIR__ . '/public-portraits.php';

const LIBRARY_PATH = '/library';
const LIBRARY_TOPICS = ['hope', 'kindness', 'growth', 'gratitude', 'creativity', 'peace', 'resilience', 'wisdom'];
const LIBRARY_TOPIC_DESCRIPTIONS = [
    'hope' => 'Quotes on finding reasons to look forward when the future feels uncertain.',
    'kindness' => 'Quotes on listening with care, treating others with generosity, and helping when we can.',
    'growth' => 'Quotes on staying curious, learning from mistakes, and changing with experience.',
    'gratitude' => 'Quotes on appreciating what we have, recognizing what others give, and noticing what’s easy to overlook.',
    'creativity' => 'Quotes on following ideas, making room for play, and seeing familiar things in new ways.',
    'peace' => 'Quotes on finding stillness, easing conflict, and making peace with what we can’t change.',
    'resilience' => 'Quotes on getting through setbacks, adapting to change, and finding the courage to begin again.',
    'wisdom' => 'Quotes on making thoughtful choices and understanding what matters through experience.',
];

function webInitials(string $name): string
{
    $initials = array_map(static fn(string $part): string => mb_substr($part, 0, 1),
        array_slice(preg_split('/\s+/u', trim($name)), 0, 2));
    return mb_strtoupper(implode('', $initials));
}

function publicWebScope(bool $useResearchSession = true): array
{
    if (defined('QUOTES_TEAM_LIBRARY_PAGE')) {
        return teamLibraryScope();
    }
    $config = databaseConfig()['public_library_prototype'] ?? null;
    if ($config === null && researchLibraryHttps()) {
        $scope = $useResearchSession ? researchLibraryLiveScope() : ['origin' => 'https://quotes.wizaya.com', 'preview' => false];
        return !empty($scope['research']) ? $scope : $scope + ['website' => true, 'country' => websiteVisitorCountry(),
            'language' => WEBSITE_LANGUAGE, 'now' => (string) query('SELECT UTC_TIMESTAMP(6)')->fetchColumn()];
    }
    if (($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' || !is_array($config)
        || !str_starts_with((string) query('SELECT DATABASE()')->fetchColumn(), 'wizaya_quotes_sandbox_')) {
        throw new InputError('Library not available.', 404);
    }
    $origin = (string) ($config['origin'] ?? '');
    if (!preg_match('#\Ahttp://127\.0\.0\.1:[0-9]{1,5}\z#D', $origin)) {
        throw new RuntimeException('Invalid loopback review origin.');
    }
    [$country] = rightsScope(['country' => $config['country'] ?? '', 'use' => 'public_web_display'], PUBLIC_WEB_USES);
    $language = input($config, 'language', 12, true);
    if (!validQuoteLanguage($language)) {
        throw new RuntimeException('Invalid prototype language.');
    }
    return ['origin' => $origin, 'preview' => true, 'country' => $country, 'language' => strtolower($language),
        'now' => (string) query('SELECT UTC_TIMESTAMP(6)')->fetchColumn()];
}

function webLibraryPath(): string
{
    return defined('QUOTES_TEAM_LIBRARY_PAGE') ? '/team-preview' : LIBRARY_PATH;
}

function webHomePath(): string
{
    if (defined('QUOTES_TEAM_LIBRARY_PAGE')) {
        return '/team-preview/';
    }
    return PHP_SAPI === 'cli-server' ? LIBRARY_PATH : '/';
}

function webE(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function webQuotePath(int|string $id): string
{
    return webLibraryPath() . '/quote/' . $id;
}

function webAuthorPath(int|string $id, ?string $name = null): string
{
    $path = webLibraryPath() . '/author/' . $id;
    $slug = trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '_', mb_strtolower($name ?? '', 'UTF-8')) ?? '', '_');
    return $slug === '' ? $path : $path . '_' . rawurlencode($slug);
}

function webSourceLink(?string $url): ?string
{
    if ($url === null || !filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }
    $parts = parse_url($url);
    return ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && !isset($parts['pass'])
        ? $url : null;
}

/** Placement requirements tied to the reviewed portrait bytes, outside editable evidence. */
function webPinnedPortraitCreditApproval(array $profile): ?array
{
    if ((int) ($profile['author_id'] ?? 0) === 1334) {
        return [
            'profile_sha256' => '9fff68974ebf35d65a32e7ffb1fab47a4c2a9c311eff86c084d149992b94ded8',
            'credit' => 'Photo by Valerio Bozzolan, via Wikimedia Commons, CC BY-SA 4.0. Cropped, resized and converted to WebP.',
            'links' => [
                ['role' => 'source', 'text' => 'Wikimedia Commons',
                    'url' => 'https://commons.wikimedia.org/w/index.php?title=File:Speaker_-_2_-_GLAM_Wiki_2025,_Lisbon,_Portugal.jpg&oldid=1116724267'],
                ['role' => 'license', 'text' => 'CC BY-SA 4.0',
                    'url' => 'https://creativecommons.org/licenses/by-sa/4.0/'],
            ],
        ];
    }

    if ((int) ($profile['author_id'] ?? 0) === 1301) {
        return [
            'credit' => 'Official NASA portrait of Josephine Santiago-Bond. Cropped, resized and converted to WebP.',
            'editorial_renditions' => [
                'portrait' => ['sha256' => 'fc6f8c6d5aab891aad72bbe41431c45a56faec3a96f1f4aae597809e5bdd9717', 'size' => 31630],
                'thumbnail' => ['sha256' => '19fef75e8f113350a7bda2c542635dd838d51ed1d9f6b69e8bf7f6720000e90d', 'size' => 5260],
            ],
            'links' => [
                ['role' => 'creator', 'text' => 'Official NASA portrait of Josephine Santiago-Bond',
                    'url' => 'https://www.nasa.gov/kennedy/about-kennedy/organizations/#:~:text=Josephine%20Santiago%2DBond'],
                ['role' => 'source', 'text' => 'Original NASA JPEG',
                    'url' => 'https://www.nasa.gov/wp-content/uploads/2026/03/jo-santiago-bond-official-nasa-photo-rotated-e1791389989537.jpg', 'supporting' => true],
                ['role' => 'license', 'text' => 'NASA media-use guidelines',
                    'url' => 'https://www.nasa.gov/nasa-brand-center/images-and-media/', 'supporting' => true],
            ],
        ];
    }

    if ((int) ($profile['author_id'] ?? 0) === 1521) {
        return [
            'credit' => 'Photo by NASA/W. Hrybyk. Cropped, resized and converted to WebP.',
            'editorial_renditions' => [
                'portrait' => ['sha256' => '885027ce13dbbe9bea246cd8d0d39f6289fa24d76a721ec3567f51bdc9c7d1ac', 'size' => 20436],
                'thumbnail' => ['sha256' => '59d95643b31e33145c558688f15399032bf5361079d0f66ce140f6f312451ee2', 'size' => 4758],
            ],
            'links' => [
                ['role' => 'creator', 'text' => 'NASA/W. Hrybyk',
                    'url' => 'https://www.nasa.gov/people-of-nasa/jay-pittman-future-focused/#:~:text=Credits%3A%20NASA%2FW.%20Hrybyk'],
                ['role' => 'source', 'text' => 'Original NASA JPEG',
                    'url' => 'https://www.nasa.gov/wp-content/uploads/2015/11/1021cd6_1.jpg', 'supporting' => true],
                ['role' => 'license', 'text' => 'NASA media-use guidelines',
                    'url' => 'https://www.nasa.gov/nasa-brand-center/images-and-media/', 'supporting' => true],
            ],
        ];
    }

    if ((int) ($profile['author_id'] ?? 0) === 1606) {
        return [
            'credit' => '“Photo Guillaunme Charriau” by Guillaunme Charriau, via Flickr, CC BY 2.0. Cropped, resized and converted to WebP.',
            'editorial_renditions' => [
                'portrait' => ['sha256' => '417ba30c2685d169b8e0d6d57ad5254db88659f5e408debdec9b6c093e226e08', 'size' => 46234],
                'thumbnail' => ['sha256' => 'c326e574209cf5468a736e6312c61d10ac85888f3c01b9a19954556a6e96f473', 'size' => 6492],
            ],
            'links' => [
                ['role' => 'source', 'text' => 'Flickr',
                    'url' => 'https://www.flickr.com/photos/jamtea/2440934879/'],
                ['role' => 'license', 'text' => 'CC BY 2.0',
                    'url' => 'https://creativecommons.org/licenses/by/2.0/'],
            ],
        ];
    }

    if ((int) ($profile['author_id'] ?? 0) === 1302) {
        return [
            'credit' => 'Portrait of Jeanette Le, via NASA’s Women@NASA profile. Cropped, resized and converted to WebP.',
            'editorial_renditions' => [
                'portrait' => ['sha256' => '1d7868179d032e9885c5dd84ea760d58cd5914d6446546a331ac4db1ff1c6f7c', 'size' => 14888],
                'thumbnail' => ['sha256' => 'ad702e8696f250e06bf6d023976cbeeacc30327f62d8fe1a28c25da8d0f184f1', 'size' => 3284],
            ],
            'links' => [
                ['role' => 'creator', 'text' => 'NASA’s Women@NASA profile',
                    'url' => 'https://web.archive.org/web/20230609120659/https://women.nasa.gov/jeanette-le/'],
                ['role' => 'source', 'text' => 'Original Women@NASA PNG',
                    'url' => 'https://web.archive.org/web/20220428175321im_/https://women.nasa.gov/wp-content/uploads/2011/03/jeanette-le.png', 'supporting' => true],
                ['role' => 'license', 'text' => 'NASA media-use guidelines',
                    'url' => 'https://www.nasa.gov/nasa-brand-center/images-and-media/', 'supporting' => true],
            ],
        ];
    }

    if ((int) ($profile['author_id'] ?? 0) === 1491) {
        return [
            'credit' => 'Photo by Kevin Payravi, via Wikimedia Commons, CC BY-SA 4.0. Cropped, resized and converted to WebP.',
            'editorial_renditions' => [
                'portrait' => ['sha256' => 'bb267bb2df9cf5806f71ab851348040e9e3fbbee59fbd35240f10d67edceac84', 'size' => 40350],
                'thumbnail' => ['sha256' => 'ec9c2f76072c4ecd55025de7a4b336a9454543575e7301e5a807800f8c85b43f', 'size' => 6730],
            ],
            'links' => [
                ['role' => 'source', 'text' => 'Wikimedia Commons',
                    'url' => 'https://commons.wikimedia.org/w/index.php?title=File:Jeromi_Mikhael_at_Wikimania_2025.jpg&oldid=1221969303'],
                ['role' => 'license', 'text' => 'CC BY-SA 4.0',
                    'url' => 'https://creativecommons.org/licenses/by-sa/4.0/'],
            ],
        ];
    }

    if ((int) ($profile['author_id'] ?? 0) === 1382) {
        return [
            'credit' => 'Photo by Panpanchik, via Wikimedia Commons, CC BY-SA 4.0. Cropped, resized and converted to WebP.',
            'editorial_renditions' => [
                'portrait' => ['sha256' => '4a2b1fb4be7dc36fb02a9f26a77c0963c2f4e322a91eb8bbed03258734580fb3', 'size' => 25078],
                'thumbnail' => ['sha256' => '5934707da29d6e180226bfee6c61aba1af6f414f2fb7e89296f1f0692e1387ac', 'size' => 5854],
            ],
            'links' => [
                ['role' => 'source', 'text' => 'Wikimedia Commons',
                    'url' => 'https://commons.wikimedia.org/w/index.php?title=File:CEE_Meeting_2026_Participants_006.jpg&oldid=1290246912'],
                ['role' => 'license', 'text' => 'CC BY-SA 4.0',
                    'url' => 'https://creativecommons.org/licenses/by-sa/4.0/'],
            ],
        ];
    }

    if ((int) ($profile['author_id'] ?? 0) === 1376) {
        return [
            'credit' => 'Portrait of Julie Frion, from ‘First person – Julie Frion,’ Biology Open. © 2023. Published by The Company of Biologists Ltd. CC BY 4.0. Cropped, resized and converted to WebP.',
            'editorial_renditions' => [
                'portrait' => ['sha256' => '945db81719c8c1c20c5265374a5f538e9d9a19e3087d315495b59c121bc536e9', 'size' => 36982],
                'thumbnail' => ['sha256' => '978599950f800961bf5857d0419fc87ef42701a028be305dcbd37a5baaf1f4df', 'size' => 4174],
            ],
            'links' => [
                ['role' => 'creator', 'text' => 'First person – Julie Frion',
                    'url' => 'https://doi.org/10.1242/bio.060144'],
                ['role' => 'license', 'text' => 'CC BY 4.0',
                    'url' => 'https://creativecommons.org/licenses/by/4.0/'],
                ['role' => 'source', 'text' => 'Original publisher PDF, page 1',
                    'url' => 'https://pmc-oa-opendata.s3.amazonaws.com/PMC10537953.1/PMC10537953.1.pdf#page=1', 'supporting' => true],
            ],
        ];
    }

    if ((int) ($profile['author_id'] ?? 0) === 1427) {
        return [
            'credit' => 'Portrait of Karishma S. Kaushik, from the B-AMP team page, Kaushik Lab. CC BY 3.0 Unported. Cropped, resized and converted to WebP.',
            'editorial_renditions' => [
                'portrait' => ['sha256' => 'a73ce6fc19b4697bad3e9006e779866ad17bc576800562304a54e3ac5e7d4ce4', 'size' => 34046],
                'thumbnail' => ['sha256' => '6574360be3178e722902c107217993889637336ae6beed68f11bdcb0468cb944', 'size' => 4698],
            ],
            'links' => [
                ['role' => 'creator', 'text' => 'B-AMP team page',
                    'url' => 'https://b-amp.karishmakaushiklab.com/'],
                ['role' => 'license', 'text' => 'CC BY 3.0 Unported',
                    'url' => 'https://creativecommons.org/licenses/by/3.0/'],
                ['role' => 'source', 'text' => 'Original B-AMP JPEG',
                    'url' => 'https://b-amp.karishmakaushiklab.com/static/portraits/karishma_maam.jpg', 'supporting' => true],
            ],
        ];
    }

    if ((int) ($profile['author_id'] ?? 0) === 1512) {
        return [
            'credit' => 'Photo by Mark Knopp / NASA Langley Research Center. Cropped, resized and converted to WebP.',
            'editorial_renditions' => [
                'portrait' => ['sha256' => 'd855cf0e31f91febbc319870808c20107c79a40eb0ae044b3c621c4ac447fcd7', 'size' => 36956],
                'thumbnail' => ['sha256' => '1d3759be848ba8ae0d6ea015d82655fee4069ae0ecdc1ad1bb5ae80355f31f04', 'size' => 6532],
            ],
            'links' => [
                ['role' => 'creator', 'text' => 'Mark Knopp / NASA Langley Research Center',
                    'url' => 'https://www.nasa.gov/general/from-the-corps-to-the-cosmos-featuring-jaden-caradine/#:~:text=NASA%20Pathways%20intern%20Jaden%20Caradine'],
                ['role' => 'source', 'text' => 'Original NASA JPEG',
                    'url' => 'https://www.nasa.gov/wp-content/uploads/2026/02/caradine-jaden.jpg', 'supporting' => true],
                ['role' => 'license', 'text' => 'NASA media-use guidelines',
                    'url' => 'https://www.nasa.gov/nasa-brand-center/images-and-media/', 'supporting' => true],
            ],
        ];
    }

    if ((int) ($profile['author_id'] ?? 0) === 1507
        && ($profile['portrait_version'] ?? null) === '71c3ea0e28702e2a2ae38728e68cf68c3f6725bcd5e20fb81db69c83f29cbd3f') {
        return [
            'credit' => 'Photo by Zahirulnukman, via Wikimedia Commons, CC BY-SA 4.0. Cropped, resized and converted to WebP.',
            'links' => [
                ['role' => 'source', 'text' => 'Wikimedia Commons',
                    'url' => 'https://commons.wikimedia.org/w/index.php?title=File:ESEAPKK24_Day_2_-_Banjar_Wikimedian_presents_about_WikiBanua.jpg&oldid=1131822273'],
                ['role' => 'license', 'text' => 'CC BY-SA 4.0',
                    'url' => 'https://creativecommons.org/licenses/by-sa/4.0/'],
            ],
        ];
    }


    if ((int) ($profile['author_id'] ?? 0) !== 1367
        || ($profile['portrait_version'] ?? null) !== 'e6ff80998e7968725fb64abe75d1bda7329769489f4dc371e9a2d2a27ba334bb') {
        return null;
    }

    return [
        'credit' => 'USDA photo by Bob Nichols, 20161006-OSEC-RBN-7327. Public domain. Cropped, resized and converted to WebP.',
        'links' => [
            ['role' => 'creator', 'text' => 'USDA photo by Bob Nichols',
                'url' => 'https://www.flickr.com/photos/usdagov/29594476534/'],
            ['role' => 'source', 'text' => '20161006-OSEC-RBN-7327',
                'url' => 'https://commons.wikimedia.org/wiki/File:20161006-OSEC-RBN-7327_%2829594476534%29.jpg'],
            ['role' => 'license', 'text' => 'Public domain',
                'url' => 'https://creativecommons.org/publicdomain/mark/1.0/'],
        ],
    ];
}

function webPortraitRequiresVerifiedCredit(array $profile): bool
{
    return !empty($profile['portrait_credit_links_required']) || webPinnedPortraitCreditApproval($profile) !== null;
}


/** Render the approved labels in order, only with the approved destination for each role. */
function webVerifiedPortraitCredit(array $profile): ?string
{
    $spans = json_decode($profile['portrait_credit_links'] ?? 'null');
    $approved = json_decode($profile['portrait_approved_credit_links'] ?? 'null');
    $credit = $profile['portrait_credit'] ?? '';
    $pinned = webPinnedPortraitCreditApproval($profile);
    $editorial = $pinned['editorial_renditions'] ?? null;
    if ($editorial !== null && (
        ($profile['portrait_version'] ?? null) !== $editorial['portrait']['sha256']
        || ($profile['portrait_profile_sha256'] ?? null) !== $editorial['portrait']['sha256']
        || ($profile['portrait_thumbnail_sha256'] ?? null) !== $editorial['thumbnail']['sha256']
        || ($profile['promotion_excluded_portrait_sha256'] ?? null) !== $editorial['portrait']['sha256']
        || !in_array($profile['suppress_social_portrait'] ?? null, [true, 1, '1'], true)
        || !empty($profile['portrait_parent_url'])
    )) {
        return null;
    }

    if ((isset($pinned['profile_sha256']) && ($profile['portrait_version'] ?? null) !== $pinned['profile_sha256'])
        || ($pinned !== null && $credit !== $pinned['credit'])
        || !is_array($spans) || !is_array($approved) || count($spans) !== count($approved) || $credit === '') {
        return null;
    }

    $count = count($spans);
    if (($pinned !== null && $count !== count($pinned['links']))
        || ($count !== 3 && ($count !== 2
            || ($spans[0]->role ?? null) !== 'source' || ($spans[1]->role ?? null) !== 'license'))) {
        return null;
    }


    $destinations = [
        'creator' => $profile['portrait_creator_url'] ?? null,
        'source' => $profile['portrait_source_url'] ?? null,
        'license' => $profile['portrait_license_url'] ?? null,
    ];
    $cursor = 0;
    $rendered = '';
    $supportingLinks = [];
    foreach ($spans as $index => $span) {
        $pair = $approved[$index];
        $pinnedPair = $pinned['links'][$index] ?? null;
        if ($pinnedPair !== null && (
            ($pair->role ?? null) !== $pinnedPair['role']
            || ($pair->text ?? null) !== $pinnedPair['text']
            || ($pair->url ?? null) !== $pinnedPair['url']
        )) {
            return null;
        }
        $role = $span->role ?? null;
        $text = $span->text ?? null;
        if (!is_string($role) || !is_string($text) || trim($text) === ''
            || $role !== ($pair->role ?? null) || $text !== ($pair->text ?? null)
            || ($role === 'license' && $text !== ($profile['portrait_license_label'] ?? null))) {
            return null;
        }

        $url = webSourceLink($destinations[$role] ?? null);
        if ($url === null || $url !== ($pair->url ?? null)) {
            return null;
        }

        $supporting = $pinnedPair['supporting'] ?? false;
        $attributes = $role === 'license'
            ? ($supporting ? ' id="portrait-license" rel="noreferrer"' : ' id="portrait-license" rel="license noreferrer"')
            : ' rel="noreferrer"';
        $link = '<a class="text-link" href="' . webE($url) . '"' . $attributes . '>' . webE($text) . '</a>';
        unset($destinations[$role]);
        if ($supporting) {
            $supportingLinks[] = $link;
            continue;
        }

        $offset = strpos($credit, $text, $cursor);
        if ($offset === false || substr_count($credit, $text) !== 1) {
            return null;
        }

        $rendered .= webE(substr($credit, $cursor, $offset - $cursor)) . $link;
        $cursor = $offset + strlen($text);
    }

    return $rendered . webE(substr($credit, $cursor))
        . ($supportingLinks === [] ? '' : '<br>' . implode(' · ', $supportingLinks));
}

function webPublicPortraitCreditEligible(array $profile): bool
{
    return !webPortraitRequiresVerifiedCredit($profile) || webVerifiedPortraitCredit($profile) !== null;
}

// Only the three reviewed portrait and destination pairs can use the legacy supplementary label.
function webPortraitParentLinkLabel(array $profile): string
{
    $reviewed = match ((int) ($profile['author_id'] ?? 0)) {
        1297 => [
            '29a95a1adf7b2b14a008a5638f9438fd9abbd6b13db93ac8a3e8ea109ad8200d',
            'https://up.edu.ph/a-conversation-with-mr-c-national-artist/',
        ],
        1300 => [
            'b72f9bde80567a297ff83641071195491ce6288a8bae8e83e74810a35ccab2ff',
            'https://commons.wikimedia.org/wiki/User:Ocoudis',
        ],
        1620 => [
            '066b3d33289333ed39e1c158714def8cbbacfb6611f722edc5b0f4463d6b820d',
            'https://members.parliament.uk/member/163/portrait',
        ],
        default => null,
    };
    $label = trim($profile['portrait_parent_label'] ?? '');
    if ($reviewed === [$profile['portrait_version'] ?? null, $profile['portrait_parent_url'] ?? null] && $label !== '') {
        return $label;
    }
    return 'Parent reproduction';
}

function webLinkedPortraitCredit(array $profile): ?string
{
    if (webPortraitRequiresVerifiedCredit($profile)) {
        return webVerifiedPortraitCredit($profile);
    }


    $creator = $profile['portrait_creator_name'] ?? '';
    $license = $profile['portrait_license_label'] ?? '';
    $creatorUrl = webSourceLink($profile['portrait_creator_url'] ?? null);
    $sourceUrl = webSourceLink($profile['portrait_source_url'] ?? null);
    $licenseUrl = webSourceLink($profile['portrait_license_url'] ?? null);
    if ($creator === '' || $license === '' || !$creatorUrl || !$sourceUrl || !$licenseUrl) {
        return null;
    }

    // Use only the supported credit formats, preserving every separator in the approved text.
    $creatorPattern = preg_quote($creator, '~');
    $licensePattern = preg_quote($license, '~');
    $pattern = '~\A(?<title>.+?)(?<beforeCreator>, photo by | by |\. )' . $creatorPattern
        . '(?<beforeLicense> for Wikimedia Malaysia, via Wikimedia Commons, |, (?:Wikimedia Commons, )?)' . $licensePattern . '(?<tail>\..*)\z~s';
    if (!preg_match($pattern, $profile['portrait_credit'], $parts)) {
        return null;
    }

    return '<a class="text-link" href="' . webE($sourceUrl) . '" rel="noreferrer">' . webE($parts['title']) . '</a>'
        . webE($parts['beforeCreator'])
        . '<a class="text-link" href="' . webE($creatorUrl) . '" rel="noreferrer">' . webE($creator) . '</a>'
        . webE($parts['beforeLicense'])
        . '<a id="portrait-license" class="text-link" href="' . webE($licenseUrl)
        . '" rel="license noreferrer">' . webE($license) . '</a>' . webE($parts['tail']);
}


function webQuoteSourceDetails(array $scope, array $quote): ?array
{
    if (!empty($scope['research'])) {
        return researchQuoteSource($quote);
    }
    $citation = json_decode($quote['public_citation'] ?? 'null', true);
    $citation = is_array($citation) ? $citation : [];
    return ['title' => $quote['source_title'] ?? $quote['work'], 'date' => $quote['source_date'], 'url' => $quote['source_url'],
        'date_label' => $quote['date_label'] ?? null,
        'citation' => $citation,
        'credit' => !empty($quote['owner_policy'])
            ? ($citation['credit'] ?? $quote['source_credit'] ?? ($quote['translator'] ? 'Translated by ' . $quote['translator'] : null))
            : null];
}

function webQuoteSourceUrl(?array $source): ?string
{
    return trim($source['title'] ?? '') === '' ? null : webSourceLink($source['url'] ?? null);
}

function webListingsSql(array $scope, int|string|null $authorTarget = null, ?int $authorPrefixLimit = null): string
{
    $authorScoped = $authorPrefixLimit !== null || $authorTarget !== null;
    $targetAuthors = match (true) {
        $authorPrefixLimit !== null => "SELECT id FROM authors WHERE name <> 'Anonymous' ORDER BY name, id LIMIT $authorPrefixLimit",
        is_string($authorTarget) => 'SELECT id FROM authors WHERE LEFT(name, 1) = ?',
        default => 'SELECT ? AS id',
    };
    // Preselect all possible attribution paths; the normal publication and credit rules still decide visibility.
    $candidateCtes = $authorScoped ? ", target_author AS ($targetAuthors), candidate_quotes AS (
        SELECT q.id AS quote_id FROM quotes q JOIN target_author target ON target.id = q.author_id
        UNION
        SELECT approval.quote_id FROM website_owner_approvals approval
            JOIN target_author target ON target.id = approval.author_id
        UNION
        SELECT approval.quote_id FROM website_owner_approval_coauthor coauthor
            JOIN target_author target ON target.id = coauthor.author_id
            JOIN website_owner_approvals approval ON approval.id = coauthor.approval_id
        UNION
        SELECT q.id FROM website_work_contributors contributor
            JOIN target_author target ON target.id = contributor.author_id
            JOIN quotes q ON q.work_id = contributor.work_id
        UNION
        SELECT approval.quote_id FROM website_work_contributors contributor
            JOIN target_author target ON target.id = contributor.author_id
            JOIN website_owner_approvals approval ON approval.work_id = contributor.work_id
    )" : '';
    $publication = '';
    $author = 'assessed.author';
    if (!empty($scope['website'])) {
        $latest = websiteLatestEventSql('listed.quote_id', 'listed.country_code');
        $publication = "JOIN website_publication_events published ON published.id = ($latest)
            AND published.operation = 'publish' AND published.source_review_version = listed.source_review_version
            AND published.actor_id = listed.approved_by AND published.occurred_at = listed.listed_at
            LEFT JOIN LATERAL (" . websiteRolloutCitationSql() . ") rollout ON BINARY rollout.canonical_url = BINARY listed.source_url";
        $author = 'COALESCE(rollout.display_attribution, assessed.author)';
    }
    $owner = '';
    $legacyExclusion = '';
    $authorListings = '';
    if (!empty($scope['website'])) {
        $at = '(SELECT evaluated_at FROM release_scope)';
        $owner = ', owner_listed AS (' . websiteOwnerListingsSql(
            $at, '(SELECT language FROM release_scope)', true, $authorScoped
        ) . ')';
        $legacyExclusion = " AND NOT EXISTS (SELECT 1 FROM website_owner_publication_events e
            WHERE e.quote_id = q.id AND e.occurred_at <= $at) UNION ALL SELECT * FROM owner_listed";
        $authorListings = ', web_work_listed AS (
            SELECT listed.id, listed.work_id, listed.author_id
            FROM web_listed listed
            JOIN website_work_attribution credit ON credit.work_id = listed.work_id
                AND BINARY credit.source_url = BINARY listed.source_url
            WHERE EXISTS (SELECT 1 FROM website_work_contributors contributor WHERE contributor.work_id = listed.work_id)
        ), web_author_listed AS (
            SELECT credits.quote_id, credits.author_id
            FROM (
                SELECT id AS quote_id, author_id FROM web_listed
                UNION DISTINCT
                SELECT listed.id, coauthor.author_id FROM web_listed listed
                JOIN website_owner_approval_coauthor coauthor ON coauthor.approval_id = listed.owner_approval_id
                UNION DISTINCT
                SELECT listed.id, contributor.author_id FROM web_work_listed listed
                JOIN website_work_contributors contributor ON contributor.work_id = listed.work_id
            ) credits
            JOIN authors profile ON profile.id = credits.author_id
            WHERE profile.name <> \'Anonymous\'
              AND NOT EXISTS (
                SELECT 1 FROM web_work_listed listed
                JOIN website_work_author_aliases alias ON alias.work_id = listed.work_id
                WHERE listed.id = credits.quote_id AND alias.author_id = credits.author_id
              )
        )';
    }

    return assessedCatalogSql(!empty($scope['website']), candidateCtes: $candidateCtes) . $owner . "
        , web_listed AS (
            SELECT assessed.id, $author AS author, listed.source_url, listed.primary_category_id,
                q.exact_text, q.author_id, q.work_id, NULL AS source_title, q.source_date, NULL AS date_label,
                q.translator, 0 AS owner_policy, NULL AS owner_approval_id
            FROM assessed JOIN quotes q ON q.id = assessed.id
            JOIN public_web_quotes listed ON listed.quote_id = q.id AND listed.country_code = ?
                AND listed.source_review_version = q.review_version AND listed.listed_at <= ? AND listed.withdrawn_at IS NULL
            $publication
            WHERE assessed.exclusion IS NULL $legacyExclusion
        )" . $authorListings;
}

function webListingsParams(array $scope, int|string|null $authorTarget = null): array
{
    return [$scope['country'], 'public_web_display', $scope['language'], $scope['now'], empty($scope['website']) ? 'sandbox' : 'production',
        ...($authorTarget === null ? [] : [$authorTarget]), $scope['country'], $scope['now']];
}

function webQuery(array $scope, string $sql, array $params = []): PDOStatement
{
    return query($sql, $params, $scope['connection'] ?? null);
}

function webWorkAttributions(array $scope, array $workIds): array
{
    $workIds = array_values(array_unique(array_filter($workIds)));
    if (!$workIds || empty($scope['website']) || !empty($scope['preview']) || !empty($scope['research'])) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($workIds), '?'));
    $rows = webQuery($scope, "
        SELECT attribution.work_id, attribution.source_url, attribution.source_byline, contributor.author_id, author.name
        FROM website_work_attribution attribution
        JOIN website_work_contributors contributor ON contributor.work_id = attribution.work_id
        JOIN authors author ON author.id = contributor.author_id
        WHERE attribution.work_id IN ($placeholders)
        ORDER BY attribution.work_id, contributor.position", $workIds);
    $attributions = [];
    foreach ($rows as $row) {
        $id = $row['work_id'];
        $attributions[$id]['source_url'] = $row['source_url'];
        $attributions[$id]['source_byline'] = $row['source_byline'];
        $attributions[$id]['contributors'][] = ['name' => $row['name'], 'path' => webAuthorPath($row['author_id'], $row['name'])];
    }
    return $attributions;
}

function webLegacyWorkAttributionQuote(array $scope, int $authorId): ?int
{
    if (empty($scope['website']) || !empty($scope['preview']) || !empty($scope['research'])) {
        return null;
    }
    $quote = webQuery($scope, webListingsSql($scope) . '
        SELECT listed.id FROM web_work_listed listed
        JOIN website_work_author_aliases alias ON alias.work_id = listed.work_id
        WHERE alias.author_id = ?
        ORDER BY listed.id LIMIT 1', [...webListingsParams($scope), $authorId])->fetchColumn();
    return $quote === false ? null : (int) $quote;
}

function webLibraryCredit(array $scope, int $id, string $section): ?string
{
    if (!empty($scope['research'])) {
        return researchLibraryCredit($scope, $id, $section);
    }
    if ($section === 'author' && !empty($scope['website'])) {
        $credit = webQuery($scope, webListingsSql($scope, $id) . '
            SELECT profile.name FROM web_author_listed listed
            JOIN authors profile ON profile.id = listed.author_id WHERE listed.author_id = ? LIMIT 1',
            [...webListingsParams($scope, $id), $id])->fetchColumn();
        return $credit === false ? null : $credit;
    }
    $matchColumn = $section === 'author' ? 'listed.author_id' : 'listed.id';
    $credit = webQuery($scope, webListingsSql($scope) . "
        SELECT listed.author FROM web_listed listed WHERE $matchColumn = ? LIMIT 1",
        [...webListingsParams($scope), $id])->fetchColumn();
    return $credit === false ? null : $credit;
}

function webCategoryCounts(array $scope): array
{
    if (!empty($scope['research'])) {
        return researchLibraryCategoryCounts($scope);
    }
    return webQuery($scope, webListingsSql($scope) . '
        SELECT c.id, COUNT(w.id) AS total FROM categories c
        LEFT JOIN quote_categories tags ON tags.category_id = c.id
        LEFT JOIN web_listed w ON w.id = tags.quote_id GROUP BY c.id', webListingsParams($scope))->fetchAll(PDO::FETCH_KEY_PAIR);
}

function webAuthors(array $scope, int $offset, ?string $letter = null): array
{
    if (!empty($scope['research'])) {
        return researchLibraryAuthors($scope, $offset);
    }
    $website = !empty($scope['website']);
    $from = $website ? 'web_author_listed w JOIN authors profile ON profile.id = w.author_id' : 'web_listed w';
    $name = $website ? 'profile.name' : 'w.author';
    $authorTarget = $website ? $letter : null;
    $params = webListingsParams($scope, $authorTarget);
    $letterFilter = '';
    if ($letter !== null) {
        $letterFilter = " AND LEFT($name, 1) = ?";
        $params[] = $letter;
    }
    $select = "
        SELECT w.author_id, $name AS author, COUNT(*) AS quote_count
        FROM $from WHERE w.author_id IS NOT NULL$letterFilter";
    $order = " GROUP BY w.author_id, $name ORDER BY author, w.author_id LIMIT 13 OFFSET $offset";
    if ($website && $letter === null && $offset >= 0 && $offset <= 132) {
        // Probe a bounded prefix in directory order. A full page and its lookahead
        // are conclusive; otherwise later authors may still qualify.
        $authorPrefixLimit = max(64, $offset + 40);
        $rows = webQuery($scope, webListingsSql($scope, authorPrefixLimit: $authorPrefixLimit) . $select
            . ' AND w.author_id IN (SELECT id FROM target_author)' . $order, $params)->fetchAll();
        if (count($rows) === 13) {
            return $rows;
        }
    }
    return webQuery($scope, webListingsSql($scope, $authorTarget) . $select . $order, $params)->fetchAll();
}

function webSitemapPaths(array $scope): array
{
    $paths = [webHomePath(), webLibraryPath() . '/authors', '/privacy/', '/terms/', '/refund-policy/'];
    foreach (LIBRARY_TOPICS as $topic) {
        $paths[] = webLibraryPath() . '/category/' . $topic;
    }
    $limit = 50000 - count($paths);
    $overflowLimit = $limit + 1;
    $listings = webQuery($scope, webListingsSql($scope) . "
        SELECT 'quote' AS kind, listed.id, NULL AS author_name FROM web_listed listed
        JOIN works w ON w.id = listed.work_id
        WHERE EXISTS (SELECT 1 FROM quote_categories tags WHERE tags.quote_id = listed.id)
        UNION DISTINCT
        SELECT 'author', listed.author_id, profile.name FROM web_author_listed listed
        JOIN authors profile ON profile.id = listed.author_id
        ORDER BY kind, id LIMIT $overflowLimit", webListingsParams($scope))->fetchAll();
    if (count($listings) > $limit) {
        throw new RuntimeException('The library sitemap exceeds the single-file URL limit.');
    }
    foreach ($listings as $listing) {
        $paths[] = $listing['kind'] === 'quote'
            ? webQuotePath($listing['id'])
            : webAuthorPath($listing['id'], $listing['author_name']);
    }
    return $paths;
}

function webTopicFor(array $quote, ?string $requested): ?string
{
    if ($requested && in_array($requested, explode(',', $quote['topics']), true)) {
        return $requested;
    }
    return $quote['primary_topic'];
}

function webQuoteOrder(string $selection, int|string|null $value, ?string $shuffle, string $authorOrder = 'q.id'): array
{
    return match ($selection) {
        'random' => ['CASE WHEN q.id = ? THEN 1 ELSE 0 END, RAND()', [$value ?? 0]],
        'featured' => ['CASE WHEN q.id = ? THEN 0 ELSE 1 END, q.id', [$value]],
        'category' => $shuffle === null ? ['q.id', []] : ["SHA2(CONCAT(?, ':', q.id), 256), q.id", [$shuffle]],
        'author' => [$authorOrder, []],
        default => ['q.id', []],
    };
}

function webPublicQuotes(array $scope, string $selection, int|string|array|null $value = null, int $offset = 0, ?string $topic = null, ?string $shuffle = null): array
{
    if (!empty($scope['research'])) {
        return researchLibraryQuotes($scope, $selection, $value, $offset, $topic, $shuffle);
    }
    $website = !empty($scope['website']);
    $authorId = $website && $selection === 'author' ? (int) $value : null;
    if ($selection === 'search' && !$value) {
        return [];
    }
    $where = match ($selection) {
        'random' => $topic === null ? '1 = 1' : 'EXISTS (SELECT 1 FROM quote_categories tagged WHERE tagged.quote_id = q.id AND tagged.category_id = ?)',
        'featured' => '1 = 1',
        'quote' => 'q.id = ?',
        'search' => 'q.id IN (' . implode(', ', array_fill(0, count($value), '?')) . ')',
        'author' => $website
            ? 'listed.id IN (SELECT quote_id FROM web_author_listed WHERE author_id = ?)'
            : 'listed.author_id = ?',
        'category' => 'EXISTS (SELECT 1 FROM quote_categories tagged WHERE tagged.quote_id = q.id AND tagged.category_id = ?)',
    };
    $params = webListingsParams($scope, $authorId);
    if (!$website) {
        $params[] = $scope['now'];
        $params[] = $scope['country'];
    }
    if ($selection === 'random' && $topic !== null) {
        $params[] = $topic;
    }
    if ($selection === 'search') {
        array_push($params, ...$value);
    } elseif (!in_array($selection, ['random', 'featured'], true)) {
        $params[] = $value;
    }
    [$order, $orderParams] = webQuoteOrder($selection, $selection === 'search' ? null : $value, $shuffle, 'w.title, w.id, q.id');
    $limit = match ($selection) { 'random', 'featured' => 2, 'quote' => 1, default => 13 };
    $ownerFields = $website ? "coauthor.author_id AS coauthor_id, coauthor.primary_credit, coauthor.coauthor_credit,
        primary_author.name AS canonical_author_name, secondary_author.name AS canonical_coauthor_name,
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(owner_snapshot.evidence, '$.independent_record.source.credit')), 'null') AS source_credit,
        JSON_UNQUOTE(JSON_EXTRACT(owner_snapshot.evidence, '$.independent_record.source.author_attribution')) AS source_author_attribution,
        JSON_EXTRACT(owner_snapshot.evidence, '$.independent_record.public_citation') AS public_citation,
        JSON_EXTRACT(owner_snapshot.evidence, '$.independent_record.public_emphasis') AS public_emphasis,
        EXISTS (SELECT 1 FROM web_work_listed attributed
            JOIN website_work_author_aliases alias ON alias.work_id = attributed.work_id
            WHERE attributed.id = listed.id AND alias.author_id = listed.author_id) AS retired_work_author," : '';
    $ownerJoins = $website ? 'LEFT JOIN website_owner_approval_coauthor coauthor ON coauthor.approval_id = listed.owner_approval_id
        LEFT JOIN website_owner_approvals owner_snapshot ON owner_snapshot.id = listed.owner_approval_id
        LEFT JOIN authors primary_author ON primary_author.id = listed.author_id
        LEFT JOIN authors secondary_author ON secondary_author.id = coauthor.author_id' : '';
    $copyEligibility = $website ? '1' : "COALESCE(listed.owner_policy = 0 AND copy_right.status = 'cleared' AND TRIM(copy_right.restrictions) = ''
        AND copy_right.source_review_version = q.review_version
        AND copy_right.decided_at <= (SELECT evaluated_at FROM release_scope)
        AND (copy_right.expires_on IS NULL OR copy_right.expires_on >= DATE(?)), 0)";
    $copyJoin = $website ? '' : "LEFT JOIN quote_rights_decisions copy_right ON copy_right.id = (
        SELECT MAX(r.id) FROM quote_rights_decisions r WHERE r.quote_id = q.id
        AND r.country_code = ? AND r.use_code = 'public_web_copy'
    )";
    $quotes = webQuery($scope, webListingsSql($scope, $authorId) . "
        SELECT q.id, listed.exact_text, listed.author_id, listed.author, w.id AS work_id, w.title AS work,
            q.edition, q.locator, listed.translator, listed.source_url, listed.source_date,
            listed.source_title, listed.date_label, listed.owner_policy, q.attribution_status, $ownerFields
            COALESCE(listed.primary_category_id, tags.first_category) AS primary_topic, tags.topics,
            $copyEligibility AS can_copy
        FROM web_listed listed JOIN quotes q ON q.id = listed.id JOIN works w ON w.id = listed.work_id
        $ownerJoins
        JOIN LATERAL (SELECT MIN(category_id) AS first_category, GROUP_CONCAT(category_id) AS topics
            FROM quote_categories WHERE quote_id = q.id) tags ON TRUE
        $copyJoin
        WHERE $where
        ORDER BY $order LIMIT $limit OFFSET $offset", [...$params, ...$orderParams])->fetchAll();
    if ($website) {
        $attributions = webWorkAttributions($scope, array_column($quotes, 'work_id'));
        foreach ($quotes as &$quote) {
            $attribution = $attributions[$quote['work_id']] ?? null;
            if ($attribution !== null && $attribution['source_url'] === $quote['source_url']) {
                $quote['work_attribution'] = $attribution;
                if ($quote['retired_work_author']) {
                    // This legacy profile represented the work's source byline.
                    $quote['author_id'] = $quote['coauthor_id'] = null;
                    continue;
                }
            }
            if ($quote['coauthor_id'] !== null ||
                ($quote['author_id'] !== null && $quote['canonical_author_name'] !== 'Anonymous')) {
                continue;
            }
            $documentedAnonymous = $quote['attribution_status'] === 'anonymous_documented'
                || strcasecmp(trim($quote['source_author_attribution'] ?? ''), 'Anonymous') === 0;
            $quote['author'] = $documentedAnonymous ? 'Anonymous' : 'Author unknown';
            $quote['author_id'] = null;
        }
        unset($quote);
    }
    return $quotes;
}

function webWithdrawal(array $scope, int $id): ?string
{
    if (!empty($scope['research'])) {
        return null;
    }
    $published = empty($scope['website']) ? '' : "AND EXISTS (
        SELECT 1 FROM website_publication_events e WHERE e.quote_id = p.quote_id AND e.country_code = p.country_code
            AND e.operation = 'publish')";
    $row = webQuery($scope, "SELECT p.withdrawal_notice FROM public_web_quotes p JOIN quotes q ON q.id = p.quote_id
        LEFT JOIN quote_rights_decisions r ON r.id = (
            SELECT MAX(history.id) FROM quote_rights_decisions history WHERE history.quote_id = q.id
                AND history.country_code = p.country_code AND history.use_code = 'public_web_display'
        )
        WHERE p.quote_id = ? AND p.country_code = ? AND q.language = ? $published
            AND (p.withdrawn_at IS NOT NULL OR q.publication_status = 'withdrawn' OR (r.status = 'withdrawn' AND r.decided_at <= ?))",
        [$id, $scope['country'], $scope['language'], $scope['now']])->fetch();
    return $row ? ($row['withdrawal_notice'] ?: 'This quote has been withdrawn.') : null;
}

function webAuthorProfile(array $scope, int $id): array
{
    if (!empty($scope['research'])) {
        return researchLibraryAuthor($scope, $id);
    }
    return webPublicAuthorProfiles($scope, [$id])[$id] ?? [];
}

function webPublicAuthorProfiles(array $scope, array $ids): array
{
    if ($scope['country'] === null || !$ids) {
        return [];
    }
    $placeholders = implode(', ', array_fill(0, count($ids), '?'));
    $fileReads = !empty($scope['website']) && profileImageFileReads();
    $portraitVersion = empty($scope['website']) ? 'NULL' : ($fileReads
        ? 'COALESCE(portrait_file_sha256, SHA2(portrait, 256))' : 'SHA2(portrait, 256)');
    $hasBytes = $fileReads ? '(portrait_file_key IS NOT NULL OR portrait IS NOT NULL)' : 'portrait IS NOT NULL';
    $profiles = webQuery($scope, "SELECT author_id, IF(biography_approved_at <= ?, biography, NULL) AS biography,
        portrait_credit, portrait_alt, portrait_type, portrait_source_url, portrait_license_url, portrait_license_label,
        $portraitVersion AS portrait_version,
        JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.provenance.renditions.portrait.sha256')) AS portrait_profile_sha256,
        JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.provenance.renditions.thumbnail.sha256')) AS portrait_thumbnail_sha256,
        JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.promotion_excluded_portrait_sha256'))
            AS promotion_excluded_portrait_sha256,
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.parent_reproduction_url')), 'null') AS portrait_parent_url,
        CASE WHEN country_code = 'PH' AND JSON_TYPE(JSON_EXTRACT(portrait_evidence, '$.parent_reproduction_label')) = 'STRING'
            THEN JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.parent_reproduction_label')) END AS portrait_parent_label,
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.creator_name')), 'null') AS portrait_creator_name,
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.creator_url')), 'null') AS portrait_creator_url,
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.credit_links')), 'null') AS portrait_credit_links,
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.approved_credit_links')), 'null') AS portrait_approved_credit_links,
        JSON_TYPE(JSON_EXTRACT(portrait_evidence, '$.credit_links_required')) = 'BOOLEAN'
            AND JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.credit_links_required')) = 'true'
            AS portrait_credit_links_required,
        JSON_EXTRACT(portrait_evidence, '$.posthumous_depiction') = CAST('true' AS JSON) AS portrait_posthumous,
        JSON_TYPE(JSON_EXTRACT(portrait_evidence, '$.suppress_social_portrait')) = 'BOOLEAN'
            AND JSON_UNQUOTE(JSON_EXTRACT(portrait_evidence, '$.suppress_social_portrait')) = 'true'
            AS suppress_social_portrait,
        $hasBytes AND portrait_type IS NOT NULL AND NULLIF(TRIM(portrait_credit), '') IS NOT NULL
            AND portrait_cleared_at <= ? AND (portrait_expires_on IS NULL OR portrait_expires_on >= DATE(?)) AS has_portrait
        FROM public_author_profiles WHERE country_code = ? AND author_id IN ($placeholders)",
        [$scope['now'], $scope['now'], $scope['now'], $scope['country'], ...$ids])->fetchAll();
    foreach ($profiles as &$profile) {
        if (empty($profile['has_portrait'])) {
            continue;
        }
        $editorial = webPinnedPortraitCreditApproval($profile)['editorial_renditions'] ?? null;
        if (!webPublicPortraitCreditEligible($profile) || ($editorial !== null && (
            publicVerifiedEditorialPortrait($editorial, false) === null
            || publicVerifiedEditorialPortrait($editorial, true) === null
        ))) {
            error_log('Required portrait evidence or rendition is invalid for author ' . (int) $profile['author_id']);
            $profile['has_portrait'] = false;
        }
    }
    unset($profile);
    return array_column($profiles, null, 'author_id');
}

function webQuoteDisplayText(string $text, ?string $renderedText = null): string
{
    $display = $renderedText ?? $text;
    if (preg_match('/\A“[^\r\n]+”(?:\R“[^\r\n]+”)+\z/u', $text) === 1) {
        return $display;
    }
    return '“' . $display . '”';
}

function webQuoteImageAuthor(array $quote): string
{
    return !empty($quote['coauthor_id'])
        ? $quote['primary_credit'] . ' and ' . $quote['coauthor_credit']
        : $quote['author'];
}

function webQuoteImageAttribution(array $quote): string
{
    $attribution = webQuoteImageAuthor($quote);
    $translator = trim($quote['translator'] ?? '');
    if ($translator !== '' && mb_stripos($attribution, $translator) === false) {
        $attribution .= ' · Translated by ' . $translator;
    }
    return $attribution;
}

function withoutImageTranslatorCredit(string $credit, string $translator): ?string
{
    if (mb_stripos($credit, $translator) === false) {
        return $credit;
    }
    $name = preg_quote($translator, '/');
    // Separate a standard trailing translator credit. Preserve any more complex citation as a whole.
    $pattern = '/\A(?:(.*?)\s*[,·]\s*translated by\s+' . $name . '\.?|(.*?)\s*\(\s*translated by\s+' . $name
        . '\s*\)\.?|translated by\s+' . $name . '\.?)\z/iu';
    if (!preg_match($pattern, $credit, $parts, PREG_UNMATCHED_AS_NULL)) {
        return null;
    }
    return trim($parts[1] ?? $parts[2] ?? '');
}

function webQuoteImageEditor(array $scope, int $quoteId): array
{
    $quote = webPublicQuotes($scope, 'quote', $quoteId)[0] ?? null;
    if ($quote === null) {
        throw new InputError('Quote not found.', 404);
    }
    // Use the attributed website share card as the baseline for owner-approved quotes.
    $rights = query("SELECT d.status = 'cleared' AND TRIM(COALESCE(d.restrictions, '')) = ''
        AND (d.expires_on IS NULL OR d.expires_on >= DATE(?)) AND d.source_review_version = q.review_version AS cleared,
        d.author_attribution_required, d.translator_attribution_required
        FROM quote_rights_decisions d JOIN quotes q ON q.id = d.quote_id
        WHERE d.quote_id = ? AND d.use_code = 'public_web_share_card' AND (? IS NULL OR d.country_code = ?)
        AND d.id = (SELECT MAX(latest.id) FROM quote_rights_decisions latest
            WHERE latest.quote_id = d.quote_id AND latest.use_code = d.use_code
            AND latest.country_code = d.country_code AND latest.decided_at <= ?)",
        [$scope['now'], $quoteId, $scope['country'], $scope['country'], $scope['now']])->fetchAll();
    if (($rights === [] && !$quote['owner_policy']) || in_array(0, array_map('intval', array_column($rights, 'cleared')), true)) {
        throw new InputError('A downloadable image is unavailable for this quote.', 403);
    }
    $noTerritoryClearance = $scope['country'] === null || $rights === [];
    $authorRequired = $noTerritoryClearance || in_array(1, array_map('intval', array_column($rights, 'author_attribution_required')), true);
    $translatorRequired = $noTerritoryClearance || in_array(1, array_map('intval', array_column($rights, 'translator_attribution_required')), true);
    $source = webQuoteSourceDetails($scope, $quote);
    $author = webQuoteImageAuthor($quote);
    $credit = trim($source['credit'] ?? '');
    $translator = trim($quote['translator'] ?? '');
    if ($translator !== '') {
        $authorWithoutTranslator = withoutImageTranslatorCredit($author, $translator);
        $creditWithoutTranslator = withoutImageTranslatorCredit($credit, $translator);
        $translatorRequired = $translatorRequired || $authorWithoutTranslator === null || $creditWithoutTranslator === null;
        $author = $authorWithoutTranslator ?: $author;
        $credit = $creditWithoutTranslator ?? $credit;
    }
    if (mb_strtolower($credit) === mb_strtolower($author)) {
        $credit = '';
    }
    $scene = webTopicFor($quote, null);
    if (!in_array($scene, LIBRARY_TOPICS, true)) {
        throw new RuntimeException('The quote has no supported category scene.');
    }
    return [
        'id' => $quoteId, 'text' => webQuoteDisplayText($quote['exact_text']), 'author' => $author,
        'authorRequired' => $authorRequired, 'credits' => $credit === '' ? [] : [$credit],
        'translator' => $translator, 'translatorRequired' => $translatorRequired,
        'source' => implode(' · ', array_filter([$source['title'] ?? '', $source['date'] ?? ''])),
        'details' => trim($source['citation']['locator'] ?? ''),
        'scene' => LIBRARY_PATH . '/scenes/' . $scene . '.webp',
    ];
}

function webAttributedText(array $quote): string
{
    $text = webQuoteDisplayText($quote['exact_text']) . PHP_EOL . '— ' . $quote['author'];
    if (!empty($quote['research'])) {
        return $text . ' (Attribution pending review)';
    }
    return $text . ', ' . $quote['work']
        . ($quote['translator'] ? ' (translated by ' . $quote['translator'] . ')' : '');
}
