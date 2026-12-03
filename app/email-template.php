<?php
declare(strict_types=1);

function renderQuotesEmail(string $heading, string $body, string $replyTo, array $facts = [], ?array $action = null): array
{
    $origin = 'https://quotes.wizaya.com';
    $actionUrl = null;
    if ($action !== null) {
        if (!preg_match('~\A/(?!/)[^\\\\\s\x00-\x1f\x7f]*\z~D', $action['path'])) {
            throw new InvalidArgumentException('Email actions require a Quotes Library page path.');
        }
        $actionUrl = $origin . $action['path'];
    }

    $text = ['Quotes Library', $heading, $body];
    if ($facts !== []) {
        $lines = [];
        foreach ($facts as $label => $value) {
            $lines[] = $label . ': ' . $value;
        }
        $text[] = implode("\n", $lines);
    }
    if ($actionUrl !== null) {
        $text[] = $action['label'] . ': ' . $actionUrl;
    }
    $text[] = $replyTo !== '' ? 'Questions? Contact ' . $replyTo . '.' : 'Quotes Library: ' . $origin;

    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ob_start();
    require __DIR__ . '/views/email-renewal-summary.php';
    return ['text' => implode("\n\n", $text), 'html' => ob_get_clean()];
}
