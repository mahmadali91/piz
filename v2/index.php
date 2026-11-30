<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

use PIZ\V2\Controllers\WebController;
use PIZ\V2\Auth;

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uri = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$path = preg_replace('#^/v2#', '', $uri) ?: '/';
$path = '/' . trim($path, '/');
if ($path === '/') {
    $path = '/';
}

if ($method === 'POST' && $path !== '/healthz') {
    verify_csrf_v2();
}

$controller = new WebController();

try {
    if ($path === '/healthz') {
        $controller->health();
        return;
    }
    if ($path === '/login') {
        $method === 'POST' ? $controller->login() : $controller->loginForm();
        return;
    }
    if ($path === '/logout' && $method === 'POST') {
        $controller->logout();
        return;
    }
    if ($path === '/starting') {
        $method === 'POST' ? $controller->saveStarting() : $controller->starting();
        return;
    }
    if ($path === '/shift/open' && $method === 'POST') {
        $controller->openShift();
        return;
    }
    if (preg_match('#^/shift/(\d+)/draft$#', $path, $m) && $method === 'POST') {
        $controller->draft($m[1]);
        return;
    }
    if (preg_match('#^/shift/(\d+)/close$#', $path, $m)) {
        $method === 'POST' ? $controller->closeSave($m[1]) : $controller->closeForm($m[1]);
        return;
    }
    if (preg_match('#^/shift/(\d+)/edit$#', $path, $m)) {
        $method === 'POST' ? $controller->editSave($m[1]) : $controller->editForm($m[1]);
        return;
    }
    if (preg_match('#^/shift/(\d+)/cancel-edit$#', $path, $m)) {
        $controller->cancelEdit($m[1]);
        return;
    }
    if (preg_match('#^/shift/(\d+)$#', $path, $m)) {
        $controller->view($m[1]);
        return;
    }
    if ($path === '/api/lock') {
        $controller->apiLock();
        return;
    }
    if ($path === '/api/heartbeat' && $method === 'POST') {
        $controller->apiHeartbeat();
        return;
    }
    if ($path === '/unlock' && $method === 'POST') {
        $controller->unlock();
        return;
    }
    if ($path === '/analytics/csv') {
        $controller->analyticsCsv();
        return;
    }
    if ($path === '/products') {
        $controller->products();
        return;
    }
    if ($path === '/products/save' && $method === 'POST') {
        $controller->productSave();
        return;
    }
    if ($path === '/products/toggle' && $method === 'POST') {
        $controller->productToggle();
        return;
    }
    if ($path === '/products/prices' && $method === 'POST') {
        $controller->productPrices();
        return;
    }
    if ($path === '/products/import' && $method === 'POST') {
        $controller->productImport();
        return;
    }
    if ($path === '/products/template') {
        $controller->productTemplate();
        return;
    }
    if (preg_match('#^/products/price-history/(\d+)$#', $path, $m)) {
        $controller->productPriceHistory($m[1]);
        return;
    }
    if ($path === '/products/export') {
        $controller->productExport();
        return;
    }
    if ($path === '/shifts') {
        $controller->shifts();
        return;
    }
    if ($path === '/analytics') {
        $controller->analytics();
        return;
    }
    if ($path === '/') {
        $controller->home();
        return;
    }
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><title>404</title><p style="font:16px system-ui;padding:30px">Страница не найдена.</p>';
} catch (\Throwable $e) {
    error_log('[PIZ v2] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Ошибка</title><p style="font:16px system-ui;padding:30px">Ошибка сервера. Попробуйте обновить страницу.</p>';
}
