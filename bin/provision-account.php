<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';

$email = normalizedEmail($argv[1] ?? '');
$role = $argv[2] ?? '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254
    || !in_array($role, ['administrator', 'reviewer', 'publisher', 'customer'], true)) {
    fwrite(STDERR, "Usage: provide a password on standard input and pass an email and role.\n");
    exit(2);
}
$password = rtrim((string) fgets(STDIN), "\r\n");
if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
    fwrite(STDERR, "Use a password between 12 and 72 bytes.\n");
    exit(2);
}

$admin = new PDO('mysql:host=127.0.0.1;dbname=wizaya_quotes;charset=utf8mb4', getenv('QUOTES_DB_ADMIN') ?: 'root',
    getenv('QUOTES_DB_ADMIN_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$insert = $admin->prepare('INSERT INTO users (email, password_hash, role) VALUES (?, ?, ?)');
try {
    $insert->execute([$email, password_hash($password, PASSWORD_DEFAULT), $role]);
} catch (PDOException $error) {
    if (($error->errorInfo[1] ?? null) === 1062) {
        fwrite(STDERR, "That email already has an account.\n");
        exit(2);
    }
    throw $error;
}
fwrite(STDOUT, "Created $role account for $email.\n");
