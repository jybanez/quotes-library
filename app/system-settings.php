<?php
declare(strict_types=1);

const SYSTEM_IMAGE_LIMIT_MB = 16;
const SYSTEM_MP3_LIMIT_MB = 32;

function systemSettings(): array
{
    static $settings;
    if ($settings === null) {
        $settings = query('SELECT version, google_sign_in, image_limit_mb, mp3_limit_mb
            FROM system_settings WHERE id = 1')->fetch();
        if (!$settings) {
            throw new RuntimeException('The system settings record is missing.');
        }
    }
    return $settings;
}

function systemGoogleSignInEnabled(): bool
{
    $override = systemSettings()['google_sign_in'];
    return $override === null ? (databaseConfig()['google_oauth_enabled'] ?? false) === true : (bool) $override;
}
