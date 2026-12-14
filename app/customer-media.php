<?php
declare(strict_types=1);

function customerMediaUsage(int $userId): array
{
    $usage = query("SELECT
        COALESCE(SUM(CASE WHEN kind = 'background' THEN byte_size END), 0) AS backgrounds,
        COALESCE(SUM(CASE WHEN kind = 'icon' THEN byte_size END), 0) AS icons,
        COALESCE(SUM(CASE WHEN kind = 'video' THEN byte_size END), 0) AS videos,
        (SELECT COALESCE(SUM(byte_size), 0) FROM customer_music WHERE user_id = ?) AS music,
        (SELECT COALESCE(SUM(byte_size), 0) FROM customer_fonts WHERE user_id = ?) AS fonts
        FROM customer_images WHERE user_id = ?", [$userId, $userId, $userId])->fetch();
    return array_map('intval', $usage);
}

function customerMediaStorage(int $userId): array
{
    return ['usedBytes' => array_sum(customerMediaUsage($userId)), 'limitBytes' => customerMediaQuotaBytes($userId)];
}

function customerMediaSize(int $bytes): string
{
    foreach ([1_000_000_000 => 'GB', 1_000_000 => 'MB', 1000 => 'KB'] as $size => $unit) {
        if ($bytes >= $size) {
            return rtrim(rtrim(number_format($bytes / $size, 2, '.', ','), '0'), '.') . ' ' . $unit;
        }
    }
    return $bytes . ' B';
}

function customerMediaOverview(int $userId): array
{
    $usage = customerMediaUsage($userId);
    $used = array_sum($usage);
    $limit = customerMediaQuotaBytes($userId);
    $labels = array_map('customerMediaSize', $usage);
    $labels['total'] = customerMediaSize($used) . ' used of ' . ($limit ? customerMediaSize($limit) : '0 GB');
    return ['usedBytes' => $used, 'limitBytes' => $limit, 'labels' => $labels];
}

function customerMediaFiles(int $userId, array $params): array
{
    $kind = input($params, 'kind', 12);
    $search = input($params, 'search', 255);
    $sort = input($params, 'sort', 12) ?: 'name';
    $direction = input($params, 'direction', 4) ?: 'asc';
    if (!in_array($kind, ['', 'background', 'icon', 'video', 'music', 'font'], true)
        || !in_array($sort, ['name', 'type', 'bytes'], true)
        || !in_array($direction, ['asc', 'desc'], true)) {
        throw new InputError('Invalid stored file filter.');
    }
    $where = [];
    $values = [$userId, $userId, $userId];
    if ($kind !== '') {
        $where[] = 'kind = ?';
        $values[] = $kind;
    }
    if ($search !== '') {
        $where[] = 'name LIKE ? ESCAPE \'!\'';
        $values[] = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
    $after = input($params, 'after', 2800);
    if ($after !== '') {
        $decoded = base64_decode($after, true);
        $cursor = $decoded === false ? null : json_decode($decoded, true);
        if (!is_array($cursor) || ($cursor['sort'] ?? null) !== $sort || ($cursor['direction'] ?? null) !== $direction
            || !isset($cursor['value'], $cursor['kind'], $cursor['id'])
            || ($sort === 'bytes' ? !is_int($cursor['value']) : !is_string($cursor['value']))
            || !in_array($cursor['kind'], ['background', 'icon', 'video', 'music', 'font'], true)
            || !is_string($cursor['id']) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $cursor['id'])) {
            throw new InputError('Invalid stored file cursor.');
        }
        $comparison = $direction === 'asc' ? '>' : '<';
        $value = $sort === 'bytes' ? 'CAST(? AS UNSIGNED)' : '?';
        $where[] = "($sort, kind, id) $comparison ($value, ?, CAST(? AS UNSIGNED))";
        array_push($values, $cursor['value'], $cursor['kind'], $cursor['id']);
    }
    $filter = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $files = query("SELECT id, kind, name, type, bytes FROM (
        SELECT id, kind, name, CASE kind WHEN 'background' THEN 'Background' WHEN 'video' THEN 'Background video' ELSE 'Brand icon' END AS type,
            byte_size AS bytes FROM customer_images WHERE user_id = ?
        UNION ALL
        SELECT id, 'music' AS kind, CONCAT(name, '.mp3') AS name, 'Background music' AS type,
            byte_size AS bytes FROM customer_music WHERE user_id = ?
        UNION ALL
        SELECT id, 'font' AS kind, name, 'Quote Card font' AS type,
            byte_size AS bytes FROM customer_fonts WHERE user_id = ?
    ) AS stored_files $filter ORDER BY $sort $direction, kind $direction, id $direction LIMIT 21", $values)->fetchAll();
    $next = null;
    if (count($files) > 20) {
        array_pop($files);
        $last = $files[array_key_last($files)];
        $next = base64_encode(jsonValue(['sort' => $sort, 'direction' => $direction,
            'value' => $sort === 'bytes' ? (int) $last['bytes'] : $last[$sort],
            'kind' => $last['kind'], 'id' => (string) $last['id']]));
    }
    return ['files' => $files, 'next' => $next];
}

function changeCustomerMedia(int $userId, callable $operation): array
{
    $lock = 'quotes-customer-media-' . $userId;
    if ((int) query('SELECT GET_LOCK(?, 5)', [$lock])->fetchColumn() !== 1) {
        throw new InputError('Your account storage is busy. Try again in a moment.', 503);
    }
    try {
        return transaction($operation);
    } finally {
        query('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}
