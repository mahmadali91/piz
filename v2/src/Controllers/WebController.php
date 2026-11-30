<?php
declare(strict_types=1);
namespace PIZ\V2\Controllers;

use PIZ\V2\Auth;
use PIZ\V2\Database;
use PIZ\V2\ShiftService;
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
        $items = ShiftService::items((int) $shift['id']);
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
            redirect_v2('shifts');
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
        acquire_edit_lock((int) $shift['id'], (int) Auth::user()['id']);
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
        try {
            ShiftService::saveCounts((int) $id, $_POST['item'] ?? [], (int) Auth::user()['id'], true);
            release_edit_lock();
            flash('success', 'Смена обновлена, последующие остатки пересчитаны.');
            redirect_v2('shifts');
        } catch (\Throwable $e) {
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
        $all = ShiftService::products();
        $products = array_values(array_filter($all, static function (array $p) use ($query, $category): bool {
            if ($category !== '' && (string) $p['category'] !== $category) {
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
        $categories = array_values(array_unique(array_map(static fn (array $p): string => (string) $p['category'], $all)));
        sort($categories);
        View::render('products', [
            'title' => 'Товары',
            'user' => Auth::user(),
            'products' => $products,
            'categories' => $categories,
            'query' => $query,
            'category' => $category,
            'stock' => ShiftService::currentStockMap(),
            'total' => count($all),
        ]);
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

    public function health(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'app' => 'piz-v2', 'version' => V2_VERSION, 'time' => now_v2()]);
    }
}
