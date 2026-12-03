<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/team-library.php';
require $root . '/app/research-library.php';

ini_set('display_errors', '0');
header('Content-Type: text/plain; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

try {
    if (!researchLibraryHttps()) {
        throw new InputError('Page not found.', 404);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new InputError('Method not allowed.', 405);
    }
    startQuotesSession();
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !hash_equals(csrf(), $token)) {
        throw new InputError('Invalid form token.', 403);
    }
    $action = $_POST['mode'] ?? null;
    if ($action === 'leave') {
        unset($_SESSION['research_library_generation']);
    } elseif ($action === 'enter') {
        if (!teamLibraryAuthorized(currentUser())) {
            throw new InputError('Staff access required.', 403);
        }
        $generation = researchLibraryGeneration();
        if ($generation === null || is_file($root . '/config/maintenance.flag')) {
            throw new InputError('Research preview is unavailable.', 404);
        }
        $_SESSION['research_library_generation'] = $generation;
    } else {
        throw new InputError('Invalid preview action.', 400);
    }
    session_write_close();
    header('Cache-Control: private, no-store');
    header('Location: /', true, 303);
} catch (InputError $error) {
    header('Cache-Control: private, no-store');
    http_response_code($error->status);
    exit($error->getMessage());
} catch (Throwable $error) {
    error_log('Quotes research preview: ' . get_class($error) . ' [' . $error->getCode() . ']');
    header('Cache-Control: private, no-store');
    http_response_code(503);
    exit('Research preview is temporarily unavailable.');
}
