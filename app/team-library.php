<?php
declare(strict_types=1);

function teamLibraryConfigPath(): string
{
    return dirname(__DIR__, 3) . '/private/quotes/team-library.php';
}

function teamLibraryEnabled(): bool
{
    return is_file(teamLibraryConfigPath());
}

function teamLibraryAuthorized(?array $user): bool
{
    return in_array($user['role'] ?? null, ['administrator', 'reviewer', 'publisher'], true);
}

function teamLibraryScope(): array
{
    if (!teamLibraryEnabled() || strtolower($_SERVER['HTTPS'] ?? '') !== 'on'
        || strtolower($_SERVER['HTTP_HOST'] ?? '') !== 'quotes.wizaya.com') {
        throw new InputError('Team test catalog unavailable.', 404);
    }

    startQuotesSession();
    $visitor = currentUser();
    session_write_close();
    if (!$visitor) {
        throw new InputError('Sign in with a Quotes team account.', 401);
    }
    if (!teamLibraryAuthorized($visitor)) {
        throw new InputError('The team test catalog requires staff access.', 403);
    }

    $settings = require teamLibraryConfigPath();
    $catalog = require $settings['catalog_config'];
    $connection = connectDatabase($catalog);
    if ($connection->query('SELECT DATABASE()')->fetchColumn() !== 'wizaya_quotes_sandbox_526') {
        throw new RuntimeException('The team test catalog requires its isolated fixture database.');
    }

    [$country] = rightsScope(['country' => $settings['country'] ?? '', 'use' => 'public_web_display'], PUBLIC_WEB_USES);
    $language = input($settings, 'language', 12, true);
    if (!validQuoteLanguage($language)) {
        throw new RuntimeException('Invalid team test catalog language.');
    }
    return [
        'origin' => 'https://quotes.wizaya.com',
        'preview' => true,
        'team' => true,
        'country' => $country,
        'language' => strtolower($language),
        'connection' => $connection,
        'visitor' => $visitor,
        'reflections_path' => $settings['reflections'],
        'now' => (string) $connection->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(),
    ];
}
