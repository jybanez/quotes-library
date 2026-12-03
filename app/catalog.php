<?php
declare(strict_types=1);

function catalogEnvironment(): string
{
    $environment = databaseConfig()['catalog_environment'] ?? 'production';
    if ($environment === 'sandbox'
        && str_starts_with((string) query('SELECT DATABASE()')->fetchColumn(), 'wizaya_quotes_sandbox_')
        && isset(databaseConfig()['catalog_signing_key'])) {
        return 'sandbox';
    }
    if ($environment !== 'production') {
        throw new RuntimeException('Catalog sandbox requires a separate sandbox database and key setting.');
    }
    return 'production';
}

function catalogScopeData(string $country, string $use, string $language): array
{
    return ['country' => $country, 'language' => $language, 'use' => $use];
}

function catalogRequestId(array $data, string $field = 'request_id'): string
{
    $id = input($data, $field, 32, true);
    if (!preg_match('/^[0-9a-f]{32}$/D', $id)) {
        throw new InputError('The artifact request identifier is invalid.');
    }
    return $id;
}

function catalogTime(string $sqlTime): string
{
    return str_replace(' ', 'T', $sqlTime) . 'Z';
}

function catalogWrite(callable $operation): mixed
{
    $lock = (string) query("SELECT CONCAT(DATABASE(), ':catalog-write')")->fetchColumn();
    if ((int) query('SELECT GET_LOCK(?, 10)', [$lock])->fetchColumn() !== 1) {
        throw new InputError('Another catalog operation is in progress. Retry shortly.', 409);
    }
    try {
        db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ WRITE');
        return transaction($operation);
    } finally {
        query('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}

function catalogSnapshot(array $scope, string $evaluatedAt, string $environment): array
{
    $counts = array_fill_keys(array_column(categoryList(), 'id'), 0);
    ksort($counts, SORT_STRING);
    $statement = query(assessedCatalogSql(dailyRotation: $scope['use'] === 'diary_offline_pack') . "
        SELECT q.id, q.exact_text, a.author, q.attribution_status, w.title AS work_title,
            q.edition, q.locator, q.translator, q.review_version, qc.category_id
        FROM assessed a JOIN quotes q ON q.id = a.id JOIN works w ON w.id = q.work_id
        JOIN quote_categories qc ON qc.quote_id = q.id
        WHERE a.exclusion IS NULL ORDER BY q.id, qc.category_id",
        [$scope['country'], $scope['use'], $scope['language'], $evaluatedAt, $environment]);
    $items = [];
    foreach ($statement as $row) {
        $id = (string) $row['id'];
        $items[$id] ??= [
            'quote_id' => $id, 'canonical_text' => $row['exact_text'], 'language' => $scope['language'],
            'author_display' => $row['author'], 'author_status' => $row['attribution_status'],
            'attribution_line' => $row['author'] . ', ' . $row['work_title'],
            'work_title' => $row['work_title'], 'edition' => $row['edition'], 'source_locator' => $row['locator'],
            'translator' => $row['translator'] ?: null, 'revision' => (int) $row['review_version'],
            'rights_territory_scope' => $scope['country'], 'status' => 'active', 'categories' => [],
        ];
        $items[$id]['categories'][] = $row['category_id'];
        ++$counts[$row['category_id']];
    }
    return [array_values($items), $counts];
}

function createCatalogRelease(array $data): array
{
    [$country, $use, $language] = catalogScope($data);
    $scope = catalogScopeData($country, $use, $language);
    $request = catalogRequestId($data);
    $environment = catalogEnvironment();

    return catalogWrite(function () use ($country, $use, $language, $scope, $request, $environment): array {
        $existing = query('SELECT release_id, catalog_version, country_code, language, use_code, environment
            FROM catalog_releases WHERE actor_id = ? AND request_id = ?', [userId(), $request])->fetch();
        if ($existing) {
            if ($existing['country_code'] !== $country || $existing['language'] !== $language
                || $existing['use_code'] !== $use || $existing['environment'] !== $environment) {
                throw new InputError('That request identifier already belongs to another release scope.', 409);
            }
            return ['release_id' => $existing['release_id'], 'catalog_version' => (int) $existing['catalog_version'], 'reused' => true];
        }
        $evaluatedAt = (string) query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
        [$items, $counts] = catalogSnapshot($scope, $evaluatedAt, $environment);
        if ($environment === 'production' && (!$counts || min($counts) < 366)) {
            throw new InputError('Production packs require at least 366 eligible canonical quotes in every category.', 409);
        }

        $next = (int) query('SELECT COALESCE(MAX(catalog_version), 0) + 1 FROM catalog_releases')->fetchColumn();
        $sequence = revocationWatermark($scope, $environment);
        $signer = catalogSigner();
        $release = bin2hex(random_bytes(16));
        $identity = ['release_id' => $release, 'schema_version' => CATALOG_SCHEMA_VERSION,
            'catalog_version' => $next, 'scope' => $scope, 'environment' => $environment];
        $pack = json_encode(['type' => 'quotes.release.pack'] + $identity + ['quotes' => $items],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $digest = hash('sha256', $pack);
        $manifest = signedCatalogEnvelope(['type' => 'quotes.release.manifest'] + $identity + [
            'signed_at' => catalogTime((string) query('SELECT UTC_TIMESTAMP(6)')->fetchColumn()),
            'eligibility_at' => catalogTime($evaluatedAt), 'supported_locales' => [$language . '-' . $country],
            'quote_count' => count($items), 'category_counts' => $counts, 'content_sha256' => $digest,
            'revocation_sequence' => $sequence, 'revocation_manifest_version' => $sequence,
            'min_client_version' => null, 'license_notice_bundle' => [],
        ], $signer);

        query('INSERT INTO catalog_releases (release_id, catalog_version, actor_id, request_id,
            country_code, language, use_code, environment, created_at, quote_count, revocation_sequence,
            content_sha256, signing_key_id, pack, manifest) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $release, $next, userId(), $request, $country, $language, $use, $environment, $evaluatedAt,
            count($items), $sequence, $digest, $signer['key_id'], $pack, $manifest,
        ]);
        $insert = db()->prepare('INSERT INTO catalog_release_quotes (release_id, quote_id, snapshot) VALUES (?, ?, ?)');
        foreach ($items as $item) {
            $insert->execute([$release, $item['quote_id'], jsonValue($item)]);
        }
        return ['release_id' => $release, 'catalog_version' => $next, 'reused' => false];
    });
}

function listCatalogReleases(array $data): array
{
    [$country, $use, $language] = catalogScope($data);
    $environment = catalogEnvironment();
    return ['environment' => $environment, 'releases' => query('SELECT release_id, catalog_version, quote_count,
        created_at, revocation_sequence FROM catalog_releases WHERE country_code = ? AND language = ? AND use_code = ?
        AND environment = ? ORDER BY catalog_version DESC LIMIT 50', [$country, $language, $use, $environment])->fetchAll(),
        'events' => query('SELECT v.sequence, v.quote_id, v.event_type, v.effective_at, v.reason, v.notice, u.email actor
            FROM catalog_revocations v JOIN users u ON u.id = v.actor_id
            WHERE v.country_code = ? AND v.language = ? AND v.use_code = ? AND v.environment = ?
            ORDER BY v.sequence DESC LIMIT 25', [$country, $language, $use, $environment])->fetchAll()];
}

function catalogArtifact(array $data): never
{
    $release = catalogRequestId($data, 'release_id');
    $part = input($data, 'part', 12, true);
    if (!in_array($part, ['pack', 'manifest'], true)) {
        throw new InputError('Choose an available catalog artifact.');
    }
    $artifact = query("SELECT $part FROM catalog_releases WHERE release_id = ? AND environment = ?",
        [$release, catalogEnvironment()])->fetchColumn();
    if ($artifact === false) {
        throw new InputError('Catalog artifact not found.', 404);
    }
    downloadCatalogJson($artifact, "quotes-$release-$part.json");
}

function downloadCatalogJson(string $data, string $filename): never
{
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $data;
    exit;
}

function revocationWatermark(array $scope, string $environment): int
{
    return (int) query('SELECT COALESCE(MAX(sequence), 0) FROM catalog_revocations
        WHERE country_code = ? AND language = ? AND use_code = ? AND environment = ?',
        [$scope['country'], $scope['language'], $scope['use'], $environment])->fetchColumn();
}

function recordCatalogRevocation(array $data): array
{
    [$country, $use, $language] = catalogScope($data);
    $request = catalogRequestId($data);
    $quote = positiveId($data['quote_id'] ?? null);
    $type = input($data, 'event_type', 16, true);
    if (!in_array($type, ['corrected', 'restricted', 'withdrawn'], true)) {
        throw new InputError('Choose a correction, restriction, or withdrawal.');
    }
    $reason = input($data, 'reason', 5000, true);
    $notice = input($data, 'notice', 500, true);
    $environment = catalogEnvironment();

    return catalogWrite(function () use ($country, $use, $language, $request, $quote, $type, $reason, $notice, $environment): array {
        $existing = query('SELECT sequence, quote_id, country_code, language, use_code, event_type, reason, notice, environment
            FROM catalog_revocations WHERE actor_id = ? AND request_id = ?', [userId(), $request])->fetch();
        if ($existing) {
            if ([(int) $existing['quote_id'], $existing['country_code'], $existing['language'], $existing['use_code'],
                $existing['event_type'], $existing['reason'], $existing['notice'], $existing['environment']]
                !== [$quote, $country, $language, $use, $type, $reason, $notice, $environment]) {
                throw new InputError('That request identifier already belongs to another catalog event.', 409);
            }
            return ['sequence' => (int) $existing['sequence'], 'reused' => true];
        }
        $published = query('SELECT 1 FROM catalog_release_quotes sq JOIN catalog_releases s ON s.release_id = sq.release_id
            WHERE sq.quote_id = ? AND s.country_code = ? AND s.language = ? AND s.use_code = ?
            AND s.environment = ? LIMIT 1', [$quote, $country, $language, $use, $environment])->fetchColumn();
        if (!$published) {
            throw new InputError('Choose a quote that appeared in a release for this scope.');
        }
        $version = query('SELECT review_version FROM quotes WHERE id = ?', [$quote])->fetchColumn();
        query('INSERT INTO catalog_revocations (quote_id, actor_id, request_id, country_code, language, use_code,
            event_type, source_review_version, effective_at, reason, notice, environment)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6), ?, ?, ?)',
            [$quote, userId(), $request, $country, $language, $use, $type, $version, $reason, $notice, $environment]);
        return ['sequence' => (int) db()->lastInsertId(), 'reused' => false];
    });
}

function revocationCursor(array $data): int
{
    $raw = input($data, 'since', 18) ?: '0';
    if (!preg_match('/^[0-9]+$/D', $raw)) {
        throw new InputError('The revocation sequence must be a nonnegative number.');
    }
    return (int) $raw;
}

function signedRevocationFeed(array $scope, int $since, string $environment, ?callable $confirmScope = null): string
{
    db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    return transaction(function () use ($scope, $since, $environment, $confirmScope): string {
        if ($confirmScope !== null) {
            $confirmScope($scope);
        }
        $watermark = revocationWatermark($scope, $environment);
        if ($since > $watermark) {
            throw new InputError('The cursor is ahead of this scope’s revocation sequence.');
        }
        $results = query('SELECT sequence, quote_id, event_type, effective_at, notice FROM catalog_revocations
            WHERE country_code = ? AND language = ? AND use_code = ? AND environment = ? AND sequence > ?
            ORDER BY sequence LIMIT 201', [$scope['country'], $scope['language'], $scope['use'], $environment, $since])->fetchAll();
        $hasMore = count($results) > 200;
        $events = array_map(static fn(array $row): array => [
            'sequence' => (int) $row['sequence'], 'quote_id' => (string) $row['quote_id'], 'status' => $row['event_type'],
            'effective_at' => catalogTime($row['effective_at']), 'notice' => $row['notice'],
        ], array_slice($results, 0, 200));
        return signedCatalogEnvelope([
            'type' => 'quotes.revocations', 'schema_version' => CATALOG_SCHEMA_VERSION, 'scope' => $scope,
            'environment' => $environment, 'since' => $since, 'next_since' => $events === [] ? $since : end($events)['sequence'],
            'revocation_sequence' => $watermark, 'has_more' => $hasMore,
            'signed_at' => catalogTime((string) query('SELECT UTC_TIMESTAMP(6)')->fetchColumn()), 'events' => $events,
        ], catalogSigner());
    });
}

function catalogRevocationFeed(array $data): never
{
    [$country, $use, $language] = catalogScope($data);
    $scope = catalogScopeData($country, $use, $language);
    downloadCatalogJson(signedRevocationFeed($scope, revocationCursor($data), catalogEnvironment()), 'quotes-revocations.json');
}
