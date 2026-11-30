<?php
declare(strict_types=1);
namespace PIZ\V3\Controllers;

use PIZ\V3\Auth;
use PIZ\V3\Database;
use PIZ\V3\ShiftService;
use PIZ\V3\ProductService;
use PIZ\V3\ImageUploader;
use PIZ\V3\View;

final class WebController
{
    public function loginForm(): void
    {
        if (Auth::check()) {
            redirect_v3('');
        }
        View::render('login', ['title' => 'Вход'], 'none');
    }

    public function login(): void
    {
        if (Auth::check()) {
            redirect_v3('');
        }
        $login = (string) ($_POST['login'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $user = Auth::attempt($login, $password);
        if (!$user) {
            View::render('login', ['title' => 'Вход', 'error' => 'Неверный логин или пароль.', 'oldLogin' => $login], 'none');
            return;
        }
        Auth::login($user);
        redirect_v3('');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect_v3('login');
    }

    public function products(): void
    {
        Auth::requireLogin();
        $query = trim((string) ($_GET['q'] ?? ''));
        $category = trim((string) ($_GET['category'] ?? ''));
        $lowOnly = isset($_GET['low']);
        $archived = isset($_GET['archived']);
        $all = ShiftService::products();
        $stock = ShiftService::currentStockMap();
        $products = array_values(array_filter($all, static function (array $p) use ($query, $category, $lowOnly, $archived, $stock): bool {
            if ($archived === false && (int) $p['active'] !== 1) {
                return false;
            }
            if ($category !== '' && (string) $p['category'] !== $category) {
                return false;
            }
            if ($lowOnly && (int) ($stock[(int) $p['id']] ?? 0) > (int) $p['low_stock']) {
                return false;
            }
            if ($query !== '') {
                $needle = mb_strtolower($query);
                return str_contains(mb_strtolower((string) $p['name']), $needle)
                    || str_contains(mb_strtolower((string) $p['sku']), $needle)
                    || str_contains(mb_strtolower((string) $p['category']), $needle);
            }
            return true;
        }));
        $categories = ProductService::categories();
        $activeCount = 0;
        $units = 0;
        $lowCount = 0;
        foreach ($all as $p) {
            if ((int) $p['active'] !== 1) { continue; }
            $activeCount++;
            $qty = (int) ($stock[(int) $p['id']] ?? 0);
            $units += $qty;
            if ($qty <= (int) $p['low_stock']) { $lowCount++; }
        }
        View::render('products', [
            'title' => 'Товары',
            'user' => Auth::user(),
            'products' => $products,
            'categories' => $categories,
            'query' => $query,
            'category' => $category,
            'lowOnly' => $lowOnly,
            'archived' => $archived,
            'stock' => $stock,
            'total' => count($all),
            'activeCount' => $activeCount,
            'units' => $units,
            'lowCount' => $lowCount,
            'canManage' => Auth::isAdmin(),
        ]);
    }

    public function productSave(): void
    {
        Auth::requireAdmin();
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $sku = trim((string) ($_POST['sku'] ?? ''));
        $category = trim((string) ($_POST['category'] ?? ''));
        $unit = trim((string) ($_POST['unit'] ?? ''));
        $sale = v3_kop($_POST['sale_price'] ?? null);
        $purchase = v3_kop($_POST['purchase_price'] ?? null);
        $lowStock = (int) ($_POST['low_stock'] ?? 3);

        if ($name === '' || mb_strlen($name) > 160) {
            flash('error', 'Укажите название товара (до 160 символов).');
            redirect_v3('products');
        }
        if ($sale === null || $sale <= 0) {
            flash('error', 'Укажите цену продажи больше нуля.');
            redirect_v3('products');
        }
        if ($purchase === null || $purchase < 0) { $purchase = 0; }
        if ($category === '') { $category = 'Без категории'; }
        if ($unit === '') { $unit = 'шт'; }
        if ($lowStock < 0) { $lowStock = 0; }

        $existing = $id > 0 ? ProductService::find($id) : null;
        if ($id > 0 && !$existing) {
            flash('error', 'Товар не найден.');
            redirect_v3('products');
        }
        $photo = $existing['photo'] ?? null;
        try {
            if (!empty($_POST['remove_photo'])) {
                ImageUploader::delete($photo);
                $photo = null;
            }
            $uploaded = ImageUploader::save($_FILES['photo'] ?? null);
            if ($uploaded !== null) {
                ImageUploader::delete($photo);
                $photo = $uploaded;
            }
            $data = [
                'id' => $id,
                'name' => $name,
                'sku' => $sku,
                'category' => $category,
                'unit' => $unit,
                'purchase_price_kop' => $purchase,
                'sale_price_kop' => $sale,
                'low_stock' => $lowStock,
                'photo' => $photo,
            ];
            if ($id > 0) {
                ProductService::update($data, (int) Auth::user()['id']);
                flash('success', 'Товар «' . $name . '» обновлён.');
            } else {
                ProductService::create($data, (int) Auth::user()['id']);
                flash('success', 'Товар «' . $name . '» добавлен.');
            }
        } catch (\Throwable $e) {
            flash('error', 'Не удалось сохранить товар: ' . $e->getMessage());
        }
        redirect_v3('products');
    }

    public function productToggle(): void
    {
        Auth::requireAdmin();
        $id = (int) ($_POST['id'] ?? 0);
        $product = ProductService::find($id);
        if (!$product) {
            flash('error', 'Товар не найден.');
            redirect_v3('products');
        }
        $active = !((int) $product['active'] === 1);
        ProductService::setActive($id, $active);
        flash('success', $active ? 'Товар возвращён в продажу.' : 'Товар перемещён в архив.');
        redirect_v3('products');
    }

    public function productPrices(): void
    {
        Auth::requireAdmin();
        $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
        $target = (string) ($_POST['target'] ?? 'sale');
        $mode = (string) ($_POST['mode'] ?? 'percent');
        $value = (float) str_replace(',', '.', (string) ($_POST['value'] ?? '0'));
        if (!in_array($target, ['sale', 'purchase', 'both'], true) || !in_array($mode, ['percent', 'amount', 'set'], true)) {
            flash('error', 'Неверные параметры изменения цен.');
            redirect_v3('products');
        }
        if ($mode === 'percent' && abs($value) > 1000) {
            flash('error', 'Слишком большой процент.');
            redirect_v3('products');
        }
        try {
            $changed = ProductService::updatePricesMany($ids, $target, $mode, $value, (int) Auth::user()['id']);
            flash('success', 'Цены обновлены у ' . $changed . ' поз.');
        } catch (\Throwable $e) {
            flash('error', 'Не удалось изменить цены: ' . $e->getMessage());
        }
        redirect_v3('products');
    }

    public function productImport(): void
    {
        Auth::requireAdmin();
        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            flash('error', 'Выберите файл CSV.');
            redirect_v3('products');
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            flash('error', 'Не удалось загрузить файл (код ' . (int) $file['error'] . ').');
            redirect_v3('products');
        }
        if ((int) $file['size'] > 10 * 1024 * 1024) {
            flash('error', 'Файл слишком большой. Максимум 10 МБ.');
            redirect_v3('products');
        }
        try {
            $result = ProductService::importCsv((string) $file['tmp_name'], !empty($_POST['update_prices']), (int) Auth::user()['id']);
            flash('success', 'Импорт: добавлено ' . $result['added'] . ', обновлено ' . $result['updated'] . ', пропущено ' . $result['skipped'] . '.');
            if ($result['errors'] !== []) {
                flash('error', implode(' ', array_slice($result['errors'], 0, 4)));
            }
        } catch (\Throwable $e) {
            flash('error', 'Импорт не выполнен: ' . $e->getMessage());
        }
        redirect_v3('products');
    }

    public function productTemplate(): void
    {
        Auth::requireAdmin();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="products-v3-template.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Наименование', 'Закупка', 'Продажа', 'Категория', 'Артикул', 'Ед.', 'Мин. остаток'], ';', '"', '');
        fputcsv($out, ['Бон аква 1 л', '50', '90', 'Вода', 'A-001', 'шт', '3'], ';', '"', '');
        fputcsv($out, ['Шаурма классическая', '120', '250', 'Фастфуд', 'A-002', 'шт', '5'], ';', '"', '');
        fclose($out);
        exit;
    }

    public function productPriceHistory(string $id): void
    {
        Auth::requireLogin();
        if (!Auth::isAdmin()) {
            json_response(['ok' => false, 'error' => 'Недостаточно прав.'], 403);
        }
        $rows = ProductService::priceHistory((int) $id);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'comment' => $r['comment'],
                'user_name' => $r['user_name'] ?? '—',
                'created_at' => $r['created_at'],
                'old_sale' => v3_kop_input((int) $r['old_sale_kop']),
                'new_sale' => v3_kop_input((int) $r['new_sale_kop']),
            ];
        }
        json_response(['ok' => true, 'rows' => $out]);
    }

    public function productExport(): void
    {
        Auth::requireLogin();
        $query = trim((string) ($_GET['q'] ?? ''));
        $category = trim((string) ($_GET['category'] ?? ''));
        $stock = ShiftService::currentStockMap();
        $products = array_values(array_filter(ShiftService::products(), static function (array $p) use ($query, $category): bool {
            if ($category !== '' && (string) $p['category'] !== $category) { return false; }
            if ($query !== '') {
                $needle = mb_strtolower($query);
                return str_contains(mb_strtolower((string) $p['name']), $needle) || str_contains(mb_strtolower((string) $p['sku']), $needle);
            }
            return true;
        }));
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="products-v3-' . date('Y-m-d') . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Артикул', 'Наименование', 'Категория', 'Закупка', 'Цена продажи', 'Остаток', 'Ед.', 'Мин. остаток', 'В продаже'], ';', '"', '');
        foreach ($products as $p) {
            fputcsv($out, [
                v3_csv_safe($p['sku']), v3_csv_safe($p['name']), v3_csv_safe($p['category']),
                v3_kop_input((int) $p['purchase_price_kop']), v3_kop_input((int) $p['sale_price_kop']),
                (int) ($stock[(int) $p['id']] ?? 0), $p['unit'], (int) $p['low_stock'],
                ((int) $p['active'] === 1) ? 'Да' : 'Нет',
            ], ';', '"', '');
        }
        fclose($out);
        exit;
    }

    public function health(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'app' => 'piz-v3', 'version' => V3_VERSION, 'time' => now_v3()]);
    }
}
