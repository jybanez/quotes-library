<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-google.php';

function driveMusicImportConfigForUser(?array $user): ?array
{
    if (strtolower($_SERVER['HTTPS'] ?? '') !== 'on' || ($user['role'] ?? null) !== 'customer') {
        return null;
    }
    $userId = (int) ($user['id'] ?? 0);
    $settings = databaseConfig()['drive_music_import'] ?? null;
    if ($userId <= 0 || !is_array($settings)) {
        return null;
    }
    $allowedIds = $settings['allowed_user_ids'] ?? null;
    $allowed = match ($settings['mode'] ?? null) {
        'allowlist' => is_array($allowedIds) && array_is_list($allowedIds)
            && !array_filter($allowedIds, static fn($id): bool => !is_int($id) || $id <= 0)
            && in_array($userId, $allowedIds, true),
        'all_eligible' => !array_key_exists('allowed_user_ids', $settings),
        default => false,
    };
    if (!$allowed || is_file(dirname(__DIR__) . '/config/maintenance.flag')
        || managedServerConfiguration()['maintenance_enabled'] || customerMediaQuotaBytes($userId) <= 0) {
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
