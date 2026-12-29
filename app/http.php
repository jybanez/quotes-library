<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-registration.php';
require_once __DIR__ . '/member-profiles.php';
require_once __DIR__ . '/profile-images.php';
require_once __DIR__ . '/customer-remembered-sign-in.php';

function startQuotesSession(): void
{
    ini_set('session.use_strict_mode', '1');
    session_name('quotes_review');
    session_set_cookie_params(['path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function reply(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    echo jsonValue($data);
    exit;
}

function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function currentUser(): ?array
{
    $id = $_SESSION['user_id'] ?? null;
    $boundToken = $_SESSION['remembered_login_hash'] ?? null;
    $token = $id === null ? browserRememberedLoginHash() : $boundToken;
    if ($id === null && $token === null) {
        return null;
    }
    $columns = 'u.id, u.email, u.full_name, u.avatar_version, u.role, u.access_version,
        EXISTS (SELECT 1 FROM rights_reviewers rr WHERE rr.user_id = u.id) AS rights_authority';
    if ($token === null) {
        $user = query("SELECT $columns FROM users u WHERE u.active = TRUE AND u.id = ? AND u.access_version = ?",
            [$id, $_SESSION['access_version'] ?? 0])->fetch();
    } else {
        $account = $id === null ? '' : ' AND u.id = ?';
        $user = query("SELECT $columns FROM customer_remembered_logins remembered
            JOIN users u ON u.id = remembered.user_id AND u.access_version = remembered.access_version
                AND remembered.password_fingerprint = UNHEX(SHA2(u.password_hash, 256))
            WHERE remembered.token_hash = ? AND remembered.expires_at > UTC_TIMESTAMP()
                AND u.active = TRUE AND u.role = 'customer'$account",
            $id === null ? [$token] : [$token, $id])->fetch();
    }
    if (!$user) {
        unset($_SESSION['user_id'], $_SESSION['access_version'], $_SESSION['remembered_login_hash'], $_SESSION['authenticated_at']);
        if ($token !== null && $token === browserRememberedLoginHash()) {
            setRememberedLoginCookie('', 1);
        }
        return null;
    }
    if ($id === null) {
        setQuotesAuthenticatedSession((int) $user['id'], (int) $user['access_version'], $token);
    }
    return $user;
}

function login(array $data): void
{
    $email = normalizedEmail(input($data, 'email', 254, true));
    $password = inputPassword($data);
    $client = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    $user = transaction(function () use ($email, $password, $client): ?array {
        query('INSERT INTO login_attempts (client_hash, expires_at) VALUES (?, UTC_TIMESTAMP() + INTERVAL 15 MINUTE)
            ON DUPLICATE KEY UPDATE attempts = IF(expires_at <= UTC_TIMESTAMP(), 0, attempts),
                expires_at = IF(expires_at <= UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 15 MINUTE, expires_at)', [$client]);
        $tries = (int) query('SELECT attempts FROM login_attempts WHERE client_hash = ? FOR UPDATE', [$client])->fetchColumn();
        if ($tries >= 15) {
            throw new InputError('Too many sign-in attempts. Try again in 15 minutes.', 429);
        }
        $found = query('SELECT id, password_hash, access_version, role FROM users WHERE email = ? AND active = TRUE', [$email])->fetch();
        $valid = password_verify($password, $found['password_hash'] ?? '$2y$12$kdp.GqQEcq/fj2PSihjPQOjyiRuvuuqzOhDhvULWDDgRF7M8VbwVu');
        if (!$found || !$valid) {
            query('UPDATE login_attempts SET attempts = attempts + 1 WHERE client_hash = ?', [$client]);
            return null;
        }
        query('DELETE FROM login_attempts WHERE client_hash = ?', [$client]);
        return $found;
    });
    if (!$user) {
        throw new InputError('Email or password is incorrect.', 401);
    }
    startQuotesAuthenticatedSignIn((int) $user['id'], (int) $user['access_version'], $user['role'] === 'customer', $user['password_hash']);
}

function inputPassword(array $data, string $field = 'password'): string
{
    $password = $data[$field] ?? '';
    if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new InputError('Invalid password format.');
    }
    return $password;
}

function confirmedPassword(array $data, string $field = 'password'): string
{
    $password = inputPassword($data, $field);
    if (!mb_check_encoding($password, 'UTF-8') || mb_strlen($password) < 12) {
        throw new InputError('Use a password with at least 12 characters.');
    }
    if ($password !== ($data['confirm_password'] ?? null)) {
        throw new InputError('Passwords must match.');
    }
    return $password;
}

function registerCustomer(array $data): void
{
    $name = input($data, 'full_name', 150);
    $email = normalizedEmail(input($data, 'email', 254));
    if ($name === '') {
        throw new InputError('Enter your display name.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InputError('Enter a valid email address.');
    }
    $password = confirmedPassword($data);

    $plan = input($data, 'plan', 48);
    $country = commercePricingCountry($data['country'] ?? null);
    $destination = customerSignupPlan($plan)
        ? '/dashboard/?section=billing&plan=' . rawurlencode($plan) . ($country === '' ? '' : '&country=' . $country) : '/dashboard/';
    startRegistrationVerification($email, $name, $destination, $password);
}

function changeAccountPassword(int $id, array $data): void
{
    $current = inputPassword($data, 'current_password');
    $password = confirmedPassword($data, 'new_password');
    $hash = query('SELECT password_hash FROM users WHERE id = ? AND active = TRUE', [$id])->fetchColumn();
    if ($hash === false || !password_verify($current, $hash)) {
        throw new InputError('The current password is incorrect.');
    }
    $update = query('CALL change_quotes_account_password(?, ?, ?)', [$id, $hash, password_hash($password, PASSWORD_DEFAULT)]);
    $changed = (int) $update->fetchColumn();
    $update->closeCursor();
    if (!$changed) {
        throw new InputError('The account changed. Re-enter your current password and try again.', 409);
    }
}

function accountAvatar(?array $upload): ?string
{
    if ($upload === null || $upload['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 2 * 1024 * 1024 || !is_uploaded_file($upload['tmp_name'])) {
        throw new InputError('Choose a photo no larger than 2 MB.');
    }
    $bytes = file_get_contents($upload['tmp_name']);
    if ($bytes === false) {
        throw new InputError('The photo could not be read.');
    }
    return encodeAccountAvatar($bytes);
}

function encodeAccountAvatar(string $bytes): string
{
    $size = @getimagesizefromstring($bytes);
    if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
        || min($size[0], $size[1]) < 1 || $size[0] * $size[1] > 16_000_000) {
        throw new InputError('Choose a JPEG, PNG, or WebP photo under 16 megapixels.');
    }
    $image = @imagecreatefromstring($bytes);
    if (!$image) {
        throw new InputError('The photo could not be opened.');
    }
    if (max($size[0], $size[1]) > 512) {
        $scale = 512 / max($size[0], $size[1]);
        $image = imagescale($image, max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale)));
        if (!$image) {
            throw new RuntimeException('Could not resize the account photo.');
        }
    }
    if (!imageistruecolor($image) && !imagepalettetotruecolor($image)) {
        throw new RuntimeException('Could not convert the account photo.');
    }
    imagesavealpha($image, true);
    ob_start();
    try {
        $encoded = imagewebp($image, null, 85);
        $photo = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!$encoded || !$photo) {
        throw new RuntimeException('Could not encode the account photo.');
    }
    return $photo;
}

function dispatch(string $action, ?array $user): never
{
    $method = $_SERVER['REQUEST_METHOD'];
    $readActions = ['queue', 'candidate', 'references', 'batches', 'batch', 'publishing-options', 'publisher-preview',
        'catalog-list', 'catalog-artifact', 'catalog-feed', 'key-list', 'website-list', 'account-avatar', 'reflection-reports', 'collection-comment-reports',
        'quote-collection-list', 'customer-collection-bookmarks', 'quote-image-editor', 'customer-quote-cards',
        'customer-personal-quotes', 'personal-quote-review', 'customer-image-list', 'customer-image-file',
        'customer-music-list', 'customer-music-file', 'customer-media-storage', 'customer-media-files', 'account-public-profile',
        'customer-font-file', 'customer-font-google-catalog', 'customer-font-google-preview', 'account-public-handle-check'];
    $writeActions = ['login', 'register', 'logout', 'account-update', 'password-change', 'import-preview', 'import-commit', 'create', 'review', 'editorial', 'territory-rights',
        'catalog-create', 'catalog-revoke', 'key-create', 'key-revoke', 'website-publish', 'website-unlist', 'reflection-review', 'collection-comment-review', 'quote-collection-save',
        'customer-image-add', 'customer-image-delete', 'customer-music-add', 'customer-music-edit',
        'customer-font-add', 'customer-font-delete', 'customer-font-google-import',
        'billing-link', 'billing-live-portal', 'billing-invoice', 'billing-statement', 'billing-subscription'];
    if (!in_array($action, [...$readActions, ...$writeActions], true)) {
        throw new InputError('Unknown action.', 404);
    }
    $readWrite = in_array($action, ['account-public-profile', 'customer-collection-bookmarks', 'customer-quote-cards',
        'customer-personal-quotes', 'personal-quote-review'], true);
    $read = in_array($action, $readActions, true) && (!$readWrite || $method === 'GET');
    $allowedMethods = match (true) {
        $readWrite => ['GET', 'POST'],
        in_array($action, ['customer-music-file', 'customer-image-file'], true) => ['GET', 'HEAD'],
        $read => ['GET'],
        in_array($action, ['customer-image-add', 'customer-music-add', 'customer-font-add'], true) => ['PUT'],
        default => ['POST'],
    };
    if (!in_array($method, $allowedMethods, true)) {
        throw new InputError('Method not allowed.', 405);
    }
    if (!$read) {
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($provided) || !hash_equals(csrf(), $provided)) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
    }
    if ($action === 'login') {
        login($_POST);
        reply(['ok' => true]);
    }
    if ($action === 'register') {
        if ($user) {
            throw new InputError('Sign out before creating a new account.', 409);
        }
        registerCustomer($_POST);
        reply(['ok' => true], 202);
    }
    if ($action === 'logout') {
        forgetQuotesRememberedLogin();
        $_SESSION = [];
        session_regenerate_id(true);
        reply(['ok' => true]);
    }
    if (!$user) {
        throw new InputError('Sign in to continue.', 401);
    }
    if ($action === 'billing-live-portal') {
        if ($user['role'] !== 'customer') {
            throw new InputError('Billing link not found.', 404);
        }
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        session_write_close();
        reply(['url' => customerLiveBillingPortal((int) $user['id'])]);
    }
    if (in_array($action, ['billing-link', 'billing-invoice', 'billing-statement', 'billing-subscription'], true)) {
        if ($user['role'] !== 'customer') {
            throw new InputError('Billing link not found.', 404);
        }
        header('Referrer-Policy: no-referrer');
        if ($action === 'billing-subscription') {
            header('Cache-Control: private, no-store');
            reply(customerSandboxBillingAction((int) $user['id'], input($_POST, 'intent', 24, true), input($_POST, 'token', 64)));
        }
        if ($action === 'billing-link') {
            header('Cache-Control: private, no-store');
        }
        $transaction = input($_POST, 'transaction', 30);
        if ($action === 'billing-statement') {
            session_write_close();
            serveCustomerSandboxBillingStatement((int) $user['id'], $transaction);
        }
        if ($action === 'billing-invoice') {
            session_write_close();
            serveCustomerSandboxInvoice((int) $user['id'], $transaction);
        }
        reply(['url' => customerSandboxBillingLink((int) $user['id'], input($_POST, 'intent', 20, true), $transaction)]);
    }
    if (str_starts_with($action, 'customer-media-') || str_starts_with($action, 'customer-image-')
        || str_starts_with($action, 'customer-music-') || str_starts_with($action, 'customer-font-')) {
        if ($user['role'] !== 'customer') {
            throw new InputError('Account media requires a customer account.', 403);
        }
        $customerId = (int) $user['id'];
        header('Cache-Control: private, no-store');
        session_write_close();
        require_once __DIR__ . '/customer-fonts.php';
        if (str_starts_with($action, 'customer-font-google-')) {
            requireCustomerFontStorage($customerId);
            require_once __DIR__ . '/google-fonts.php';
        }
        match ($action) {
            'customer-media-storage' => reply(customerMediaOverview($customerId)),
            'customer-media-files' => reply(customerMediaFiles($customerId, $_GET)),
            'customer-image-list' => reply(customerImages($customerId)),
            'customer-image-file' => serveCustomerImage($customerId, positiveId($_GET['id'] ?? null), ($_GET['thumbnail'] ?? null) === '1', $method === 'HEAD'),
            'customer-image-add' => reply(addCustomerImage($customerId), 201),
            'customer-image-delete' => reply(deleteCustomerImage($customerId, positiveId($_POST['id'] ?? null))),
            'customer-music-list' => reply(customerMusic($customerId)),
            'customer-music-file' => serveCustomerTrack($customerId, positiveId($_GET['id'] ?? null), $method === 'HEAD'),
            'customer-music-add' => reply(addCustomerTrack($customerId), 201),
            'customer-music-edit' => reply(editCustomerTrackRequest($customerId, $_POST)),
            'customer-font-file' => serveCustomerFont($customerId, positiveId($_GET['id'] ?? null)),
            'customer-font-add' => reply(addCustomerFont($customerId), 201),
            'customer-font-delete' => reply(deleteCustomerFont($customerId, positiveId($_POST['id'] ?? null))),
            'customer-font-google-catalog' => reply(['families' => googleFontCatalog($customerId)]),
            'customer-font-google-preview' => serveGoogleFontPreview($_GET),
            'customer-font-google-import' => reply(importGoogleFont($customerId, $_POST), 201),
        };
    }
    if ($action === 'customer-collection-bookmarks') {
        require_once __DIR__ . '/customer-collection-bookmarks.php';
        customerCollectionBookmarksRequest($user, $method);
    }
    if ($action === 'customer-quote-cards') {
        require_once __DIR__ . '/customer-personal-quotes.php';
        require_once __DIR__ . '/customer-quote-cards.php';
        customerQuoteCardsRequest($user, $method);
    }
    if ($action === 'customer-personal-quotes' || $action === 'personal-quote-review') {
        header('Cache-Control: private, no-store');
        require_once __DIR__ . '/customer-personal-quotes.php';
        if ($action === 'personal-quote-review') {
            personalQuoteReviewRequest($user, $method);
        }
        customerPersonalQuotesRequest($user, $method);
    }
    if ($action === 'quote-image-editor') {
        if ($user['role'] !== 'customer' || !customerHasCapability((int) $user['id'], 'quote-images')) {
            throw new InputError('Downloading quote images requires the Pro plan.', 403);
        }
        require_once __DIR__ . '/customer-quote-cards.php';
        require_once __DIR__ . '/customer-personal-quotes.php';
        $customerId = (int) $user['id'];
        header('Cache-Control: private, no-store');
        if (isset($_GET['card_id'])) {
            $row = savedQuoteCardRow($customerId, savedQuoteCardId($_GET['card_id']));
            $snapshot = savedCardPersonalQuote($row);
            $editor = $snapshot !== null
                ? personalQuoteEditor($snapshot) + ['snapshotCardId' => (string) $row['id']]
                : transaction(static fn(): array => webQuoteImageEditor(customerActivityScope(), (int) $row['quote_id']));
        } elseif (isset($_GET['personal_quote_id'])) {
            $editor = personalQuoteEditor(personalQuoteSnapshot(personalQuoteRow($customerId, positiveId($_GET['personal_quote_id']))));
        } else {
            $id = positiveId($_GET['quote_id'] ?? null);
            $editor = transaction(static fn(): array => webQuoteImageEditor(customerActivityScope(), $id));
        }
        require_once __DIR__ . '/drive-music-import.php';
        require_once __DIR__ . '/customer-fonts.php';
        $editor['driveImageImport'] = driveMusicImportConfigForUser($user) !== null;
        $editor['fonts'] = customerFonts($customerId);
        $editor['socialSizes'] = QUOTE_CARD_SOCIAL_SIZES;
        reply($editor);
    }
    if ($action === 'quote-collection-list' || $action === 'quote-collection-save') {
        if ($user['role'] !== 'customer') {
            throw new InputError('Collections requires a customer account.', 403);
        }
        $customerId = (int) $user['id'];
        requireCustomerFeature($customerId, 'collections');
        $scope = customerActivityScope();
        if ($read) {
            reply(['collections' => quoteCollectionChoices($scope, $customerId, positiveId($_GET['quote_id'] ?? null))]);
        }
        $collectionId = array_key_exists('collection_id', $_POST) ? positiveId($_POST['collection_id']) : null;
        $saved = $_POST['saved'] ?? '1';
        if (!in_array($saved, ['0', '1'], true) || ($saved === '0' && $collectionId === null)) {
            throw new InputError('Choose a valid collection action.');
        }
        $quoteId = positiveId($_POST['quote_id'] ?? null);
        $collection = setLibraryQuoteMembership($scope, $customerId, $quoteId, $collectionId, $saved === '1');
        reply(['collection' => $collection, 'count' => quoteCollectionCount($customerId, $quoteId)]);
    }
    if (in_array($action, ['reflection-reports', 'reflection-review', 'collection-comment-reports', 'collection-comment-review'], true)) {
        if (!isReviewer($user)) {
            throw new InputError('Reviewer access is required.', 403);
        }
        if ($action === 'reflection-reports') {
            reply(pendingReflectionReports());
        }
        if ($action === 'collection-comment-reports') {
            reply(pendingCollectionCommentReports());
        }
        if ($action === 'collection-comment-review') {
            reviewCollectionCommentReport((int) $user['id'], $_POST);
        } else {
            reviewReflectionReport((int) $user['id'], $_POST);
        }
        reply(['ok' => true]);
    }
    if (in_array($action, ['account-public-profile', 'account-public-handle-check'], true)) {
        if ($user['role'] !== 'customer') {
            throw new InputError('Customer access is required.', 403);
        }
        if ($action === 'account-public-handle-check') {
            header('Cache-Control: private, no-store');
            $handle = normalizedMemberHandle($_GET, true);
            reply(['available' => memberHandleAvailable((int) $user['id'], $handle)]);
        }
        if ($method === 'POST') {
            saveMemberProfile((int) $user['id'], $_POST);
        }
        reply(memberProfileSettings((int) $user['id']));
    }
    if ($action === 'account-update') {
        $name = input($_POST, 'full_name', 150, true);
        $photo = accountAvatar($_FILES['avatar'] ?? null);
        $version = saveAccountProfileImage((int) $user['id'], $name, $photo);
        reply(['ok' => true, 'full_name' => $name, 'avatar_version' => $version ?? $user['avatar_version']]);
    }
    if ($action === 'account-avatar') {
        $image = profileImageColumns('avatar_webp', 'avatar');
        $photo = profileImageRead(query("SELECT $image FROM users WHERE id = ? AND active = TRUE", [(int) $user['id']])->fetch());
        if (!$photo) {
            throw new InputError('No account photo is available.', 404);
        }
        header('Content-Type: image/webp');
        echo $photo;
        exit;
    }
    if ($action === 'password-change') {
        changeAccountPassword((int) $user['id'], $_POST);
        reply(['ok' => true]);
    }
    if (in_array($action, ['key-list', 'key-create', 'key-revoke'], true)) {
        if ($user['role'] !== 'customer') {
            throw new InputError('Key management requires a customer account.', 403);
        }
        requireCustomerFeature((int) $user['id'], 'api-keys');
        switch ($action) {
            case 'key-list':
                reply(customerKeyList());
            case 'key-create':
                if (($_SESSION['authenticated_at'] ?? 0) < time() - QUOTES_FRESH_SIGN_IN_SECONDS) {
                    throw new InputError('Sign out and sign in again before creating an API key.', 403);
                }
                reply(createCustomerKey($_POST), 201);
            case 'key-revoke':
                revokeCustomerKey(positiveId($_POST['id'] ?? null));
                reply(['ok' => true]);
        }
    }
    if (in_array($action, ['website-list', 'website-publish', 'website-unlist'], true)) {
        if ($user['role'] !== 'publisher') {
            throw new InputError('Website publication requires a publisher account.', 403);
        }
        if ($action === 'website-list') {
            reply(websitePublicationOptions($_GET));
        }
        $result = changeWebsitePublication($action === 'website-publish' ? 'publish' : 'unlist', $_POST);
        reply($result, $result['reused'] ? 200 : 201);
    }
    if (in_array($action, ['publisher-preview', 'catalog-list', 'catalog-artifact', 'catalog-feed',
        'catalog-create', 'catalog-revoke'], true)) {
        if ($user['role'] !== 'publisher') {
            throw new InputError('This preview requires a publisher account.', 403);
        }
        switch ($action) {
            case 'publisher-preview':
                reply(publisherPreview($_GET));
            case 'catalog-list':
                reply(listCatalogReleases($_GET));
            case 'catalog-artifact':
                catalogArtifact($_GET);
            case 'catalog-feed':
                catalogRevocationFeed($_GET);
            case 'catalog-create':
                $release = createCatalogRelease($_POST);
                reply($release, $release['reused'] ? 200 : 201);
            case 'catalog-revoke':
                $event = recordCatalogRevocation($_POST);
                reply($event, $event['reused'] ? 200 : 201);
        }
    }
    if ($action === 'publishing-options' && ($user['role'] === 'publisher' || isReviewer($user))) {
        reply(publisherOptions());
    }
    if (!isReviewer($user)) {
        throw new InputError('This workflow requires a reviewer account.', 403);
    }
    if ($action === 'territory-rights' && !$user['rights_authority']) {
        throw new InputError('Territory rights decisions require an explicit rights grant.', 403);
    }
    switch ($action) {
        case 'editorial':
            saveEditorial(positiveId($_POST['id'] ?? null), $_POST);
            reply(['ok' => true]);
        case 'territory-rights':
            saveTerritoryRights(positiveId($_POST['id'] ?? null), $_POST);
            reply(['ok' => true]);
        case 'queue':
            reply(queue($_GET));
        case 'candidate':
            reply(candidate(positiveId($_GET['id'] ?? null)));
        case 'references':
            reply([
                'authors' => query('SELECT id, name AS label FROM authors ORDER BY name, id')->fetchAll(),
                'works' => query('SELECT id, title AS label FROM works ORDER BY title, id')->fetchAll(),
            ]);
        case 'batches':
            reply(['batches' => query('SELECT id, filename, category_id, imported, skipped, invalid, created_at
                FROM import_batches ORDER BY id DESC LIMIT 30')->fetchAll()]);
        case 'batch':
            $batch = query('SELECT * FROM import_batches WHERE id = ?', [positiveId($_GET['id'] ?? null)])->fetch();
            if (!$batch) {
                throw new InputError('Import report not found.', 404);
            }
            reply(['batch_id' => $batch['id'], 'filename' => $batch['filename'], 'category' => $batch['category_id'],
                'totals' => array_intersect_key($batch, array_flip(['imported', 'skipped', 'invalid'])),
                'rows' => json_decode($batch['row_report'], true, flags: JSON_THROW_ON_ERROR)]);
        case 'import-preview':
            $file = $_FILES['catalog'] ?? null;
            if (!$file || ($file['error'] ?? null) !== UPLOAD_ERR_OK || $file['size'] > MAX_CATALOG_BYTES) {
                throw new InputError('Upload a Markdown catalog under 512 KiB.');
            }
            $raw = file_get_contents($file['tmp_name'], false, null, 0, MAX_CATALOG_BYTES + 1);
            if ($raw === false) {
                throw new InputError('Could not read the uploaded file.');
            }
            $catalog = parseCatalog($file['name'], $raw);
            $nonce = bin2hex(random_bytes(16));
            $_SESSION['preview'] = ['nonce' => $nonce, 'catalog' => $catalog];
            reply(importReport($catalog, false) + ['nonce' => $nonce]);
        case 'import-commit':
            $nonce = input($_POST, 'nonce', 32, true);
            $preview = $_SESSION['preview'] ?? null;
            if (!$preview || !hash_equals($preview['nonce'], $nonce)) {
                throw new InputError('Upload the catalog again to get a current preview.', 409);
            }
            $catalog = $preview['catalog'];
            $result = commitCatalog($catalog);
            unset($_SESSION['preview']);
            reply($result);
        case 'create':
            reply(['id' => createCandidate($_POST)], 201);
        case 'review':
            $id = positiveId($_POST['id'] ?? null);
            if (input($_POST, 'review_mode', 20) === 'author_link') {
                reply(['ok' => true, 'changed' => saveAuthorAssociation($id, $_POST)]);
            }
            saveReview($id, $_POST);
            reply(['ok' => true]);
    }
}
