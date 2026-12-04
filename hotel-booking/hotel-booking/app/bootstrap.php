<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
$CONFIG = require ROOT_PATH . '/config/config.php';
$GLOBALS['CONFIG'] = $CONFIG;

date_default_timezone_set($CONFIG['app']['timezone']);
if (!empty($CONFIG['app']['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
    ini_set('log_errors', '1');
    ini_set('error_log', ROOT_PATH . '/storage/logs/php-error.log');
}

// ---- base URL (auto-detected from the folder the project lives in)
$docRoot = rtrim(str_replace('\\', '/', (string)(realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '')), '/');
$rootFs  = str_replace('\\', '/', ROOT_PATH);
if (!empty($CONFIG['app']['base_url'])) {
    $base = rtrim($CONFIG['app']['base_url'], '/');
} elseif ($docRoot !== '' && stripos($rootFs, $docRoot) === 0) {
    $base = rtrim(substr($rootFs, strlen($docRoot)), '/');
} else {
    $base = '';
}
define('BASE_URL', $base);
define('APP_NAME', $CONFIG['app']['name']);

// ---- class autoloader (app/*.php)
spl_autoload_register(function (string $class): void {
    $file = ROOT_PATH . '/app/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});
require ROOT_PATH . '/app/helpers.php';

// ---- sessions
// Behind a proxy (Railway terminates HTTPS) the request reaches PHP as http, so trust X-Forwarded-Proto for the cookie flag.
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
session_name('conchita_sess');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// ---- upgrades older installs in place (guest accounts table + bookings.customer_id); no-op after the first run
try { Schema::ensure(); } catch (Throwable $ex) { error_log('Schema upgrade failed: ' . $ex->getMessage()); }

// ---- security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
