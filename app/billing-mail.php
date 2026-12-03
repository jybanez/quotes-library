<?php
declare(strict_types=1);

require_once __DIR__ . '/email-template.php';

function billingMailDisplayName(string $name): string
{
    if (preg_match('/\A[\x20-\x7E]+\z/', $name)) {
        return '"' . addcslashes($name, '\\"') . '"';
    }
    $words = [];
    while ($name !== '') {
        $part = mb_strcut($name, 0, 42, 'UTF-8');
        $words[] = '=?UTF-8?B?' . base64_encode($part) . '?=';
        $name = substr($name, strlen($part));
    }
    return implode("\r\n ", $words);
}

function sendQuotesMail(string $recipient, string $subject, string $body, array $facts = [], ?array $action = null): void
{
    $smtp = billingSmtpSettings();
    $sender = managedServerConfiguration();
    $from = $sender['billing_sender_email'];
    if ($smtp['host'] === '' || $from === null) {
        throw new InputError('Save an SMTP host and sender email address before sending a test.');
    }
    $fromName = $sender['billing_sender_name'];
    $boundary = 'quotes-' . bin2hex(random_bytes(16));
    $headers = [
        'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
        'From: ' . ($fromName === null ? '' : billingMailDisplayName($fromName) . ' ') . '<' . $from . '>',
        'To: <' . $recipient . '>',
        'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n", 9),
        'Message-ID: <' . bin2hex(random_bytes(16)) . substr($from, strrpos($from, '@')) . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    if ($smtp['reply_to'] !== '') {
        $headers[] = 'Reply-To: <' . $smtp['reply_to'] . '>';
    }
    $parts = renderQuotesEmail($subject, $body, $smtp['reply_to'], $facts, $action);
    $message = implode("\r\n", $headers) . "\r\n\r\n";
    foreach (['text' => 'text/plain', 'html' => 'text/html'] as $part => $type) {
        $message .= "--$boundary\r\nContent-Type: $type; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode(preg_replace('/\r\n|\r|\n/', "\r\n", $parts[$part])) . "\r\n";
    }
    $message .= "--$boundary--\r\n";
    $host = str_contains($smtp['host'], ':') ? '[' . $smtp['host'] . ']' : $smtp['host'];
    $scheme = $smtp['encryption'] === 'tls' ? 'smtps' : 'smtp';
    $offset = 0;
    $options = [
        CURLOPT_PROTOCOLS => CURLPROTO_SMTP | CURLPROTO_SMTPS,
        CURLOPT_USE_SSL => CURLUSESSL_ALL,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROXY => '',
        CURLOPT_CONNECTTIMEOUT => $smtp['timeout'],
        CURLOPT_TIMEOUT => $smtp['timeout'] + 10,
        CURLOPT_MAIL_FROM => '<' . $from . '>',
        CURLOPT_MAIL_RCPT => ['<' . $recipient . '>'],
        CURLOPT_UPLOAD => true,
        CURLOPT_INFILESIZE => strlen($message),
        CURLOPT_READFUNCTION => static function ($connection, $stream, int $length) use ($message, &$offset): string {
            $chunk = substr($message, $offset, $length);
            $offset += strlen($chunk);
            return $chunk;
        },
        CURLOPT_RETURNTRANSFER => true,
    ];
    if ($smtp['username'] !== '') {
        $options[CURLOPT_USERNAME] = $smtp['username'];
        $options[CURLOPT_PASSWORD] = managedServerCredential('billing_smtp_password') ?? '';
    }
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && ini_get('curl.cainfo') === '') {
        $options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
    }
    $connection = curl_init($scheme . '://' . $host . ':' . $smtp['port']);
    curl_setopt_array($connection, $options);
    if (curl_exec($connection) === false) {
        $error = match (curl_errno($connection)) {
            67 => 'The mail server rejected SMTP authentication. Check the saved username and password.', // CURLE_LOGIN_DENIED
            CURLE_SSL_PEER_CERTIFICATE, CURLE_SSL_CONNECT_ERROR, CURLE_FTP_SSL_FAILED =>
                'The secure SMTP connection could not be established. Check the host, port, and encryption.',
            CURLE_OPERATION_TIMEDOUT => 'The SMTP request timed out. The mail server may have accepted the message.',
            default => 'The SMTP server did not confirm acceptance of the test message. Check the saved SMTP settings and recipient.',
        };
        throw new InputError($error, 502);
    }
}
