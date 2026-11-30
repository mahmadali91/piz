<?php
declare(strict_types=1);

define('V3_ROOT', dirname(__DIR__));
define('V3_BASE', '/v3');
define('V3_VERSION', '3.3.1');
define('V3_DB_PREFIX', getenv('V3_DB_PREFIX') ?: 'v3_');

spl_autoload_register(static function (string $class): void {
    $prefix = 'PIZ\\V3\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = V3_ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require_once V3_ROOT . '/src/helpers.php';

date_default_timezone_set('Europe/Moscow');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
$logDir = V3_ROOT . '/storage/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
}
ini_set('error_log', $logDir . '/php-error.log');

set_exception_handler(static function (Throwable $e): void {
    error_log('[PIZ v3] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (is_json_request()) {
        json_response(['ok' => false, 'error' => 'Внутренняя ошибка сервера.'], 500);
    }
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Ошибка</title><p style="font:16px system-ui;padding:30px">Внутренняя ошибка. Попробуйте обновить страницу.</p>';
    exit;
});

$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => V3_BASE . '/',
    'domain' => '',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_name('piz_v3_session');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$configFile = dirname(V3_ROOT) . '/config/config.php';
$config = is_file($configFile) ? require $configFile : [];
$config = is_array($config) ? $config : [];
$GLOBALS['v3_config'] = $config;
PIZ\V3\Database::connect($config['db'] ?? []);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; form-action 'self'; base-uri 'self'; frame-ancestors 'self'; object-src 'none'");
if ($https) {
    header('Strict-Transport-Security: max-age=31536000');
}
