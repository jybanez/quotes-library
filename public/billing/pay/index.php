<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
$root = dirname(__DIR__, 3);
require $root . '/app/common.php';
require $root . '/app/http.php';
$legacyPaymentEnvironment = 'live';
require $root . '/app/views/paddle-payment-link.php';
