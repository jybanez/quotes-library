<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
ini_set('zend.exception_ignore_args', '1');
require dirname(__DIR__) . '/app/common.php';
require dirname(__DIR__) . '/app/http.php';
require dirname(__DIR__) . '/app/customer-google.php';
require dirname(__DIR__) . '/app/public-library.php';

$path = getenv('QUOTES_TEST_PROFILE_IMAGES_FIXTURE');
$_SERVER['SERVER_PORT'] = 8263;
if (!$path || !is_file($path) || db()->query('SELECT DATABASE()')->fetchColumn() !== 'wizaya_quotes_qa_1599') {
    throw new RuntimeException('This test requires the disposable wizaya_quotes_qa_1599 database and fixture JSON.');
}
$fixture = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
$blobPort = 8261;
$dualWritePort = 8262;
$filePort = 8263;

function profileExpect(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
    echo "PASS $label\n";
}

function profileScan(string $mode, int $status, ?int $cap = null): array
{
    $command = [PHP_BINARY, dirname(__DIR__) . '/bin/profile-images.php', $mode, '--database=wizaya_quotes_qa_1599'];
    if ($cap !== null) {
        $command[] = '--max-writes=' . $cap;
    }
    $proc = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $json = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($proc) !== $status) {
        throw new RuntimeException("Unexpected $mode exit code.");
    }
    return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
}

function profileHttp(int $port, string $path, int $status, ?string $jar = null,
    array|string|null $fields = null, array $headers = [], bool $head = false): array
{
    $curl = curl_init("http://localhost:$port" . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_NOBODY => $head]);
    if ($jar !== null) {
        curl_setopt_array($curl, [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar]);
    }
    if ($fields !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $fields);
    }
    $body = curl_exec($curl);
    $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $type = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    unset($curl);
    if ($code !== $status || !is_string($body)) {
        throw new RuntimeException("Unexpected status for $path on fixture port $port, got $code expected $status.");
    }
    return [$body, $type];
}

function profileCsrf(string $html): string
{
    if (!preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $html, $match)) {
        throw new RuntimeException('Fixture CSRF token unavailable.');
    }
    return 'X-CSRF-Token: ' . $match[1];
}

function profileAvatarRow(int $id): array
{
    return query('SELECT avatar_webp, avatar_version, avatar_file_key, avatar_file_sha256, avatar_file_size
        FROM users WHERE id=?', [$id])->fetch();
}

function profileProveParity(array $report): void
{
    foreach ($report['tables'] as $table => $entry) {
        profileExpect($entry['legacy_count'] === $entry['verified_count'] && $entry['invalid'] === 0
            && $entry['legacy_manifest_sha256'] === $entry['file_manifest_sha256'], "$table byte and manifest parity");
    }
}

$jar = tempnam(sys_get_temp_dir(), 'profile-images-');
try {
    $author = '/library/author/' . $fixture['author'] . '/portrait';
    $secondAuthor = '/library/author/209/portrait';
    $initial = profileHttp($blobPort, $author . '?format=original', 200);
    $secondInitial = profileHttp($blobPort, $secondAuthor . '?format=original', 200);
    $avatar = profileAvatarRow(901);
    $publicAvatar = '/@fixture-pro/avatar/' . $avatar['avatar_version'] . '.webp';
    $reflection = '/library/quote/779/reflection-avatar/' . $fixture['reflection'] . '/';
    $reply = '/library/quote/779/reply-avatar/' . $fixture['reply'] . '/' . profileAvatarRow(903)['avatar_version'];
    $detail = '/library/collection/' . $fixture['collection'];

    profileExpect($initial[1] === 'image/png' && $secondInitial[1] === 'image/png', 'legacy original portrait MIME');
    profileExpect(profileHttp($blobPort, $publicAvatar, 200)[0] === $avatar['avatar_webp'], 'legacy public member avatar');
    profileHttp($filePort, '/?action=account-avatar', 401);
    $scan = profileScan('verify', 1);
    profileExpect($scan['tables']['users']['invalid'] === 2 && $scan['tables']['public_author_profiles']['invalid'] === 2,
        'verify detects four unbackfilled objects');
    $partial = profileScan('backfill', 0, 1);
    profileExpect($partial['partial'] && $partial['tables']['public_author_profiles']['written'] === 1, 'bounded first pass');
    $completed = profileScan('backfill', 0);
    profileExpect(array_sum(array_column($completed['tables'], 'written')) === 3, 'resume skips the already verified file');
    profileProveParity(profileScan('verify', 0));
    profileExpect(array_sum(array_column(profileScan('backfill', 0)['tables'], 'written')) === 0, 'verified replay writes no files');

    profileExpect(profileHttp($filePort, $author . '?format=original', 200) === $initial, 'exact original PNG after enabling file reads');
    $webp = profileHttp($filePort, $secondAuthor, 200);
    profileExpect($webp[1] === 'image/webp' && substr($webp[0], 8, 4) === 'WEBP', 'full WebP generated from original file');
    $thumb = profileHttp($filePort, $secondAuthor . '?size=thumb', 200);
    profileExpect($thumb[1] === 'image/webp' && $thumb === profileHttp($filePort, $secondAuthor . '?size=thumb', 200),
        'cached WebP thumbnail round trip');
    profileExpect(profileHttp($filePort, $author . '?format=original', 200, head: true) === ['', 'image/png'], 'portrait HEAD');
    profileExpect(profileHttp($filePort, $publicAvatar, 200)[0] === $avatar['avatar_webp'], 'existing member avatar from file');
    profileExpect(profileHttp($filePort, $reflection . $avatar['avatar_version'], 200)[0] === $avatar['avatar_webp'],
        'public reflection avatar from file');
    profileExpect(profileHttp($filePort, $reply, 200)[0] === profileAvatarRow(903)['avatar_webp'], 'public reply avatar from file');
    [$page] = profileHttp($filePort, $detail, 200);
    profileExpect(str_contains($page, 'Synthetic collection comment')
        && profileHttp($filePort, $publicAvatar, 200)[0] === $avatar['avatar_webp'],
        'public collection commenter uses the preserved public member avatar route');
    $canonical = webAuthorPath(121, 'Oscar Wilde');
    profileExpect(str_contains(profileHttp($filePort, $canonical, 200)[0], 'Synthetic rehearsal credit'), 'portrait credit preserved');

    [$pricing] = profileHttp($dualWritePort, '/pricing/', 200, $jar);
    profileHttp($dualWritePort, '/?action=login', 200, $jar, http_build_query($fixture['users'][901]), [profileCsrf($pricing)]);
    [$pricing] = profileHttp($dualWritePort, '/pricing/', 200, $jar);
    $csrf = profileCsrf($pricing);
    $imagePath = dirname($path) . '/replacement.png';
    $upload = ['full_name' => 'Rehearsal Account', 'avatar' => new CURLFile($imagePath, 'image/png')];
    profileHttp($dualWritePort, '/?action=account-update', 200, $jar, $upload, [$csrf]);
    $replaced = profileAvatarRow(901);
    profileExpect($replaced['avatar_version'] !== $avatar['avatar_version'] && $replaced['avatar_file_key'] !== $avatar['avatar_file_key'],
        'signed-in upload replaces blob and file reference during backfill');
    profileExpect(profileHttp($filePort, '/?action=account-avatar', 200, $jar)[0] === $replaced['avatar_webp'],
        'authenticated avatar reads replacement file');
    $newPublic = '/@fixture-pro/avatar/' . $replaced['avatar_version'] . '.webp';
    profileHttp($filePort, $publicAvatar, 404);
    profileHttp($filePort, $newPublic, 200);
    profileHttp($filePort, '/?action=account-update', 200, $jar, ['full_name' => 'Name only'], [$csrf]);
    profileExpect(profileAvatarRow(901) === $replaced, 'name-only edit retains avatar metadata');

    // Exercise the production Google import path with a synthetic provider response.
    $png = file_get_contents($imagePath);
    $fetch = static fn(): string => $png;
    quotesGoogleImportAvatar(902, 'https://lh3.googleusercontent.com/synthetic', $fetch);
    $google = profileAvatarRow(902);
    profileExpect($google['avatar_file_key'] !== null && $google['avatar_version'] === hash('sha256', $google['avatar_webp']),
        'Google importer commits verified WebP to both stores');
    $fetchedExisting = false;
    quotesGoogleImportAvatar(901, 'https://lh3.googleusercontent.com/synthetic', static function () use (&$fetchedExisting, $png): string {
        $fetchedExisting = true;
        return $png;
    });
    profileExpect(!$fetchedExisting && profileAvatarRow(901) === $replaced, 'Google import leaves a manually set avatar unchanged');

    [$key, $digest, $size] = profileImageStage($png);
    query("UPDATE public_author_profiles SET portrait=?,portrait_file_key=?,portrait_file_sha256=?,portrait_file_size=?
        WHERE author_id=209 AND country_code='PH'", [$png,$key,$digest,$size]);
    profileExpect(profileHttp($filePort, $secondAuthor . '?format=original', 200)[0] === $png
        && profileHttp($blobPort, $secondAuthor . '?format=original', 200)[0] === $png,
        'file-aware portrait replacement serves the same original in both modes');

    query("UPDATE public_author_profiles SET portrait=?, portrait_credit='Replacement credit' WHERE author_id=121 AND country_code='PH'", [$png]);
    profileExpect(query("SELECT portrait_file_key FROM public_author_profiles WHERE author_id=121 AND country_code='PH'")->fetchColumn() === null,
        'legacy portrait writer invalidates a stale file pointer');
    profileExpect(profileHttp($filePort, $author . '?format=original', 200)[0] === $png, 'compatible read catches legacy replacement');
    profileExpect(profileScan('verify', 1)['tables']['public_author_profiles']['invalid'] === 1, 'verify exposes the pending portrait');
    profileExpect(profileScan('backfill', 0)['tables']['public_author_profiles']['written'] === 1, 'rescan captures changed portrait');

    $avatarPath = customerMediaObjectPath(profileImageDisk()['root'], $replaced['avatar_file_key']);
    file_put_contents($avatarPath, str_repeat('x', $replaced['avatar_file_size']));
    profileHttp($filePort, $newPublic, 404);
    profileExpect(profileHttp($blobPort, $newPublic, 200)[0] === $replaced['avatar_webp'], 'rollback serves latest dual-written avatar');
    profileExpect(profileHttp($blobPort, $author . '?format=original', 200)[0] === $png, 'rollback serves latest portrait');
    profileExpect(profileScan('verify', 1)['tables']['users']['invalid'] === 1, 'verify catches same-length file corruption');
    profileExpect(profileScan('backfill', 0)['tables']['users']['written'] === 1, 'backfill repairs corrupted file from retained bytes');
    profileExpect(profileHttp($filePort, $newPublic, 200)[0] === $replaced['avatar_webp'], 'repaired file serves the same versioned URL');

    query('UPDATE public_member_profiles SET profile_enabled=FALSE WHERE user_id=901');
    profileHttp($filePort, $newPublic, 404);
    query('UPDATE public_member_profiles SET profile_enabled=TRUE WHERE user_id=901');
    query("UPDATE public_author_profiles SET portrait_expires_on=UTC_DATE()-INTERVAL 1 DAY WHERE author_id=121 AND country_code='PH'");
    profileHttp($filePort, $author . '?format=original', 404);
    query("UPDATE public_author_profiles SET portrait_expires_on=NULL WHERE author_id=121 AND country_code='PH'");
    $final = profileScan('verify', 0);
    profileProveParity($final);
    echo json_encode($final, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} finally {
    unlink($jar);
}
