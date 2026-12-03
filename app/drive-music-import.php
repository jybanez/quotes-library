<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-google.php';

function driveMusicImportConfig(): ?array
{
    $settings = databaseConfig()['drive_music_import'] ?? null;
    if (!is_array($settings) || ($settings['enabled'] ?? false) !== true) {
        return null;
    }
    $clientId = quotesGoogleCredentials()['client_id'] ?? '';
    $browserKey = $settings['browser_key'] ?? null;
    $projectNumber = $settings['project_number'] ?? null;
    if ($clientId === '' || !is_string($browserKey) || !preg_match('/\AAIza[A-Za-z0-9_-]{24,96}\z/D', $browserKey)
        || !is_string($projectNumber) || !preg_match('/\A[0-9]{6,20}\z/D', $projectNumber)) {
        return null;
    }
    return ['clientId' => $clientId, 'browserKey' => $browserKey, 'projectNumber' => $projectNumber];
}

function driveMusicImportIsHttps(): bool
{
    return strtolower($_SERVER['HTTPS'] ?? '') === 'on';
}
