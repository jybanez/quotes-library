<?php
declare(strict_types=1);

const WEBSITE_TERRITORIES = ['PH' => 'Philippines'];
const WEBSITE_LANGUAGE = 'en';

function websiteVerifiedPeers(): array
{
    $path = dirname(__DIR__, 3) . '/private/quotes/website-territories.php';
    $peers = is_file($path) ? require $path : [];
    $verified = [];
    foreach (is_array($peers) ? $peers : [] as $address => $territory) {
        if (!is_string($address) || !is_string($territory) || !isset(WEBSITE_TERRITORIES[$territory])) {
            continue;
        }
        $packed = inet_pton($address);
        if ($packed !== false) {
            $verified[bin2hex($packed)] = $territory;
        }
    }
    return $verified;
}

function websiteVisitorCountry(): ?string
{
    if (is_file(dirname(__DIR__, 3) . '/private/quotes/website-development-ph.enabled')) {
        return 'PH';
    }

    // Direct peer as reported by Apache. Forwarding and geolocation request headers carry no authority.
    $peer = inet_pton($_SERVER['REMOTE_ADDR'] ?? '');
    return $peer === false ? null : (websiteVerifiedPeers()[bin2hex($peer)] ?? null);
}

function websitePublicationCountry(array $data): string
{
    $country = strtoupper(input($data, 'country', 2, true));
    if (!isset(WEBSITE_TERRITORIES[$country])) {
        throw new InputError('Choose a supported website territory.');
    }
    return $country;
}

function websiteRolloutCitationSql(): string
{
    return "SELECT MIN(stage.display_attribution) AS display_attribution, MIN(s.canonical_url) AS canonical_url
        FROM approved_quote_staging stage JOIN sources s ON s.id = stage.source_id
        JOIN quote_sources citation ON citation.quote_id = stage.quote_id AND citation.source_id = stage.source_id
        WHERE stage.quote_id = q.id AND stage.state = 'staged' AND stage.expected_review_version < q.review_version
            AND stage.author_id = q.author_id AND stage.work_id = q.work_id AND BINARY s.canonical_url = BINARY q.evidence_url
            AND citation.status <> 'rejected' AND stage.approved_text_sha256 = citation.matched_text_sha256
            AND stage.approved_text_sha256 = UNHEX(SHA2(q.exact_text, 256))
        HAVING COUNT(DISTINCT BINARY stage.display_attribution) = 1 AND COUNT(DISTINCT BINARY s.canonical_url) = 1";
}

function websiteOwnerRestrictionsSql(string $at): string
{
    return "q.publication_status <> 'withdrawn'
        AND q.legal_status NOT IN ('blocked', 'denied', 'restricted', 'rejected', 'withdrawn')
        AND NOT EXISTS (
            SELECT 1 FROM quote_rights_decisions restriction
            WHERE restriction.quote_id = q.id AND restriction.use_code = 'public_web_display'
                AND restriction.id = (SELECT MAX(d.id) FROM quote_rights_decisions d
                    WHERE d.quote_id = q.id AND d.use_code = 'public_web_display'
                        AND d.country_code = restriction.country_code AND d.decided_at <= $at)
                AND (restriction.status IN ('denied','restricted','withdrawn')
                    OR NULLIF(TRIM(restriction.restrictions), '') IS NOT NULL
                    OR restriction.expires_on < DATE($at))
        )
        AND NOT EXISTS (
            SELECT 1 FROM website_publication_events removed
            WHERE removed.quote_id = q.id AND removed.operation = 'unlist'
                AND removed.id = (SELECT MAX(e.id) FROM website_publication_events e
                    WHERE e.quote_id = q.id AND e.country_code = removed.country_code AND e.occurred_at <= $at)
        )";
}

function websiteOwnerListingsSql(string $at, string $language, bool $includeApprovalId = false, bool $authorScoped = false): string
{
    $approvalId = $includeApprovalId ? ', approval.id AS owner_approval_id' : '';
    $eventSource = $authorScoped
        ? 'candidate_quotes candidate STRAIGHT_JOIN website_owner_publication_events event ON event.quote_id = candidate.quote_id'
        : 'website_owner_publication_events event';
    return "SELECT q.id, approval.display_attribution AS author, approval.source_url, NULL AS primary_category_id,
        approval.approved_text AS exact_text, approval.author_id, approval.work_id, approval.source_title,
        approval.source_date, approval.date_label, approval.translator, 1 AS owner_policy$approvalId
        FROM $eventSource
        JOIN website_owner_approvals approval ON approval.id = event.approval_id AND approval.quote_id = event.quote_id
        JOIN quotes q ON q.id = event.quote_id
        WHERE event.id = (SELECT MAX(e.id) FROM website_owner_publication_events e
            WHERE e.quote_id = q.id AND e.occurred_at <= $at)
            AND event.operation = 'publish' AND q.language = $language
            AND approval.intake_text_sha256 = UNHEX(SHA2(q.exact_text, 256))
            AND " . websiteOwnerRestrictionsSql($at);
}

function websiteAssessmentParams(string $country, string $now): array
{
    return [$country, 'public_web_display', WEBSITE_LANGUAGE, $now, 'production'];
}

function websiteLatestEventSql(string $quoteId, string $country): string
{
    return "SELECT MAX(history.id) FROM website_publication_events history
        WHERE history.quote_id = $quoteId AND history.country_code = $country";
}

function websitePublicationOptions(array $data): array
{
    $country = websitePublicationCountry($data);
    $page = max(1, min(100000, (int) input($data, 'page', 8)));
    $limit = max(1, min(50, (int) (input($data, 'pageSize', 4) ?: 20)));
    $offset = ($page - 1) * $limit;
    $search = input($data, 'search', 200);
    $filter = match (input($data, 'result', 10) ?: 'all') {
        'all' => '1 = 1', 'eligible' => 'assessment.exclusion IS NULL', 'excluded' => 'assessment.exclusion IS NOT NULL',
        default => throw new InputError('Choose a valid website eligibility filter.'),
    };
    db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    return transaction(function () use ($country, $limit, $offset, $search, $filter): array {
        $now = (string) query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
        $params = websiteAssessmentParams($country, $now);
        $sql = assessedCatalogSql(website: true) . " SELECT COUNT(*) total, COUNT(*) - COUNT(exclusion) eligible FROM assessed";
        $counts = query($sql, $params)->fetch();
        $where = "WHERE $filter";
        if ($search !== '') {
            $where .= ' AND (LOCATE(?, assessment.exact_text) OR LOCATE(?, assessment.candidate_id) OR LOCATE(?, assessment.author))';
            array_push($params, $search, $search, $search);
        }
        $total = query(assessedCatalogSql(website: true) . " SELECT COUNT(*) FROM assessed assessment $where", $params)->fetchColumn();
        $latest = websiteLatestEventSql('assessment.id', 'scope.country_code');
        $rows = query(assessedCatalogSql(website: true) . "
            SELECT assessment.id, assessment.candidate_id, assessment.exact_text, assessment.author, assessment.exclusion,
                q.review_version, COALESCE(published.id, 0) AS listing_revision, published.occurred_at AS changed_at,
                CASE WHEN published.operation = 'publish' AND listed.withdrawn_at IS NULL
                    AND listed.source_review_version = q.review_version AND assessment.exclusion IS NULL THEN 'listed'
                    WHEN published.operation = 'publish' THEN 'withheld'
                    WHEN published.operation = 'unlist' THEN 'unlisted'
                    ELSE 'never_listed'
                END AS listing
            FROM assessed assessment JOIN quotes q ON q.id = assessment.id CROSS JOIN release_scope scope
            LEFT JOIN website_publication_events published ON published.id = ($latest)
            LEFT JOIN public_web_quotes listed ON listed.quote_id = q.id AND listed.country_code = scope.country_code
            $where ORDER BY assessment.id LIMIT $limit OFFSET $offset", $params)->fetchAll();
        $ownerPublished = query('SELECT COUNT(*) FROM (' . websiteOwnerListingsSql('UTC_TIMESTAMP(6)', '?')
            . ') owner_public', [WEBSITE_LANGUAGE])->fetchColumn();
        return ['country' => $country, 'language' => WEBSITE_LANGUAGE, 'total' => (int) $total,
            'owner_published' => (int) $ownerPublished,
            'eligible' => (int) $counts['eligible'], 'catalog_total' => (int) $counts['total'], 'rows' => $rows,
            'verified_visitor_mapping' => in_array($country, websiteVerifiedPeers(), true)];
    });
}

function changeWebsitePublication(string $operation, array $data): array
{
    $id = positiveId($data['id'] ?? null);
    $country = websitePublicationCountry($data);
    $reason = $operation === 'unlist' ? input($data, 'reason', 500, true) : null;
    $request = catalogRequestId($data);
    $revision = input($data, 'listing_revision', 20, true);
    $reviewVersion = input($data, 'review_version', 10, true);
    if (!ctype_digit($revision) || !ctype_digit($reviewVersion)) {
        throw new InputError('Use the listing and review versions from the publisher preview.');
    }

    return transaction(function () use ($operation, $id, $country, $reason, $request, $revision, $reviewVersion): array {
        if (!query("SELECT id FROM users WHERE id = ? AND role = 'publisher' AND active = TRUE FOR SHARE",
            [userId()])->fetchColumn()) {
            throw new InputError('Website listing requires an active publisher account.', 403);
        }
        // Editorial, source and rights workflows lock this same quote before writing a decision.
        $quote = query('SELECT review_version, language FROM quotes WHERE id = ? FOR UPDATE', [$id])->fetch();
        if (!$quote || strtolower($quote['language']) !== WEBSITE_LANGUAGE) {
            throw new InputError('Quote is outside the supported website language scope.', 404);
        }
        $existing = query('SELECT id, quote_id, country_code, operation, source_review_version, reason
            FROM website_publication_events WHERE actor_id = ? AND request_id = ?', [userId(), $request])->fetch();
        if ($existing) {
            if ((int) $existing['quote_id'] !== $id || $existing['country_code'] !== $country
                || $existing['operation'] !== $operation || $existing['reason'] !== $reason
                || (string) $existing['source_review_version'] !== $reviewVersion) {
                throw new InputError('This publication request ID belongs to a different operation.', 409);
            }
            return ['event_id' => $existing['id'], 'reused' => true];
        }
        if ((string) $quote['review_version'] !== $reviewVersion) {
            throw new InputError('The source review changed. Refresh the website list.', 409);
        }
        $latest = query('SELECT id, operation, source_review_version FROM website_publication_events
            WHERE quote_id = ? AND country_code = ? ORDER BY id DESC LIMIT 1', [$id, $country])->fetch();
        if ((string) ($latest['id'] ?? 0) !== $revision) {
            throw new InputError('The website listing changed. Refresh before trying again.', 409);
        }
        $now = (string) query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
        if ($operation === 'publish') {
            $assessment = query(assessedCatalogSql(website: true) . ' SELECT exclusion FROM assessed WHERE id = ?',
                [...websiteAssessmentParams($country, $now), $id])->fetch();
            if (!$assessment || $assessment['exclusion'] !== null) {
                throw new InputError('Website publication is ineligible: ' . ($assessment['exclusion'] ?? 'out_of_scope') . '.', 409);
            }
            if (($latest['operation'] ?? null) === 'publish' && (string) $latest['source_review_version'] === $reviewVersion) {
                throw new InputError('This quote already has a current website listing.', 409);
            }
            $source = query('SELECT rollout.canonical_url FROM quotes q JOIN LATERAL ('
                . websiteRolloutCitationSql() . ') rollout ON TRUE WHERE q.id = ?', [$id])->fetchColumn();
            query('INSERT INTO public_web_quotes (quote_id, country_code, source_review_version, approved_by, listed_at, source_url)
                VALUES (?, ?, ?, ?, ?, ?) AS incoming ON DUPLICATE KEY UPDATE source_review_version = incoming.source_review_version,
                approved_by = incoming.approved_by, listed_at = incoming.listed_at, source_url = incoming.source_url, primary_category_id = NULL,
                withdrawn_at = NULL, withdrawal_notice = NULL', [$id, $country, $reviewVersion, userId(), $now, $source === false ? null : $source]);
        } else {
            if (($latest['operation'] ?? null) !== 'publish') {
                throw new InputError('There is no active website listing to remove.', 409);
            }
            query("UPDATE public_web_quotes SET withdrawn_at = ?, withdrawal_notice = 'This quote has been withdrawn.'
                WHERE quote_id = ? AND country_code = ?", [$now, $id, $country]);
        }
        try {
            query('INSERT INTO website_publication_events
                (quote_id, country_code, actor_id, source_review_version, request_id, operation, reason, occurred_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$id, $country, userId(), $reviewVersion, $request, $operation, $reason, $now]);
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                throw new InputError('This publication request ID belongs to a different operation.', 409);
            }
            throw $error;
        }
        return ['event_id' => (int) db()->lastInsertId(), 'reused' => false];
    });
}
