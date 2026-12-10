<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/customer-area.php';

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (in_array($method, ['GET', 'HEAD'], true)) {
    header('Location: /pricing/?claim=1', true, 302);
    exit;
}
if ($method !== 'POST') {
    header('Allow: GET, HEAD, POST');
    reply(['error' => 'Method not allowed.'], 405);
}
startQuotesSession();
$user = currentUser();
try {
    if (($user['role'] ?? null) !== 'customer') {
        reply(['error' => 'Sign in with a customer account to claim access.', 'signIn' => $user === null], 403);
    }
    $provided = $_POST['csrf'] ?? null;
    if (!is_string($provided) || !hash_equals(csrf(), $provided)) {
        throw new InputError('This session changed. Reload the page and try again.', 403);
    }
    $userId = (int) $user['id'];
    $intent = input($_POST, 'intent', 7, true);
    if (!in_array($intent, ['preview', 'claim'], true)) {
        throw new InputError('Choose a claim action.');
    }
    $notification = input($_POST, 'notification', 20);
    if ($notification !== '') {
        $noticeId = positiveId($notification);
        $code = query("SELECT c.code FROM customer_notifications n JOIN discount_campaigns c ON c.id=n.source_id
            WHERE n.id=? AND n.recipient_id=? AND n.kind='complimentary_campaign' AND c.campaign_type='complimentary'",
            [$noticeId, $userId])->fetchColumn();
        if (!$code) {
            throw new InputError('This complimentary offer is unavailable.', 404);
        }
        markCustomerNotificationsRead($userId, $noticeId);
    } else {
        $code = input($_POST, 'code', 32, true);
    }
    session_write_close();
    $plan = input($_POST, 'plan', 20);
    $grant = complimentaryClaim($userId, $code, $plan === '' ? null : $plan, preview: $intent === 'preview');
    if (isset($grant['choices'])) {
        $choices = [];
        foreach ($grant['choices'] as $id => $label) {
            $choices[] = ['id' => (string) $id, 'label' => $label];
        }
        reply(['choices' => $choices, 'months' => $grant['months']]);
    }
    $label = complimentaryPlans()[$grant['plan_id']]['label'] ?? 'Complimentary plan';
    reply(['plan' => $label, 'ends' => complimentaryAccessEndLabel($grant['ends_at']), 'billing' => '/dashboard/?section=billing']);
} catch (InputError $error) {
    reply(['error' => $error->getMessage()], $error->status);
}
