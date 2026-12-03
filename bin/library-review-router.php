<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
$path = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
if ($path === '/') {
    header('Location: /library', true, 302);
    exit;
}
if ($path === '/library' || str_starts_with($path, '/library/')) {
    require dirname(__DIR__) . '/public/library/index.php';
    return true;
}
return false;
