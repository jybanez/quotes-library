<?php
declare(strict_types=1);

[$path, $queryString] = array_pad(explode('?', $_SERVER['REQUEST_URI'] ?? '', 2), 2, '');
if ($path === '/sign-in/index.php' && in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    header('Location: /sign-in/' . ($queryString !== '' ? '?' . $queryString : ''), true, 308);
    exit;
}
header('Location: /?auth=sign-in', true, 302);
exit;
