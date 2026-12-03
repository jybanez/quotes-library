<?php
declare(strict_types=1);

function databaseConfig(): array
{
    static $config;
    if ($config === null) {
        $file = dirname(__DIR__) . '/config/local.php';
        // Account plan changes must take effect without waiting for OPcache revalidation.
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($file, true);
        }
        $config = require $file;
    }
    return $config;
}

function connectDatabase(array $config): PDO
{
    return new PDO($config['dsn'], $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
    ]);
}

function db(): PDO
{
    static $db;
    return $db ??= connectDatabase(databaseConfig());
}

function query(string $sql, array $params = [], ?PDO $connection = null): PDOStatement
{
    $statement = ($connection ?? db())->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function transaction(callable $operation): mixed
{
    db()->beginTransaction();
    try {
        $result = $operation();
        db()->commit();
        return $result;
    } catch (Throwable $error) {
        db()->rollBack();
        throw $error;
    }
}

final class InputError extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}

function input(array $data, string $field, int $limit, bool $required = false): string
{
    $value = $data[$field] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        throw new InputError("Invalid value for $field.");
    }
    $value = trim($value);
    if (mb_strlen($value) > $limit || ($required && $value === '')) {
        throw new InputError("Check $field (maximum $limit characters).");
    }
    return $value;
}

function normalizedEmail(string $value): string
{
    return strtolower(trim($value));
}

function jsonValue(mixed $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
}

function userId(): int
{
    return (int) $_SESSION['user_id'];
}

function categoryList(?PDO $connection = null): array
{
    return query('SELECT id, label FROM categories ORDER BY label', [], $connection)->fetchAll();
}

function isReviewer(?array $user): bool
{
    return ($user['role'] ?? null) === 'reviewer';
}

function positiveId(mixed $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new InputError('Choose a valid record.');
    }
    return $id;
}

function requireCategory(string $id): void
{
    if (!query('SELECT id FROM categories WHERE id = ?', [$id])->fetchColumn()) {
        throw new InputError('Choose an existing category.');
    }
}
