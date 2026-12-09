<?php
declare(strict_types=1);

function managedServerConfiguration(): array
{
    static $settings;
    if ($settings === null) {
        $settings = query('SELECT version, google_oauth, paddle_sandbox, paddle_live, catalog_signing, maintenance_enabled,
            billing_sender_email, billing_sender_name, billing_smtp, billing_smtp_password, billing_checkout
            FROM managed_server_configuration WHERE id = 1')->fetch() ?: throw new RuntimeException('Server configuration is missing.');
    }
    return $settings;
}

function billingSmtpSettings(): array
{
    $saved = managedServerConfiguration()['billing_smtp'];
    return ($saved === null ? [] : json_decode($saved, true, flags: JSON_THROW_ON_ERROR)) + [
        'host' => '', 'port' => 587, 'encryption' => 'starttls', 'username' => '',
        'reply_to' => '', 'timeout' => 10,
    ];
}

function serverConfigurationKey(): string
{
    $path = databaseConfig()['server_configuration_key_file'] ?? dirname(__DIR__, 3) . '/private/quotes/system-settings.key';
    $key = is_readable($path) ? file_get_contents($path, false, null, 0, 33) : false;
    if (!is_string($key) || strlen($key) !== 32) {
        throw new RuntimeException('The server configuration encryption key is unavailable.');
    }
    return $key;
}

function protectServerConfiguration(string $field, string $value): string
{
    $nonce = random_bytes(12);
    $ciphertext = openssl_encrypt($value, 'aes-256-gcm', serverConfigurationKey(), OPENSSL_RAW_DATA, $nonce, $tag, $field);
    if ($ciphertext === false) {
        throw new RuntimeException('The server configuration could not be encrypted.');
    }
    return $nonce . $tag . $ciphertext;
}

function managedServerCredential(string $field): ?string
{
    return openServerConfigurationCredential($field, managedServerConfiguration()[$field]);
}

function openServerConfigurationCredential(string $field, ?string $stored): ?string
{
    if ($stored === null) {
        return null;
    }
    if (strlen($stored) <= 28) {
        throw new RuntimeException('The stored server credential is invalid.');
    }
    $value = openssl_decrypt(substr($stored, 28), 'aes-256-gcm', serverConfigurationKey(), OPENSSL_RAW_DATA,
        substr($stored, 0, 12), substr($stored, 12, 16), $field);
    if ($value === false) {
        throw new RuntimeException('The stored server credential could not be decrypted.');
    }
    return $value;
}
