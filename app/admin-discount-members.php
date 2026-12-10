<?php
declare(strict_types=1);

function adminDiscountMembersResponse(array $campaign, string $view): never
{
    if ($view === 'search' && $campaign['eligibility'] === 'selected' && !$campaign['archived']) {
        reply(adminDiscountMemberDirectory(input($_GET, 'member_query', 120), isset($_GET['after']) ? positiveId($_GET['after']) : 0));
    }
    if ($view !== 'list') {
        throw new InputError('This campaign has no member picker.', 404);
    }
    $complimentary = $campaign['campaign_type'] === 'complimentary';
    $environment = $complimentary ? null : input($_GET, 'environment', 7, true);
    if (!$complimentary && !in_array($environment, ['sandbox', 'live'], true)) {
        throw new InputError('Choose Sandbox or Live.');
    }
    $after = isset($_GET['after']) ? positiveId($_GET['after']) : 0;
    reply(adminDiscountMemberList($campaign, $environment, $after));
}

function adminDiscountMemberDirectory(string $term, int $after): array
{
    $rows = query("SELECT id, full_name, email FROM users WHERE role='customer' AND active=TRUE AND id>?
        AND (?='' OR LOCATE(?, email)>0 OR LOCATE(?, full_name)>0) ORDER BY id LIMIT 51",
        [$after, $term, strtolower($term), $term])->fetchAll();
    return ['rows' => array_map('adminDiscountMemberIdentity', array_slice($rows, 0, 50)),
        'next' => count($rows) > 50 ? (string) $rows[49]['id'] : null];
}

function adminDiscountMemberIdentity(array $row): array
{
    return ['id' => (string) $row['id'], 'name' => (string) ($row['full_name'] ?? ''), 'email' => $row['email']];
}

function adminDiscountMemberList(array $campaign, ?string $environment, int $after): array
{
    $selected = $campaign['eligibility'] === 'selected' ? json_decode($campaign['member_ids'], true, flags: JSON_THROW_ON_ERROR) : [];
    if (($campaign['campaign_type'] ?? 'paddle') === 'complimentary') {
        $redemptions = 'SELECT user_id, 1 AS redeemed, claimed_at AS redeemed_at
            FROM complimentary_access_claims WHERE campaign_id=? AND user_id>?';
        $params = [$campaign['id'], $after];
    } else {
        $redemptions = "SELECT user_id, 1 AS redeemed, redeemed_at FROM discount_campaign_claims
            WHERE campaign_id=? AND environment=? AND user_id>?
            UNION ALL
            SELECT r.user_id, 1, NULL FROM discount_campaign_redemptions r
            WHERE r.campaign_id=? AND r.environment=? AND r.user_id>? AND r.state='redeemed'
            AND NOT EXISTS (SELECT 1 FROM discount_campaign_claims c
                WHERE c.environment=r.environment AND c.transaction_id=r.transaction_id)";
        $params = [$campaign['id'], $environment, $after, $campaign['id'], $environment, $after];
    }
    $eligibleRows = '';
    if ($selected) {
        $eligibleRows = 'UNION ALL SELECT id, 0, NULL FROM users WHERE id>? AND id IN ('
            . implode(',', array_fill(0, count($selected), '?')) . ')';
        array_push($params, $after, ...$selected);
    }
    $rows = query("SELECT u.id, u.full_name, u.email, SUM(a.redeemed) AS redemptions, MAX(a.redeemed_at) AS redeemed_at
        FROM ($redemptions $eligibleRows) a JOIN users u ON u.id=a.user_id
        GROUP BY u.id,u.full_name,u.email ORDER BY u.id LIMIT 26", $params)->fetchAll();
    $members = array_map(static fn(array $row): array => adminDiscountMemberIdentity($row) + [
        'redeemed' => (int) $row['redemptions'] > 0, 'redemptions' => (int) $row['redemptions'], 'redeemedAt' => $row['redeemed_at'],
        'selected' => in_array((int) $row['id'], $selected, true),
    ], array_slice($rows, 0, 25));
    return ['rows' => $members, 'next' => count($rows) > 25 ? $members[24]['id'] : null];
}
