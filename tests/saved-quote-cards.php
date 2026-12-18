<?php
declare(strict_types=1);

ini_set('zend.exception_ignore_args', '1');
// Use an isolated migrated Quotes app at localhost. The fixture JSON supplies a
// loopback origin, invalidMediaOrigin on the same fixture with a broken media root,
// a private importedFontId owned by pro, and credentials for pro, anotherPro, and plus.
$file = getenv('QUOTES_TEST_CARD_FIXTURE') ?: '';
if (PHP_SAPI !== 'cli' || !is_file($file)) {
    throw new RuntimeException('Set QUOTES_TEST_CARD_FIXTURE to an isolated Quote Card fixture JSON file.');
}
$fixture = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
$origin = $fixture['origin'] ?? '';
$invalidMediaOrigin = $fixture['invalidMediaOrigin'] ?? '';
if (!preg_match('~\Ahttp://localhost:[0-9]{4,5}\z~D', $origin)
    || !preg_match('~\Ahttp://localhost:[0-9]{4,5}\z~D', $invalidMediaOrigin) || $invalidMediaOrigin === $origin) {
    throw new RuntimeException('The Quote Card HTTP test requires a loopback-only fixture.');
}

function expectCard(mixed $actual, mixed $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("$label did not match.");
    }
}

function cardHttp(string $origin, string $path, ?string $data = null, array $headers = [],
    ?string $jar = null, string $method = 'POST'): array
{
    $curl = curl_init($origin . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
    if ($jar !== null) {
        curl_setopt_array($curl, [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar]);
    }
    if ($data !== null) {
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_POSTFIELDS => $data]);
    }
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    unset($curl);
    return [$status, (string) $body];
}

function cardCsrf(string $body): string
{
    if (preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $body, $match) !== 1) {
        throw new RuntimeException('Fixture page has no CSRF token.');
    }
    return $match[1];
}

$jars = [];
try {
    $sessions = [];
    foreach (['pro', 'anotherPro', 'plus'] as $role) {
        $jar = tempnam(sys_get_temp_dir(), 'quote-cards-cookie-');
        $jars[] = $jar;
        [$status, $pricing] = cardHttp($origin, '/pricing/', jar: $jar);
        expectCard($status, 200, 'Pricing bootstrap');
        [$status] = cardHttp($origin, '/?action=login', http_build_query($fixture[$role]),
            ['X-CSRF-Token: ' . cardCsrf($pricing)], $jar);
        expectCard($status, 200, "$role sign-in");
        [$status, $pricing] = cardHttp($origin, '/pricing/', jar: $jar);
        expectCard($status, 200, 'Signed-in session bootstrap');
        $sessions[$role] = [$jar, cardCsrf($pricing)];
    }
    $endpoint = '/?action=customer-quote-cards';
    $get = static function (string $role, string $query, int $expected) use ($origin, $endpoint, $sessions): array {
        [$status, $body] = cardHttp($origin, $endpoint . $query, jar: $sessions[$role][0]);
        expectCard($status, $expected, "GET $query by $role");
        return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    };
    $post = static function (string $role, array $payload, int $expected, bool $csrf = true) use ($origin, $endpoint, $sessions): array {
        [$jar, $token] = $sessions[$role];
        $headers = $csrf ? ['Content-Type: application/json', 'X-CSRF-Token: ' . $token] : ['Content-Type: application/json'];
        [$status, $body] = cardHttp($origin, $endpoint, json_encode($payload, JSON_THROW_ON_ERROR), $headers, $jar);
        expectCard($status, $expected, $payload['intent'] . " by $role");
        return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    };
    [$status] = cardHttp($origin, $endpoint . '&quote_id=779');
    expectCard($status, 401, 'Guest gate');
    $get('plus', '&quote_id=779', 403);
    $get('pro', '&quote_id=779', 200);
    $get('pro', '&quote_id=1', 404);

    [$jar, $token] = $sessions['pro'];
    $image = imagecreatetruecolor(24, 24);
    ob_start();
    imagepng($image);
    $png = ob_get_clean();
    [$status, $body] = cardHttp($origin, '/?action=customer-image-add&kind=background', $png,
        ['Content-Type: image/png', 'X-CSRF-Token: ' . $token, 'X-Image-Name: quote-card-fixture.png'], $jar, 'PUT');
    expectCard($status, 201, 'Private background upload');
    $imageId = (string) json_decode($body, true, flags: JSON_THROW_ON_ERROR)['image']['id'];

    $design = [
        'schemaVersion'=>1, 'backgroundId'=>$imageId, 'iconMode'=>'none', 'iconId'=>null,
        'quoteFontId'=>null, 'attributionFontId'=>null, 'quoteFontPreset'=>'lora', 'attributionFontPreset'=>'inter',
        'size'=>'custom', 'width'=>1000, 'height'=>2000, 'align'=>'right', 'position'=>'bottom',
        'cropX'=>12, 'cropY'=>38, 'shade'=>75, 'reserveSide'=>'left', 'reservePercent'=>45,
        'showReserveGuide'=>false, 'effect'=>'outline', 'brand'=>'Example', 'brandPosition'=>'top-right',
        'author'=>true, 'translator'=>false, 'source'=>true, 'details'=>false,
    ];
    $create = ['intent'=>'create', 'quoteId'=>'779', 'name'=>'Test design', 'design'=>$design];
    $post('plus', $create, 403);
    $post('pro', $create, 403, false);
    $post('anotherPro', $create, 422);
    $post('pro', array_replace($create, ['design' => $design + ['png'=>'data:image/png;base64,invalid']]), 422);
    $post('pro', array_replace($create, ['design' => array_replace($design, ['shade'=>86])]), 422);
    $card = $post('pro', $create, 201)['card'];
    $id = $card['id'];
    expectCard($card['cardType'], 'image', 'Existing image settings still use the Image editor');
    $video = [
        'size'=>'1920x1080', 'duration'=>'custom', 'customDuration'=>75, 'clipId'=>null,
        'fit'=>'fit', 'x'=>23, 'y'=>65, 'volume'=>34, 'loopTransition'=>'crossfade',
        'showAudiograph'=>true, 'audiographStyle'=>'neon', 'audiographLocation'=>'top', 'audiographPosition'=>'right',
        'audioTracks'=>[],
    ];
    $videoDesign = array_replace($design, ['cardType'=>'video', 'width'=>1920, 'height'=>1080, 'video'=>$video]);
    $videoCreate = array_replace($create, ['name'=>'Video design', 'design'=>$videoDesign]);
    $videoCard = $post('pro', $videoCreate, 201)['card'];
    expectCard($videoCard['cardType'], 'video', 'Video library metadata');
    expectCard($get('pro', '&id=' . $videoCard['id'], 200)['card']['design']['video'] == $video, true, 'Video settings round trip');
    $videoDesign['video']['clipId'] = $imageId;
    $post('pro', array_replace($videoCreate, ['design'=>$videoDesign]), 422);
    $videoDesign['video']['clipId'] = null;
    $videoDesign['video']['audioTracks'] = [['id'=>'9223372036854775807', 'startAt'=>1.5, 'volume'=>80]];
    $post('pro', array_replace($videoCreate, ['design'=>$videoDesign]), 422);
    $post('pro', ['intent'=>'delete','id'=>$videoCard['id'],'version'=>1], 200);

    $print = ['size'=>'custom', 'orientation'=>'landscape', 'width'=>16, 'height'=>3.25];
    $printDesign = array_replace($design, ['cardType'=>'print', 'width'=>4800, 'height'=>975, 'print'=>$print]);
    $printCreate = array_replace($create, ['name'=>'Print design', 'design'=>$printDesign]);
    $printCard = $post('pro', $printCreate, 201)['card'];
    expectCard($printCard['cardType'], 'print', 'Print library metadata');
    expectCard($get('pro', '&id=' . $printCard['id'], 200)['card']['design']['print'] == $print, true, 'Print settings round trip');
    $post('pro', array_replace($printCreate, ['design'=>array_replace($printDesign, ['height'=>974])]), 422);
    $post('pro', ['intent'=>'delete','id'=>$printCard['id'],'version'=>1], 200);

    $loaded = $get('pro', '&id=' . $id, 200)['card'];
    expectCard($loaded == $card, true, 'Exact normalized design round trip');
    $roundTrip = $loaded['design'];
    ksort($roundTrip);
    ksort($design);
    expectCard($roundTrip, $design, 'All editor settings persisted');
    expectCard($loaded['preview']['backgroundThumbnailUrl'], '/?action=customer-image-file&id=' . $imageId . '&thumbnail=1', 'Private preview link');


    [$status, $body] = cardHttp($invalidMediaOrigin, $endpoint . '&id=' . $id, jar: $jar);
    expectCard($status, 500, 'Broken media configuration fails load');
    expectCard(isset(json_decode($body, true)['card']), false, 'Broken storage is not a successful missing-asset load');
    [$status] = cardHttp($invalidMediaOrigin, $endpoint . '&quote_id=779', jar: $jar);
    expectCard($status, 500, 'Broken media configuration fails list');
    [$status] = cardHttp($invalidMediaOrigin, $endpoint, json_encode($create, JSON_THROW_ON_ERROR),
        ['Content-Type: application/json', 'X-CSRF-Token: ' . $token], $jar);
    expectCard($status, 500, 'Broken media configuration fails save');

    $get('anotherPro', '&id=' . $id, 404);
    expectCard($get('anotherPro', '&quote_id=779', 200)['cards'], [], 'Cross-account empty list');
    $update = ['intent'=>'update','id'=>$id,'version'=>1,'name'=>'Updated','design'=>$design];
    $duplicate = ['intent'=>'duplicate','id'=>$id,'name'=>'Second design'];
    $delete = ['intent'=>'delete','id'=>$id,'version'=>1];
    foreach ([$update,$duplicate,$delete] as $operation) {
        $post('anotherPro', $operation, 404);
    }
    $post('pro', $update, 200);
    $post('pro', $update, 409);
    $post('pro', $delete, 409);

    [$status] = cardHttp($origin, '/?action=customer-image-delete', http_build_query(['id'=>$imageId]),
        ['X-CSRF-Token: ' . $token], $jar);
    expectCard($status, 200, 'Original media can be removed independently');
    $missing = $get('pro', '&id=' . $id, 200)['card'];
    expectCard($missing['unavailableAssets'], ['backgroundId'], 'Deleted media is flagged');
    expectCard($missing['preview']['backgroundThumbnailUrl'], null, 'No preview route for deleted background');
    expectCard($missing['design']['backgroundId'], $imageId, 'Original reference survives deletion');
    $post('pro', array_replace($update, ['version'=>2]), 200);
    $copy = $post('pro', $duplicate, 201)['card'];
    expectCard($copy['design']['backgroundId'], $imageId, 'Duplicate preserves missing asset reference');
    $list = $get('pro', '&quote_id=779', 200)['cards'];
    expectCard(array_column($list, 'id'), [$copy['id'], $id], 'Multiple named cards in stable order');
    expectCard(isset($list[0]['design']), false, 'List emits metadata without the full design');

    $fontDesign = array_replace($design, ['backgroundId'=>null, 'quoteFontId'=>(string) $fixture['importedFontId']]);
    $fontCreate = ['intent'=>'create','quoteId'=>'848','name'=>'Imported font design','design'=>$fontDesign];
    $post('anotherPro', $fontCreate, 422);
    $fontCard = $post('pro', $fontCreate, 201)['card'];
    $fontLoaded = $get('pro', '&id=' . $fontCard['id'], 200)['card'];
    expectCard($fontLoaded['design']['quoteFontId'], $fontDesign['quoteFontId'], 'Imported font ID round trip');
    expectCard($fontLoaded['design']['attributionFontPreset'], 'inter', 'Independent attribution preset');
    expectCard($fontLoaded['unavailableAssets'], [], 'Imported font is available');
    expectCard(array_column($get('pro', '&quote_id=848', 200)['cards'], 'id'), [$fontCard['id']], 'Quote filter is scoped');
    expectCard(array_column($get('pro', '', 200)['cards'], 'id'), [$fontCard['id'], $copy['id'], $id], 'My Library lists all owned cards');
    expectCard(array_column($get('pro', '&after=' . $fontCard['id'], 200)['cards'], 'id'), [$copy['id'], $id], 'Account cursor works across quotes');
    expectCard($get('anotherPro', '', 200)['cards'], [], 'Global list is account private');
    $post('pro', ['intent'=>'delete','id'=>$fontCard['id'],'version'=>1], 200);

    $replacement = array_replace($update, ['version'=>3, 'quoteId'=>'1']);
    $post('pro', $replacement, 404);
    $changed = $post('pro', array_replace($replacement, ['quoteId'=>'848']), 200)['card'];
    expectCard($changed['id'], $id, 'Replacement updates the same card');
    expectCard($changed['quoteId'], '848', 'Replacement quote persists');
    ksort($changed['design']);
    ksort($missing['design']);
    expectCard($changed['design'], $missing['design'], 'Replacement retains design settings');
    expectCard(array_column($get('pro', '&quote_id=779', 200)['cards'], 'id'), [$copy['id']], 'Original quote filter excludes changed card');
    expectCard(array_column($get('pro', '&quote_id=848', 200)['cards'], 'id'), [$id], 'New quote filter includes changed card');
    $post('pro', array_replace($delete, ['version'=>4]), 200);
    $post('pro', ['intent'=>'delete','id'=>$copy['id'],'version'=>1], 200);
    $get('pro', '&id=' . $id, 404);
    expectCard($get('pro', '&quote_id=779', 200)['cards'], [], 'Both test designs cleaned up');
    echo "Saved Quote Card HTTP checks passed.\n";
} finally {
    foreach ($jars as $jar) {
        unlink($jar);
    }
}
