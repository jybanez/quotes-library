<?php
declare(strict_types=1);

// ISO 3166-1 alpha-2 assignments: https://www.iso.org/iso-3166-country-codes.html
const TERRITORIES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW';
const PUBLISHER_USES = ['diary_offline_pack' => 'Diary offline pack', 'diary_share_card' => 'Diary share card'];

const PUBLIC_WEB_USES = [
    'public_web_display' => 'Public website display',
    'public_web_copy' => 'Public website attributed copy',
    'public_web_share_card' => 'Public website share card',
];

function rightsScope(array $data, array $uses): array
{
    $country = strtoupper(input($data, 'country', 2, true));
    $use = input($data, 'use', 24, true);
    if (!in_array($country, explode(' ', TERRITORIES), true) || !isset($uses[$use])) {
        throw new InputError('Choose a recognized country and distribution use.');
    }
    return [$country, $use];
}

function quoteForDecision(int $id, array $data, ?int $canonical = null): array
{
    $quotes = query('SELECT id, review_version, language, editorial_status FROM quotes
        WHERE id IN (?, ?) ORDER BY id FOR UPDATE', [$id, $canonical ?? $id])->fetchAll();
    $byId = array_column($quotes, null, 'id');
    if (!isset($byId[$id])) {
        throw new InputError('Candidate not found.', 404);
    }
    if ($canonical !== null && (!isset($byId[$canonical]) || $byId[$canonical]['editorial_status'] === 'duplicate'
        || strcasecmp($byId[$canonical]['language'], $byId[$id]['language']) !== 0)) {
        throw new InputError('Choose a canonical quote in the same language that is not itself a duplicate.');
    }
    if ((string) $byId[$id]['review_version'] !== input($data, 'review_version', 10, true)) {
        throw new InputError('The source review changed. Reopen the candidate to continue.', 409);
    }
    return $byId[$id];
}

function confirmDecisionVersion(array $data, int $current): void
{
    if ((string) $current !== input($data, 'previous_id', 20, true)) {
        throw new InputError('A decision changed. Reopen the candidate to continue.', 409);
    }
}

function saveEditorial(int $id, array $data): void
{
    $decision = input($data, 'disposition', 20, true);
    if (!in_array($decision, ['advance', 'hold', 'replace', 'approved', 'rejected', 'duplicate'], true)) {
        throw new InputError('Choose an editorial disposition.');
    }
    $canonical = $decision === 'duplicate' ? positiveId($data['canonical_quote_id'] ?? null) : null;
    if ($canonical === $id) {
        throw new InputError('A quote cannot be its own duplicate.');
    }
    $reason = input($data, 'reason', 5000, true);
    transaction(function () use ($id, $data, $decision, $canonical, $reason): void {
        $quote = quoteForDecision($id, $data, $canonical);
        $latest = query('SELECT id FROM quote_editorial_decisions WHERE quote_id = ? ORDER BY id DESC LIMIT 1',
            [$id])->fetchColumn();
        confirmDecisionVersion($data, (int) $latest);
        if ($canonical !== null && query('SELECT 1 FROM quote_editorial_decisions e
            JOIN quotes q ON q.id = e.quote_id AND q.editorial_status = ?
            WHERE e.canonical_quote_id = ? AND e.id = (
                SELECT MAX(later.id) FROM quote_editorial_decisions later WHERE later.quote_id = e.quote_id
            ) LIMIT 1', ['duplicate', $id])->fetchColumn()) {
            throw new InputError('This quote already has variants. Resolve those links before marking it as a duplicate.');
        }
        query('INSERT INTO quote_editorial_decisions
            (quote_id, actor_id, source_review_version, disposition, canonical_quote_id, reason) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, userId(), $quote['review_version'], $decision, $canonical, $reason]);
        query('UPDATE quotes SET editorial_status = ? WHERE id = ?', [$decision, $id]);
    });
}

function saveTerritoryRights(int $id, array $data): void
{
    [$country, $use] = rightsScope($data, PUBLISHER_USES + PUBLIC_WEB_USES);
    $status = input($data, 'status', 16, true);
    if (!in_array($status, ['cleared', 'restricted', 'denied', 'withdrawn'], true)) {
        throw new InputError('Choose a rights decision.');
    }
    $basis = input($data, 'basis', 5000, true);
    $evidence = input($data, 'evidence', 10000, true);
    $restrictions = input($data, 'restrictions', 5000);
    if ($status === 'restricted' && $restrictions === '') {
        throw new InputError('Document the restrictions for this decision.');
    }
    $authorAttribution = $data['author_attribution'] ?? 'required';
    $translatorAttribution = $data['translator_attribution'] ?? 'required';
    $allowedAttribution = $use === 'public_web_share_card' && $status === 'cleared' && $restrictions === ''
        ? ['required', 'optional'] : ['required'];
    if (!in_array($authorAttribution, $allowedAttribution, true) || !in_array($translatorAttribution, $allowedAttribution, true)) {
        throw new InputError('Attribution can be optional only for an unrestricted image clearance.');
    }
    $expiry = input($data, 'expires_on', 10);
    if ($expiry !== '' && (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $expiry, $parts)
        || (int) $parts[1] < 1000 || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]))) {
        throw new InputError('Enter a valid expiry date.');
    }

    transaction(function () use ($id, $data, $country, $use, $status, $basis, $evidence, $restrictions, $expiry,
        $authorAttribution, $translatorAttribution): void {
        if (!query("SELECT rr.user_id FROM rights_reviewers rr JOIN users u ON u.id = rr.user_id
            WHERE u.id = ? AND u.role = 'reviewer' AND u.active = TRUE FOR SHARE", [userId()])->fetchColumn()) {
            throw new InputError('Territory rights decisions require an explicit rights grant.', 403);
        }
        $quote = quoteForDecision($id, $data);
        $latest = query('SELECT id FROM quote_rights_decisions WHERE quote_id = ? AND country_code = ? AND use_code = ?
            ORDER BY id DESC LIMIT 1', [$id, $country, $use])->fetchColumn();
        confirmDecisionVersion($data, (int) $latest);
        query('INSERT INTO quote_rights_decisions
            (quote_id, actor_id, source_review_version, country_code, use_code, status, basis, evidence, restrictions, expires_on,
                author_attribution_required, translator_attribution_required)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, userId(), $quote['review_version'], $country, $use, $status, $basis, $evidence, $restrictions, $expiry ?: null,
                (int) ($authorAttribution === 'required'), (int) ($translatorAttribution === 'required')]);
    });
}

function publisherOptions(): array
{
    $countries = [];
    foreach (explode(' ', TERRITORIES) as $code) {
        $countries[$code] = Locale::getDisplayRegion('en_' . $code, 'en');
    }
    asort($countries, SORT_NATURAL | SORT_FLAG_CASE);
    return [
        'countries' => $countries,
        'uses' => PUBLISHER_USES,
        'rights_uses' => PUBLISHER_USES + PUBLIC_WEB_USES,
        'languages' => query('SELECT DISTINCT language FROM quotes ORDER BY language')->fetchAll(PDO::FETCH_COLUMN),
    ];
}

function catalogScope(array $data): array
{
    [$country, $use] = rightsScope($data, PUBLISHER_USES);
    $language = input($data, 'language', 12, true);
    if (!validQuoteLanguage($language)) {
        throw new InputError('Choose a valid language tag.');
    }
    return [$country, $use, strtolower($language)];
}

function assessedCatalogSql(bool $website = false, bool $dailyRotation = false, string $candidateCtes = ''): string
{
    $quoteSource = $candidateCtes === '' ? 'quotes q'
        : 'candidate_quotes candidate STRAIGHT_JOIN quotes q ON q.id = candidate.quote_id';
    $editorialTime = $website ? ' OR e.decided_at > s.evaluated_at' : '';
    $rightsTime = $website ? ' OR r.decided_at > s.evaluated_at' : '';
    $rotationExclusion = $dailyRotation ? "WHEN EXISTS (
                        SELECT 1 FROM daily_rotation_exclusions owner_exclusion
                        WHERE owner_exclusion.candidate_id = q.candidate_id
                    ) THEN 'owner_daily_rotation_excluded'" : '';
    return <<<SQL
        WITH release_scope AS (SELECT ? country_code, ? use_code, ? language, CAST(? AS DATETIME(6)) evaluated_at, ? environment)$candidateCtes,
        assessed AS (
            SELECT q.id, q.candidate_id, q.exact_text,
                COALESCE(a.name, IF(q.attribution_status = 'anonymous_documented', 'Anonymous', q.research_author_label)) AS author,
                CASE
                    WHEN q.publication_status = 'withdrawn' OR EXISTS (
                        SELECT 1 FROM catalog_revocations v WHERE v.quote_id = q.id AND v.event_type = 'withdrawn'
                            AND v.country_code = s.country_code AND v.language = s.language AND v.use_code = s.use_code
                            AND v.environment = s.environment AND v.effective_at <= s.evaluated_at
                    ) THEN 'withdrawn'
                    WHEN EXISTS (
                        SELECT 1 FROM catalog_revocations v WHERE v.quote_id = q.id AND v.event_type = 'restricted'
                            AND v.country_code = s.country_code AND v.language = s.language AND v.use_code = s.use_code
                            AND v.environment = s.environment AND v.effective_at <= s.evaluated_at
                    ) THEN 'catalog_restricted'
                    WHEN EXISTS (
                        SELECT 1 FROM catalog_revocations v WHERE v.quote_id = q.id AND v.event_type = 'corrected'
                            AND v.country_code = s.country_code AND v.language = s.language AND v.use_code = s.use_code
                            AND v.environment = s.environment AND v.effective_at <= s.evaluated_at AND v.source_review_version >= q.review_version
                    ) THEN 'catalog_correction'
                    $rotationExclusion
                    WHEN e.disposition = 'duplicate' OR q.editorial_status = 'duplicate' THEN 'duplicate'
                    WHEN q.source_status <> 'source_verified' OR q.review_version = 0 OR q.work_id IS NULL
                        OR NULLIF(TRIM(q.edition), '') IS NULL OR NULLIF(TRIM(q.locator), '') IS NULL
                        OR NULLIF(TRIM(q.evidence), '') IS NULL THEN 'source_unverified'
                    WHEN NOT ((q.attribution_status = 'credited' AND q.author_id IS NOT NULL)
                        OR (q.attribution_status = 'anonymous_documented' AND q.author_id IS NULL)) THEN 'attribution_unverified'
                    WHEN e.id IS NULL OR e.disposition <> 'approved' OR q.editorial_status <> 'approved'
                        OR e.source_review_version <> q.review_version$editorialTime THEN 'editorial_not_current'
                    WHEN r.id IS NULL THEN 'rights_missing'
                    WHEN r.status = 'withdrawn' THEN 'rights_withdrawn'
                    WHEN r.status = 'denied' THEN 'rights_denied'
                    WHEN r.status = 'restricted' OR NULLIF(TRIM(r.restrictions), '') IS NOT NULL THEN 'rights_restricted'
                    WHEN r.source_review_version <> q.review_version$rightsTime THEN 'rights_not_current'
                    WHEN r.expires_on < DATE(s.evaluated_at) THEN 'rights_expired'
                    WHEN NOT EXISTS (SELECT 1 FROM quote_categories tagged WHERE tagged.quote_id = q.id) THEN 'uncategorized'
                    ELSE NULL
                END AS exclusion
            FROM $quoteSource CROSS JOIN release_scope s
            LEFT JOIN authors a ON a.id = q.author_id
            LEFT JOIN quote_editorial_decisions e ON e.id = (
                SELECT MAX(history.id) FROM quote_editorial_decisions history WHERE history.quote_id = q.id
            )
            LEFT JOIN quote_rights_decisions r ON r.id = (
                SELECT MAX(history.id) FROM quote_rights_decisions history WHERE history.quote_id = q.id
                AND history.country_code = s.country_code AND history.use_code = s.use_code
            )
            WHERE q.language = s.language
        )
        SQL;
}

function publisherPreview(array $data): array
{
    [$country, $use, $language] = catalogScope($data);
    $visibility = input($data, 'result', 10) ?: 'all';
    $filter = match ($visibility) {
        'all' => '1 = 1', 'eligible' => 'exclusion IS NULL', 'excluded' => 'exclusion IS NOT NULL',
        default => throw new InputError('Choose a valid eligibility filter.'),
    };
    $size = max(1, min(50, (int) input($data, 'pageSize', 4)));
    $page = max(1, min(100000, (int) input($data, 'page', 8)));
    $offset = ($page - 1) * $size;
    $search = input($data, 'search', 200);
    $catalog = assessedCatalogSql(dailyRotation: $use === 'diary_offline_pack');
    $params = [$country, $use, $language, query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(), catalogEnvironment()];
    db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    return transaction(function () use ($catalog, $params, $filter, $search, $size, $offset): array {
        $coverage = query($catalog . '
            SELECT c.id, c.label, COUNT(DISTINCT a.id) eligible,
                GREATEST(366 - COUNT(DISTINCT a.id), 0) gap
            FROM categories c LEFT JOIN quote_categories qc ON qc.category_id = c.id
            LEFT JOIN assessed a ON a.id = qc.quote_id AND a.exclusion IS NULL
            GROUP BY c.id, c.label ORDER BY c.label', $params)->fetchAll();
        $result = query($catalog . ' SELECT COUNT(*) total, COUNT(*) - COUNT(exclusion) eligible FROM assessed', $params)->fetch();
        $where = "WHERE $filter";
        $filtered = $params;
        if ($search !== '') {
            $where .= ' AND (LOCATE(?, exact_text) OR LOCATE(?, candidate_id) OR LOCATE(?, author))';
            array_push($filtered, $search, $search, $search);
        }
        $total = query($catalog . " SELECT COUNT(*) FROM assessed $where", $filtered)->fetchColumn();
        $rows = query($catalog . " SELECT assessed.id, candidate_id, exact_text, author, exclusion,
            (SELECT GROUP_CONCAT(c.label ORDER BY c.label SEPARATOR ', ') FROM quote_categories qc
                JOIN categories c ON c.id = qc.category_id WHERE qc.quote_id = assessed.id) categories
            FROM assessed $where ORDER BY exclusion IS NOT NULL, assessed.id DESC LIMIT $size OFFSET $offset", $filtered)->fetchAll();
        return ['catalog_total' => (int) $result['total'], 'eligible' => (int) $result['eligible'],
            'total' => (int) $total, 'coverage' => $coverage, 'rows' => $rows];
    });
}
