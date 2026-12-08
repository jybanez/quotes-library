<?php
declare(strict_types=1);

ini_set('zend.exception_ignore_args', '1');
// Use a disposable migrated Quotes app with Free, Plus and Pro customer sessions.
// The fixture JSON supplies a loopback origin, credentials keyed by those three
// plan names, a published Pro collection (id and token), 12 additional Pro tokens,
// and plusToken for a published Plus collection.
$file = getenv('QUOTES_TEST_BOOKMARK_FIXTURE') ?: '';
if (PHP_SAPI !== 'cli' || !is_file($file)) {
    throw new RuntimeException('Set QUOTES_TEST_BOOKMARK_FIXTURE to an isolated bookmark fixture JSON file.');
}
$fixture = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
$origin = $fixture['origin'] ?? '';
if (!preg_match('~\Ahttp://localhost:[0-9]{4,5}\z~D', $origin)) {
    throw new RuntimeException('The bookmark HTTP test requires a loopback-only fixture.');
}

function expectBookmark(mixed $actual, mixed $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("$label did not match.");
    }
}

function bookmarkHttp(string $origin, string $path, int $expectedStatus, ?string $jar = null,
    array|string|null $body = null, array $headers = [], string $method = 'POST'): array
{
    $curl = curl_init($origin . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
    if ($jar !== null) {
        curl_setopt_array($curl, [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar]);
    }
    if ($body !== null) {
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_POSTFIELDS => is_array($body) ? http_build_query($body) : $body]);
    }
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $contentType = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    unset($curl);
    expectBookmark($status, $expectedStatus, "$path (HTTP $status, expected $expectedStatus)");
    return ['body' => $body, 'json' => str_contains($contentType, 'application/json')
        ? json_decode($body, true, flags: JSON_THROW_ON_ERROR) : null];
}

function bookmarkCsrf(string $body): string
{
    if (!preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $body, $match)) {
        throw new RuntimeException('Fixture page has no CSRF token.');
    }
    return $match[1];
}

$jars = [];
try {
    $sessionTokens = [];
    foreach (['free', 'plus', 'pro', 'guest'] as $role) {
        $jars[$role] = $jar = tempnam(sys_get_temp_dir(), 'collection-bookmarks-');
        $pricing = bookmarkHttp($origin, '/pricing/', 200, $jar)['body'];
        if ($role !== 'guest') {
            bookmarkHttp($origin, '/?action=login', 200, $jar, $fixture[$role], ['X-CSRF-Token: ' . bookmarkCsrf($pricing)]);
            $pricing = bookmarkHttp($origin, '/pricing/', 200, $jar)['body'];
        }
        $sessionTokens[$role] = bookmarkCsrf($pricing);
    }
    $endpoint = '/?action=customer-collection-bookmarks';
    $token = $fixture['collection']['token'];
    $publicPath = '/library/collection/' . $token;
    $collectionId = $fixture['collection']['id'];
    $ownerPath = '/dashboard/?section=collections&collection=' . $collectionId;
    $get = static fn(string $role, string $query = '', int $status = 200): array =>
        bookmarkHttp($origin, $endpoint . $query, $status, $jars[$role])['json'];
    $post = static fn(string $role, array $payload, int $status = 200, bool $csrf = true): array =>
        bookmarkHttp($origin, $endpoint, $status, $jars[$role], $payload,
            $csrf ? ['X-CSRF-Token: ' . $sessionTokens[$role]] : [])['json'];
    $add = ['intent' => 'add', 'token' => $token];
    $ownerForm = static fn(string $intent, array $fields = []): array =>
        bookmarkHttp($origin, $ownerPath, 200, $jars['pro'],
            ['intent' => $intent, 'csrf' => $sessionTokens['pro']] + $fields, ['Accept: application/json'])['json'];

    $get('guest', '', 401);
    $post('guest', $add, 401);
    $post('free', $add, 403, false);
    $post('pro', $add, 404);
    $post('free', ['intent' => 'add', 'token' => 'bad'], 422);
    $get('free', '&after=0', 422);

    $saved = $post('free', $add);
    expectBookmark($saved['bookmarked'], true, 'Free shown bookmarked');
    expectBookmark($post('free', $add), $saved, 'Repeat add returns the same bookmark');
    expectBookmark($get('plus')['bookmarks'], [], 'Other account cannot read bookmark');
    $other = $post('plus', $add);
    if ($other['id'] === $saved['id']) {
        throw new RuntimeException('Accounts unexpectedly share a bookmark row.');
    }
    expectBookmark($post('plus', ['intent' => 'remove', 'id' => $saved['id']]), ['bookmarked' => false, 'id' => null],
        'Foreign remove has an idempotent response');
    expectBookmark($get('free')['bookmarks'][0]['id'], $saved['id'], 'Foreign remove leaves the original');
    expectBookmark($get('plus')['bookmarks'][0]['id'], $other['id'], 'Foreign remove leaves the caller’s own bookmark');
    $proBookmark = $post('pro', ['intent' => 'add', 'token' => $fixture['plusToken']]);
    expectBookmark($get('pro')['bookmarks'][0]['id'], $proBookmark['id'], 'Pro can save and list another member’s collection');
    $post('pro', ['intent' => 'remove', 'id' => $proBookmark['id']]);

    $image = imagecreatetruecolor(24, 24);
    ob_start();
    imagepng($image);
    $png = ob_get_clean();
    $cover = bookmarkHttp($origin, '/?action=customer-image-add&kind=background', 201, $jars['pro'], $png,
        ['Content-Type: image/png', 'X-Image-Name: bookmark-cover-fixture.png', 'X-CSRF-Token: ' . $sessionTokens['pro']],
        'PUT')['json']['image'];
    $ownerForm('cover', ['image_id' => $cover['id']]);
    $visible = $get('free')['bookmarks'][0];
    expectBookmark($visible['available'], true, 'Published bookmark availability');
    expectBookmark($visible['url'], $publicPath, 'Original public URL');
    expectBookmark($visible['title'], 'Published Fixture Collection', 'Current public title');
    expectBookmark($visible['count'], 1, 'Visible quote count');
    expectBookmark($visible['owner_url'], '/@fixture-pro', 'Public owner attribution link');
    expectBookmark($visible['cover_url'], $publicPath . '/cover/' . $cover['id'], 'Public collection cover URL');
    bookmarkHttp($origin, $visible['cover_url'], 200, $jars['free']);
    foreach ($fixture['additionalTokens'] as $extraToken) {
        $post('free', ['intent' => 'add', 'token' => $extraToken]);
    }
    $first = $get('free');
    expectBookmark(count($first['bookmarks']), 12, 'Bounded first page');
    expectBookmark($get('free', '&after=' . $first['next']), ['bookmarks' => [$visible], 'next' => null], 'Account cursor');

    $directory = bookmarkHttp($origin, '/collections/', 200, $jars['free'], headers: ['Accept: application/json'])['json'];
    $cards = $directory['recent'] ?? [];
    if (!$cards || !in_array(true, array_column($cards, 'bookmarked'), true)) {
        throw new RuntimeException('Signed-in directory cards did not include bookmark state.');
    }
    bookmarkHttp($origin, $publicPath, 200, $jars['free']);
    bookmarkHttp($origin, $publicPath . '/play', 200, $jars['free']);
    bookmarkHttp($origin, '/library/collection-player/' . $collectionId, 403, $jars['free']);
    bookmarkHttp($origin, '/library/collection-player/' . $collectionId, 404, $jars['plus']);
    bookmarkHttp($origin, '/library/collection-player/' . $collectionId, 200, $jars['pro']);
    bookmarkHttp($origin, $ownerPath, 404, $jars['plus']);
    bookmarkHttp($origin, '/dashboard/?section=collections', 403, $jars['free'],
        ['intent' => 'create', 'csrf' => $sessionTokens['free']]);

    $ownerForm('revoke');
    $ownerForm('rename', ['name' => 'Private fixture title']);
    $unavailable = $get('free', '&after=' . $first['next'])['bookmarks'][0];
    expectBookmark($unavailable, ['id' => $saved['id'], 'available' => false], 'Unpublished bookmark has no metadata');
    expectBookmark($get('plus')['bookmarks'], [['id' => $other['id'], 'available' => false]], 'Plus sees only an unavailable bookmark');
    $post('plus', $add, 404);
    bookmarkHttp($origin, $publicPath, 404, $jars['free']);
    bookmarkHttp($origin, $publicPath . '/play', 404, $jars['free']);
    bookmarkHttp($origin, $visible['cover_url'], 404, $jars['free']);
    expectBookmark($post('free', ['intent' => 'remove', 'id' => $saved['id']]),
        $post('free', ['intent' => 'remove', 'id' => $saved['id']]), 'Repeated removal');
    expectBookmark($get('free', '&after=' . $first['next'])['bookmarks'], [], 'Unavailable bookmark can be removed');
    $republished = $ownerForm('publish')['public_url'] ?? null;
    if (!is_string($republished) || !preg_match('~/library/collection/[a-f0-9]{48}$~D', $republished)
        || str_ends_with($republished, $token)) {
        throw new RuntimeException('Republish did not return a public URL.');
    }
    expectBookmark($get('plus')['bookmarks'][0]['url'], parse_url($republished, PHP_URL_PATH), 'Bookmark follows republished collection');
    $newToken = basename($republished);
    $post('plus', ['intent' => 'remove', 'token' => $newToken]);
    expectBookmark($get('plus')['bookmarks'], [], 'Remove via current public token');
    foreach ($fixture['additionalTokens'] as $extraToken) {
        $post('free', ['intent' => 'remove', 'token' => $extraToken]);
    }
    expectBookmark($get('free')['bookmarks'], [], 'Fixture bookmark cleanup');
    bookmarkHttp($origin, '/?action=customer-image-delete', 200, $jars['pro'], ['id' => $cover['id']],
        ['X-CSRF-Token: ' . $sessionTokens['pro']]);
    echo "Collection bookmark HTTP fixture passed.\n";
} finally {
    foreach ($jars as $jar) {
        unlink($jar);
    }
}
