<?php
declare(strict_types=1);

function researchLibraryHttps(): bool
{
    return strtolower($_SERVER['HTTPS'] ?? '') === 'on'
        && strtolower($_SERVER['HTTP_HOST'] ?? '') === 'quotes.wizaya.com';
}

function researchLibraryGeneration(): ?string
{
    $path = dirname(__DIR__, 3) . '/private/quotes/research-library-generation';
    if (!researchLibraryHttps() || !is_file($path)) {
        return null;
    }
    $generation = trim((string) @file_get_contents($path, length: 128));
    return preg_match('/\A[a-f0-9]{64}\z/D', $generation) ? $generation : null;
}

function researchLibraryActive(?array $visitor, ?string $generation): bool
{
    $selected = $_SESSION['research_library_generation'] ?? null;
    return $generation !== null && teamLibraryAuthorized($visitor)
        && is_string($selected) && hash_equals($generation, $selected);
}

function researchLibraryLiveScope(): array
{
    startQuotesSession();
    $visitor = currentUser();
    $active = researchLibraryActive($visitor, researchLibraryGeneration());
    $token = csrf();
    session_write_close();
    return ['origin' => 'https://quotes.wizaya.com', 'preview' => $active, 'research' => $active,
        'visitor' => $visitor, 'auth_token' => $token];
}

function researchQuoteJoinSql(): string
{
    return "FROM research_quote_authors l
        JOIN quotes q ON q.id = l.quote_id
        JOIN research_author_profiles a ON a.id = l.research_author_id
        LEFT JOIN authors canonical ON canonical.id = q.author_id
        WHERE q.publication_status <> 'withdrawn'";
}

function researchQuoteCatalogSql(): string
{
    return "WITH research_catalog AS (
        SELECT q.id, q.exact_text, q.candidate_id,
            q.work_id, q.evidence_url, q.source_date, q.source_dataset, q.source_record_id, q.dataset_url,
            CASE WHEN q.attribution_status = 'anonymous_documented' THEN NULL
                WHEN canonical.id IS NOT NULL THEN canonical.research_author_id
                ELSE l.research_author_id END AS author_id,
            CASE WHEN q.attribution_status = 'anonymous_documented' THEN 'Anonymous'
                ELSE COALESCE(canonical.name, a.display_name) END AS author "
        . researchQuoteJoinSql() . ')';
}

function researchLibraryCredit(array $scope, int $id, string $section): ?string
{
    $matchColumn = $section === 'author' ? 'author_id' : 'id';
    $credit = webQuery($scope, researchQuoteCatalogSql() . " SELECT author FROM research_catalog
        WHERE $matchColumn = ? ORDER BY id LIMIT 1",
        [$id])->fetchColumn();
    return $credit === false ? null : $credit;
}

function researchLibraryQuotes(array $scope, string $selection, int|string|null $value, int $offset, ?string $topic, ?string $shuffle = null): array
{
    $categoryMatch = 'EXISTS (SELECT 1 FROM quote_categories tagged WHERE tagged.quote_id = q.id AND tagged.category_id = ?)';
    [$where, $params] = match ($selection) {
        'random' => $topic === null ? ['1 = 1', []] : [$categoryMatch, [$topic]],
        'quote' => ['q.id = ?', [$value]],
        'author' => ['q.author_id = ?', [$value]],
        'category' => [$categoryMatch, [$value]],
    };
    [$order, $orderParams] = webQuoteOrder($selection, $value, $shuffle);
    $limit = match ($selection) { 'random' => 2, 'quote' => 1, default => 13 };
    return webQuery($scope, researchQuoteCatalogSql() . "
        SELECT q.id, q.exact_text, q.author_id, q.author, NULL AS work_id, NULL AS work,
            NULL AS edition, NULL AS locator, NULL AS translator, NULL AS source_url, 1 AS can_copy, 1 AS research,
            recorded_work.title AS recorded_work, q.evidence_url, q.source_date, q.source_dataset, q.source_record_id, q.dataset_url,
            citation.title AS citation_title, citation.canonical_url AS citation_url, citation.source_date AS citation_date,
            citation.date_label AS citation_date_label, citation.status AS citation_status,
            LOWER(SUBSTRING_INDEX(q.candidate_id, '-', 1)) AS primary_topic, tags.topics
        FROM research_catalog q
        LEFT JOIN works recorded_work ON recorded_work.id = q.work_id
        LEFT JOIN LATERAL (
            SELECT s.title, s.canonical_url, s.source_date, s.date_label, qs.status
            FROM quote_sources qs JOIN sources s ON s.id = qs.source_id
            WHERE qs.quote_id = q.id AND qs.status IN ('pending', 'verified')
                AND qs.matched_text_sha256 = UNHEX(SHA2(q.exact_text, 256))
            ORDER BY (qs.status = 'verified') DESC, qs.source_id LIMIT 1
        ) citation ON TRUE
        JOIN LATERAL (SELECT GROUP_CONCAT(category_id) AS topics
            FROM quote_categories WHERE quote_id = q.id) tags ON TRUE
        WHERE $where ORDER BY $order LIMIT $limit OFFSET $offset", [...$params, ...$orderParams])->fetchAll();
}

function researchQuoteSource(array $quote): ?array
{
    $work = trim($quote['recorded_work'] ?? '');
    $evidence = webSourceLink($quote['evidence_url'] ?? null);
    $date = $quote['source_date'] ?? null;
    if ($work !== '' || $evidence !== null) {
        return ['title' => $work !== '' ? $work : 'Source evidence', 'date' => $date, 'url' => $evidence];
    }

    if ($quote['citation_title'] !== null) {
        return ['title' => $quote['citation_title'], 'date' => $quote['citation_date'], 'url' => $quote['citation_url'],
            'date_label' => $quote['citation_date_label'], 'pending' => $quote['citation_status'] === 'pending'];
    }

    $dataset = trim($quote['source_dataset'] ?? '');
    $record = trim($quote['source_record_id'] ?? '');
    $url = webSourceLink($quote['dataset_url'] ?? null);
    if ($dataset !== '' || $record !== '' || $url !== null) {
        return ['title' => $dataset !== '' ? 'Import source: ' . $dataset : 'Import source',
            'record_id' => $record, 'url' => $url, 'date' => $date, 'date_label' => 'recorded source date'];
    }

    return $date !== null ? ['date' => $date] : null;
}

function researchLibraryCategoryCounts(array $scope): array
{
    return webQuery($scope, researchQuoteCatalogSql() . '
        SELECT tags.category_id, COUNT(*) FROM research_catalog q
        JOIN quote_categories tags ON tags.quote_id = q.id
        GROUP BY tags.category_id')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function researchLibraryAuthors(array $scope, int $offset): array
{
    return webQuery($scope, researchQuoteCatalogSql() . "
        SELECT q.author_id, a.display_name AS author, COUNT(*) AS quote_count FROM research_catalog q
        JOIN research_author_profiles a ON a.id = q.author_id
        GROUP BY q.author_id, a.display_name ORDER BY author, q.author_id LIMIT 13 OFFSET $offset")->fetchAll();
}

function researchLibraryAuthor(array $scope, int $id): array
{
    $profile = webQuery($scope, 'SELECT biography_draft AS biography, short_description, reference_url
        FROM research_author_profiles WHERE id = ?', [$id])->fetch();
    return $profile ? $profile + researchPortrait($id) : [];
}
