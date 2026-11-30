<?php
declare(strict_types=1);
namespace PIZ\V2\Controllers;

use PIZ\V2\Auth;
use PIZ\V2\Database;
use PIZ\V2\ShiftService;
use PIZ\V2\ProductService;
use PIZ\V2\ImageUploader;
use PIZ\V2\View;

final class WebController
{
    public function home(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $initialized = ShiftService::initialized();
        $current = $initialized ? ShiftService::currentShift() : null;
        $last = ShiftService::lastClosed();
        $lock = lock_active();
        View::render('home', [
            'title' => 'Смена',
            'user' => $user,
            'initialized' => $initialized,
            'current' => $current,
            'last' => $last,
            'lock' => $lock,
            'recent' => ShiftService::recentClosed(5),
            'draftCount' => $current ? count(ShiftService::draft($current)) : 0,
        ]);
    }

    public function loginForm(): void
    {
        if (Auth::check()) {
            redirect_v2('');
        }
        View::render('login', ['title' => 'Вход'], 'none');
    }

    public function login(): void
    {
        if (Auth::check()) {
            redirect_v2('');
        }
        $login = (string) ($_POST['login'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $user = Auth::attempt($login, $password);
        if (!$user) {
            View::render('login', ['title' => 'Вход', 'error' => 'Неверный логин или пароль.', 'oldLogin' => $login], 'none');
            return;
        }
        Auth::login($user);
        redirect_v2('');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect_v2('login');
    }

    public function starting(): void
    {
        Auth::requireAdmin();
        if (ShiftService::shiftCount() > 0) {
            flash('error', 'Стартовые остатки уже зафиксированы в сменах.');
            redirect_v2('');
        }
        $products = ShiftService::products();
        $starting = ShiftService::startingMap();
        View::render('starting', [
            'title' => 'Стартовые остатки',
            'user' => Auth::user(),
            'products' => $products,
            'starting' => $starting,
        ]);
    }

    public function saveStarting(): void
    {
        Auth::requireAdmin();
        try {
            ShiftService::saveStarting($_POST['qty'] ?? []);
            flash('success', 'Стартовые остатки сохранены. Можно открывать первую смену.');
            redirect_v2('');
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
            redirect_v2('starting');
        }
    }

    public function openShift(): void
    {
        Auth::requireLogin();
        if (!ShiftService::initialized()) {
            flash('error', 'Сначала заполните стартовые остатки.');
            redirect_v2(Auth::isAdmin() ? 'starting' : '');
        }
        try {
            ShiftService::openShift((int) Auth::user()['id']);
            flash('success', 'Смена открыта.');
            $shift = ShiftService::currentShift();
            redirect_v2('shift/' . (int) $shift['id'] . '/close');
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
            redirect_v2('');
        }
    }

    public function closeForm(string $id): void
    {
        Auth::requireLogin();
        $shift = ShiftService::shift((int) $id);
        $current = ShiftService::currentShift();
        if (!$shift || !$current || (int) $shift['id'] !== (int) $current['id']) {
            flash('error', 'Открытая смена не найдена.');
            redirect_v2('');
        }
        $lock = lock_active();
        ShiftService::ensureItems((int) $shift['id']);
        $items = ShiftService::items((int) $shift['id']);
        foreach (ShiftService::draft($shift) as $pid => $v) {
            if (!isset($items[$pid])) { continue; }
            $items[$pid]['income_qty'] = (int) ($v['income'] ?? 0);
            $items[$pid]['expense_qty'] = (int) ($v['expense'] ?? 0);
            $items[$pid]['closing_qty'] = $v['closing'] !== '' ? (int) $v['closing'] : $items[$pid]['closing_qty'];
            $items[$pid]['expense_comment'] = (string) ($v['comment'] ?? '');
        }
        View::render('shift-close', [
            'title' => 'Закрытие смены №' . $shift['id'],
            'user' => Auth::user(),
            'shift' => $shift,
            'items' => $items,
            'lock' => $lock,
            'locked' => $lock !== null && !Auth::isAdmin(),
            'editing' => false,
        ]);
    }

    public function closeSave(string $id): void
    {
        Auth::requireLogin();
        $shift = ShiftService::shift((int) $id);
        $current = ShiftService::currentShift();
        if (!$shift || !$current || (int) $shift['id'] !== (int) $current['id']) {
            flash('error', 'Открытая смена не найдена.');
            redirect_v2('');
        }
        if (lock_active() && !Auth::isAdmin()) {
            flash('error', 'В данный момент администратор корректирует отчетность. Пожалуйста, подождите несколько минут.');
            redirect_v2('shift/' . (int) $id . '/close');
        }
        try {
            ShiftService::saveCounts((int) $id, $_POST['item'] ?? [], (int) Auth::user()['id'], false);
            flash('success', 'Смена закрыта. Продажи рассчитаны.');
            redirect_v2('shift/' . (int) $id);
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
            redirect_v2('shift/' . (int) $id . '/close');
        }
    }

    public function editForm(string $id): void
    {
        Auth::requireAdmin();
        $shift = ShiftService::shift((int) $id);
        if (!$shift || $shift['status'] !== 'closed') {
            flash('error', 'Редактировать можно только закрытую смену.');
            redirect_v2('shifts');
        }
        try {
            acquire_edit_lock((int) $shift['id'], Auth::user());
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
            redirect_v2('shifts');
        }
        $items = ShiftService::items((int) $shift['id']);
        $opening = ShiftService::openingFor((int) $shift['id']);
        View::render('shift-close', [
            'title' => 'Редактирование смены №' . $shift['id'],
            'user' => Auth::user(),
            'shift' => $shift,
            'items' => $items,
            'opening' => $opening,
            'lock' => lock_active(),
            'locked' => false,
            'editing' => true,
        ]);
    }

    public function editSave(string $id): void
    {
        Auth::requireAdmin();
        $shift = ShiftService::shift((int) $id);
        if (!$shift || $shift['status'] !== 'closed') {
            flash('error', 'Редактировать можно только закрытую смену.');
            redirect_v2('shifts');
        }
        if (!lock_holds((int) Auth::user()['id'], (int) $id)) {
            flash('error', 'Блокировка редактирования потеряна. Откройте смену для правки заново.');
            redirect_v2('shifts');
        }
        try {
            ShiftService::saveCounts((int) $id, $_POST['item'] ?? [], (int) Auth::user()['id'], true);
            release_edit_lock();
            flash('success', 'Смена обновлена, последующие остатки пересчитаны.');
            redirect_v2('shift/' . (int) $id);
        } catch (\Throwable $e) {
            lock_heartbeat((int) Auth::user()['id']);
            flash('error', $e->getMessage());
            redirect_v2('shift/' . (int) $id . '/edit');
        }
    }

    public function cancelEdit(string $id): void
    {
        Auth::requireAdmin();
        release_edit_lock();
        flash('success', 'Редактирование завершено.');
        redirect_v2('shifts');
    }

    public function shifts(): void
    {
        Auth::requireLogin();
        $shifts = ShiftService::shifts();
        View::render('shifts', [
            'title' => 'История смен',
            'user' => Auth::user(),
            'shifts' => $shifts,
            'current' => ShiftService::currentShift(),
        ]);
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
        $sale = v2_kop($_POST['sale_price'] ?? null);
        $purchase = v2_kop($_POST['purchase_price'] ?? null);
        $lowStock = (int) ($_POST['low_stock'] ?? 3);

        if ($name === '' || mb_strlen($name) > 160) {
            flash('error', 'Укажите название товара (до 160 символов).');
            redirect_v2('products');
        }
        if ($sale === null || $sale <= 0) {
            flash('error', 'Укажите цену продажи больше нуля.');
            redirect_v2('products');
        }
        if ($purchase === null || $purchase < 0) { $purchase = 0; }
        if ($category === '') { $category = 'Без категории'; }
        if ($unit === '') { $unit = 'шт'; }
        if ($lowStock < 0) { $lowStock = 0; }

        $existing = $id > 0 ? ProductService::find($id) : null;
        if ($id > 0 && !$existing) {
            flash('error', 'Товар не найден.');
            redirect_v2('products');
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
        redirect_v2('products');
    }

    public function productToggle(): void
    {
        Auth::requireAdmin();
        $id = (int) ($_POST['id'] ?? 0);
        $product = ProductService::find($id);
        if (!$product) {
            flash('error', 'Товар не найден.');
            redirect_v2('products');
        }
        $active = !((int) $product['active'] === 1);
        ProductService::setActive($id, $active);
        flash('success', $active ? 'Товар возвращён в продажу.' : 'Товар перемещён в архив.');
        redirect_v2('products');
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
            redirect_v2('products');
        }
        if ($mode === 'percent' && abs($value) > 1000) {
            flash('error', 'Слишком большой процент.');
            redirect_v2('products');
        }
        try {
            $changed = ProductService::updatePricesMany($ids, $target, $mode, $value, (int) Auth::user()['id']);
            flash('success', 'Цены обновлены у ' . $changed . ' поз.');
        } catch (\Throwable $e) {
            flash('error', 'Не удалось изменить цены: ' . $e->getMessage());
        }
        redirect_v2('products');
    }

    public function productImport(): void
    {
        Auth::requireAdmin();
        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            flash('error', 'Выберите файл CSV.');
            redirect_v2('products');
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            flash('error', 'Не удалось загрузить файл (код ' . (int) $file['error'] . ').');
            redirect_v2('products');
        }
        if ((int) $file['size'] > 10 * 1024 * 1024) {
            flash('error', 'Файл слишком большой. Максимум 10 МБ.');
            redirect_v2('products');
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
        redirect_v2('products');
    }

    public function productTemplate(): void
    {
        Auth::requireAdmin();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="products-v2-template.csv"');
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
                'old_sale' => v2_kop_input((int) $r['old_sale_kop']),
                'new_sale' => v2_kop_input((int) $r['new_sale_kop']),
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
        header('Content-Disposition: attachment; filename="products-v2-' . date('Y-m-d') . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Артикул', 'Наименование', 'Категория', 'Закупка', 'Цена продажи', 'Остаток', 'Ед.', 'Мин. остаток', 'В продаже'], ';', '"', '');
        foreach ($products as $p) {
            fputcsv($out, [
                v2_csv_safe($p['sku']), v2_csv_safe($p['name']), v2_csv_safe($p['category']),
                v2_kop_input((int) $p['purchase_price_kop']), v2_kop_input((int) $p['sale_price_kop']),
                (int) ($stock[(int) $p['id']] ?? 0), $p['unit'], (int) $p['low_stock'],
                ((int) $p['active'] === 1) ? 'Да' : 'Нет',
            ], ';', '"', '');
        }
        fclose($out);
        exit;
    }

    public function analytics(): void
    {
        Auth::requireAdmin();
        $from = (string) ($_GET['from'] ?? date('Y-m-01'));
        $to = (string) ($_GET['to'] ?? date('Y-m-d'));
        $shiftId = (int) ($_GET['shift_id'] ?? 0);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = date('Y-m-01'); }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $to = date('Y-m-d'); }
        $data = ShiftService::analytics($from, $to, $shiftId > 0 ? $shiftId : null);
        $closed = Database::fetchAll('SELECT id, opened_at FROM ' . V2_DB_PREFIX . 'shifts WHERE status = "closed" ORDER BY id DESC LIMIT 100');
        View::render('analytics', [
            'title' => 'Аналитика по товарам',
            'user' => Auth::user(),
            'from' => $from,
            'to' => $to,
            'shiftId' => $shiftId,
            'closed' => $closed,
            'products' => $data['products'],
            'totals' => $data['totals'],
        ]);
    }

    public function view(string $id): void
    {
        Auth::requireLogin();
        $shift = ShiftService::shift((int) $id);
        if (!$shift) {
            flash('error', 'Смена не найдена.');
            redirect_v2('shifts');
        }
        if ($shift['status'] === 'open') {
            redirect_v2('shift/' . (int) $shift['id'] . '/close');
        }
        View::render('shift-view', [
            'title' => 'Смена №' . (int) $shift['id'],
            'user' => Auth::user(),
            'shift' => $shift,
            'items' => ShiftService::itemsFull((int) $shift['id']),
            'opener' => Database::fetchValue('SELECT name FROM ' . V2_DB_PREFIX . 'users WHERE id = ?', [(int) $shift['opened_by']]),
            'closer' => Database::fetchValue('SELECT name FROM ' . V2_DB_PREFIX . 'users WHERE id = ?', [(int) ($shift['closed_by'] ?? 0)]),
        ]);
    }

    public function draft(string $id): void
    {
        Auth::requireLogin();
        $shift = ShiftService::shift((int) $id);
        if (!$shift || $shift['status'] !== 'open') {
            json_response(['ok' => false, 'error' => 'Смена не открыта.'], 404);
        }
        $data = json_decode((string) file_get_contents('php://input'), true);
        ShiftService::saveDraft((int) $shift['id'], is_array($data['item'] ?? null) ? $data['item'] : []);
        json_response(['ok' => true, 'saved_at' => date('H:i:s')]);
    }

    public function apiLock(): void
    {
        Auth::requireLogin();
        $lock = lock_active();
        $mine = $lock && (int) $lock['admin_id'] === (int) Auth::user()['id'];
        json_response(['ok' => true, 'locked' => $lock !== null && !$mine, 'message' => lock_message()]);
    }

    public function apiHeartbeat(): void
    {
        Auth::requireAdmin();
        json_response(['ok' => lock_heartbeat((int) Auth::user()['id'])]);
    }

    public function unlock(): void
    {
        Auth::requireAdmin();
        release_edit_lock();
        flash('success', 'Блокировка снята.');
        redirect_v2('shifts');
    }

    public function analyticsCsv(): void
    {
        Auth::requireAdmin();
        $from = (string) ($_GET['from'] ?? date('Y-m-01'));
        $to = (string) ($_GET['to'] ?? date('Y-m-d'));
        $shiftId = (int) ($_GET['shift_id'] ?? 0);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = date('Y-m-01'); }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $to = date('Y-m-d'); }
        $data = ShiftService::analytics($from, $to, $shiftId > 0 ? $shiftId : null);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="analytics-' . date('Y-m-d') . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Товар', 'Начальный остаток', 'Пришло', 'Списано', 'Продано шт.', 'Выручка', 'Себестоимость', 'Чистая прибыль'], ';', '"', '');
        foreach ($data['products'] as $p) {
            fputcsv($out, [
                v2_csv_safe($p['name']), (int) $p['opening'], (int) $p['income'], (int) $p['expense'], (int) $p['sold'],
                v2_kop_input((int) $p['revenue']), v2_kop_input((int) $p['cost']), v2_kop_input((int) $p['profit']),
            ], ';', '"', '');
        }
        fclose($out);
        exit;
    }

    public function health(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'app' => 'piz-v2', 'version' => V2_VERSION, 'time' => now_v2()]);
    }
}
