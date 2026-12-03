<?php
declare(strict_types=1);

const QUOTES_FEATURE_CAPABILITIES = [
    'collections' => 'Collections',
    'quote-images' => 'Custom quote images',
    'api-keys' => 'API access',
];

function adminFeatureLibraryPage(array $actor, string $method): array
{
    if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
        header('Allow: GET, HEAD, POST');
        throw new InputError('Method not allowed.', 405);
    }

    $path = '/dashboard/?section=admin-feature-library';
    $editor = input($_GET, 'editor', 12);
    $key = input($_GET, 'key', 48);
    $categoryKey = input($_GET, 'category', 48);
    if ($categoryKey !== '' && !adminFeatureLibraryKey($categoryKey)) {
        throw new InputError('Feature Library category not found.', 404);
    }
    $deleteType = match (true) {
        isset($_GET['delete-category']) => 'category',
        isset($_GET['delete-reference']) => 'reference',
        default => null,
    };
    if ($deleteType !== null) {
        if ($method !== 'POST') {
            header('Allow: POST');
            throw new InputError('Method not allowed.', 405);
        }
        adminDeleteFeatureItem($actor, $path, $categoryKey, $deleteType);
    }
    if (isset($_GET['reorder'])) {
        if ($method !== 'POST') {
            header('Allow: POST');
            throw new InputError('Method not allowed.', 405);
        }
        adminFeatureLibraryReorder($actor, $categoryKey);
    }
    $returnPath = $path . ($categoryKey === '' ? '' : '&category=' . rawurlencode($categoryKey));
    if (($editor !== '' && !in_array($editor, ['category', 'reference'], true))
        || ($key !== '' && ($editor === '' || !adminFeatureLibraryKey($key)))) {
        throw new InputError('Feature Library record not found.', 404);
    }
    $referenceFragment = $method === 'GET' && $editor === '' && adminModalRequest();
    $notice = null;
    if (!$referenceFragment) {
        $notice = $_SESSION['admin_feature_library_notice'] ?? null;
        unset($_SESSION['admin_feature_library_notice']);
    }
    $error = null;

    if ($method === 'POST') {
        try {
            adminVerifyForm();
            if ($editor === '') {
                throw new InputError('Choose a feature category or reference.');
            }
            $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0, 'max_range' => 4294967295]]);
            if ($version === false || ($key === '') !== ($version === 0)) {
                throw new InputError('This form has an invalid record version. Reload the library.');
            }
            $label = input($_POST, 'label', $editor === 'category' ? 100 : 160, true);
            $status = input($_POST, 'status', 7, true);
            if (!in_array($status, ['active', 'retired'], true)) {
                throw new InputError('Choose Active or Retired.');
            }
            $retire = $status === 'retired';
            $itemKey = $key !== '' ? $key : adminFeatureKey($label, $editor);
            $parameters = [(int) $actor['id'], (int) $actor['access_version'], $itemKey, $version, $label];
            if ($editor === 'category') {
                $sql = 'CALL quotes_admin_save_feature_category(?,?,?,?,?,?)';
                $parameters[] = (int) $retire;
            } else {
                $sql = 'CALL quotes_admin_save_feature_reference(?,?,?,?,?,?,?,?,?)';
                $category = input($_POST, 'category', 48, true);
                $capability = input($_POST, 'capability', 24);
                if (!adminFeatureLibraryKey($category)) {
                    throw new InputError('Choose an active category.');
                }
                if ($capability !== '' && !isset(QUOTES_FEATURE_CAPABILITIES[$capability])) {
                    throw new InputError('Choose a recognized capability.');
                }
                array_push($parameters, input($_POST, 'description', 1000), $category,
                    $capability === '' ? null : $capability, (int) $retire);
            }
            $outcome = transaction(static function () use ($sql, $parameters): string {
                $statement = query($sql, $parameters);
                $result = $statement->fetchColumn();
                $statement->closeCursor();
                return $result;
            });
            $_SESSION['admin_feature_library_notice'] = match ($outcome) {
                'saved' => ucfirst($editor) . ($retire ? ' retired.' : ' saved.'),
                'duplicate' => throw new InputError('That stable key is already in use.', 409),
                'stale' => throw new InputError('This record changed or was retired. Reload the library.', 409),
                'in_use' => throw new InputError('Move or retire the category’s active references first.', 409),
                'category' => throw new InputError('Choose an active category.'),
                'capability' => throw new InputError('Choose a recognized capability.'),
                'forbidden' => throw new InputError('Administrator access is required.', 403),
            };
            if (adminModalRequest()) {
                reply(['ok' => true, 'location' => $returnPath]);
            }
            header('Location: ' . $returnPath, true, 303);
            exit;
        } catch (InputError $exception) {
            if (adminModalRequest()) {
                reply(['error' => $exception->getMessage()], $exception->status);
            }
            http_response_code($exception->status);
            $error = $exception->getMessage();
        }
    }

    $featureCategories = query('SELECT category_key, label, display_order, version, retired_at
        FROM commerce_feature_categories ORDER BY retired_at IS NOT NULL, display_order, category_key')
        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $references = query('SELECT r.reference_key, r.category_key, r.label, r.description, r.capability,
        r.display_order, r.version, r.retired_at
        FROM commerce_feature_references r JOIN commerce_feature_categories c ON c.category_key=r.category_key
        ORDER BY r.retired_at IS NOT NULL, c.display_order, c.category_key, r.display_order, r.reference_key')
        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $selected = null;
    if ($key !== '') {
        $selected = ($editor === 'category' ? $featureCategories : $references)[$key] ?? null;
        if ($selected === null) {
            throw new InputError('Feature Library record not found.', 404);
        }
    }

    if ($categoryKey === '') {
        $categoryKey = $selected['category_key'] ?? ($editor === 'category' && $key !== '' ? $key : array_key_first($featureCategories)) ?? '';
    } elseif (!isset($featureCategories[$categoryKey])) {
        throw new InputError('Feature Library category not found.', 404);
    }
    $adminPage = compact('path', 'editor', 'key', 'categoryKey', 'featureCategories', 'references', 'selected', 'notice', 'error');
    if ($referenceFragment) {
        ob_start();
        require __DIR__ . '/views/admin-feature-library.php';
        reply(['category' => $categoryKey, 'url' => $selectedPath, 'references' => ob_get_clean()]);
    }
    return $adminPage;
}

function adminDeleteFeatureItem(array $actor, string $path, string $category, string $type): never
{
    adminVerifyForm();
    $key = input($_GET, 'delete-' . $type, 48, true);
    $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
    if (!adminFeatureLibraryKey($key) || $version === false) {
        throw new InputError("Choose a retired $type and its current version.");
    }
    $sql = match ($type) {
        'category' => 'CALL quotes_admin_delete_feature_category(?,?,?,?)',
        'reference' => 'CALL quotes_admin_delete_feature_reference(?,?,?,?)',
    };
    $result = transaction(static function () use ($actor, $key, $version, $sql): string {
        $statement = query($sql,
            [(int) $actor['id'], (int) $actor['access_version'], $key, $version]);
        $outcome = $statement->fetchColumn();
        $statement->closeCursor();
        return $outcome;
    });
    match ($result) {
        'deleted' => null,
        'stale' => throw new InputError("This $type changed or was removed. Reload the library and try again.", 409),
        'active' => throw new InputError("Retire the $type before deleting it.", 409),
        'referenced' => throw new InputError($type === 'category'
            ? 'This category has linked feature references, including history. Those links must be preserved.'
            : 'This feature reference has dependent records. Its assignments and history must be preserved.', 409),
        'reference_policy' => throw new InputError('Reference deletion is unavailable because the database allows cascading changes.', 409),
        'forbidden' => throw new InputError('Administrator access is required.', 403),
    };
    $_SESSION['admin_feature_library_notice'] = ucfirst($type) . ' deleted.';
    $location = $path . ($category === '' || ($type === 'category' && $category === $key) ? '' : '&category=' . rawurlencode($category));
    reply(['ok' => true, 'location' => $location]);
}

function adminFeatureKey(string $label, string $prefix): string
{
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label);
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii === false ? $label : $ascii)), '-');
    if ($slug === '') {
        return $prefix . '-' . substr(hash('sha256', $label), 0, 12);
    }
    if (strlen($slug) < 2 || !ctype_alpha($slug[0])) {
        $slug = $prefix . '-' . $slug;
    }
    return rtrim(substr($slug, 0, 48), '-');
}

function adminFeatureLibraryReorder(array $actor, string $category): never
{
    adminVerifyForm();
    $scope = input($_GET, 'reorder', 12);
    if (!in_array($scope, ['categories', 'references'], true) || ($scope === 'references' && $category === '')) {
        throw new InputError('Choose a Feature Library list.');
    }
    $items = json_decode(input($_POST, 'items', 7000000, true), true);
    if (!is_array($items) || !array_is_list($items) || !$items || count($items) > 65535) {
        throw new InputError('Submit a valid complete list.');
    }
    $ordered = [];
    foreach ($items as $item) {
        $key = $item['key'] ?? null;
        $version = $item['version'] ?? null;
        if (!is_string($key) || !adminFeatureLibraryKey($key) || isset($ordered[$key])
            || !is_int($version) || $version < 1 || $version >= 4294967295) {
            throw new InputError('Submit each current row once with its version.');
        }
        $ordered[$key] = ['key' => $key, 'version' => $version];
    }
    $result = transaction(static function () use ($actor, $scope, $category, $ordered): string {
        $statement = query('CALL quotes_admin_reorder_features(?,?,?,?)', [
            (int) $actor['id'], (int) $actor['access_version'], $scope === 'references' ? $category : null,
            jsonValue(array_values($ordered)),
        ]);
        $result = $statement->fetchColumn();
        $statement->closeCursor();
        return $result;
    });
    match ($result) {
        'saved' => reply(['ok' => true]),
        'stale' => throw new InputError('The list changed. Reload before reordering again.', 409),
        'forbidden' => throw new InputError('Administrator access is required.', 403),
        default => throw new InputError('Submit a valid complete list.'),
    };
}
