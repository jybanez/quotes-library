<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';

$email = normalizedEmail($argv[1] ?? '');
$action = $argv[2] ?? '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($action, ['grant', 'revoke'], true)) {
    fwrite(STDERR, "Usage: php bin/rights-authority.php <reviewer-email> grant|revoke\n");
    exit(2);
}
$admin = new PDO('mysql:host=127.0.0.1;dbname=wizaya_quotes;charset=utf8mb4', getenv('QUOTES_DB_ADMIN') ?: 'root',
    getenv('QUOTES_DB_ADMIN_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($action === 'grant') {
    $statement = $admin->prepare("INSERT INTO rights_reviewers (user_id)
        SELECT id FROM users WHERE email = ? AND role = 'reviewer' AND active = TRUE
        ON DUPLICATE KEY UPDATE granted_at = rights_reviewers.granted_at");
    $statement->execute([$email]);
    $check = $admin->prepare('SELECT 1 FROM rights_reviewers r JOIN users u ON u.id = r.user_id
        WHERE u.email = ? AND u.role = ? AND u.active = TRUE');
    $check->execute([$email, 'reviewer']);
    if (!$check->fetchColumn()) {
        fwrite(STDERR, "An active reviewer account is required.\n");
        exit(2);
    }
    fwrite(STDOUT, "Rights authority is enabled for $email.\n");
} else {
    $statement = $admin->prepare('DELETE r FROM rights_reviewers r JOIN users u ON u.id = r.user_id WHERE u.email = ?');
    $statement->execute([$email]);
    fwrite(STDOUT, "Rights authority is disabled for $email.\n");
}
