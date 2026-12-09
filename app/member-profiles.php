<?php
declare(strict_types=1);

require_once __DIR__ . '/profile-images.php';

const MEMBER_HANDLE_PATTERN = '[A-Za-z0-9][A-Za-z0-9_-]{1,28}[A-Za-z0-9]';

function memberProfilePath(string $handle): string
{
    return '/@' . $handle;
}

function normalizedMemberHandle(array $data, bool $required): string
{
    $handle = strtolower(input($data, 'handle', 31));
    if (str_starts_with($handle, '@')) {
        $handle = substr($handle, 1);
        $required = true;
    }
    if (($handle !== '' || $required) && !preg_match('/\A' . MEMBER_HANDLE_PATTERN . '\z/D', $handle)) {
        throw new InputError('Use 3–30 letters, numbers, underscores or hyphens. Start and end with a letter or number.');
    }
    return $handle;
}

function memberHandleAvailable(int $userId, string $handle): bool
{
    return query('SELECT 1 FROM public_member_profiles WHERE handle = ? AND user_id <> ?',
        [$handle, $userId])->fetchColumn() === false;
}

function enabledMemberProfilePath(int $userId): ?string
{
    $handle = query('SELECT handle FROM public_member_profiles WHERE user_id = ? AND profile_enabled', [$userId])->fetchColumn();
    return is_string($handle) ? memberProfilePath($handle) : null;
}

function memberProfileSettings(int $userId): array
{
    $profile = query('SELECT handle, profile_enabled, bio, pinned_collection_id
        FROM public_member_profiles WHERE user_id = ?', [$userId])->fetch();
    $published = query('SELECT id, name AS title FROM customer_collections
        WHERE user_id = ? AND public_token IS NOT NULL ORDER BY name, id', [$userId])->fetchAll();
    $pinned = (int) ($profile['pinned_collection_id'] ?? 0);
    $handle = $profile['handle'] ?? null;
    return [
        'profile_enabled' => !empty($profile['profile_enabled']),
        'handle' => $handle,
        'bio' => $profile['bio'] ?? null,
        'pinned_collection_id' => in_array($pinned, array_map('intval', array_column($published, 'id')), true) ? $pinned : null,
        'published_collections' => $published,
        'profile_url' => $handle === null ? null : 'https://quotes.wizaya.com' . memberProfilePath($handle),
    ];
}

function saveMemberProfile(int $userId, array $data): void
{
    $enabled = input($data, 'profile_enabled', 1, true);
    $bio = input($data, 'bio', 280);
    $pin = input($data, 'pinned_collection_id', 19);
    $pin = $pin === '' ? null : positiveId($pin);
    if (!in_array($enabled, ['0', '1'], true)) {
        throw new InputError('Choose whether to enable your public profile.');
    }
    $handle = normalizedMemberHandle($data, $enabled === '1');
    try {
        transaction(static function () use ($userId, $enabled, $handle, $bio, $pin): void {
            if ($pin !== null && !query('SELECT id FROM customer_collections
                WHERE id = ? AND user_id = ? AND public_token IS NOT NULL FOR UPDATE', [$pin, $userId])->fetchColumn()) {
                throw new InputError('Choose a published collection you own.');
            }
            $exists = query('SELECT id FROM users WHERE id = ? AND active = TRUE FOR SHARE', [$userId])->fetchColumn();
            if ($exists === false) {
                throw new InputError('Sign in to continue.', 401);
            }
            // Reserve the member row separately so a duplicate handle can never select another member's row.
            query('INSERT INTO public_member_profiles (user_id) VALUES (?) ON DUPLICATE KEY UPDATE user_id = user_id', [$userId]);
            query('UPDATE public_member_profiles SET handle = ?, profile_enabled = ?, bio = ?, pinned_collection_id = ?
                WHERE user_id = ?', [$handle === '' ? null : $handle, (int) $enabled, $bio === '' ? null : $bio, $pin, $userId]);
        });
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
            throw new InputError('That handle is already in use.', 409);
        }
        throw $error;
    }
}

function publicMemberProfile(array $scope, string $handle, string $after, ?int $visitorId): array
{
    $member = query('SELECT p.handle, p.bio, p.pinned_collection_id, u.id, u.avatar_version,
            CASE WHEN LOWER(TRIM(u.full_name)) = LOWER(u.email) THEN NULL ELSE u.full_name END AS full_name
        FROM public_member_profiles p JOIN users u ON u.id = p.user_id AND u.active
        WHERE p.handle = ? AND p.profile_enabled', [$handle])->fetch();
    if (!$member) {
        throw new InputError('Member profile not found.', 404);
    }
    $ownerId = (int) $member['id'];
    $cardPage = publicCollectionPage($scope, memberProfilePath($member['handle']), $after, $visitorId, ownerId: $ownerId);
    $pin = isset($member['pinned_collection_id']) ? publicCollectionCards($scope, $visitorId,
        ownerId: $ownerId, collectionId: (int) $member['pinned_collection_id'], limit: 1)[0] ?? null : null;
    $avatar = $member['avatar_version'] === null ? null
        : memberProfilePath($member['handle']) . '/avatar/' . $member['avatar_version'] . '.webp';
    return ['display_name' => $member['full_name'] ?: '@' . $member['handle'], 'handle' => $member['handle'],
        'avatar_url' => $avatar, 'bio' => $member['bio'], 'pinned_collection' => $pin === null ? null : publicCollectionCard($pin),
        'collections' => $cardPage['cards'], 'next' => $cardPage['next'], 'is_owner' => $visitorId === $ownerId];
}

function servePublicMemberAvatar(string $handle, string $version, bool $head): never
{
    $image = profileImageColumns('u.avatar_webp', 'u.avatar');
    $avatar = profileImageRead(query("SELECT $image FROM users u JOIN public_member_profiles p ON p.user_id = u.id
        WHERE p.handle = ? AND p.profile_enabled AND u.active AND u.avatar_version = ?", [$handle, $version])->fetch());
    if (!is_string($avatar) || $avatar === '') {
        throw new InputError('Profile photo not found.', 404);
    }
    header('Content-Type: image/webp');
    if (!$head) {
        echo $avatar;
    }
    exit;
}
