<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

use PIZ\V3\Controllers\AnalyticsController;
use PIZ\V3\Controllers\ShiftController;
use PIZ\V3\Controllers\WebController;

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uri = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$path = '/' . trim((string) preg_replace('#^/v3#', '', $uri), '/');

if ($method === 'POST') {
    verify_csrf_v3();
}

$web = new WebController();
$shift = new ShiftController();
$analytics = new AnalyticsController();

/** @var array<string,array{0:string,1:callable}> $routes  "METHOD path" => handler; {id} подставляется регуляркой */
$routes = [
    ['GET', '#^/$#', fn () => $shift->home()],
    ['GET', '#^/healthz$#', fn () => $web->health()],
    ['GET', '#^/login$#', fn () => $web->loginForm()],
    ['POST', '#^/login$#', fn () => $web->login()],
    ['POST', '#^/logout$#', fn () => $web->logout()],

    ['GET', '#^/starting$#', fn () => $shift->startingForm()],
    ['POST', '#^/starting$#', fn () => $shift->startingSave()],

    ['POST', '#^/shift/open$#', fn () => $shift->open()],
    ['GET', '#^/shift/(\d+)$#', fn (string $id) => $shift->view($id)],
    ['GET', '#^/shift/(\d+)/pdf$#', fn (string $id) => $shift->pdf($id)],
    ['GET', '#^/shift/(\d+)/close$#', fn (string $id) => $shift->closeForm($id)],
    ['POST', '#^/shift/(\d+)/close$#', fn (string $id) => $shift->closeSave($id)],
    ['POST', '#^/shift/(\d+)/draft$#', fn (string $id) => $shift->draft($id)],
    ['GET', '#^/shift/(\d+)/edit$#', fn (string $id) => $shift->editForm($id)],
    ['POST', '#^/shift/(\d+)/edit$#', fn (string $id) => $shift->editSave($id)],
    ['POST', '#^/shift/(\d+)/cancel-edit$#', fn (string $id) => $shift->editCancel($id)],
    ['GET', '#^/shift/(\d+)/cancel-edit$#', fn (string $id) => $shift->editCancel($id)],
    ['POST', '#^/unlock$#', fn () => $shift->unlock()],
    ['GET', '#^/shifts$#', fn () => $shift->shifts()],

    ['GET', '#^/api/lock$#', fn () => $shift->apiLock()],
    ['POST', '#^/api/heartbeat$#', fn () => $shift->apiHeartbeat()],

    ['GET', '#^/analytics$#', fn () => $analytics->index()],
    ['GET', '#^/analytics/csv$#', fn () => $analytics->csv()],

    ['GET', '#^/products$#', fn () => $web->products()],
    ['POST', '#^/products/save$#', fn () => $web->productSave()],
    ['POST', '#^/products/toggle$#', fn () => $web->productToggle()],
    ['POST', '#^/products/prices$#', fn () => $web->productPrices()],
    ['POST', '#^/products/import$#', fn () => $web->productImport()],
    ['GET', '#^/products/template$#', fn () => $web->productTemplate()],
    ['GET', '#^/products/export$#', fn () => $web->productExport()],
    ['GET', '#^/products/price-history/(\d+)$#', fn (string $id) => $web->productPriceHistory($id)],
];

try {
    foreach ($routes as [$m, $pattern, $handler]) {
        if ($m === $method && preg_match($pattern, $path, $matches)) {
            $handler(...array_slice($matches, 1));
            return;
        }
    }
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><title>404</title><p style="font:16px system-ui;padding:30px">Страница не найдена.</p>';
} catch (\Throwable $e) {
    error_log('[PIZ v3] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (is_json_request()) {
        json_response(['ok' => false, 'error' => 'Внутренняя ошибка сервера.'], 500);
    }
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Ошибка</title><p style="font:16px system-ui;padding:30px">Ошибка сервера. Попробуйте обновить страницу.</p>';
}
